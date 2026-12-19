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
 * External functions for Training Pathways.
 *
 * @package    local_trainingpathways
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_trainingpathways_mark_task' => [
        'classname'   => 'local_trainingpathways\external\mark_task',
        'description' => 'Mark a pathway task complete or not started, or sign it off.',
        'type'        => 'write',
        'ajax'        => true,
        'capabilities' => 'local/trainingpathways:view',
    ],
    'local_trainingpathways_get_progress' => [
        'classname'   => 'local_trainingpathways\external\get_progress',
        'description' => 'Return the progress summary of a pathway assignment.',
        'type'        => 'read',
        'ajax'        => true,
        'capabilities' => 'local/trainingpathways:view',
    ],
];
