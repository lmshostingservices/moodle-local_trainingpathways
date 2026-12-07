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

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\writer;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_trainingpathways\progress_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_trainingpathways\privacy\provider::class)]
#[\PHPUnit\Framework\Attributes\CoversFunction('local_trainingpathways_group_tasks')]
#[\PHPUnit\Framework\Attributes\CoversFunction('local_trainingpathways_get_pathway_structure')]
/**
 * Regression tests for defects fixed in 1.0.13.
 *
 * @package    local_trainingpathways
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_trainingpathways\progress_service
 * @covers \local_trainingpathways\privacy\provider
 * @covers ::local_trainingpathways_group_tasks
 * @covers ::local_trainingpathways_get_pathway_structure
 */
final class regression_test extends \advanced_testcase {
    /**
     * Build a pathway with one course task and one manual task.
     *
     * @param int $courseid
     * @return array [pathwayid, coursetaskid, manualtaskid]
     */
    private function pathway(int $courseid): array {
        global $DB;
        $pathway = $DB->insert_record(
            'local_trainingpathways_pathways',
            (object)['name' => 'P', 'status' => 'active',
                'timecreated' => time(), 'timemodified' => time(), 'createdby' => get_admin()->id]
        );
        $stage = $DB->insert_record('local_trainingpathways_stages', (object)['pathwayid' => $pathway, 'name' => 'S']);
        $coursetask = $DB->insert_record(
            'local_trainingpathways_tasks',
            (object)['stageid' => $stage, 'name' => 'Course',
                'tasktype' => 'course', 'courseid' => $courseid, 'required' => 1]
        );
        $manual = $DB->insert_record(
            'local_trainingpathways_tasks',
            (object)['stageid' => $stage, 'name' => 'Read',
                'tasktype' => 'task', 'required' => 1]
        );
        return [$pathway, $coursetask, $manual];
    }

    /**
     * Task fields posted as name[stage_task] are grouped per stage in task order.
     */
    public function test_group_tasks(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/trainingpathways/lib.php');
        $this->resetAfterTest();
        $grouped = local_trainingpathways_group_tasks(['1_0' => 'Third', '0_1' => 'Second', '0_0' => 'First', 'x' => 'bad']);
        $this->assertSame([0 => [0 => 'First', 1 => 'Second'], 1 => [0 => 'Third']], $grouped);
        $this->assertSame([], local_trainingpathways_group_tasks([]));
    }

    /**
     * Stage records are keyed by id regardless of the physical column order of the table.
     */
    public function test_structure_keyed_by_id(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/local/trainingpathways/lib.php');
        $this->resetAfterTest();
        [$pathway] = $this->pathway((int)$this->getDataGenerator()->create_course()->id);
        $DB->insert_record(
            'local_trainingpathways_stages',
            (object)['pathwayid' => $pathway, 'name' => 'Second', 'sortorder' => 1]
        );
        $stages = local_trainingpathways_get_pathway_structure($pathway);
        $this->assertCount(2, $stages);
        foreach ($stages as $id => $stage) {
            $this->assertEquals($id, $stage->id);
        }
    }

    /**
     * A course completed before allocation counts straight away.
     */
    public function test_allocate_backfills_prior_completion(): void {
        global $DB, $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        (new \completion_completion(['course' => $course->id, 'userid' => $user->id]))->mark_complete(time() - 60);
        [$pathway, $coursetask, $manual] = $this->pathway((int)$course->id);

        $assignmentid = progress_service::allocate($pathway, (int)$user->id, null);

        $this->assertSame(
            'complete',
            $DB->get_field(
                'local_trainingpathways_progress',
                'status',
                ['assignmentid' => $assignmentid, 'taskid' => $coursetask]
            )
        );
        $this->assertFalse(
            $DB->record_exists('local_trainingpathways_progress', ['assignmentid' => $assignmentid, 'taskid' => $manual])
        );
    }

    /**
     * A refused change rolls back cleanly and reports a real string.
     */
    public function test_mark_refusal_rolls_back(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        [$pathway, $coursetask] = $this->pathway((int)$course->id);
        $assignmentid = progress_service::allocate($pathway, (int)$user->id, null);
        $this->setUser($user);
        try {
            progress_service::mark($assignmentid, $coursetask, 'complete');
            $this->fail('Course tasks must not be marked by hand.');
        } catch (\moodle_exception $e) {
            $this->assertSame('accessdenied', $e->errorcode);
            $this->assertStringNotContainsString('[[', $e->getMessage());
        }
        // The aborted transaction must not poison later writes.
        $DB->insert_record(
            'local_trainingpathways_pathways',
            (object)['name' => 'After', 'timecreated' => time(),
                'timemodified' => time()]
        );
        $this->assertTrue($DB->record_exists('local_trainingpathways_pathways', ['name' => 'After']));
    }

    /**
     * Personal data is declared, exported and deleted.
     */
    public function test_privacy_export_and_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        [$pathway, , $manual] = $this->pathway((int)$course->id);
        $assignmentid = progress_service::allocate($pathway, (int)$user->id, null);
        $this->setUser($user);
        progress_service::mark($assignmentid, $manual, 'complete');

        $contexts = privacy\provider::get_contexts_for_userid((int)$user->id);
        $this->assertCount(1, $contexts);
        $system = \context_system::instance();
        $approved = new approved_contextlist($user, 'local_trainingpathways', [$system->id]);
        privacy\provider::export_user_data($approved);
        $data = writer::with_context($system)->get_data([get_string('pluginname', 'local_trainingpathways')]);
        $this->assertCount(1, $data->assignments);

        privacy\provider::delete_data_for_user($approved);
        $this->assertFalse($DB->record_exists('local_trainingpathways_assignments', ['userid' => $user->id]));
        $this->assertFalse($DB->record_exists('local_trainingpathways_progress', ['userid' => $user->id]));
        // The admin who created and assigned the pathway still has data.
        $this->assertCount(1, privacy\provider::get_contexts_for_userid((int)get_admin()->id));
    }
}
