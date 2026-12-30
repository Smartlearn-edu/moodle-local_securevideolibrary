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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to edit an existing video's title, description, and sharing scope.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class edit_form extends moodleform {
    /**
     * Form definition.
     *
     * @return void
     */
    protected function definition(): void {
        global $USER;

        $mform = $this->_form;
        $courseid = (int)($this->_customdata['courseid'] ?? 0);
        $media = $this->_customdata['media'];
        $tab = (string)($this->_customdata['tab'] ?? 'my');
        $search = (string)($this->_customdata['search'] ?? '');
        $scopefilter = (string)($this->_customdata['scopefilter'] ?? '');
        $catfilter = (int)($this->_customdata['catfilter'] ?? 0);

        $mform->addElement('header', 'general', get_string('editvideo', 'local_securevideolibrary'));

        // Video title.
        $mform->addElement('text', 'title', get_string('title', 'local_securevideolibrary'), ['size' => '50']);
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', null, 'required', null, 'client');

        // Optional description.
        $mform->addElement('textarea', 'description', get_string('description', 'local_securevideolibrary'), 'rows="3" cols="50"');
        $mform->setType('description', PARAM_TEXT);

        // Visibility / Sharing scope (sitewide, category + subcategories, course, private).
        scope_fields_helper::add_scope_elements($mform, $courseid, (int)$USER->id, $media);

        // Preserve media ID and return navigation state.
        $mform->addElement('hidden', 'id', (int)$media->id);
        $mform->setType('id', PARAM_INT);

        $mform->addElement('hidden', 'courseid', $courseid);
        $mform->setType('courseid', PARAM_INT);

        $mform->addElement('hidden', 'tab', $tab);
        $mform->setType('tab', PARAM_ALPHA);

        $mform->addElement('hidden', 'search', $search);
        $mform->setType('search', PARAM_TEXT);

        $mform->addElement('hidden', 'scopefilter', $scopefilter);
        $mform->setType('scopefilter', PARAM_ALPHA);

        $mform->addElement('hidden', 'catfilter', $catfilter);
        $mform->setType('catfilter', PARAM_INT);

        $this->add_action_buttons(true, get_string('savechanges'));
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
