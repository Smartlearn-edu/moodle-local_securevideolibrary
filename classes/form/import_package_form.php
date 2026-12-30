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
 * Form to import a pre-transcoded and encrypted video package (.zip).
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_package_form extends moodleform {
    /**
     * Form definition.
     *
     * @return void
     */
    protected function definition(): void {
        global $USER;

        $mform = $this->_form;
        $courseid = (int)($this->_customdata['courseid'] ?? 0);

        $mform->addElement('header', 'general', get_string('importpackage', 'local_securevideolibrary'));

        // Optional title override.
        $mform->addElement(
            'text',
            'title',
            get_string('title', 'local_securevideolibrary'),
            ['size' => '50', 'placeholder' => get_string('title_placeholder_import', 'local_securevideolibrary')]
        );
        $mform->setType('title', PARAM_TEXT);
        $mform->addHelpButton('title', 'title_placeholder_import', 'local_securevideolibrary');

        // Optional description.
        $mform->addElement('textarea', 'description', get_string('description', 'local_securevideolibrary'), 'rows="3" cols="50"');
        $mform->setType('description', PARAM_TEXT);

        // Visibility / Sharing scope (sitewide, category + subcategories, course, private).
        scope_fields_helper::add_scope_elements($mform, $courseid, (int)$USER->id);

        // Package zip filepicker.
        $filepickeroptions = [
            'subdirs'        => 0,
            'maxbytes'       => 0, // Site maximum.
            'maxfiles'       => 1,
            'accepted_types' => ['.zip'],
        ];
        $mform->addElement(
            'filepicker',
            'packagefile',
            get_string('packagefile', 'local_securevideolibrary'),
            null,
            $filepickeroptions
        );
        $mform->addHelpButton('packagefile', 'packagefile', 'local_securevideolibrary');
        $mform->addRule('packagefile', null, 'required', null, 'client');

        // Hidden course ID.
        $mform->addElement('hidden', 'courseid', $courseid);
        $mform->setType('courseid', PARAM_INT);

        $this->add_action_buttons(true, get_string('importpackage', 'local_securevideolibrary'));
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
