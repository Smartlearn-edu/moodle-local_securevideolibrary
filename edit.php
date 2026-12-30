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
 * Edit video metadata and sharing scope for local_securevideolibrary.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id          = required_param('id', PARAM_INT);
$courseid    = optional_param('courseid', 0, PARAM_INT);
$tab         = optional_param('tab', 'my', PARAM_ALPHA);
$search      = optional_param('search', '', PARAM_TEXT);
$scopefilter = optional_param('scopefilter', '', PARAM_ALPHA);
$catfilter   = optional_param('catfilter', 0, PARAM_INT);

if ($courseid > 1) {
    $course = get_course($courseid);
    require_login($course);
    $context = context_course::instance($courseid);
} else {
    require_login();
    $context = context_system::instance();
}

$media = $DB->get_record('local_securevideolibrary_media', ['id' => $id], '*', MUST_EXIST);

if (!\local_securevideolibrary\scope_manager::can_manage_media($media, (int)$USER->id)) {
    throw new moodle_exception('cannotaccessvideo', 'local_securevideolibrary');
}

$returnparams = ['tab' => $tab];
if ($courseid > 1) {
    $returnparams['courseid'] = $courseid;
}
if ($search !== '') {
    $returnparams['search'] = $search;
}
if ($scopefilter !== '') {
    $returnparams['scopefilter'] = $scopefilter;
}
if ($catfilter > 0) {
    $returnparams['catfilter'] = $catfilter;
}
$returnurl = new moodle_url('/local/securevideolibrary/manage.php', $returnparams);

$pageparams = array_merge(['id' => $id], $returnparams);
$pageurl = new moodle_url('/local/securevideolibrary/edit.php', $pageparams);

$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout($courseid > 1 ? 'incourse' : 'standard');
$PAGE->set_title(get_string('editvideo', 'local_securevideolibrary'));
$PAGE->set_heading(get_string('editvideo', 'local_securevideolibrary'));

$mform = new \local_securevideolibrary\form\edit_form($pageurl, [
    'courseid'    => $courseid,
    'media'       => $media,
    'tab'         => $tab,
    'search'      => $search,
    'scopefilter' => $scopefilter,
    'catfilter'   => $catfilter,
]);

if ($mform->is_cancelled()) {
    redirect($returnurl);
}

if ($data = $mform->get_data()) {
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

    $update = new stdClass();
    $update->id           = (int)$media->id;
    $update->title        = trim($data->title);
    $update->description  = $data->description;
    $update->visibility   = $resolved['visibility'];
    $update->courseid     = $resolved['courseid'];
    $update->categoryid   = $resolved['categoryid'];
    $update->contextid    = $resolved['contextid'];
    $update->timemodified = time();

    $DB->update_record('local_securevideolibrary_media', $update);

    redirect(
        $returnurl,
        get_string('editsuccess', 'local_securevideolibrary'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$mform->set_data([
    'id'               => (int)$media->id,
    'title'            => $media->title,
    'description'      => $media->description,
    'visibility'       => $media->visibility,
    'targetcourseid'   => (int)$media->courseid > 1 ? (int)$media->courseid : 0,
    'targetcategoryid' => (int)($media->categoryid ?? 0),
]);

echo $OUTPUT->header();
$mform->display();
echo $OUTPUT->footer();
