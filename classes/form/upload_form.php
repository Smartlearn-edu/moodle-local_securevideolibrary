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

use moodleform;
use local_securevideolibrary\media;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Upload form for adding videos to the secure video library.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_form extends moodleform {
    /**
     * Form definition.
     *
     * @return void
     */
    protected function definition(): void {
        global $USER;

        $mform = $this->_form;
        $courseid = (int)($this->_customdata['courseid'] ?? 0);
        $context = $this->_customdata['context'];

        $mform->addElement('header', 'general', get_string('uploadvideo', 'local_securevideolibrary'));

        // Video title.
        $mform->addElement('text', 'title', get_string('title', 'local_securevideolibrary'), ['size' => '50']);
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', null, 'required', null, 'client');

        // Optional description.
        $mform->addElement('textarea', 'description', get_string('description', 'local_securevideolibrary'), 'rows="3" cols="50"');
        $mform->setType('description', PARAM_TEXT);

        // Visibility / Sharing scope (sitewide, category + subcategories, course, private).
        scope_fields_helper::add_scope_elements($mform, $courseid, (int)$USER->id);

        // Compression & Bandwidth Profile.
        $defaultcompression = get_config('local_securevideolibrary', 'compressionprofile') ?: 'balanced';
        $compressionoptions = [
            'datasaver' => get_string('profile_datasaver', 'local_securevideolibrary'),
            'balanced'  => get_string('profile_balanced', 'local_securevideolibrary'),
            'high'      => get_string('profile_high', 'local_securevideolibrary'),
        ];
        $mform->addElement('select', 'compressionprofile', get_string('compressionprofile', 'local_securevideolibrary'), $compressionoptions);
        $mform->addHelpButton('compressionprofile', 'compressionprofile', 'local_securevideolibrary');
        $mform->setDefault('compressionprofile', $defaultcompression);

        // Bitrate Profile.
        $defaultprofile = get_config('local_securevideolibrary', 'defaultbitrateprofile') ?: 'single';
        $bitrateoptions = [
            'single' => get_string('bitrate_single', 'local_securevideolibrary'),
            'multi'  => get_string('bitrate_multi', 'local_securevideolibrary'),
        ];
        $mform->addElement('select', 'bitrateprofile', get_string('bitrateprofile', 'local_securevideolibrary'), $bitrateoptions);
        $mform->addHelpButton('bitrateprofile', 'bitrateprofile', 'local_securevideolibrary');
        $mform->setDefault('bitrateprofile', $defaultprofile);

        // Filepicker for video.
        $filepickeroptions = [
            'subdirs'        => 0,
            'maxbytes'       => 0, // Site maximum.
            'maxfiles'       => 1,
            'accepted_types' => ['.mp4', '.mov', '.mkv', '.webm', '.m4v'],
        ];
        $mform->addElement('filepicker', 'videofile', get_string('videofile', 'local_securevideolibrary'), null, $filepickeroptions);
        $mform->addHelpButton('videofile', 'videofile', 'local_securevideolibrary');
        $mform->addRule('videofile', null, 'required', null, 'client');

        // Hidden course ID.
        $mform->addElement('hidden', 'courseid', $courseid);
        $mform->setType('courseid', PARAM_INT);

        $this->add_action_buttons(true, get_string('upload', 'local_securevideolibrary'));
    }

    /**
     * Validate form data.
     *
     * @param array $data Submitted form data.
     * @param array $files Submitted files.
     * @return array
     */
    public function validation($data, $files): array {
        global $USER;

        $errors = parent::validation($data, $files);
        $courseid = (int)($this->_customdata['courseid'] ?? 0);
        $scopeerrors = scope_fields_helper::validate_scope_data($data, (int)$USER->id, $courseid);

        return array_merge($errors, $scopeerrors);
    }
}
