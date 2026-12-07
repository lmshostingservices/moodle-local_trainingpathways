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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_trainingpathways\course_readiness::class)]
/**
 * Participation is not a mark, grade or course-completion award.
 *
 * @package local_trainingpathways
 * @copyright 2026 LMS Labs
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_trainingpathways\course_readiness
 */
final class course_readiness_test extends \advanced_testcase {
    /**
     * Both configured activities must be submitted; marking is not required.
     */
    public function test_assignment_and_quiz_require_both_final_submissions(): void {
        global $DB, $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $learner = $generator->create_user();
        $other = $generator->create_user();
        $generator->enrol_user($learner->id, $course->id, 'student');
        $assignment = $generator->create_module('assign', ['course' => $course->id, 'completion' => 1]);
        $quiz = $generator->create_module('quiz', ['course' => $course->id, 'completion' => 1]);
        foreach ([$assignment, $quiz] as $activity) {
            $DB->insert_record(
                'course_completion_criteria',
                (object)[
                    'course' => $course->id, 'criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY,
                    'moduleinstance' => $activity->cmid,
                ]
            );
        }
        $DB->insert_record(
            'course_completion_aggr_methd',
            (object)[
                'course' => $course->id, 'criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY,
                'method' => COMPLETION_AGGREGATION_ALL,
            ]
        );
        $submissionid = $DB->insert_record(
            'assign_submission',
            (object)[
                'assignment' => $assignment->id, 'userid' => $learner->id, 'status' => 'draft',
                'timecreated' => time(), 'timemodified' => time(), 'attemptnumber' => 0, 'latest' => 1,
            ]
        );
        $attemptid = $DB->insert_record(
            'quiz_attempts',
            (object)[
                'quiz' => $quiz->id, 'userid' => $learner->id, 'attempt' => 1, 'uniqueid' => 12345,
                'layout' => '', 'state' => 'inprogress', 'timestart' => time(), 'timemodified' => time(),
            ]
        );
        $this->assertFalse(course_readiness::submitted($course->id, $learner->id)['ready']);
        $DB->set_field('assign_submission', 'status', 'submitted', ['id' => $submissionid]);
        $this->assertFalse(course_readiness::submitted($course->id, $learner->id)['ready']);
        $DB->set_field('quiz_attempts', 'state', 'finished', ['id' => $attemptid]);
        $this->assertTrue(course_readiness::submitted($course->id, $learner->id)['ready']);
        $this->assertFalse(course_readiness::submitted($course->id, $other->id)['ready']);
        $this->assertFalse($DB->record_exists('assign_grades', ['assignment' => $assignment->id]));
        $this->assertFalse($DB->record_exists('quiz_grades', ['quiz' => $quiz->id]));
        $this->assertFalse(
            $DB->record_exists_select(
                'course_completions',
                'course = ? AND userid = ? AND timecompleted > 0',
                [$course->id, $learner->id]
            )
        );
        foreach (['overdue', 'abandoned'] as $state) {
            $DB->set_field('quiz_attempts', 'state', $state, ['id' => $attemptid]);
            $this->assertFalse(course_readiness::submitted($course->id, $learner->id)['ready']);
        }
        $DB->set_field('quiz_attempts', 'state', 'finished', ['id' => $attemptid]);
        $DB->set_field('quiz_attempts', 'preview', 1, ['id' => $attemptid]);
        $this->assertFalse(course_readiness::submitted($course->id, $learner->id)['ready']);
    }

    /**
     * Missing completion configuration fails closed rather than inventing evidence.
     */
    public function test_unconfigured_course_is_not_ready(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $learner = $this->getDataGenerator()->create_user();
        $result = course_readiness::submitted($course->id, $learner->id);
        $this->assertFalse($result['ready']);
        $this->assertNotEmpty($result['reasons']);
    }
}
