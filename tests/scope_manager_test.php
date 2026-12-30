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

use context_course;
use context_coursecat;
use context_system;
use moodle_exception;
use stdClass;

/**
 * PHPUnit tests for local_securevideolibrary\scope_manager.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_securevideolibrary\scope_manager
 */
final class scope_manager_test extends \advanced_testcase {
    /**
     * Helper to insert a media record.
     *
     * @param array $overrides Field overrides.
     * @return stdClass
     */
    private function create_media(array $overrides = []): stdClass {
        global $DB;

        $now = time();
        $record = (object)array_merge([
            'title'              => 'Test Lecture',
            'description'        => '',
            'duration'           => 300,
            'filesize'           => 1024,
            'uploaderid'         => 0,
            'courseid'           => 0,
            'categoryid'         => 0,
            'contextid'          => context_system::instance()->id,
            'visibility'         => media::VISIBILITY_PRIVATE,
            'bitrateprofile'     => 'single',
            'compressionprofile' => 'balanced',
            'status'             => media::STATUS_READY,
            'timecreated'        => $now,
            'timemodified'       => $now,
        ], $overrides);
        $record->id = $DB->insert_record('local_securevideolibrary_media', $record);

        return $record;
    }

    /**
     * Fetch IDs returned by scope_manager::build_accessible_sql().
     *
     * @param int $userid User ID.
     * @param int $courseid Course ID context.
     * @param string $scope Scope tab.
     * @param string $scopefilter Optional scope filter.
     * @param int $catfilter Optional category filter.
     * @return int[] Sorted media IDs.
     */
    private function query_ids(
        int $userid,
        int $courseid,
        string $scope,
        string $scopefilter = '',
        int $catfilter = 0
    ): array {
        global $DB;

        [$conditions, $params] = scope_manager::build_accessible_sql(
            $userid,
            $courseid,
            $scope,
            'm',
            $scopefilter,
            $catfilter
        );
        $where = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $ids = $DB->get_fieldset_sql("SELECT m.id FROM {local_securevideolibrary_media} m {$where}", $params);
        $ids = array_map('intval', $ids);
        sort($ids);

        return $ids;
    }

