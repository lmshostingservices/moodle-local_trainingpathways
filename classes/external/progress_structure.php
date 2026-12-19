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

use core_external\external_single_structure;
use core_external\external_value;

/**
 * Shared return structure for assignment progress.
 *
 * @package    local_trainingpathways
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress_structure {
    /**
     * The structure.
     *
     * @return external_single_structure
     */
    public static function get(): external_single_structure {
        return new external_single_structure([
            'total' => new external_value(PARAM_INT, 'Required tasks'),
            'complete' => new external_value(PARAM_INT, 'Required tasks complete'),
            'percent' => new external_value(PARAM_INT, 'Percent complete'),
        ]);
    }
}
