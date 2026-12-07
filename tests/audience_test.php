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

namespace local_trainingpathways;

use local_trainingpathways\local\audience;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/cohort/lib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_trainingpathways\local\audience::class)]
/**
 * Client and team audiences.
 *
 * @package    local_trainingpathways
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_trainingpathways\local\audience
 */
final class audience_test extends \advanced_testcase {
    /**
     * Reset caches between tests.
     */
    protected function setUp(): void {
        parent::setUp();
        audience::reset_cache();
    }

    /**
     * Matrix staff record.
     *
     * @param int $userid
     * @param int $managerid
     */
    private function staff(int $userid, int $managerid): void {
        global $DB;
        $pos = $DB->insert_record('local_tm_positions', (object)['name' => 'P' . $userid, 'level' => 1, 'clientid' => 0,
            'timecreated' => time(), 'timemodified' => time()]);
        $DB->insert_record('local_tm_staff', (object)['userid' => $userid, 'positionid' => $pos, 'status' => 'active',
            'managerid' => $managerid ?: null, 'clientid' => 0, 'timecreated' => time(), 'timemodified' => time()]);
    }

    public function test_line_manager_sees_and_signs_off_only_their_team(): void {
        global $DB;
        if (!audience::teams_available()) {
            $this->markTestSkipped('AI Training Matrix 1.1.0+ is not installed.');
        }
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        [$manager, $report, $other] = [$gen->create_user(), $gen->create_user(), $gen->create_user()];
        $this->staff((int)$report->id, (int)$manager->id);
        $this->staff((int)$other->id, 0);

        $this->setUser($manager);
        $audience = audience::current(0);
        $this->assertSame(audience::TEAM, $audience->mode());
        $this->assertTrue($audience->oversees());
        $this->assertTrue(audience::can_view_user((int)$report->id));
        $this->assertFalse(audience::can_view_user((int)$other->id));
        [$sql, $params] = $audience->user_condition('u.id');
        $this->assertEquals(
            [$report->id],
            $DB->get_fieldset_sql("SELECT u.id FROM {user} u WHERE $sql", $params)
        );

        // Sign-off: the capability alone is not enough for someone outside the team.
        $role = create_role('Supervisor', 'tpsupervisor', '');
        assign_capability('local/trainingpathways:signoff', CAP_ALLOW, $role, \context_system::instance()->id);
        assign_capability('local/trainingpathways:assign', CAP_ALLOW, $role, \context_system::instance()->id);
        role_assign($role, $manager->id, \context_system::instance()->id);
        $this->setAdminUser();
        $pathway = $DB->insert_record('local_trainingpathways_pathways', (object)['name' => 'Induction', 'status' => 'active',
            'colour' => 'blue', 'clientid' => 0, 'timecreated' => time(), 'timemodified' => time()]);
        $stage = $DB->insert_record('local_trainingpathways_stages', (object)['pathwayid' => $pathway, 'name' => 'Week 1',
            'sortorder' => 0, 'timecreated' => time()]);
        $task = $DB->insert_record('local_trainingpathways_tasks', (object)['stageid' => $stage, 'name' => 'Supervisor check',
            'tasktype' => 'signoff', 'required' => 1, 'sortorder' => 0, 'timecreated' => time()]);
        $mine = progress_service::allocate((int)$pathway, (int)$report->id, null);
        $theirs = progress_service::allocate((int)$pathway, (int)$other->id, null);
        $this->setUser($manager);
        progress_service::mark($mine, (int)$task, 'complete');
        $this->assertEquals(
            $manager->id,
            $DB->get_field('local_trainingpathways_progress', 'signedoffby', ['assignmentid' => $mine])
        );
        $this->expectException(\moodle_exception::class);
        progress_service::mark($theirs, (int)$task, 'complete');
    }

    public function test_client_pathways_only_fit_client_learners(): void {
        global $DB;
        if (!audience::portal_available()) {
            $this->markTestSkipped('Client portal is not installed.');
        }
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        [$learner, $outsider] = [$gen->create_user(), $gen->create_user()];
        $acme = \local_clientportal\manager::save_client((object)['name' => 'Acme', 'active' => 1]);
        cohort_add_member(\local_clientportal\manager::get_client($acme)->cohortid, $learner->id);
        audience::reset_cache();

        $this->assertTrue(audience::pathway_fits_user(0, (int)$outsider->id));
        $this->assertTrue(audience::pathway_fits_user($acme, (int)$learner->id));
        $this->assertFalse(audience::pathway_fits_user($acme, (int)$outsider->id));

        $this->setAdminUser();
        $shared = $DB->insert_record('local_trainingpathways_pathways', (object)['name' => 'Shared', 'status' => 'active',
            'colour' => 'blue', 'clientid' => 0, 'timecreated' => time(), 'timemodified' => time()]);
        $own = $DB->insert_record('local_trainingpathways_pathways', (object)['name' => 'Acme only', 'status' => 'active',
            'colour' => 'blue', 'clientid' => $acme, 'timecreated' => time(), 'timemodified' => time()]);
        $audience = audience::current($acme);
        [$sql, $params] = $audience->pathway_condition('p');
        $this->assertEqualsCanonicalizing(
            [$shared, $own],
            $DB->get_fieldset_sql("SELECT p.id FROM {local_trainingpathways_pathways} p WHERE $sql", $params)
        );
        [$sql, $params] = $audience->user_condition('u.id');
        $this->assertEquals([$learner->id], $DB->get_fieldset_sql("SELECT u.id FROM {user} u WHERE $sql", $params));
        // The filter narrows lists only.
        $this->assertTrue(audience::can_view_user((int)$outsider->id));
    }
}
