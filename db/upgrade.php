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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Upgrade steps for local_trainingpathways.
 *
 * @package    local_trainingpathways
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Execute local_trainingpathways upgrade from the given old version.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_trainingpathways_upgrade($oldversion) {
    global $DB;
    if ($oldversion < 2026060300) {
        upgrade_plugin_savepoint(true, 2026060300, 'local', 'trainingpathways');
    }
    if ($oldversion < 2026101202) {
        $table = new xmldb_table('local_tp_pathways');
        $field = new xmldb_field('sequential', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        if (!$DB->get_manager()->field_exists($table, $field)) {
            $DB->get_manager()->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026101202, 'local', 'trainingpathways');
    }
    if ($oldversion < 2026101203) {
        $table = new xmldb_table('local_tp_stages');
        $fields = [
            new xmldb_field('releaseat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'),
            new xmldb_field('delaydays', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0'),
            new xmldb_field('delayfrom', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'allocation'),
        ];
        foreach ($fields as $field) {
            if (!$DB->get_manager()->field_exists($table, $field)) {
                $DB->get_manager()->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026101203, 'local', 'trainingpathways');
    }
    if ($oldversion < 2026111200) {
        // Client scoping. Existing pathways become shared (clientid 0), exactly how they behaved before.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_tp_pathways');
        $field = new xmldb_field(
            'clientid',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'createdby',
            'Client portal client id; 0 = shared across all clients'
        );
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $index = new xmldb_index('clientid', XMLDB_INDEX_NOTUNIQUE, ['clientid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026111200, 'local', 'trainingpathways');
    }
    if ($oldversion < 2026120700) {
        // Moodle requires plugin tables to start with the plugin name. Rename the local_tp_* tables;
        // the data, fields and indexes are kept.
        $dbman = $DB->get_manager();
        foreach (['pathways', 'stages', 'tasks', 'assignments', 'progress'] as $suffix) {
            $oldtable = new xmldb_table('local_tp_' . $suffix);
            $newname = 'local_trainingpathways_' . $suffix;
            if ($dbman->table_exists($oldtable) && !$dbman->table_exists($newname)) {
                $dbman->rename_table($oldtable, $newname);
            }
        }
        upgrade_plugin_savepoint(true, 2026120700, 'local', 'trainingpathways');
    }
    return true;
}
