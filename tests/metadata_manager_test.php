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
 * PHPUnit tests for local_securevideolibrary\metadata_manager.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_securevideolibrary\metadata_manager
 */
final class metadata_manager_test extends \advanced_testcase {
    /**
     * Helper to insert a media record.
     *
     * @param int $uploaderid Uploader user ID.
     * @param int $courseid Optional course ID.
     * @return \stdClass
     */
    private function create_media(int $uploaderid, int $courseid = 0): \stdClass {
        global $DB;

        $now = time();
        $media = (object)[
            'title'              => 'Test Lecture',
            'description'        => '',
            'duration'           => 600,
            'filesize'           => 1024,
            'uploaderid'         => $uploaderid,
            'courseid'           => $courseid,
            'contextid'          => \context_system::instance()->id,
            'visibility'         => 'private',
            'bitrateprofile'     => 'single',
            'compressionprofile' => 'balanced',
            'status'             => 'ready',
            'timecreated'        => $now,
            'timemodified'       => $now,
        ];
        $media->id = $DB->insert_record('local_securevideolibrary_media', $media);
        return $media;
    }

    /**
     * Test chapter/subtitle retrieval, bulk counts, and cascade deletion.
     */
    public function test_chapters_subtitles_counts_and_delete(): void {
        global $DB;

        $this->resetAfterTest();

        $user = $this->getDataGenerator()->create_user();
        $media1 = $this->create_media((int)$user->id);
        $media2 = $this->create_media((int)$user->id);
        $now = time();

        $DB->insert_record('local_securevideolibrary_chapters', (object)[
            'mediaid'      => $media1->id,
            'timecode'     => 120,
            'title'        => 'Second Chapter',
            'timecreated'  => $now,
            'timemodified' => $now,
        ]);
        $DB->insert_record('local_securevideolibrary_chapters', (object)[
            'mediaid'      => $media1->id,
            'timecode'     => 0,
            'title'        => 'Intro',
            'timecreated'  => $now,
            'timemodified' => $now,
        ]);
        $DB->insert_record('local_securevideolibrary_chapters', (object)[
            'mediaid'      => $media2->id,
            'timecode'     => 30,
            'title'        => 'Media 2 Start',
            'timecreated'  => $now,
            'timemodified' => $now,
        ]);

        $DB->insert_record('local_securevideolibrary_subtitles', (object)[
            'mediaid'      => $media1->id,
            'lang'         => 'en',
            'label'        => 'English',
            'content'      => "WEBVTT\n\n00:00:01.000 --> 00:00:03.000\nHello\n",
            'timecreated'  => $now,
            'timemodified' => $now,
        ]);

        // Verify ordering.
        $chapters = metadata_manager::get_chapters((int)$media1->id);
        $this->assertCount(2, $chapters);
        $this->assertSame('Intro', $chapters[0]->title);
        $this->assertSame('Second Chapter', $chapters[1]->title);

        $subtitles = metadata_manager::get_subtitles((int)$media1->id);
        $this->assertCount(1, $subtitles);
        $this->assertSame('en', $subtitles[0]->lang);

        // Verify bulk counts.
        $counts = metadata_manager::get_counts_for_media([(int)$media1->id, (int)$media2->id]);
        $this->assertSame(2, $counts['chapters'][(int)$media1->id]);
        $this->assertSame(1, $counts['chapters'][(int)$media2->id]);
        $this->assertSame(1, $counts['subtitles'][(int)$media1->id]);
        $this->assertArrayNotHasKey((int)$media2->id, $counts['subtitles']);

        // Empty list returns empty maps.
        $emptycounts = metadata_manager::get_counts_for_media([]);
        $this->assertSame(['chapters' => [], 'subtitles' => []], $emptycounts);

        // Cascade delete removes only targeted media records.
        metadata_manager::delete_for_media([(int)$media1->id]);
        $this->assertCount(0, metadata_manager::get_chapters((int)$media1->id));
        $this->assertCount(0, metadata_manager::get_subtitles((int)$media1->id));
        $this->assertCount(1, metadata_manager::get_chapters((int)$media2->id));
    }

    /**
     * Test VTT cue counting and time formatting helpers.
     */
    public function test_vtt_cues_and_format_time(): void {
        $vtt = "WEBVTT\n\n00:00:01.000 --> 00:00:04.500\nFirst line\n\n00:05.000 --> 00:08.000\nSecond line\n";
        $this->assertSame(2, metadata_manager::count_vtt_cues($vtt));
        $this->assertSame(0, metadata_manager::count_vtt_cues('   '));

        $this->assertSame('00:00', metadata_manager::format_time(-5));
        $this->assertSame('02:05', metadata_manager::format_time(125));
        $this->assertSame('01:01:05', metadata_manager::format_time(3665));
    }

    /**
     * Test can_manage_media permission logic.
     */
    public function test_can_manage_media(): void {
        $this->resetAfterTest();

        $owner = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $admin = get_admin();

        $media = $this->create_media((int)$owner->id);

        $this->assertTrue(metadata_manager::can_manage_media($media, (int)$owner->id));
        $this->assertTrue(metadata_manager::can_manage_media($media, (int)$admin->id));
        $this->assertFalse(metadata_manager::can_manage_media($media, (int)$other->id));
        $this->assertFalse(metadata_manager::can_manage_media($media, 0));
    }
}
