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

namespace local_securevideolibrary;

/**
 * Helper class for managing library-level master chapters and subtitles.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class metadata_manager {
    /**
     * Check whether the given user can manage master metadata for a media record.
     *
     * @param \stdClass $media Media database record.
     * @param int|null $userid User ID (defaults to current user).
     * @return bool
     */
    public static function can_manage_media(\stdClass $media, ?int $userid = null): bool {
        global $USER;

        if ($userid === null) {
            $userid = (int)$USER->id;
        }
        if (empty($userid)) {
            return false;
        }

        if (has_capability('local/securevideolibrary:managesitewide', \context_system::instance(), $userid)) {
            return true;
        }

        if ((int)$media->uploaderid === $userid) {
            return true;
        }

        if (!empty($media->courseid)) {
            $coursecontext = \context_course::instance((int)$media->courseid, IGNORE_MISSING);
            if ($coursecontext && has_capability('local/securevideolibrary:managecourse', $coursecontext, $userid)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve the Moodle context associated with a media record.
     *
     * @param \stdClass $media Media database record.
     * @return \context
     */
    public static function get_media_context(\stdClass $media): \context {
        if (!empty($media->courseid) && (int)$media->courseid > 1) {
            $coursecontext = \context_course::instance((int)$media->courseid, IGNORE_MISSING);
            if ($coursecontext) {
                return $coursecontext;
            }
        }
        return \context_system::instance();
    }

    /**
     * Fetch master chapters for a media record ordered by timecode.
     *
     * @param int $mediaid Media record ID.
     * @return array
     */
    public static function get_chapters(int $mediaid): array {
        global $DB;

        if ($mediaid <= 0) {
            return [];
        }

        return array_values($DB->get_records(
            'local_securevideolibrary_chapters',
            ['mediaid' => $mediaid],
            'timecode ASC, id ASC'
        ));
    }

    /**
     * Fetch master WebVTT subtitle tracks for a media record.
     *
     * @param int $mediaid Media record ID.
     * @return array
     */
    public static function get_subtitles(int $mediaid): array {
        global $DB;

        if ($mediaid <= 0) {
            return [];
        }

        return array_values($DB->get_records(
            'local_securevideolibrary_subtitles',
            ['mediaid' => $mediaid],
            'id ASC'
        ));
    }

    /**
     * Bulk-fetch chapter and subtitle counts for multiple media IDs (zero N+1).
     *
     * @param array $mediaids List of media IDs.
     * @return array Associative array with keys 'chapters' and 'subtitles' mapped by mediaid.
     */
    public static function get_counts_for_media(array $mediaids): array {
        global $DB;

        $result = [
            'chapters'  => [],
            'subtitles' => [],
        ];

        $ids = array_values(array_unique(array_filter(array_map('intval', $mediaids))));
        if (empty($ids)) {
            return $result;
        }

        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);

        $chaprows = $DB->get_records_sql(
            "SELECT mediaid, COUNT(id) AS cnt
               FROM {local_securevideolibrary_chapters}
              WHERE mediaid {$insql}
           GROUP BY mediaid",
            $params
        );
        foreach ($chaprows as $row) {
            $result['chapters'][(int)$row->mediaid] = (int)$row->cnt;
        }

        $subrows = $DB->get_records_sql(
            "SELECT mediaid, COUNT(id) AS cnt
               FROM {local_securevideolibrary_subtitles}
              WHERE mediaid {$insql}
           GROUP BY mediaid",
            $params
        );
        foreach ($subrows as $row) {
            $result['subtitles'][(int)$row->mediaid] = (int)$row->cnt;
        }

        return $result;
    }

    /**
     * Bulk-delete master chapters and subtitles for the given media IDs.
     *
     * @param array $mediaids List of media IDs.
     * @return void
     */
    public static function delete_for_media(array $mediaids): void {
        global $DB;

        $ids = array_values(array_unique(array_filter(array_map('intval', $mediaids))));
        if (empty($ids)) {
            return;
        }

        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $DB->delete_records_select('local_securevideolibrary_chapters', "mediaid {$insql}", $params);
        $DB->delete_records_select('local_securevideolibrary_subtitles', "mediaid {$insql}", $params);
    }

    /**
     * Count WebVTT cue timing lines in raw subtitle content.
     *
     * @param string $content Raw WebVTT text.
     * @return int
     */
    public static function count_vtt_cues(string $content): int {
        if (trim($content) === '') {
            return 0;
        }
        $pattern = '/((?:\d{1,2}:)?\d{2}:\d{2}[\.,]\d{3})\s*-->\s*((?:\d{1,2}:)?\d{2}:\d{2}[\.,]\d{3})/';
        $matches = [];
        return (int)preg_match_all($pattern, $content, $matches);
    }

    /**
     * Format seconds as MM:SS or HH:MM:SS.
     *
     * @param int $seconds Seconds offset.
     * @return string
     */
    public static function format_time(int $seconds): string {
        $s = max(0, $seconds);
        $hours = (int)floor($s / 3600);
        $mins = (int)floor(($s % 3600) / 60);
        $secs = $s % 60;
        if ($hours > 0) {
            return sprintf('%02d:%02d:%02d', $hours, $mins, $secs);
        }
        return sprintf('%02d:%02d', $mins, $secs);
    }
}
