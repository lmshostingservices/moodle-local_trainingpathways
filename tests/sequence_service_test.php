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

namespace local_trainingpathways;

defined('MOODLE_INTERNAL') || die();

#[\PHPUnit\Framework\Attributes\CoversClass(\local_trainingpathways\sequence_service::class)]
/**
 * Course access follows each learner's evidence, not the group's progress.
 *
 * @package local_trainingpathways
 * @copyright 2026 LMS Labs
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_trainingpathways\sequence_service
 */
final class sequence_service_test extends \advanced_testcase {
    /**
     * Ordering, dates and direct access use the same authoritative gate.
     */
    public function test_individual_course_gate_and_optional_predecessors(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $first = $generator->create_course(['enablecompletion' => 1]);
        $next = $generator->create_course(['enablecompletion' => 1]);
        $learner = $generator->create_user();
        $other = $generator->create_user();
        $generator->enrol_user($learner->id, $next->id, 'student');
        $path = $DB->insert_record(
            'local_trainingpathways_pathways',
            (object)[
                'name' => 'Individual progression test', 'sequential' => 1, 'createdby' => 2,
            ]
        );
        $stage = $DB->insert_record('local_trainingpathways_stages', (object)['pathwayid' => $path, 'name' => 'Courses']);
        $prior = $DB->insert_record(
            'local_trainingpathways_tasks',
            (object)[
                'stageid' => $stage, 'name' => 'First', 'tasktype' => 'course',
                'courseid' => $first->id, 'required' => 1, 'sortorder' => 0,
            ]
        );
        $DB->insert_record(
            'local_trainingpathways_tasks',
            (object)[
                'stageid' => $stage, 'name' => 'Next', 'tasktype' => 'course',
                'courseid' => $next->id, 'required' => 1, 'sortorder' => 1,
            ]
        );
        foreach ([$learner, $other] as $person) {
            $DB->insert_record(
                'local_trainingpathways_assignments',
                (object)[
                    'pathwayid' => $path, 'userid' => $person->id, 'assignedby' => 2, 'timeassigned' => time(),
                ]
            );
        }
        $this->assertNotEmpty(sequence_service::blockers($learner->id, $next->id));
        $DB->set_field('local_trainingpathways_tasks', 'required', 0, ['id' => $prior]);
        $this->assertSame([], sequence_service::blockers($learner->id, $next->id));
        $DB->set_field('local_trainingpathways_tasks', 'required', 1, ['id' => $prior]);
        $DB->insert_record(
            'course_completions',
            (object)[
                'course' => $first->id, 'userid' => $learner->id, 'timecompleted' => time(),
            ]
        );
        $this->assertSame([], sequence_service::blockers($learner->id, $next->id));
        $this->assertNotEmpty(sequence_service::blockers($other->id, $next->id));
        // Dates still apply when the pathway's prerequisite mode is unrestricted.
        $DB->set_field('local_trainingpathways_pathways', 'sequential', 0, ['id' => $path]);
        $DB->set_field('local_trainingpathways_stages', 'releaseat', time() + DAYSECS, ['id' => $stage]);
        $this->assertNotEmpty(sequence_service::blockers($learner->id, $next->id));
        $this->setUser($learner);
        $this->expectException(\moodle_exception::class);
        sequence_service::require_access($learner->id, $next->id);
    }
}
