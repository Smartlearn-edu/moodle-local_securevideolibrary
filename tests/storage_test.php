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
 * Unit tests for storage helper.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_securevideolibrary\storage
 */
final class storage_test extends \advanced_testcase {
    /**
     * Test path traversal and extension whitelist enforcement in get_file_path().
     */
    public function test_get_file_path_whitelist_and_traversal(): void {
        $this->resetAfterTest();

        $mediaid = 999;
        $dir = storage::get_media_dir($mediaid, true);
        file_put_contents($dir . '/playlist.m3u8', "#EXTM3U\n");
        file_put_contents($dir . '/seg_0000.ts', 'segment');
        file_put_contents($dir . '/subtitles.vtt', "WEBVTT\n");
        file_put_contents($dir . '/enc.key', 'secretkey1234567');

        // Allowed extensions resolve.
        $this->assertNotNull(storage::get_file_path($mediaid, 'playlist.m3u8'));
        $this->assertNotNull(storage::get_file_path($mediaid, 'seg_0000.ts'));
        $this->assertNotNull(storage::get_file_path($mediaid, 'subtitles.vtt'));

        // Disallowed extensions and path traversal attempts are blocked.
        $this->assertNull(storage::get_file_path($mediaid, 'enc.key'));
        $this->assertNull(storage::get_file_path($mediaid, '../999/playlist.m3u8'));
        $this->assertNull(storage::get_file_path($mediaid, '../../config.php'));

        $this->assertTrue(storage::delete_media_files($mediaid));
    }
}