    /**
     * Test cascading category visibility across nested subcategories and course/site/private isolation.
     */
    public function test_cascading_visibility_and_sql(): void {
        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $admin = get_admin();

        // Category tree:
        // Pharmacy Board -> Neurology (ANS, CNS)
        // Pharmacy Board -> Cardiology (Cardio101)
        // Dentistry -> Dent101
        $pharmacy = $gen->create_category(['name' => 'Pharmacy Board']);
        $neurology = $gen->create_category(['name' => 'Neurology', 'parent' => $pharmacy->id]);
        $cardiology = $gen->create_category(['name' => 'Cardiology', 'parent' => $pharmacy->id]);
        $dentistry = $gen->create_category(['name' => 'Dentistry']);

        $ans = $gen->create_course(['category' => $neurology->id, 'shortname' => 'ANS']);
        $cns = $gen->create_course(['category' => $neurology->id, 'shortname' => 'CNS']);
        $cardio101 = $gen->create_course(['category' => $cardiology->id, 'shortname' => 'Cardio101']);
        $dent101 = $gen->create_course(['category' => $dentistry->id, 'shortname' => 'Dent101']);

        $teacherans = $gen->create_user();
        $teachercns = $gen->create_user();
        $teachercardio = $gen->create_user();
        $teacherdent = $gen->create_user();

        $gen->enrol_user($teacherans->id, $ans->id, 'editingteacher');
        $gen->enrol_user($teachercns->id, $cns->id, 'editingteacher');
        $gen->enrol_user($teachercardio->id, $cardio101->id, 'editingteacher');
        $gen->enrol_user($teacherdent->id, $dent101->id, 'editingteacher');

        // Verify ancestor & descendant helpers.
        $this->assertEqualsCanonicalizing(
            [(int)$pharmacy->id, (int)$neurology->id],
            scope_manager::get_course_ancestor_category_ids((int)$ans->id)
        );
        $this->assertEqualsCanonicalizing(
            [(int)$pharmacy->id, (int)$neurology->id, (int)$cardiology->id],
            scope_manager::get_category_descendant_ids((int)$pharmacy->id)
        );

        // Create videos across all scopes.
        $sitevideo = $this->create_media([
            'title'      => 'Site Video',
            'uploaderid' => (int)$admin->id,
            'visibility' => media::VISIBILITY_SITEWIDE,
        ]);
        $pharmacyvideo = $this->create_media([
            'title'      => 'Pharmacy Intro',
            'uploaderid' => (int)$admin->id,
            'categoryid' => (int)$pharmacy->id,
            'contextid'  => context_coursecat::instance($pharmacy->id)->id,
            'visibility' => media::VISIBILITY_CATEGORY,
        ]);
        $neurovideo = $this->create_media([
            'title'      => 'Neurology Core',
            'uploaderid' => (int)$admin->id,
            'categoryid' => (int)$neurology->id,
            'contextid'  => context_coursecat::instance($neurology->id)->id,
            'visibility' => media::VISIBILITY_CATEGORY,
        ]);
        $ansvideo = $this->create_media([
            'title'      => 'ANS Specific',
            'uploaderid' => (int)$admin->id,
            'courseid'   => (int)$ans->id,
            'contextid'  => context_course::instance($ans->id)->id,
            'visibility' => media::VISIBILITY_COURSE,
        ]);
        $privateother = $this->create_media([
            'title'      => 'Admin Private',
            'uploaderid' => (int)$admin->id,
            'courseid'   => (int)$ans->id,
            'contextid'  => context_course::instance($ans->id)->id,
            'visibility' => media::VISIBILITY_PRIVATE,
        ]);

        // ANS teacher: sees sitewide + pharmacy + neurology + ANS (NOT privateother).
        $expectedans = [(int)$sitevideo->id, (int)$pharmacyvideo->id, (int)$neurovideo->id, (int)$ansvideo->id];
        sort($expectedans);
        $this->assertSame($expectedans, $this->query_ids((int)$teacherans->id, (int)$ans->id, 'all'));
        $this->assertSame(
            [(int)$pharmacyvideo->id, (int)$neurovideo->id],
            $this->query_ids((int)$teacherans->id, (int)$ans->id, 'category')
        );
        $this->assertSame([(int)$ansvideo->id], $this->query_ids((int)$teacherans->id, (int)$ans->id, 'course'));

        // CNS teacher: sees sitewide + pharmacy + neurology (NOT ANS).
        $expectedcns = [(int)$sitevideo->id, (int)$pharmacyvideo->id, (int)$neurovideo->id];
        sort($expectedcns);
        $this->assertSame($expectedcns, $this->query_ids((int)$teachercns->id, (int)$cns->id, 'all'));

        // Cardiology teacher: sees sitewide + pharmacy (NOT neurology, NOT ANS).
        $expectedcardio = [(int)$sitevideo->id, (int)$pharmacyvideo->id];
        sort($expectedcardio);
        $this->assertSame($expectedcardio, $this->query_ids((int)$teachercardio->id, (int)$cardio101->id, 'all'));
        $this->assertSame([(int)$pharmacyvideo->id], $this->query_ids((int)$teachercardio->id, (int)$cardio101->id, 'category'));

        // Dentistry teacher: sees sitewide only.
        $this->assertSame([(int)$sitevideo->id], $this->query_ids((int)$teacherdent->id, (int)$dent101->id, 'all'));
        $this->assertSame([], $this->query_ids((int)$teacherdent->id, (int)$dent101->id, 'category'));

        // Admin category filter on Pharmacy Board includes Pharmacy + Neurology + ANS course video.
        $expectedpharmfilter = [(int)$pharmacyvideo->id, (int)$neurovideo->id, (int)$ansvideo->id];
        sort($expectedpharmfilter);
        $this->assertSame($expectedpharmfilter, $this->query_ids((int)$admin->id, 0, 'all', '', (int)$pharmacy->id));
        $this->assertSame(
            [(int)$pharmacyvideo->id, (int)$neurovideo->id],
            $this->query_ids((int)$admin->id, 0, 'all', media::VISIBILITY_CATEGORY, (int)$pharmacy->id)
        );

        // can_access_media() checks (including sitewide preview fix with courseid = 0 and > 1).
        $this->assertTrue(scope_manager::can_access_media($sitevideo, (int)$teacherans->id, 0, 0));
        $this->assertTrue(scope_manager::can_access_media($sitevideo, (int)$teacherdent->id, 0, (int)$dent101->id));
        $this->assertTrue(scope_manager::can_access_media($pharmacyvideo, (int)$teachercardio->id, 0, (int)$cardio101->id));
        $this->assertTrue(scope_manager::can_access_media($pharmacyvideo, (int)$teachercardio->id, 0, 0));
        $this->assertFalse(scope_manager::can_access_media($neurovideo, (int)$teachercardio->id, 0, (int)$cardio101->id));
        $this->assertFalse(scope_manager::can_access_media($neurovideo, (int)$teachercardio->id, 0, 0));
        $this->assertFalse(scope_manager::can_access_media($pharmacyvideo, (int)$teacherdent->id, 0, (int)$dent101->id));
        $this->assertFalse(scope_manager::can_access_media($ansvideo, (int)$teachercns->id, 0, (int)$cns->id));
        $this->assertFalse(scope_manager::can_access_media($privateother, (int)$teacherans->id, 0, (int)$ans->id));
    }

