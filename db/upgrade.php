<?php
// This file is part of Moodle - https://moodle.org/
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
 * Upgrade steps for local_rhssosync.
 *
 * @package    local_rhssosync
 * @copyright  2026 local_rhssosync contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin database.
 *
 * @param int $oldversion The version we are upgrading from.
 * @return bool
 */
function xmldb_local_rhssosync_upgrade($oldversion) {
    global $DB, $CFG;
    require_once($CFG->libdir . '/ddllib.php');

    $dbman = $DB->get_manager();

    if ($oldversion < 2026101400) {
        // Selected groups move out of config_plugins into a dedicated table.
        $table = new xmldb_table('local_rhssosync_groups');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('groupid', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('grouppath', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('groupid', XMLDB_INDEX_UNIQUE, ['groupid']);
        $table->add_index('sortorder', XMLDB_INDEX_NOTUNIQUE, ['sortorder']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Migrate any previously saved selection from plugin config.
        if (!$DB->record_exists('local_rhssosync_groups', [])) {
            $ids = [];
            $paths = [];

            $idsjson = get_config('local_rhssosync', 'selectedgroupids');
            if ($idsjson) {
                $decoded = json_decode($idsjson, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $value) {
                        $value = (string) $value;
                        if ($value !== '') {
                            $ids[] = $value;
                        }
                    }
                }
            }
            $pathsjson = get_config('local_rhssosync', 'selectedgrouppaths');
            if ($pathsjson) {
                $decoded = json_decode($pathsjson, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $value) {
                        $paths[] = (string) $value;
                    }
                }
            }
            if (empty($ids)) {
                $legacyid = (string) get_config('local_rhssosync', 'selectedgroupid');
                if ($legacyid !== '') {
                    $ids[] = $legacyid;
                    $paths[] = (string) get_config('local_rhssosync', 'selectedgrouppath');
                }
            }

            $now = time();
            foreach ($ids as $i => $groupid) {
                $path = isset($paths[$i]) && $paths[$i] !== '' ? $paths[$i] : $groupid;
                $DB->insert_record('local_rhssosync_groups', (object) [
                    'groupid'      => $groupid,
                    'grouppath'    => $path,
                    'sortorder'    => $i,
                    'timecreated'  => $now,
                    'timemodified' => $now,
                ]);
            }
        }

        // Drop obsolete config keys so we never write multi-group JSON there again.
        unset_config('selectedgroupids', 'local_rhssosync');
        unset_config('selectedgrouppaths', 'local_rhssosync');
        unset_config('selectedgroupid', 'local_rhssosync');
        unset_config('selectedgrouppath', 'local_rhssosync');

        upgrade_plugin_savepoint(true, 2026101400, 'local', 'rhssosync');
    }

    if ($oldversion < 2026122700) {
        // Scope plugin data per tenant. Existing rows belong to the site being upgraded.
        $scope = \local_rhssosync\local\tenant::current();
        foreach (['local_rhssosync_groups', 'local_rhssosync_users', 'local_rhssosync_runs', 'local_rhssosync_conflicts'] as $name) {
            $table = new xmldb_table($name);
            $field = new xmldb_field('tenant', XMLDB_TYPE_CHAR, '72', null, XMLDB_NOTNULL, null, 'default', 'id');
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
                $DB->set_field($name, 'tenant', $scope);
            }
        }

        $indexes = [
            ['local_rhssosync_groups', 'groupid', 'tenant-groupid', XMLDB_INDEX_UNIQUE],
            ['local_rhssosync_users', 'rhssouserid', 'tenant-rhssouserid', XMLDB_INDEX_UNIQUE],
            ['local_rhssosync_runs', 'timestart', 'tenant-timestart', XMLDB_INDEX_NOTUNIQUE],
            ['local_rhssosync_conflicts', 'resolved', 'tenant-resolved', XMLDB_INDEX_NOTUNIQUE],
        ];
        foreach ($indexes as [$name, $column, $indexname, $type]) {
            $table = new xmldb_table($name);
            $old = new xmldb_index($column, $type, [$column]);
            if ($dbman->index_exists($table, $old)) {
                $dbman->drop_index($table, $old);
            }
            $new = new xmldb_index($indexname, $type, ['tenant', $column]);
            if (!$dbman->index_exists($table, $new)) {
                $dbman->add_index($table, $new);
            }
        }

        // Legacy group keys may have been copied back from the parent site.
        unset_config('selectedgroupids', 'local_rhssosync');
        unset_config('selectedgrouppaths', 'local_rhssosync');
        unset_config('selectedgroupid', 'local_rhssosync');
        unset_config('selectedgrouppath', 'local_rhssosync');

        upgrade_plugin_savepoint(true, 2026122700, 'local', 'rhssosync');
    }

    if ($oldversion < 2026122900) {
        // Moodle rejects a composite index longer than 999 bytes (333 chars).
        // tenant(80) + groupid/rhssouserid(255) is 335 chars. 72 is enough for
        // the scope key "tenant:" plus a 64-character tenant shortcode.
        // The column cannot be resized while a composite index depends on it.
        $indexes = [
            ['local_rhssosync_groups', 'tenant-groupid', XMLDB_INDEX_UNIQUE, ['tenant', 'groupid']],
            ['local_rhssosync_users', 'tenant-rhssouserid', XMLDB_INDEX_UNIQUE, ['tenant', 'rhssouserid']],
            ['local_rhssosync_runs', 'tenant-timestart', XMLDB_INDEX_NOTUNIQUE, ['tenant', 'timestart']],
            ['local_rhssosync_conflicts', 'tenant-resolved', XMLDB_INDEX_NOTUNIQUE, ['tenant', 'resolved']],
        ];
        foreach ($indexes as [$name, $indexname, $type, $fields]) {
            $table = new xmldb_table($name);
            $index = new xmldb_index($indexname, $type, $fields);
            if ($dbman->index_exists($table, $index)) {
                $dbman->drop_index($table, $index);
            }
        }

        foreach (['local_rhssosync_groups', 'local_rhssosync_users', 'local_rhssosync_runs', 'local_rhssosync_conflicts'] as $name) {
            $table = new xmldb_table($name);
            $field = new xmldb_field('tenant', XMLDB_TYPE_CHAR, '72', null, XMLDB_NOTNULL, null, 'default', 'id');
            if ($dbman->field_exists($table, $field)) {
                $dbman->change_field_precision($table, $field);
            }
        }

        foreach ($indexes as [$name, $indexname, $type, $fields]) {
            $table = new xmldb_table($name);
            $index = new xmldb_index($indexname, $type, $fields);
            if (!$dbman->index_exists($table, $index)) {
                $dbman->add_index($table, $index);
            }
        }

        upgrade_plugin_savepoint(true, 2026122900, 'local', 'rhssosync');
    }

    return true;
}
