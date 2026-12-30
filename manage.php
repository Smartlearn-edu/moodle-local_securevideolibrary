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

/**
 * Management interface for local_securevideolibrary.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$courseid    = optional_param('courseid', 0, PARAM_INT);
$action      = optional_param('action', '', PARAM_ALPHA);
$deleteid    = optional_param('delete', 0, PARAM_INT);
$tabparam    = optional_param('tab', '', PARAM_ALPHA);
$search      = optional_param('search', '', PARAM_TEXT);
$scopefilter = optional_param('scopefilter', '', PARAM_ALPHA);
$catfilter   = optional_param('catfilter', 0, PARAM_INT);

if ($tabparam !== '') {
    $tab = $tabparam;
} else if ($scopefilter !== '' || $catfilter > 0) {
    $tab = 'all';
} else {
    $tab = 'my';
}

if ($courseid > 1) {
    $course = get_course($courseid);
    require_login($course);
    $context = context_course::instance($courseid);
    $pageurl = new moodle_url('/local/securevideolibrary/manage.php', ['courseid' => $courseid]);
} else {
    require_login();
    $context = context_system::instance();
    $pageurl = new moodle_url('/local/securevideolibrary/manage.php');
}

require_capability('local/securevideolibrary:view', $context);

$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout($courseid > 1 ? 'incourse' : 'standard');
$PAGE->set_title(get_string('managevideos', 'local_securevideolibrary'));
$PAGE->set_heading(get_string('pluginname', 'local_securevideolibrary'));

// Handle Delete Request.
if ($deleteid > 0 && confirm_sesskey()) {
    $media = $DB->get_record('local_securevideolibrary_media', ['id' => $deleteid], '*', MUST_EXIST);

    if (!\local_securevideolibrary\scope_manager::can_manage_media($media, (int)$USER->id)) {
        throw new moodle_exception('cannotaccessvideo', 'local_securevideolibrary');
    }

    \local_securevideolibrary\storage::delete_media_files((int)$media->id);
    \local_securevideolibrary\metadata_manager::delete_for_media([(int)$media->id]);
    $DB->delete_records('local_securevideolibrary_media', ['id' => $media->id]);

    redirect($pageurl, get_string('deletesuccess', 'local_securevideolibrary'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Upload and Import Forms.
$canupload = has_capability('local/securevideolibrary:upload', $context);
$uploadform = null;
$importform = null;
$showuploadmodal = false;

if ($canupload) {
    $uploadform = new \local_securevideolibrary\form\upload_form($pageurl, [
        'courseid' => $courseid,
        'context'  => $context,
    ]);

    $importform = new \local_securevideolibrary\form\import_package_form($pageurl, [
        'courseid' => $courseid,
        'context'  => $context,
    ]);

    if ($uploadform->is_cancelled() || $importform->is_cancelled()) {
        redirect($pageurl);
    } else if ($data = $uploadform->get_data()) {
        $draftitemid = $data->videofile;
        $usercontext = context_user::instance($USER->id);
        $fs = get_file_storage();
        $files = $fs->get_area_files($usercontext->id, 'user', 'draft', $draftitemid, 'id DESC', false);

        if (empty($files)) {
            \core\notification::error(get_string('err_uploadempty', 'local_securevideolibrary'));
        } else {
            $file = reset($files);
            $filename = clean_filename($file->get_filename());
            $tempdir = \local_securevideolibrary\storage::get_temp_dir();
            $temppath = $tempdir . '/' . uniqid('raw_', true) . '_' . $filename;

            $file->copy_content_to($temppath);

            $rawcourse = $data->targetcourseid ?? 0;
            if (is_array($rawcourse)) {
                $rawcourse = reset($rawcourse);
            }
            $resolved = \local_securevideolibrary\scope_manager::validate_and_resolve_scope(
                (string)$data->visibility,
                (int)$rawcourse,
                (int)($data->targetcategoryid ?? 0),
                (int)$USER->id,
                $courseid
            );

            $media = new stdClass();
            $media->title              = $data->title;
            $media->description        = $data->description;
            $media->duration           = 0;
            $media->filesize           = 0;
            $media->uploaderid         = (int)$USER->id;
            $media->courseid           = $resolved['courseid'];
            $media->categoryid         = $resolved['categoryid'];
            $media->contextid          = $resolved['contextid'];
            $media->visibility         = $resolved['visibility'];
            $media->bitrateprofile     = $data->bitrateprofile;
            $media->compressionprofile = $data->compressionprofile ?? 'balanced';
            $media->status             = LOCAL_SECUREVIDEOLIBRARY_STATUS_QUEUED;
            $media->timecreated        = time();
            $media->timemodified       = time();

            $mediaid = $DB->insert_record('local_securevideolibrary_media', $media);

            // Queue the background transcoding adhoc task.
            $task = new \local_securevideolibrary\task\transcode_video();
            $task->set_custom_data([
                'mediaid'      => $mediaid,
                'tempfilepath' => $temppath,
            ]);
            \core\task\manager::queue_adhoc_task($task);

            redirect($pageurl, get_string('uploadsuccess', 'local_securevideolibrary'), null, \core\output\notification::NOTIFY_SUCCESS);
        }
    } else if ($importdata = $importform->get_data()) {
        $draftitemid = $importdata->packagefile;
        $usercontext = context_user::instance($USER->id);
        $fs = get_file_storage();
        $files = $fs->get_area_files($usercontext->id, 'user', 'draft', $draftitemid, 'id DESC', false);

        if (empty($files)) {
            \core\notification::error(get_string('err_uploadempty', 'local_securevideolibrary'));
        } else {
            $file = reset($files);
            $tempdir = make_temp_directory('securevideo_import');
            $temppath = $tempdir . '/' . uniqid('pkg_', true) . '_' . clean_filename($file->get_filename());
            $file->copy_content_to($temppath);

            try {
                $rawcourse = $importdata->targetcourseid ?? 0;
                if (is_array($rawcourse)) {
                    $rawcourse = reset($rawcourse);
                }
                $resolved = \local_securevideolibrary\scope_manager::validate_and_resolve_scope(
                    (string)$importdata->visibility,
                    (int)$rawcourse,
                    (int)($importdata->targetcategoryid ?? 0),
                    (int)$USER->id,
                    $courseid
                );

                $mediaid = \local_securevideolibrary\package_importer::import_package($temppath, [
                    'title'       => $importdata->title,
                    'description' => $importdata->description,
                    'visibility'  => $resolved['visibility'],
                    'courseid'    => $resolved['courseid'],
                    'categoryid'  => $resolved['categoryid'],
                    'contextid'   => $resolved['contextid'],
                    'uploaderid'  => $USER->id,
                ]);

                @unlink($temppath);
                redirect($pageurl, get_string('importsuccess', 'local_securevideolibrary'), null, \core\output\notification::NOTIFY_SUCCESS);
            } catch (\Exception $e) {
                @unlink($temppath);
                \core\notification::error($e->getMessage());
            }
        }
    }
}

// Fetch Videos.
$canmanagesitewide = has_capability('local/securevideolibrary:managesitewide', context_system::instance());

$effectivescopefilter = $canmanagesitewide ? $scopefilter : '';
$effectivecatfilter = $canmanagesitewide ? $catfilter : 0;

[$conditions, $params] = \local_securevideolibrary\scope_manager::build_accessible_sql(
    (int)$USER->id,
    $courseid,
    $tab,
    'm',
    $effectivescopefilter,
    $effectivecatfilter
);

if (!empty($search)) {
    $escaped = $DB->sql_like_escape($search);
    $conditions[] = '(' . $DB->sql_like('m.title', ':search', false) . ' OR ' .
                          $DB->sql_like('m.description', ':searchdesc', false) . ')';
    $params['search'] = '%' . $escaped . '%';
    $params['searchdesc'] = '%' . $escaped . '%';
}

$whereclause = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';

$userfields = \core_user\fields::for_name()->get_sql('u');
$sql = "SELECT m.* {$userfields->selects}
          FROM {local_securevideolibrary_media} m
          JOIN {user} u ON u.id = m.uploaderid
          {$whereclause}
      ORDER BY m.id DESC";

$records = $DB->get_records_sql($sql, $params);

// Preload course and category contexts in bulk to avoid N+1 queries in the loop below.
\local_securevideolibrary\scope_manager::preload_media_contexts($records);

// Bulk-resolve human-readable scope badge metadata.
$scopelabels = \local_securevideolibrary\scope_manager::bulk_build_scope_labels($records);

// Bulk-fetch master chapter and subtitle counts to avoid N+1 queries.
$metadatacounts = \local_securevideolibrary\metadata_manager::get_counts_for_media(array_keys($records));

$hasprocessing = false;
$videos = [];

foreach ($records as $rec) {
    if (
        $rec->status === LOCAL_SECUREVIDEOLIBRARY_STATUS_QUEUED ||
        $rec->status === LOCAL_SECUREVIDEOLIBRARY_STATUS_PROCESSING
    ) {
        $hasprocessing = true;
    }

    $canmanage = \local_securevideolibrary\scope_manager::can_manage_media($rec, (int)$USER->id);
    $candelete = $canmanage;

    $mins = floor($rec->duration / 60);
    $secs = $rec->duration % 60;
    $durationformatted = sprintf('%02d:%02d', $mins, $secs);

    $statusclass = 'secondary';
    $statuslabel = get_string('status_queued', 'local_securevideolibrary');
    if ($rec->status === LOCAL_SECUREVIDEOLIBRARY_STATUS_PROCESSING) {
        $statusclass = 'info';
        $statuslabel = get_string('status_processing', 'local_securevideolibrary');
    } else if ($rec->status === LOCAL_SECUREVIDEOLIBRARY_STATUS_READY) {
        $statusclass = 'success';
        $statuslabel = get_string('status_ready', 'local_securevideolibrary');
    } else if ($rec->status === LOCAL_SECUREVIDEOLIBRARY_STATUS_FAILED) {
        $statusclass = 'danger';
        $statuslabel = get_string('status_failed', 'local_securevideolibrary');
    }

    $thumbnailurl = null;
    $playlisturl = null;
    if ($rec->status === LOCAL_SECUREVIDEOLIBRARY_STATUS_READY) {
        $thumbparams = [
            'mediaid' => $rec->id,
            'file'    => 'thumbnail.jpg',
        ];
        $playparams = [
            'mediaid' => $rec->id,
            'file'    => 'playlist.m3u8',
        ];
        if ($courseid > 1) {
            $thumbparams['courseid'] = $courseid;
            $playparams['courseid'] = $courseid;
        }
        $thumbnailurl = (new moodle_url('/local/securevideolibrary/serve.php', $thumbparams))->out(false);
        $playlisturl = (new moodle_url('/local/securevideolibrary/serve.php', $playparams))->out(false);
    }

    $chaptercount = $metadatacounts['chapters'][(int)$rec->id] ?? 0;
    $subtitlecount = $metadatacounts['subtitles'][(int)$rec->id] ?? 0;
    $scopeinfo = $scopelabels[(int)$rec->id] ?? [
        'scopetype'       => $rec->visibility,
        'scopelabel'      => get_string('scope_private_badge', 'local_securevideolibrary'),
        'scopebadgeclass' => 'bg-secondary text-white',
        'scopeicon'       => 'fa-lock',
    ];

    $editparams = [
        'id'  => $rec->id,
        'tab' => $tab,
    ];
    if ($courseid > 1) {
        $editparams['courseid'] = $courseid;
    }
    if ($search !== '') {
        $editparams['search'] = $search;
    }
    if ($effectivescopefilter !== '') {
        $editparams['scopefilter'] = $effectivescopefilter;
    }
    if ($effectivecatfilter > 0) {
        $editparams['catfilter'] = $effectivecatfilter;
    }

    $videos[] = [
        'id'                => $rec->id,
        'title'             => $rec->title,
        'description'       => $rec->description,
        'duration'          => $rec->duration,
        'durationformatted' => $durationformatted,
        'filesizeformatted' => $rec->filesize > 0 ? display_size($rec->filesize) : '-',
        'uploaderfullname'  => fullname($rec),
        'timecreated'       => userdate($rec->timecreated, get_string('strftimedatetime', 'langconfig')),
        'status'            => $rec->status,
        'statuslabel'       => $statuslabel,
        'statusclass'       => $statusclass,
        'isready'           => ($rec->status === LOCAL_SECUREVIDEOLIBRARY_STATUS_READY),
        'isprocessing'      => ($rec->status === LOCAL_SECUREVIDEOLIBRARY_STATUS_QUEUED ||
                                $rec->status === LOCAL_SECUREVIDEOLIBRARY_STATUS_PROCESSING),
        'isfailed'          => ($rec->status === LOCAL_SECUREVIDEOLIBRARY_STATUS_FAILED),
        'errormessage'      => $rec->errormessage,
        'thumbnailurl'      => $thumbnailurl,
        'playlisturl'       => $playlisturl,
        'scopetype'         => $scopeinfo['scopetype'],
        'scopelabel'        => $scopeinfo['scopelabel'],
        'scopebadgeclass'   => $scopeinfo['scopebadgeclass'],
        'scopeicon'         => $scopeinfo['scopeicon'],
        'canmanage'         => $canmanage,
        'candelete'         => $candelete,
        'chaptercount'      => $chaptercount,
        'subtitlecount'     => $subtitlecount,
        'haschapters'       => ($chaptercount > 0),
        'hassubtitles'      => ($subtitlecount > 0),
        'editurl'           => (new moodle_url('/local/securevideolibrary/edit.php', $editparams))->out(false),
        'deleteurl'         => (new moodle_url($pageurl, ['delete' => $rec->id, 'sesskey' => sesskey()]))->out(false),
    ];
}

// Build Admin/Manager filter dropdown options.
$scopefilteroptions = [];
$catfilteroptions = [];
if ($canmanagesitewide) {
    $scopes = [
        ''         => get_string('allscopes', 'local_securevideolibrary'),
        'sitewide' => get_string('visibility_sitewide', 'local_securevideolibrary'),
        'category' => get_string('visibility_category', 'local_securevideolibrary'),
        'course'   => get_string('visibility_course', 'local_securevideolibrary'),
        'private'  => get_string('visibility_private', 'local_securevideolibrary'),
    ];
    foreach ($scopes as $val => $label) {
        $scopefilteroptions[] = [
            'value'    => $val,
            'label'    => $label,
            'selected' => ($effectivescopefilter === $val),
        ];
    }

    $allcats = \core_course_category::make_categories_list();
    $catfilteroptions[] = [
        'value'    => 0,
        'label'    => get_string('allcategories', 'local_securevideolibrary'),
        'selected' => ($effectivecatfilter === 0),
    ];
    foreach ($allcats as $cid => $cname) {
        $catfilteroptions[] = [
            'value'    => (int)$cid,
            'label'    => $cname,
            'selected' => ($effectivecatfilter === (int)$cid),
        ];
    }
}

$hasactivefilters = ($search !== '' || $effectivescopefilter !== '' || $effectivecatfilter > 0);

$templatedata = [
    'courseid'           => $courseid,
    'canupload'          => $canupload,
    'uploadformhtml'     => $uploadform ? $uploadform->render() : '',
    'importformhtml'     => $importform ? $importform->render() : '',
    'tab'                => $tab,
    'tab_my'             => ($tab === 'my'),
    'tab_course'         => ($tab === 'course'),
    'tab_category'       => ($tab === 'category'),
    'tab_all'            => ($tab === 'all'),
    'hascourse'          => ($courseid > 1),
    'myurl'              => (new moodle_url($pageurl, ['tab' => 'my']))->out(false),
    'courseurl'          => (new moodle_url($pageurl, ['tab' => 'course']))->out(false),
    'categoryurl'        => (new moodle_url($pageurl, ['tab' => 'category']))->out(false),
    'allurl'             => (new moodle_url($pageurl, ['tab' => 'all']))->out(false),
    'search'             => $search,
    'showfilters'        => $canmanagesitewide,
    'scopefilteroptions' => $scopefilteroptions,
    'catfilteroptions'   => $catfilteroptions,
    'hasactivefilters'   => $hasactivefilters,
    'clearfiltersurl'    => (new moodle_url($pageurl, ['tab' => $tab]))->out(false),
    'hasvideos'          => !empty($videos),
    'videos'             => $videos,
    'hasprocessing'      => $hasprocessing,
    'pageurl'            => $pageurl->out(false),
    'sesskey'            => sesskey(),
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_securevideolibrary/manage', $templatedata);
echo $OUTPUT->footer();
