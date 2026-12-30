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

namespace local_securevideolibrary\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_securevideolibrary\metadata_manager;

/**
 * External web service to delete a master subtitle track from a library video.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delete_subtitle extends external_api {
    /**
     * Parameter definitions.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'mediaid'    => new external_value(PARAM_INT, 'Media record ID'),
            'subtitleid' => new external_value(PARAM_INT, 'Subtitle track ID to delete'),
        ]);
    }

    /**
     * Execute subtitle deletion.
     *
     * @param int $mediaid Media record ID.
     * @param int $subtitleid Subtitle track ID.
     * @return array
     */
    public static function execute(int $mediaid, int $subtitleid): array {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/local/securevideolibrary/lib.php');

        $params = self::validate_parameters(self::execute_parameters(), [
            'mediaid'    => $mediaid,
            'subtitleid' => $subtitleid,
        ]);

        $media = $DB->get_record('local_securevideolibrary_media', ['id' => $params['mediaid']], '*', MUST_EXIST);
        $context = metadata_manager::get_media_context($media);
        self::validate_context($context);

        if (!metadata_manager::can_manage_media($media)) {
            throw new \moodle_exception('cannotaccessvideo', 'local_securevideolibrary');
        }

        $DB->delete_records('local_securevideolibrary_subtitles', [
            'id'      => $params['subtitleid'],
            'mediaid' => $media->id,
        ]);

        return ['status' => true];
    }

    /**
     * Return structure definition.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_BOOL, 'Operation success status'),
        ]);
    }
}