    /**
     * Test manage permissions, private video protection, category manager inheritance, and scope validation.
     */
    public function test_manage_permissions_and_scope_validation(): void {
        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $admin = get_admin();

        $pharmacy = $gen->create_category(['name' => 'Pharmacy Board']);
        $neurology = $gen->create_category(['name' => 'Neurology', 'parent' => $pharmacy->id]);

        $ans = $gen->create_course(['category' => $neurology->id, 'shortname' => 'ANS']);

        $owner = $gen->create_user();
        $coteacher = $gen->create_user();
        $catmanager = $gen->create_user();

        $gen->enrol_user($owner->id, $ans->id, 'editingteacher');
        $gen->enrol_user($coteacher->id, $ans->id, 'editingteacher');

        // Assign category manager role on Pharmacy Board (cascades to Neurology & ANS).
        global $DB;
        $managerrole = $DB->get_record('role', ['shortname' => 'manager'], '*', MUST_EXIST);
        role_assign($managerrole->id, $catmanager->id, context_coursecat::instance($pharmacy->id)->id);

        $privatevideo = $this->create_media([
            'uploaderid' => (int)$owner->id,
            'courseid'   => (int)$ans->id,
            'contextid'  => context_course::instance($ans->id)->id,
            'visibility' => media::VISIBILITY_PRIVATE,
        ]);
        $coursevideo = $this->create_media([
            'uploaderid' => (int)$owner->id,
            'courseid'   => (int)$ans->id,
            'contextid'  => context_course::instance($ans->id)->id,
            'visibility' => media::VISIBILITY_COURSE,
        ]);
        $neurovideo = $this->create_media([
            'uploaderid' => (int)$admin->id,
            'categoryid' => (int)$neurology->id,
            'contextid'  => context_coursecat::instance($neurology->id)->id,
            'visibility' => media::VISIBILITY_CATEGORY,
        ]);
        $sitevideo = $this->create_media([
            'uploaderid' => (int)$admin->id,
            'visibility' => media::VISIBILITY_SITEWIDE,
        ]);

        // Private videos cannot be managed by co-teachers or category managers.
        $this->assertTrue(scope_manager::can_manage_media($privatevideo, (int)$owner->id));
        $this->assertTrue(scope_manager::can_manage_media($privatevideo, (int)$admin->id));
        $this->assertFalse(scope_manager::can_manage_media($privatevideo, (int)$coteacher->id));
        $this->assertFalse(scope_manager::can_manage_media($privatevideo, (int)$catmanager->id));

        // Course videos can be managed by co-teacher and parent category manager.
        $this->assertTrue(scope_manager::can_manage_media($coursevideo, (int)$coteacher->id));
        $this->assertTrue(scope_manager::can_manage_media($coursevideo, (int)$catmanager->id));

        // Category videos in subcategory can be managed by parent category manager, not teachers.
        $this->assertTrue(scope_manager::can_manage_media($neurovideo, (int)$catmanager->id));
        $this->assertFalse(scope_manager::can_manage_media($neurovideo, (int)$owner->id));

        // Site-wide videos can only be managed by sitewide managers/uploader.
        $this->assertTrue(scope_manager::can_manage_media($sitevideo, (int)$admin->id));
        $this->assertFalse(scope_manager::can_manage_media($sitevideo, (int)$catmanager->id));
        $this->assertFalse(scope_manager::can_manage_media($sitevideo, (int)$owner->id));

        // validate_and_resolve_scope() valid cases.
        $resolvedsite = scope_manager::validate_and_resolve_scope(media::VISIBILITY_SITEWIDE, 0, 0, (int)$admin->id);
        $this->assertSame(media::VISIBILITY_SITEWIDE, $resolvedsite['visibility']);
        $this->assertSame(0, $resolvedsite['courseid']);
        $this->assertSame(0, $resolvedsite['categoryid']);

        $resolvedcat = scope_manager::validate_and_resolve_scope(
            media::VISIBILITY_CATEGORY,
            0,
            (int)$neurology->id,
            (int)$catmanager->id
        );
        $this->assertSame((int)$neurology->id, $resolvedcat['categoryid']);
        $this->assertSame(0, $resolvedcat['courseid']);

        $resolvedcourse = scope_manager::validate_and_resolve_scope(
            media::VISIBILITY_COURSE,
            (int)$ans->id,
            0,
            (int)$owner->id,
            (int)$ans->id
        );
        $this->assertSame((int)$ans->id, $resolvedcourse['courseid']);
        $this->assertSame(0, $resolvedcourse['categoryid']);

        // Privilege escalation rejections.
        $this->expectException(moodle_exception::class);
        scope_manager::validate_and_resolve_scope(media::VISIBILITY_SITEWIDE, 0, 0, (int)$catmanager->id);
    }

