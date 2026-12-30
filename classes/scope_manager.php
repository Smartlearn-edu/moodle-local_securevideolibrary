<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_securevideolibrary;

use context;
use context_course;
use context_coursecat;
use context_helper;
use context_module;
use context_system;
use core_course_category;
use moodle_exception;
use stdClass;

/**
 * Centralized hierarchical scope, visibility, and permission engine.
 *
 * Hierarchy: sitewide -> category (always cascades to all subcategories) -> course -> private.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scope_manager {
    /**
     * Get the ordered ancestor category IDs (including the course's direct category) for a course.
     *
     * Uses Moodle's materialized course_categories.path (e.g. "/5/12" -> [5, 12]) in a single query.
     *
     * @param int $courseid Course ID.
     * @return int[] Ancestor category IDs.
     */
    public static function get_course_ancestor_category_ids(int $courseid): array {
        global $DB;

        if ($courseid <= 1) {
            return [];
        }

        $sql = "SELECT cat.id, cat.path
                  FROM {course} c
                  JOIN {course_categories} cat ON cat.id = c.category
                 WHERE c.id = :courseid";
        $cat = $DB->get_record_sql($sql, ['courseid' => $courseid]);
        if (!$cat) {
            return [];
        }

        return self::parse_category_path($cat->path, (int)$cat->id);
    }

    /**
     * Parse a Moodle materialized category path (e.g. "/5/12") into integer IDs.
     *
     * @param string|null $path Materialized path string.
     * @param int $fallbackid Fallback category ID if path is empty.
     * @return int[]
     */
    private static function parse_category_path(?string $path, int $fallbackid = 0): array {
        $trimmed = trim((string)$path, '/');
        if ($trimmed === '') {
            return $fallbackid > 0 ? [$fallbackid] : [];
        }

        $ids = [];
        foreach (explode('/', $trimmed) as $part) {
            $id = (int)$part;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if ($fallbackid > 0 && !isset($ids[$fallbackid])) {
            $ids[$fallbackid] = $fallbackid;
        }
        return array_values($ids);
    }

    /**
     * Get a category ID and all of its nested descendant subcategory IDs in a single query.
     *
     * @param int $categoryid Root category ID.
     * @return int[] Category and all descendant IDs.
     */
    public static function get_category_descendant_ids(int $categoryid): array {
        global $DB;

        if ($categoryid <= 0) {
            return [];
        }

        $cat = $DB->get_record('course_categories', ['id' => $categoryid], 'id, path');
        if (!$cat) {
            return [];
        }

        $path = trim((string)$cat->path);
        if ($path === '') {
            $path = '/' . $cat->id;
        }

        $like = $DB->sql_like('path', ':prefix', false);
        $params = [
            'id'     => (int)$cat->id,
            'prefix' => $DB->sql_like_escape($path) . '/%',
        ];
        $ids = $DB->get_fieldset_select('course_categories', 'id', "id = :id OR {$like}", $params);

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * Return hierarchical category list (Parent / Child) manageable by the given user.
     *
     * @param int|null $userid User ID (null for current user).
     * @return array<int, string> Map of categoryid => formatted hierarchical name.
     */
    public static function get_manageable_categories(?int $userid = null): array {
        global $DB, $USER;

        if ($userid === null) {
            $userid = (int)$USER->id;
        }
        if ($userid <= 0) {
            return [];
        }

        if (has_capability('local/securevideolibrary:managesitewide', context_system::instance(), $userid)) {
            return core_course_category::make_categories_list();
        }

        if ($userid === (int)$USER->id) {
            return core_course_category::make_categories_list('local/securevideolibrary:managecategory');
        }

        $allcats = core_course_category::make_categories_list();
        if (empty($allcats)) {
            return [];
        }

        // Bulk-preload coursecat contexts to avoid N+1 capability checks.
        $catids = array_map('intval', array_keys($allcats));
        [$insql, $params] = $DB->get_in_or_equal($catids, SQL_PARAMS_NAMED, 'catctx');
        $params['ctxlevel'] = CONTEXT_COURSECAT;
        $ctxfields = context_helper::get_preload_record_columns_sql('ctx');
        $ctxrows = $DB->get_records_sql(
            "SELECT {$ctxfields} FROM {context} ctx WHERE ctx.contextlevel = :ctxlevel AND ctx.instanceid {$insql}",
            $params
        );
        foreach ($ctxrows as $ctxrow) {
            context_helper::preload_from_record($ctxrow);
        }

        $manageable = [];
        foreach ($allcats as $catid => $label) {
            $catcontext = context_coursecat::instance((int)$catid, IGNORE_MISSING);
            if ($catcontext && has_capability('local/securevideolibrary:managecategory', $catcontext, $userid)) {
                $manageable[(int)$catid] = $label;
            }
        }

        return $manageable;
    }

    /**
     * Return courses where the given user holds managecourse capability.
     *
     * @param int|null $userid User ID (null for current user).
     * @return array<int, string> Map of courseid => formatted course fullname.
     */
    public static function get_manageable_courses(?int $userid = null): array {
        global $USER;

        if ($userid === null) {
            $userid = (int)$USER->id;
        }
        if ($userid <= 0) {
            return [];
        }

        $courses = get_user_capability_course(
            'local/securevideolibrary:managecourse',
            $userid,
            true,
            'fullname,shortname'
        );
        if (empty($courses)) {
            return [];
        }

        $result = [];
        foreach ($courses as $course) {
            if ((int)$course->id <= 1) {
                continue;
            }
            $result[(int)$course->id] = format_string($course->fullname);
        }

        return $result;
    }

    /**
     * Build allowed visibility scope options for a user in a given form context.
     *
     * @param int $userid User ID.
     * @param int $contextcourseid Optional course ID where the form was opened.
     * @param stdClass|null $existingmedia Existing media record when editing.
     * @return array<string, string> Map of visibility constant => localized label.
     */
    public static function get_allowed_visibility_options(
        int $userid,
        int $contextcourseid = 0,
        ?stdClass $existingmedia = null
    ): array {
        $syscontext = context_system::instance();
        $canmanagesitewide = has_capability('local/securevideolibrary:managesitewide', $syscontext, $userid);

        $options = [
            media::VISIBILITY_PRIVATE => get_string('visibility_private', 'local_securevideolibrary'),
        ];

        // Course scope availability.
        $cancourse = $canmanagesitewide;
        if (!$cancourse && $contextcourseid > 1) {
            $coursecontext = context_course::instance($contextcourseid, IGNORE_MISSING);
            if ($coursecontext && (
                has_capability('local/securevideolibrary:upload', $coursecontext, $userid) ||
                has_capability('local/securevideolibrary:managecourse', $coursecontext, $userid)
            )) {
                $cancourse = true;
            }
        }
        if (!$cancourse && !empty(self::get_manageable_courses($userid))) {
            $cancourse = true;
        }
        if (
            !$cancourse &&
            $existingmedia &&
            $existingmedia->visibility === media::VISIBILITY_COURSE &&
            self::can_manage_media($existingmedia, $userid)
        ) {
            $cancourse = true;
        }
        if ($cancourse) {
            $options[media::VISIBILITY_COURSE] = get_string('visibility_course', 'local_securevideolibrary');
        }

        // Category scope availability.
        $cancategory = $canmanagesitewide || !empty(self::get_manageable_categories($userid));
        if ($cancategory) {
            $options[media::VISIBILITY_CATEGORY] = get_string('visibility_category', 'local_securevideolibrary');
        }

        // Site-wide scope availability.
        if ($canmanagesitewide) {
            $options[media::VISIBILITY_SITEWIDE] = get_string('visibility_sitewide', 'local_securevideolibrary');
        }

        return $options;
    }

    /**
     * Validate and resolve scope parameters server-side to prevent privilege escalation.
     *
     * @param string $visibility Requested visibility scope.
     * @param int $targetcourseid Requested target course ID (for course scope).
     * @param int $targetcategoryid Requested target category ID (for category scope).
     * @param int $userid Acting user ID.
     * @param int $contextcourseid Course context where action was initiated (0 for site admin).
     * @return array{visibility: string, courseid: int, categoryid: int, contextid: int}
     * @throws moodle_exception If scope or target is invalid or unauthorized.
     */
    public static function validate_and_resolve_scope(
        string $visibility,
        int $targetcourseid,
        int $targetcategoryid,
        int $userid,
        int $contextcourseid = 0
    ): array {
        $syscontext = context_system::instance();
        $canmanagesitewide = has_capability('local/securevideolibrary:managesitewide', $syscontext, $userid);

        if ($visibility === media::VISIBILITY_SITEWIDE) {
            if (!$canmanagesitewide) {
                throw new moodle_exception('err_invalidscope', 'local_securevideolibrary');
            }
            return [
                'visibility' => media::VISIBILITY_SITEWIDE,
                'courseid'   => 0,
                'categoryid' => 0,
                'contextid'  => (int)$syscontext->id,
            ];
        }

        if ($visibility === media::VISIBILITY_CATEGORY) {
            if ($targetcategoryid <= 0) {
                throw new moodle_exception('err_invalidcategory', 'local_securevideolibrary');
            }
            $catcontext = context_coursecat::instance($targetcategoryid, IGNORE_MISSING);
            if (!$catcontext) {
                throw new moodle_exception('err_invalidcategory', 'local_securevideolibrary');
            }
            if (!$canmanagesitewide && !has_capability('local/securevideolibrary:managecategory', $catcontext, $userid)) {
                throw new moodle_exception('err_invalidscope', 'local_securevideolibrary');
            }
            return [
                'visibility' => media::VISIBILITY_CATEGORY,
                'courseid'   => 0,
                'categoryid' => $targetcategoryid,
                'contextid'  => (int)$catcontext->id,
            ];
        }

        if ($visibility === media::VISIBILITY_COURSE) {
            if ($targetcourseid <= 1) {
                throw new moodle_exception('err_invalidcourse', 'local_securevideolibrary');
            }
            $coursecontext = context_course::instance($targetcourseid, IGNORE_MISSING);
            if (!$coursecontext) {
                throw new moodle_exception('err_invalidcourse', 'local_securevideolibrary');
            }
            $allowed = $canmanagesitewide
                || has_capability('local/securevideolibrary:managecourse', $coursecontext, $userid)
                || ($targetcourseid === $contextcourseid &&
                    has_capability('local/securevideolibrary:upload', $coursecontext, $userid));
            if (!$allowed) {
                throw new moodle_exception('err_invalidscope', 'local_securevideolibrary');
            }
            return [
                'visibility' => media::VISIBILITY_COURSE,
                'courseid'   => $targetcourseid,
                'categoryid' => 0,
                'contextid'  => (int)$coursecontext->id,
            ];
        }

        if ($visibility === media::VISIBILITY_PRIVATE) {
            $courseid = $contextcourseid > 1 ? $contextcourseid : 0;
            $coursecontext = $courseid > 1 ? context_course::instance($courseid, IGNORE_MISSING) : null;
            return [
                'visibility' => media::VISIBILITY_PRIVATE,
                'courseid'   => $coursecontext ? $courseid : 0,
                'categoryid' => 0,
                'contextid'  => $coursecontext ? (int)$coursecontext->id : (int)$syscontext->id,
            ];
        }

        throw new moodle_exception('err_invalidscope', 'local_securevideolibrary');
    }

    /**
     * Build SQL WHERE conditions and bound parameters for accessible videos.
     *
     * @param int $userid Current user ID.
     * @param int $courseid Current course ID context (0 or SITEID for site admin).
     * @param string $scope Tab/scope: my, course, category, all.
     * @param string $alias Table alias for local_securevideolibrary_media.
     * @param string $scopefilter Optional admin filter: private, course, category, sitewide.
     * @param int $catfilter Optional admin category filter (matches category, subcategories, and their courses).
     * @return array{0: string[], 1: array} [$conditions, $params]
     */
    public static function build_accessible_sql(
        int $userid,
        int $courseid,
        string $scope,
        string $alias = 'm',
        string $scopefilter = '',
        int $catfilter = 0
    ): array {
        global $DB;

        $conditions = [];
        $params = [];

        $canmanagesitewide = has_capability('local/securevideolibrary:managesitewide', context_system::instance(), $userid);
        $ancestors = ($courseid > 1) ? self::get_course_ancestor_category_ids($courseid) : [];

        if ($scope === 'my') {
            $conditions[] = "{$alias}.uploaderid = :uid";
            $params['uid'] = $userid;
        } else if ($scope === 'course' && $courseid > 1) {
            $conditions[] = "{$alias}.courseid = :cid";
            $params['cid'] = $courseid;
            if ($canmanagesitewide) {
                $conditions[] = "{$alias}.visibility IN (:vis_crs, :vis_priv)";
                $params['vis_crs'] = media::VISIBILITY_COURSE;
                $params['vis_priv'] = media::VISIBILITY_PRIVATE;
            } else {
                $conditions[] = "({$alias}.visibility = :vis_crs OR ({$alias}.visibility = :vis_priv AND {$alias}.uploaderid = :uid))";
                $params['vis_crs'] = media::VISIBILITY_COURSE;
                $params['vis_priv'] = media::VISIBILITY_PRIVATE;
                $params['uid'] = $userid;
            }
        } else if ($scope === 'category' && $courseid > 1) {
            if (empty($ancestors)) {
                $conditions[] = '1 = 0';
            } else {
                [$ancsql, $ancparams] = $DB->get_in_or_equal($ancestors, SQL_PARAMS_NAMED, 'anc');
                $conditions[] = "{$alias}.visibility = :vis_cat AND {$alias}.categoryid {$ancsql}";
                $params['vis_cat'] = media::VISIBILITY_CATEGORY;
                $params = array_merge($params, $ancparams);
            }
        } else {
            // All accessible videos.
            if (!$canmanagesitewide) {
                $orclauses = [
                    "{$alias}.uploaderid = :uid",
                    "{$alias}.visibility = :vis_site",
                ];
                $params['uid'] = $userid;
                $params['vis_site'] = media::VISIBILITY_SITEWIDE;

                if ($courseid > 1) {
                    $orclauses[] = "({$alias}.visibility = :vis_crs AND {$alias}.courseid = :cid)";
                    $params['vis_crs'] = media::VISIBILITY_COURSE;
                    $params['cid'] = $courseid;

                    if (!empty($ancestors)) {
                        [$ancsql, $ancparams] = $DB->get_in_or_equal($ancestors, SQL_PARAMS_NAMED, 'anc');
                        $orclauses[] = "({$alias}.visibility = :vis_cat AND {$alias}.categoryid {$ancsql})";
                        $params['vis_cat'] = media::VISIBILITY_CATEGORY;
                        $params = array_merge($params, $ancparams);
                    }
                }

                $conditions[] = '(' . implode(' OR ', $orclauses) . ')';
            }
        }

        // Optional scope filter.
        $validscopes = [
            media::VISIBILITY_PRIVATE,
            media::VISIBILITY_COURSE,
            media::VISIBILITY_CATEGORY,
            media::VISIBILITY_SITEWIDE,
        ];
        if ($scopefilter !== '' && in_array($scopefilter, $validscopes, true)) {
            $conditions[] = "{$alias}.visibility = :fscope";
            $params['fscope'] = $scopefilter;
        }

        // Optional category filter (cascades to subcategories and courses inside them).
        if ($catfilter > 0) {
            $descendants = self::get_category_descendant_ids($catfilter);
            if (empty($descendants)) {
                $conditions[] = '1 = 0';
            } else {
                [$in1, $p1] = $DB->get_in_or_equal($descendants, SQL_PARAMS_NAMED, 'fcat1');
                [$in2, $p2] = $DB->get_in_or_equal($descendants, SQL_PARAMS_NAMED, 'fcat2');
                $conditions[] = "(({$alias}.visibility = :fvis_cat AND {$alias}.categoryid {$in1}) OR " .
                    "({$alias}.visibility = :fvis_crs AND {$alias}.courseid IN " .
                    "(SELECT fc.id FROM {course} fc WHERE fc.category {$in2})))";
                $params['fvis_cat'] = media::VISIBILITY_CATEGORY;
                $params['fvis_crs'] = media::VISIBILITY_COURSE;
                $params = array_merge($params, $p1, $p2);
            }
        }

        return [$conditions, $params];
    }

    /**
     * Check whether the given user can edit, manage master metadata, or delete a media record.
     *
     * @param stdClass $media Database row from local_securevideolibrary_media.
     * @param int|null $userid User ID (null for current user).
     * @return bool
     */
    public static function can_manage_media(stdClass $media, ?int $userid = null): bool {
        global $USER;

        if ($userid === null) {
            $userid = (int)$USER->id;
        }
        if ($userid <= 0) {
            return false;
        }

        if (has_capability('local/securevideolibrary:managesitewide', context_system::instance(), $userid)) {
            return true;
        }

        if ((int)$media->uploaderid === $userid) {
            return true;
        }

        if ($media->visibility === media::VISIBILITY_PRIVATE) {
            return false;
        }

        if ($media->visibility === media::VISIBILITY_COURSE && !empty($media->courseid)) {
            $coursecontext = context_course::instance((int)$media->courseid, IGNORE_MISSING);
            if ($coursecontext && has_capability('local/securevideolibrary:managecourse', $coursecontext, $userid)) {
                return true;
            }
        }

        if ($media->visibility === media::VISIBILITY_CATEGORY && !empty($media->categoryid)) {
            $catcontext = context_coursecat::instance((int)$media->categoryid, IGNORE_MISSING);
            if ($catcontext && has_capability('local/securevideolibrary:managecategory', $catcontext, $userid)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check whether the given user can access/view/stream a specific media record.
     *
     * @param stdClass $media Database row from local_securevideolibrary_media.
     * @param int|null $userid User ID (null for current user).
     * @param int $cmid Optional course module ID for direct activity access.
     * @param int $courseid Optional course ID context for teacher preview/picking.
     * @return bool
     */
    public static function can_access_media(stdClass $media, ?int $userid = null, int $cmid = 0, int $courseid = 0): bool {
        global $USER, $DB;

        if ($userid === null) {
            $userid = (int)$USER->id;
        }
        if ($userid <= 0) {
            return false;
        }

        $syscontext = context_system::instance();

        // Site managers and admins with site-wide management capability can view all media.
        if (has_capability('local/securevideolibrary:managesitewide', $syscontext, $userid)) {
            return true;
        }

        // The uploader can always view their own uploaded media.
        if ((int)$media->uploaderid === $userid) {
            return true;
        }

        // Site-wide visibility: any teacher holding view at system or course level.
        if ($media->visibility === media::VISIBILITY_SITEWIDE) {
            if (has_capability('local/securevideolibrary:view', $syscontext, $userid)) {
                return true;
            }
            if ($courseid > 1) {
                $coursecontext = context_course::instance($courseid, IGNORE_MISSING);
                if ($coursecontext && has_capability('local/securevideolibrary:view', $coursecontext, $userid)) {
                    return true;
                }
            }
            $viewcourses = get_user_capability_course('local/securevideolibrary:view', $userid, true, 'id');
            if (!empty($viewcourses)) {
                return true;
            }
        }

        // Category visibility: cascades down to all nested subcategories and their courses.
        if ($media->visibility === media::VISIBILITY_CATEGORY && !empty($media->categoryid)) {
            $targetcatid = (int)$media->categoryid;
            $catcontext = context_coursecat::instance($targetcatid, IGNORE_MISSING);
            if ($catcontext && has_capability('local/securevideolibrary:managecategory', $catcontext, $userid)) {
                return true;
            }

            if ($courseid > 1) {
                $coursecontext = context_course::instance($courseid, IGNORE_MISSING);
                if (
                    $coursecontext &&
                    has_capability('local/securevideolibrary:view', $coursecontext, $userid) &&
                    in_array($targetcatid, self::get_course_ancestor_category_ids($courseid), true)
                ) {
                    return true;
                }
            } else {
                // Fallback when no courseid context was supplied (e.g. direct stream preview).
                $viewcourses = get_user_capability_course('local/securevideolibrary:view', $userid, true, 'id,category');
                if (!empty($viewcourses)) {
                    $catids = [];
                    foreach ($viewcourses as $vc) {
                        if (!empty($vc->category)) {
                            $catids[(int)$vc->category] = (int)$vc->category;
                        }
                    }
                    if (!empty($catids)) {
                        $cats = $DB->get_records_list('course_categories', 'id', array_values($catids), '', 'id,path');
                        foreach ($cats as $cat) {
                            if (in_array($targetcatid, self::parse_category_path($cat->path, (int)$cat->id), true)) {
                                return true;
                            }
                        }
                    }
                }
            }
        }

        // Course visibility: teachers in the assigned course (inherited by category managers).
        if ($media->visibility === media::VISIBILITY_COURSE && !empty($media->courseid)) {
            $coursecontext = context_course::instance((int)$media->courseid, IGNORE_MISSING);
            if ($coursecontext && has_capability('local/securevideolibrary:view', $coursecontext, $userid)) {
                return true;
            }
        }

        // Direct check if cmid is provided (student/teacher viewing an activity).
        if ($cmid > 0) {
            $cm = get_coursemodule_from_id('smartvideo', $cmid, 0, false, IGNORE_MISSING);
            if ($cm && empty($cm->deletioninprogress)) {
                $modcontext = context_module::instance($cm->id, IGNORE_MISSING);
                $linkedmediaid = (int)$DB->get_field('smartvideo', 'mediaid', ['id' => $cm->instance]);
                if (
                    $modcontext &&
                    $linkedmediaid === (int)$media->id &&
                    has_capability('mod/smartvideo:view', $modcontext, $userid)
                ) {
                    if ((int)$USER->id === $userid) {
                        $modinfo = get_fast_modinfo($cm->course, $userid);
                        $cminfo = $modinfo->get_cm($cm->id);
                        if ($cminfo->uservisible || has_capability('moodle/course:viewhiddenactivities', $modcontext, $userid)) {
                            return true;
                        }
                    } else {
                        return true;
                    }
                }
            }
        }

        // Check if the user is a student/learner accessing through an active mod_smartvideo course module.
        if ($DB->get_manager()->table_exists('smartvideo')) {
            $ctxfields = context_helper::get_preload_record_columns_sql('ctx');
            $sql = "SELECT cm.id, {$ctxfields}
                      FROM {course_modules} cm
                      JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                      JOIN {smartvideo} p ON p.id = cm.instance
                      JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :ctxlevel
                     WHERE p.mediaid = :mediaid
                       AND cm.deletioninprogress = 0";

            $instances = $DB->get_records_sql($sql, [
                'modname'  => 'smartvideo',
                'ctxlevel' => CONTEXT_MODULE,
                'mediaid'  => $media->id,
            ]);
            foreach ($instances as $inst) {
                context_helper::preload_from_record($inst);
                $modcontext = context_module::instance($inst->id, IGNORE_MISSING);
                if ($modcontext && has_capability('mod/smartvideo:view', $modcontext, $userid)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Resolve the Moodle context associated with a media record.
     *
     * @param stdClass $media Media database record.
     * @return context
     */
    public static function get_media_context(stdClass $media): context {
        if ($media->visibility === media::VISIBILITY_CATEGORY && !empty($media->categoryid)) {
            $catcontext = context_coursecat::instance((int)$media->categoryid, IGNORE_MISSING);
            if ($catcontext) {
                return $catcontext;
            }
        }
        if (!empty($media->courseid) && (int)$media->courseid > 1) {
            $coursecontext = context_course::instance((int)$media->courseid, IGNORE_MISSING);
            if ($coursecontext) {
                return $coursecontext;
            }
        }
        return context_system::instance();
    }

    /**
     * Bulk-preload course and category contexts for a list of media records (zero N+1).
     *
     * @param array $records Media database records.
     * @return void
     */
    public static function preload_media_contexts(array $records): void {
        global $DB;

        $courseids = [];
        $categoryids = [];
        foreach ($records as $rec) {
            if (!empty($rec->courseid) && (int)$rec->courseid > 1) {
                $courseids[(int)$rec->courseid] = (int)$rec->courseid;
            }
            if (!empty($rec->categoryid) && (int)$rec->categoryid > 0) {
                $categoryids[(int)$rec->categoryid] = (int)$rec->categoryid;
            }
        }

        $ctxfields = context_helper::get_preload_record_columns_sql('ctx');
        if (!empty($courseids)) {
            [$cinsql, $cinparams] = $DB->get_in_or_equal(array_values($courseids), SQL_PARAMS_NAMED, 'crsctx');
            $cinparams['ctxlevel'] = CONTEXT_COURSE;
            $ctxrows = $DB->get_records_sql(
                "SELECT {$ctxfields} FROM {context} ctx WHERE ctx.contextlevel = :ctxlevel AND ctx.instanceid {$cinsql}",
                $cinparams
            );
            foreach ($ctxrows as $ctxrow) {
                context_helper::preload_from_record($ctxrow);
            }
        }

        if (!empty($categoryids)) {
            [$kinsql, $kinparams] = $DB->get_in_or_equal(array_values($categoryids), SQL_PARAMS_NAMED, 'catctx');
            $kinparams['ctxlevel'] = CONTEXT_COURSECAT;
            $ctxrows = $DB->get_records_sql(
                "SELECT {$ctxfields} FROM {context} ctx WHERE ctx.contextlevel = :ctxlevel AND ctx.instanceid {$kinsql}",
                $kinparams
            );
            foreach ($ctxrows as $ctxrow) {
                context_helper::preload_from_record($ctxrow);
            }
        }
    }

    /**
     * Bulk-resolve human-readable scope badge metadata for a list of media records (zero N+1).
     *
     * @param array $records Media database records.
     * @return array<int, array{scopetype: string, scopelabel: string, scopebadgeclass: string, scopeicon: string}>
     */
    public static function bulk_build_scope_labels(array $records): array {
        global $DB;

        if (empty($records)) {
            return [];
        }

        $courseids = [];
        $hascategory = false;
        foreach ($records as $rec) {
            if ($rec->visibility === media::VISIBILITY_COURSE && !empty($rec->courseid)) {
                $courseids[(int)$rec->courseid] = (int)$rec->courseid;
            } else if ($rec->visibility === media::VISIBILITY_CATEGORY && !empty($rec->categoryid)) {
                $hascategory = true;
            }
        }

        $courses = !empty($courseids)
            ? $DB->get_records_list('course', 'id', array_values($courseids), '', 'id, shortname, fullname')
            : [];
        $categories = $hascategory ? core_course_category::make_categories_list() : [];

        $labels = [];
        foreach ($records as $rec) {
            $id = (int)$rec->id;
            if ($rec->visibility === media::VISIBILITY_SITEWIDE) {
                $labels[$id] = [
                    'scopetype'       => media::VISIBILITY_SITEWIDE,
                    'scopelabel'      => get_string('scope_sitewide_badge', 'local_securevideolibrary'),
                    'scopebadgeclass' => 'bg-primary text-white',
                    'scopeicon'       => 'fa-globe',
                ];
            } else if ($rec->visibility === media::VISIBILITY_CATEGORY) {
                $catname = $categories[(int)($rec->categoryid ?? 0)] ?? get_string('visibility_category', 'local_securevideolibrary');
                $labels[$id] = [
                    'scopetype'       => media::VISIBILITY_CATEGORY,
                    'scopelabel'      => get_string('scope_category_badge', 'local_securevideolibrary', $catname),
                    'scopebadgeclass' => 'bg-info text-dark',
                    'scopeicon'       => 'fa-folder-open',
                ];
            } else if ($rec->visibility === media::VISIBILITY_COURSE) {
                $course = $courses[(int)($rec->courseid ?? 0)] ?? null;
                $coursename = $course ? format_string($course->shortname ?: $course->fullname) :
                    get_string('visibility_course', 'local_securevideolibrary');
                $labels[$id] = [
                    'scopetype'       => media::VISIBILITY_COURSE,
                    'scopelabel'      => get_string('scope_course_badge', 'local_securevideolibrary', $coursename),
                    'scopebadgeclass' => 'bg-success text-white',
                    'scopeicon'       => 'fa-book',
                ];
            } else {
                $labels[$id] = [
                    'scopetype'       => media::VISIBILITY_PRIVATE,
                    'scopelabel'      => get_string('scope_private_badge', 'local_securevideolibrary'),
                    'scopebadgeclass' => 'bg-secondary text-white',
                    'scopeicon'       => 'fa-lock',
                ];
            }
        }

        return $labels;
    }
}
