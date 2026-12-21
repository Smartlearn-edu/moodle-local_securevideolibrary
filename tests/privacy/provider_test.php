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

namespace local_securevideolibrary\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\writer;

/**
 * Privacy API unit tests for local_securevideolibrary.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_securevideolibrary\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Test metadata collection declares local_securevideolibrary_media.
     */
    public function test_get_metadata(): void {
        $collection = new collection('local_securevideolibrary');
        $collection = provider::get_metadata($collection);
        $items = $collection->get_collection();
        $this->assertNotEmpty($items);
        $this->assertSame('local_securevideolibrary_media', $items[0]->get_name());
    }

    /**
     * Test context discovery, export, and deletion for a user.
     */
    public function test_export_and_delete_user_data(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $syscontext = \context_system::instance();

        $mediaid = $DB->insert_record('local_securevideolibrary_media', (object)[
            'title'       => 'Privacy Test Video',
            'description' => 'Sample',
            'duration'    => 10,
            'filesize'    => 100,
            'uploaderid'  => $user->id,
            'courseid'    => 0,
            'contextid'   => $syscontext->id,
            'visibility'  => 'private',
            'status'      => 'ready',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $contextlist = provider::get_contexts_for_userid((int)$user->id);
        $this->assertCount(1, $contextlist->get_contextids());
        $this->assertSame((int)$syscontext->id, (int)$contextlist->get_contextids()[0]);

        $approved = new approved_contextlist($user, 'local_securevideolibrary', [$syscontext->id]);
        provider::export_user_data($approved);
        $data = writer::with_context($syscontext)->get_data([
            get_string('pluginname', 'local_securevideolibrary'),
            $mediaid,
        ]);
        $this->assertSame('Privacy Test Video', $data->title);

        provider::delete_data_for_user($approved);
        $this->assertFalse($DB->record_exists('local_securevideolibrary_media', ['id' => $mediaid]));
    }
}
