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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_trainingpathways\stage_release::class)]
/**
 * Per-learner date rules use explicit anchors and fail closed.
 *
 * @package local_trainingpathways
 * @copyright 2026 LMS Labs
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_trainingpathways\stage_release
 */
final class stage_release_test extends \advanced_testcase {
    /**
     * Dates unlock at the inclusive boundary, not before it.
     */
    public function test_fixed_date_boundary(): void {
        $this->resetAfterTest();
        $rule = (object)['releaseat' => 2000000000, 'delaydays' => 0];
        $this->assertCount(1, stage_release::blockers($rule, 2, 3, [], 1999999999));
        $this->assertSame([], stage_release::blockers($rule, 2, 3, [], 2000000000));
    }

    /**
     * Missing prerequisite completion never silently becomes an immediate release.
     */
    public function test_missing_previous_anchor_stays_locked(): void {
        $this->resetAfterTest();
        $rule = (object)['releaseat' => 0, 'delaydays' => 2, 'delayfrom' => 'previous'];
        $this->assertNotEmpty(stage_release::blockers($rule, 2, 3, []));
    }

    /**
     * Course-start delay and fixed date must both be satisfied.
     */
    public function test_combined_dates_use_later_boundary(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['startdate' => 1900000000]);
        $rule = (object)['releaseat' => 1900000000 + 3 * DAYSECS,
            'delaydays' => 2, 'delayfrom' => 'coursestart'];
        $this->assertCount(2, stage_release::blockers($rule, 2, $course->id, [], 1900000000));
        $this->assertCount(1, stage_release::blockers($rule, 2, $course->id, [], 1900000000 + 2 * DAYSECS));
        $this->assertSame([], stage_release::blockers($rule, 2, $course->id, [], 1900000000 + 3 * DAYSECS));
    }

    /**
     * Dates use the editing administrator's timezone and reject invalid calendars.
     */
    public function test_calendar_date_validation(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user(['timezone' => 'Australia/Perth']));
        $rule = stage_release::validate('2026-10-20', 0, 'allocation');
        $this->assertSame(
            (new \DateTimeImmutable(
                '2026-10-20 00:00:00',
                new \DateTimeZone('Australia/Perth')
            ))->getTimestamp(),
            $rule['releaseat']
        );
        $this->expectException(\invalid_parameter_exception::class);
        stage_release::validate('2026-02-30', 2, 'allocation');
    }

    /**
     * Enrolment-relative dates are learner-specific and ignore suspended enrolments.
     */
    public function test_enrolment_delay_does_not_borrow_another_learners_start(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $first = $generator->create_user();
        $second = $generator->create_user();
        $generator->enrol_user($first->id, $course->id);
        $generator->enrol_user($second->id, $course->id);
        $DB->set_field('user_enrolments', 'timestart', 1900000000, ['userid' => $first->id]);
        $DB->set_field('user_enrolments', 'timestart', 1900000000 + DAYSECS, ['userid' => $second->id]);
        $rule = (object)['releaseat' => 0, 'delaydays' => 2, 'delayfrom' => 'enrolment'];
        $this->assertSame(
            [],
            stage_release::blockers(
                $rule,
                $first->id,
                $course->id,
                [],
                1900000000 + 2 * DAYSECS
            )
        );
        $this->assertNotEmpty(
            stage_release::blockers(
                $rule,
                $second->id,
                $course->id,
                [],
                1900000000 + 2 * DAYSECS
            )
        );
        $DB->set_field('user_enrolments', 'status', 1, ['userid' => $first->id]);
        $this->assertNotEmpty(
            stage_release::blockers(
                $rule,
                $first->id,
                $course->id,
                [],
                1900000000 + 5 * DAYSECS
            )
        );
    }
}
