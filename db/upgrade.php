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

/**
 * Database upgrade steps for local_securevideolibrary.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Execute local_securevideolibrary upgrade from an older version.
 *
 * @param int $oldversion Old plugin version.
 * @return bool Always true on success.
 */
function xmldb_local_securevideolibrary_upgrade(int $oldversion): bool {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026102806) {
        $table = new xmldb_table('local_securevideolibrary_media');
        $field = new xmldb_field(
            'compressionprofile',
            XMLDB_TYPE_CHAR,
            '20',
            null,
            XMLDB_NOTNULL,
            null,
            'balanced',
            'bitrateprofile'
        );

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026102806, 'local', 'securevideolibrary');
    }

    if ($oldversion < 2026122901) {
        // Master chapters table.
        $table = new xmldb_table('local_securevideolibrary_chapters');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('mediaid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecode', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('title', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('mediaid_fk', XMLDB_KEY_FOREIGN, ['mediaid'], 'local_securevideolibrary_media', ['id']);
        $table->add_index('mediaid_timecode_idx', XMLDB_INDEX_NOTUNIQUE, ['mediaid', 'timecode']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Master subtitles table.
        $subtable = new xmldb_table('local_securevideolibrary_subtitles');
        $subtable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $subtable->add_field('mediaid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $subtable->add_field('lang', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'en');
        $subtable->add_field('label', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, 'English');
        $subtable->add_field('content', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $subtable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $subtable->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $subtable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $subtable->add_key('mediaid_fk', XMLDB_KEY_FOREIGN, ['mediaid'], 'local_securevideolibrary_media', ['id']);
        $subtable->add_index('mediaid_lang_idx', XMLDB_INDEX_UNIQUE, ['mediaid', 'lang']);

        if (!$dbman->table_exists($subtable)) {
            $dbman->create_table($subtable);
        }

        upgrade_plugin_savepoint(true, 2026122901, 'local', 'securevideolibrary');
    }

    if ($oldversion < 2026123001) {
        $table = new xmldb_table('local_securevideolibrary_media');
        $field = new xmldb_field(
            'categoryid',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'courseid'
        );

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $index = new xmldb_index('categoryid_idx', XMLDB_INDEX_NOTUNIQUE, ['categoryid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_plugin_savepoint(true, 2026123001, 'local', 'securevideolibrary');
    }

    return true;
}
