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

namespace local_trainingpathways\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Mark a pathway task (learner self-marking, or a manager signing off).
 *
 * @package    local_trainingpathways
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mark_task extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'assignmentid' => new external_value(PARAM_INT, 'Assignment id'),
            'taskid' => new external_value(PARAM_INT, 'Task id'),
            'status' => new external_value(PARAM_ALPHA, 'New status: complete or notstarted'),
        ]);
    }

    /**
     * Change the task status. progress_service::mark() checks who may change it.
     *
     * @param int $assignmentid Assignment id.
     * @param int $taskid Task id.
     * @param string $status New status.
     * @return array
     */
    public static function execute(int $assignmentid, int $taskid, string $status): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'assignmentid' => $assignmentid,
            'taskid' => $taskid,
            'status' => $status,
        ]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/trainingpathways:view', $context);

        $progress = \local_trainingpathways\progress_service::mark(
            $params['assignmentid'],
            $params['taskid'],
            $params['status']
        );
        return [
            'total' => (int)$progress['total'],
            'complete' => (int)$progress['complete'],
            'percent' => (int)$progress['percent'],
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return progress_structure::get();
    }
}
