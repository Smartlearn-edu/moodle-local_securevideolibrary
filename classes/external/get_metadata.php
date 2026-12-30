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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_securevideolibrary\metadata_manager;

/**
 * External web service to fetch master chapters and subtitles for a library video.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_metadata extends external_api {
    /**
     * Parameter definitions.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'mediaid' => new external_value(PARAM_INT, 'Media record ID'),
        ]);
    }

    /**
     * Execute metadata fetch.
     *
     * @param int $mediaid Media record ID.
     * @return array
     */
    public static function execute(int $mediaid): array {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/local/securevideolibrary/lib.php');

        $params = self::validate_parameters(self::execute_parameters(), [
            'mediaid' => $mediaid,
        ]);

        $media = $DB->get_record('local_securevideolibrary_media', ['id' => $params['mediaid']], '*', MUST_EXIST);
        $context = metadata_manager::get_media_context($media);
        self::validate_context($context);

        if (!local_securevideolibrary_can_access_media($media)) {
            throw new \moodle_exception('cannotaccessvideo', 'local_securevideolibrary');
        }

        $chapters = [];
        foreach (metadata_manager::get_chapters((int)$media->id) as $ch) {
            $chapters[] = [
                'id'            => (int)$ch->id,
                'timecode'      => (int)$ch->timecode,
                'timeformatted' => metadata_manager::format_time((int)$ch->timecode),
                'title'         => $ch->title,
            ];
        }

        $subtitles = [];
        foreach (metadata_manager::get_subtitles((int)$media->id) as $sub) {
            $subtitles[] = [
                'id'       => (int)$sub->id,
                'lang'     => $sub->lang,
                'label'    => $sub->label,
                'content'  => $sub->content,
                'cuecount' => metadata_manager::count_vtt_cues($sub->content),
            ];
        }

        return [
            'mediaid'   => (int)$media->id,
            'title'     => $media->title,
            'duration'  => (int)$media->duration,
            'canmanage' => metadata_manager::can_manage_media($media),
            'chapters'  => $chapters,
            'subtitles' => $subtitles,
        ];
    }

    /**
     * Return structure definition.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'mediaid'   => new external_value(PARAM_INT, 'Media record ID'),
            'title'     => new external_value(PARAM_TEXT, 'Video title'),
            'duration'  => new external_value(PARAM_INT, 'Video duration in seconds'),
            'canmanage' => new external_value(PARAM_BOOL, 'Whether current user can edit metadata'),
            'chapters'  => new external_multiple_structure(
                new external_single_structure([
                    'id'            => new external_value(PARAM_INT, 'Chapter ID'),
                    'timecode'      => new external_value(PARAM_INT, 'Start time in seconds'),
                    'timeformatted' => new external_value(PARAM_TEXT, 'Formatted timestamp'),
                    'title'         => new external_value(PARAM_TEXT, 'Chapter title'),
                ])
            ),
            'subtitles' => new external_multiple_structure(
                new external_single_structure([
                    'id'       => new external_value(PARAM_INT, 'Subtitle track ID'),
                    'lang'     => new external_value(PARAM_TEXT, 'Language code'),
                    'label'    => new external_value(PARAM_TEXT, 'Display label'),
                    'content'  => new external_value(PARAM_RAW, 'Raw WebVTT content'),
                    'cuecount' => new external_value(PARAM_INT, 'Number of cues'),
                ])
            ),
        ]);
    }
}
