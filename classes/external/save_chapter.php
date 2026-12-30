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
 * External web service to save a master chapter for a library video.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_chapter extends external_api {
    /**
     * Parameter definitions.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'mediaid'   => new external_value(PARAM_INT, 'Media record ID'),
            'chapterid' => new external_value(PARAM_INT, 'Existing chapter ID (0 to create)', VALUE_DEFAULT, 0),
            'timecode'  => new external_value(PARAM_INT, 'Chapter start time in seconds'),
            'title'     => new external_value(PARAM_TEXT, 'Chapter title'),
        ]);
    }

    /**
     * Execute chapter save.
     *
     * @param int $mediaid Media record ID.
     * @param int $chapterid Existing chapter ID or 0.
     * @param int $timecode Start time in seconds.
     * @param string $title Chapter title.
     * @return array
     */
    public static function execute(int $mediaid, int $chapterid = 0, int $timecode = 0, string $title = ''): array {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/local/securevideolibrary/lib.php');

        $params = self::validate_parameters(self::execute_parameters(), [
            'mediaid'   => $mediaid,
            'chapterid' => $chapterid,
            'timecode'  => $timecode,
            'title'     => $title,
        ]);

        $media = $DB->get_record('local_securevideolibrary_media', ['id' => $params['mediaid']], '*', MUST_EXIST);
        $context = metadata_manager::get_media_context($media);
        self::validate_context($context);

        if (!metadata_manager::can_manage_media($media)) {
            throw new \moodle_exception('cannotaccessvideo', 'local_securevideolibrary');
        }

        $cleantitle = trim($params['title']);
        if ($cleantitle === '') {
            throw new \invalid_parameter_exception(get_string('err_emptychaptertitle', 'local_securevideolibrary'));
        }

        $tc = max(0, (int)$params['timecode']);
        if ((int)$media->duration > 0) {
            $tc = min((int)$media->duration, $tc);
        }

        $now = time();
        $record = new \stdClass();
        $record->mediaid      = (int)$media->id;
        $record->timecode     = $tc;
        $record->title        = $cleantitle;
        $record->timemodified = $now;

        if (!empty($params['chapterid'])) {
            $existing = $DB->get_record(
                'local_securevideolibrary_chapters',
                ['id' => $params['chapterid'], 'mediaid' => $media->id],
                '*',
                MUST_EXIST
            );
            $record->id = $existing->id;
            $DB->update_record('local_securevideolibrary_chapters', $record);
            $id = (int)$existing->id;
        } else {
            $record->timecreated = $now;
            $id = (int)$DB->insert_record('local_securevideolibrary_chapters', $record);
        }

        return [
            'status'        => true,
            'id'            => $id,
            'timecode'      => $tc,
            'timeformatted' => metadata_manager::format_time($tc),
            'title'         => $cleantitle,
        ];
    }

    /**
     * Return structure definition.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status'        => new external_value(PARAM_BOOL, 'Operation success status'),
            'id'            => new external_value(PARAM_INT, 'Chapter ID'),
            'timecode'      => new external_value(PARAM_INT, 'Saved start time in seconds'),
            'timeformatted' => new external_value(PARAM_TEXT, 'Formatted timestamp'),
            'title'         => new external_value(PARAM_TEXT, 'Saved chapter title'),
        ]);
    }
}
