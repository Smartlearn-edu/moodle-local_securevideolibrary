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

namespace local_securevideolibrary\form;

use context_system;
use local_securevideolibrary\media;
use local_securevideolibrary\scope_manager;
use moodle_exception;
use MoodleQuickForm;
use stdClass;

/**
 * Shared form elements and validation for video scope assignment (sitewide, category, course, private).
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scope_fields_helper {
    /**
     * Add visibility scope, target category, and target course selectors to a moodleform.
     *
     * @param MoodleQuickForm $mform Form object.
     * @param int $courseid Course ID where the form is opened (0 or SITEID for site admin).
     * @param int $userid Acting user ID.
     * @param stdClass|null $existingmedia Existing media record when editing.
     * @return void
     */
    public static function add_scope_elements(
        MoodleQuickForm $mform,
        int $courseid,
        int $userid,
        ?stdClass $existingmedia = null
    ): void {
        $syscontext = context_system::instance();
        $canmanagesitewide = has_capability('local/securevideolibrary:managesitewide', $syscontext, $userid);

        $visibilityoptions = scope_manager::get_allowed_visibility_options($userid, $courseid, $existingmedia);

        $mform->addElement('select', 'visibility', get_string('visibility', 'local_securevideolibrary'), $visibilityoptions);
        $mform->addHelpButton('visibility', 'visibility', 'local_securevideolibrary');

        if ($existingmedia && isset($visibilityoptions[$existingmedia->visibility])) {
            $defaultvisibility = $existingmedia->visibility;
        } else if ($courseid > 1 && isset($visibilityoptions[media::VISIBILITY_COURSE])) {
            $defaultvisibility = media::VISIBILITY_COURSE;
        } else if ($canmanagesitewide && isset($visibilityoptions[media::VISIBILITY_SITEWIDE])) {
            $defaultvisibility = media::VISIBILITY_SITEWIDE;
        } else if (isset($visibilityoptions[media::VISIBILITY_CATEGORY])) {
            $defaultvisibility = media::VISIBILITY_CATEGORY;
        } else {
            $defaultvisibility = media::VISIBILITY_PRIVATE;
        }
        $mform->setDefault('visibility', $defaultvisibility);

        // Target Category selector (cascades to all nested subcategories).
        if (isset($visibilityoptions[media::VISIBILITY_CATEGORY])) {
            $manageablecategories = scope_manager::get_manageable_categories($userid);
            $catoptions = [0 => get_string('selectcategory', 'local_securevideolibrary')] + $manageablecategories;

            $mform->addElement(
                'select',
                'targetcategoryid',
                get_string('targetcategory', 'local_securevideolibrary'),
                $catoptions
            );
            $mform->setType('targetcategoryid', PARAM_INT);
            $mform->addHelpButton('targetcategoryid', 'targetcategory', 'local_securevideolibrary');
            $mform->hideIf('targetcategoryid', 'visibility', 'neq', media::VISIBILITY_CATEGORY);

            if ($existingmedia && !empty($existingmedia->categoryid)) {
                $mform->setDefault('targetcategoryid', (int)$existingmedia->categoryid);
            }
        } else {
            $mform->addElement('hidden', 'targetcategoryid', 0);
            $mform->setType('targetcategoryid', PARAM_INT);
        }

        // Target Course selector.
        if (isset($visibilityoptions[media::VISIBILITY_COURSE])) {
            $defaultcourseid = 0;
            if ($existingmedia && !empty($existingmedia->courseid) && (int)$existingmedia->courseid > 1) {
                $defaultcourseid = (int)$existingmedia->courseid;
            } else if ($courseid > 1) {
                $defaultcourseid = $courseid;
            }

            if ($canmanagesitewide) {
                $mform->addElement(
                    'course',
                    'targetcourseid',
                    get_string('targetcourse', 'local_securevideolibrary'),
                    ['exclude' => [SITEID], 'showhidden' => true]
                );
                $mform->addHelpButton('targetcourseid', 'targetcourse', 'local_securevideolibrary');
                $mform->hideIf('targetcourseid', 'visibility', 'neq', media::VISIBILITY_COURSE);
                if ($defaultcourseid > 1) {
                    $mform->setDefault('targetcourseid', $defaultcourseid);
                }
            } else {
                $manageablecourses = scope_manager::get_manageable_courses($userid);
                if ($courseid <= 1 || count($manageablecourses) > 1) {
                    $courseoptions = [0 => ''] + $manageablecourses;
                    $mform->addElement(
                        'autocomplete',
                        'targetcourseid',
                        get_string('targetcourse', 'local_securevideolibrary'),
                        $courseoptions,
                        ['multiple' => false]
                    );
                    $mform->setType('targetcourseid', PARAM_INT);
                    $mform->addHelpButton('targetcourseid', 'targetcourse', 'local_securevideolibrary');
                    $mform->hideIf('targetcourseid', 'visibility', 'neq', media::VISIBILITY_COURSE);
                    if ($defaultcourseid > 1) {
                        $mform->setDefault('targetcourseid', $defaultcourseid);
                    }
                } else {
                    $mform->addElement('hidden', 'targetcourseid', $defaultcourseid);
                    $mform->setType('targetcourseid', PARAM_INT);
                }
            }
        } else {
            $mform->addElement('hidden', 'targetcourseid', 0);
            $mform->setType('targetcourseid', PARAM_INT);
        }
    }

    /**
     * Validate submitted scope fields against authorization rules.
     *
     * @param array $data Submitted form data.
     * @param int $userid Acting user ID.
     * @param int $contextcourseid Course context where the form was opened.
     * @return array<string, string> Validation errors keyed by form field name.
     */
    public static function validate_scope_data(array $data, int $userid, int $contextcourseid = 0): array {
        $errors = [];

        $visibility = (string)($data['visibility'] ?? media::VISIBILITY_PRIVATE);
        $rawcourse = $data['targetcourseid'] ?? 0;
        if (is_array($rawcourse)) {
            $rawcourse = reset($rawcourse);
        }
        $targetcourseid = (int)$rawcourse;
        $targetcategoryid = (int)($data['targetcategoryid'] ?? 0);

        if ($visibility === media::VISIBILITY_CATEGORY && $targetcategoryid <= 0) {
            $errors['targetcategoryid'] = get_string('err_invalidcategory', 'local_securevideolibrary');
            return $errors;
        }

        if ($visibility === media::VISIBILITY_COURSE && $targetcourseid <= 1) {
            $errors['targetcourseid'] = get_string('err_invalidcourse', 'local_securevideolibrary');
            return $errors;
        }

        try {
            scope_manager::validate_and_resolve_scope(
                $visibility,
                $targetcourseid,
                $targetcategoryid,
                $userid,
                $contextcourseid
            );
        } catch (moodle_exception $e) {
            if ($e->errorcode === 'err_invalidcategory') {
                $errors['targetcategoryid'] = $e->getMessage();
            } else if ($e->errorcode === 'err_invalidcourse') {
                $errors['targetcourseid'] = $e->getMessage();
            } else {
                $errors['visibility'] = $e->getMessage();
            }
        }

        return $errors;
    }
}
