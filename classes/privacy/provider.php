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

namespace local_trainingpathways\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider: pathway allocations, task progress and authoring/sign-off references (system context).
 *
 * @package    local_trainingpathways
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe stored personal data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'local_trainingpathways_assignments',
            [
                'pathwayid' => 'privacy:metadata:local_trainingpathways_assignments:pathwayid',
                'userid' => 'privacy:metadata:local_trainingpathways_assignments:userid',
                'assignedby' => 'privacy:metadata:local_trainingpathways_assignments:assignedby',
                'timeassigned' => 'privacy:metadata:local_trainingpathways_assignments:timeassigned',
                'targetdate' => 'privacy:metadata:local_trainingpathways_assignments:targetdate',
                'status' => 'privacy:metadata:local_trainingpathways_assignments:status',
                'timemodified' => 'privacy:metadata:timemodified',
            ],
            'privacy:metadata:local_trainingpathways_assignments'
        );
        $collection->add_database_table(
            'local_trainingpathways_progress',
            [
                'assignmentid' => 'privacy:metadata:local_trainingpathways_progress:assignmentid',
                'taskid' => 'privacy:metadata:local_trainingpathways_progress:taskid',
                'userid' => 'privacy:metadata:local_trainingpathways_progress:userid',
                'status' => 'privacy:metadata:local_trainingpathways_progress:status',
                'signedoffby' => 'privacy:metadata:local_trainingpathways_progress:signedoffby',
                'notes' => 'privacy:metadata:local_trainingpathways_progress:notes',
                'timemodified' => 'privacy:metadata:timemodified',
            ],
            'privacy:metadata:local_trainingpathways_progress'
        );
        $collection->add_database_table(
            'local_trainingpathways_pathways',
            [
                'createdby' => 'privacy:metadata:local_trainingpathways_pathways:createdby',
            ],
            'privacy:metadata:local_trainingpathways_pathways'
        );
        return $collection;
    }

    /**
     * Whether the user has any data in this plugin.
     *
     * @param int $userid
     * @return bool
     */
    private static function has_data(int $userid): bool {
        global $DB;
        return $DB->record_exists('local_trainingpathways_assignments', ['userid' => $userid]) ||
            $DB->record_exists('local_trainingpathways_assignments', ['assignedby' => $userid]) ||
            $DB->record_exists('local_trainingpathways_progress', ['userid' => $userid]) ||
            $DB->record_exists('local_trainingpathways_progress', ['signedoffby' => $userid]) ||
            $DB->record_exists('local_trainingpathways_pathways', ['createdby' => $userid]);
    }

    /**
     * Contexts holding the user's data.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        if (self::has_data($userid)) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Users with data in the given context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        if ($userlist->get_context()->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_trainingpathways_assignments}', []);
        $userlist->add_from_sql(
            'assignedby',
            'SELECT assignedby FROM {local_trainingpathways_assignments} WHERE assignedby > 0',
            []
        );
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_trainingpathways_progress}', []);
        $userlist->add_from_sql(
            'signedoffby',
            'SELECT signedoffby FROM {local_trainingpathways_progress} WHERE signedoffby > 0',
            []
        );
        $userlist->add_from_sql('createdby', 'SELECT createdby FROM {local_trainingpathways_pathways} WHERE createdby > 0', []);
    }

    /**
     * Export the user's pathway data.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel != CONTEXT_SYSTEM) {
                continue;
            }
            $subcontext = [get_string('pluginname', 'local_trainingpathways')];
            $assignments = $DB->get_records_sql(
                "SELECT a.*, p.name AS pathwayname
                                                       FROM {local_trainingpathways_assignments} a
                                                  LEFT JOIN {local_trainingpathways_pathways} p ON p.id = a.pathwayid
                                                      WHERE a.userid = ?
                                                   ORDER BY a.timeassigned",
                [$userid]
            );
            $export = [];
            foreach ($assignments as $a) {
                $progress = $DB->get_records_sql(
                    "SELECT pr.*, t.name AS taskname
                                                        FROM {local_trainingpathways_progress} pr
                                                   LEFT JOIN {local_trainingpathways_tasks} t ON t.id = pr.taskid
                                                       WHERE pr.assignmentid = ? AND pr.userid = ?",
                    [$a->id, $userid]
                );
                $export[] = [
                    'pathway' => format_string($a->pathwayname ?? ''),
                    'status' => $a->status,
                    'timeassigned' => transform::datetime($a->timeassigned),
                    'targetdate' => $a->targetdate ? transform::datetime($a->targetdate) : null,
                    'timemodified' => transform::datetime($a->timemodified),
                    'tasks' => array_values(
                        array_map(
                            static function ($p) {
                                return [
                                    'task' => format_string($p->taskname ?? ''),
                                    'status' => $p->status,
                                    'signedoff' => !empty($p->signedoffby),
                                    'notes' => $p->notes,
                                    'timemodified' => transform::datetime($p->timemodified),
                                ];
                            },
                            $progress
                        )
                    ),
                ];
            }
            if ($export) {
                writer::with_context($context)->export_data($subcontext, (object)['assignments' => $export]);
            }
            $authored = [
                'assignedbyme' => $DB->count_records('local_trainingpathways_assignments', ['assignedby' => $userid]),
                'signedoffbyme' => $DB->count_records('local_trainingpathways_progress', ['signedoffby' => $userid]),
                'pathwayscreated' => array_values(
                    $DB->get_fieldset_select(
                        'local_trainingpathways_pathways',
                        'name',
                        'createdby = ?',
                        [$userid]
                    )
                ),
            ];
            if ($authored['assignedbyme'] || $authored['signedoffbyme'] || $authored['pathwayscreated']) {
                writer::with_context($context)->export_data(
                    array_merge(
                        $subcontext,
                        [get_string('privacy:managed', 'local_trainingpathways')]
                    ),
                    (object)$authored
                );
            }
        }
    }

    /**
     * Delete all users' data in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        $DB->delete_records('local_trainingpathways_progress');
        $DB->delete_records('local_trainingpathways_assignments');
        $DB->set_field('local_trainingpathways_pathways', 'createdby', 0);
    }

    /**
     * Delete data for one user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                self::delete_users([(int)$contextlist->get_user()->id]);
            }
        }
    }

    /**
     * Delete data for several users.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        if ($userlist->get_context()->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        self::delete_users(array_map('intval', $userlist->get_userids()));
    }

    /**
     * Remove the users' own records and anonymise references they made on other people's records.
     *
     * @param int[] $userids
     */
    private static function delete_users(array $userids): void {
        global $DB;
        if (!$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $DB->delete_records_select('local_trainingpathways_progress', "userid {$insql}", $params);
        $DB->delete_records_select('local_trainingpathways_assignments', "userid {$insql}", $params);
        $DB->set_field_select('local_trainingpathways_assignments', 'assignedby', 0, "assignedby {$insql}", $params);
        $DB->set_field_select('local_trainingpathways_progress', 'signedoffby', null, "signedoffby {$insql}", $params);
        $DB->set_field_select('local_trainingpathways_pathways', 'createdby', 0, "createdby {$insql}", $params);
    }
}