    /**
     * Test that category managers cannot assign videos outside their category tree.
     */
    public function test_category_manager_cannot_assign_foreign_category(): void {
        global $DB;

        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $pharmacy = $gen->create_category(['name' => 'Pharmacy Board']);
        $dentistry = $gen->create_category(['name' => 'Dentistry']);
        $catmanager = $gen->create_user();

        $managerrole = $DB->get_record('role', ['shortname' => 'manager'], '*', MUST_EXIST);
        role_assign($managerrole->id, $catmanager->id, context_coursecat::instance($pharmacy->id)->id);

        $this->expectException(moodle_exception::class);
        scope_manager::validate_and_resolve_scope(
            media::VISIBILITY_CATEGORY,
            0,
            (int)$dentistry->id,
            (int)$catmanager->id
        );
    }

    /**
     * Test bulk_build_scope_labels() formatting across all 4 scopes.
     */
    public function test_bulk_build_scope_labels(): void {
        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $pharmacy = $gen->create_category(['name' => 'Pharmacy Board']);
        $neurology = $gen->create_category(['name' => 'Neurology', 'parent' => $pharmacy->id]);
        $ans = $gen->create_course(['category' => $neurology->id, 'shortname' => 'ANS']);

        $records = [
            $this->create_media(['visibility' => media::VISIBILITY_SITEWIDE]),
            $this->create_media(['visibility' => media::VISIBILITY_CATEGORY, 'categoryid' => (int)$neurology->id]),
            $this->create_media(['visibility' => media::VISIBILITY_COURSE, 'courseid' => (int)$ans->id]),
            $this->create_media(['visibility' => media::VISIBILITY_PRIVATE]),
        ];

        $labels = scope_manager::bulk_build_scope_labels($records);

        $this->assertSame('sitewide', $labels[(int)$records[0]->id]['scopetype']);
        $this->assertSame('category', $labels[(int)$records[1]->id]['scopetype']);
        $this->assertStringContainsString('Pharmacy Board / Neurology', $labels[(int)$records[1]->id]['scopelabel']);
        $this->assertSame('course', $labels[(int)$records[2]->id]['scopetype']);
        $this->assertStringContainsString('ANS', $labels[(int)$records[2]->id]['scopelabel']);
        $this->assertSame('private', $labels[(int)$records[3]->id]['scopetype']);
    }
}
