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
 * External web service to save a master WebVTT subtitle track for a library video.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_subtitle extends external_api {
    /**
     * Parameter definitions.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'mediaid'    => new external_value(PARAM_INT, 'Media record ID'),
            'subtitleid' => new external_value(PARAM_INT, 'Existing subtitle ID (0 to create or match by lang)', VALUE_DEFAULT, 0),
            'lang'       => new external_value(PARAM_ALPHANUMEXT, 'Language code (e.g. en, ar, fr)', VALUE_DEFAULT, 'en'),
            'label'      => new external_value(PARAM_TEXT, 'Display label (e.g. English)', VALUE_DEFAULT, 'English'),
            'content'    => new external_value(PARAM_RAW, 'Raw WebVTT subtitle content'),
        ]);
    }

    /**
     * Execute subtitle save.
     *
     * @param int $mediaid Media record ID.
     * @param int $subtitleid Existing subtitle ID or 0.
     * @param string $lang Language code.
     * @param string $label Display label.
     * @param string $content Raw WebVTT content.
     * @return array
     */
    public static function execute(
        int $mediaid,
        int $subtitleid = 0,
        string $lang = 'en',
        string $label = 'English',
        string $content = ''
    ): array {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/local/securevideolibrary/lib.php');

        $params = self::validate_parameters(self::execute_parameters(), [
            'mediaid'    => $mediaid,
            'subtitleid' => $subtitleid,
            'lang'       => $lang,
            'label'      => $label,
            'content'    => $content,
        ]);

        $media = $DB->get_record('local_securevideolibrary_media', ['id' => $params['mediaid']], '*', MUST_EXIST);
        $context = metadata_manager::get_media_context($media);
        self::validate_context($context);

        if (!metadata_manager::can_manage_media($media)) {
            throw new \moodle_exception('cannotaccessvideo', 'local_securevideolibrary');
        }

        $cleanlang = substr(strtolower(trim($params['lang'])), 0, 10);
        if ($cleanlang === '') {
            $cleanlang = 'en';
        }
        $cleanlabel = trim($params['label']);
        if ($cleanlabel === '') {
            $cleanlabel = strtoupper($cleanlang);
        }
        $cleancontent = trim($params['content']);
        if ($cleancontent === '') {
            throw new \invalid_parameter_exception(get_string('err_emptysubtitle', 'local_securevideolibrary'));
        }

        $existing = null;
        if (!empty($params['subtitleid'])) {
            $existing = $DB->get_record(
                'local_securevideolibrary_subtitles',
                ['id' => $params['subtitleid'], 'mediaid' => $media->id],
                '*',
                MUST_EXIST
            );
            $conflict = $DB->record_exists_select(
                'local_securevideolibrary_subtitles',
                'mediaid = :mediaid AND lang = :lang AND id <> :id',
                ['mediaid' => $media->id, 'lang' => $cleanlang, 'id' => $existing->id]
            );
            if ($conflict) {
                throw new \invalid_parameter_exception(get_string('err_duplicatelang', 'local_securevideolibrary'));
            }
        } else {
            $existing = $DB->get_record('local_securevideolibrary_subtitles', [
                'mediaid' => $media->id,
                'lang'    => $cleanlang,
            ]);
        }

        $now = time();
        $record = new \stdClass();
        $record->mediaid      = (int)$media->id;
        $record->lang         = $cleanlang;
        $record->label        = $cleanlabel;
        $record->content      = $cleancontent;
        $record->timemodified = $now;

        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('local_securevideolibrary_subtitles', $record);
            $id = (int)$existing->id;
        } else {
            $record->timecreated = $now;
            $id = (int)$DB->insert_record('local_securevideolibrary_subtitles', $record);
        }

        return [
            'status'   => true,
            'id'       => $id,
            'lang'     => $cleanlang,
            'label'    => $cleanlabel,
            'cuecount' => metadata_manager::count_vtt_cues($cleancontent),
        ];
    }

    /**
     * Return structure definition.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status'   => new external_value(PARAM_BOOL, 'Operation success status'),
            'id'       => new external_value(PARAM_INT, 'Subtitle track ID'),
            'lang'     => new external_value(PARAM_TEXT, 'Saved language code'),
            'label'    => new external_value(PARAM_TEXT, 'Saved display label'),
            'cuecount' => new external_value(PARAM_INT, 'Number of parsed WebVTT cues'),
        ]);
    }
}
