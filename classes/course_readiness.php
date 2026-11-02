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

// This file is part of Moodle - https://moodle.org/
// Moodle is free software under the GNU GPL v3 or later.
namespace local_trainingpathways;

defined('MOODLE_INTERNAL') || die();

/**
 * Read-only participation evidence from configured course-completion activities.
 *
 * @package local_trainingpathways
 * @copyright 2026 LMS Labs
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_readiness {
    /**
     * Check submission readiness without awarding grades or course completion.
     *
     * @param int $courseid Prerequisite course.
     * @param int $userid Learner.
     * @return array Ready flag and outstanding explanations.
     */
    public static function submitted(int $courseid, int $userid): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');
        if ($DB->record_exists_select(
            'course_completions',
            'course = ? AND userid = ? AND timecompleted > 0',
            [$courseid, $userid]
        )) {
            return ['ready' => true, 'reasons' => []];
        }
        $course = $DB->get_record('course', ['id' => $courseid]);
        if (!$course) {
            return ['ready' => true, 'reasons' => []];
        }
        $criteria = $DB->get_records(
            'course_completion_criteria',
            ['course' => $courseid, 'criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY]
        );
        if (!$course->enablecompletion || !$criteria) {
            return ['ready' => false, 'reasons' => [
                get_string('sequencecompletionnotconfigured', 'local_trainingpathways')]];
        }
        $modinfo = get_fast_modinfo($course, $userid);
        $completion = new \completion_info($course);
        $reasons = [];
        $passed = 0;
        foreach ($criteria as $criterion) {
            $cm = $modinfo->cms[$criterion->moduleinstance] ?? null;
            if (!$cm || $cm->deletioninprogress) {
                $reasons[] = get_string('sequencemissingactivity', 'local_trainingpathways');
                continue;
            }
            $ready = false;
            if ($cm->modname === 'assign') {
                require_once($CFG->dirroot . '/mod/assign/locallib.php');
                $assignment = new \assign(\context_module::instance($cm->id), $cm, $course);
                $submission = $assignment->get_instance()->teamsubmission
                    ? $assignment->get_group_submission($userid, 0, false)
                    : $assignment->get_user_submission($userid, false);
                $ready = $submission && $submission->status === ASSIGN_SUBMISSION_STATUS_SUBMITTED;
                $reason = get_string('sequencesubmitassignment', 'local_trainingpathways', $cm->name);
            } else if ($cm->modname === 'quiz') {
                $ready = $DB->record_exists(
                    'quiz_attempts',
                    [
                        'quiz' => $cm->instance, 'userid' => $userid, 'state' => 'finished', 'preview' => 0]
                );
                $reason = get_string('sequencesubmitquiz', 'local_trainingpathways', $cm->name);
            } else {
                // Unknown/custom activities must supply Moodle completion evidence;
                // mere page views are never invented as an attempt.
                $data = $completion->get_data($cm, false, $userid);
                $ready = in_array(
                    (int)$data->completionstate,
                    [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS, COMPLETION_COMPLETE_FAIL],
                    true
                );
                $reason = get_string('sequencecompleteactivity', 'local_trainingpathways', $cm->name);
            }
            if ($ready) {
                $passed++;
            } else {
                $reasons[] = $reason;
            }
        }
        $aggregation = $DB->get_field(
            'course_completion_aggr_methd',
            'method',
            ['course' => $courseid, 'criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY]
        );
        $ready = (int)$aggregation === COMPLETION_AGGREGATION_ANY ? $passed > 0 : !$reasons;
        return ['ready' => $ready, 'reasons' => $ready ? [] : $reasons];
    }
}
