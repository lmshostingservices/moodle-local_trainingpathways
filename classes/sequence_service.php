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

/**
 * Per-learner course ordering, independent of self-reported task progress.
 *
 * @package local_trainingpathways
 * @copyright 2026 LMS Labs
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class sequence_service {
    /**
     * Return incomplete required predecessors across every active sequential allocation.
     *
     * Existing course completions remain usable. Optional courses do not block
     * later work, but are themselves gated by preceding required courses.
     *
     * @param int $userid Learner ID.
     * @param int $courseid Course being accessed.
     * @return array Human-readable unmet prerequisite reasons.
     */
    public static function blockers(int $userid, int $courseid): array {
        global $DB;
        if (
            $courseid <= SITEID || !$userid || $DB->record_exists_select(
                'course_completions',
                'userid = ? AND course = ? AND timecompleted > 0',
                [$userid, $courseid]
            )
        ) {
            return [];
        }
        $rows = $DB->get_records_sql(
            "SELECT t.id, t.courseid, t.required, s.pathwayid, p.sequential,
                    s.releaseat, s.delaydays, s.delayfrom
               FROM {local_trainingpathways_tasks} t
               JOIN {local_trainingpathways_stages} s ON s.id = t.stageid
               JOIN {local_trainingpathways_pathways} p ON p.id = s.pathwayid
              WHERE p.status = 'active'
                AND EXISTS (
                    SELECT 1 FROM {local_trainingpathways_assignments} a
                                 WHERE a.pathwayid = p.id AND a.userid = :uid AND a.status = 'active'
                )
                AND t.tasktype IN ('course', 'quiz') AND t.courseid > 0
              ORDER BY s.pathwayid, s.sortorder, s.id, t.sortorder, t.id",
            ['uid' => $userid]
        );
        $prior = [];
        $blocked = [];
        foreach ($rows as $row) {
            $path = (int)$row->pathwayid;
            if ((int)$row->courseid === $courseid) {
                foreach (stage_release::blockers($row, $userid, $courseid, $prior[$path] ?? []) as $reason) {
                    $blocked['date:' . $path . ':' . $reason] = $reason;
                }
                foreach ((int)$row->sequential > 0 ? ($prior[$path] ?? []) : [] as $id) {
                    $prereqname = $DB->get_field('course', 'fullname', ['id' => $id]);
                    if ($prereqname === false) {
                        // A deleted predecessor course can never be completed; it must not lock learners out.
                        continue;
                    }
                    $submission = (int)$row->sequential === 2
                        ? course_readiness::submitted($id, $userid) : null;
                    $ready = $submission !== null
                        ? $submission['ready']
                        : $DB->record_exists_select(
                            'course_completions',
                            'userid = ? AND course = ? AND timecompleted > 0',
                            [$userid, $id]
                        );
                    if ($id !== $courseid && !$ready) {
                        $name = format_string(
                            $prereqname,
                            true,
                            ['context' => \context_system::instance(),
                                'escape' => false]
                        );
                        $blocked[$id] = (int)$row->sequential === 2
                            ? $name . ': ' . implode('; ', $submission['reasons'])
                            : get_string('sequencefinishcourse', 'local_trainingpathways', $name);
                    }
                }
            }
            if ($row->required) {
                $prior[$path][] = (int)$row->courseid;
            }
        }
        return array_values($blocked);
    }

    /**
     * Enforce access, including Moodle external APIs which validate course context.
     *
     * @param int $userid Current user.
     * @param int $courseid Requested course.
     * @return void
     */
    public static function require_access(int $userid, int $courseid): void {
        if (
            $courseid <= SITEID || is_siteadmin($userid) ||
                has_capability('moodle/course:update', \context_course::instance($courseid), $userid)
        ) {
            return;
        }
        $reasons = self::blockers($userid, $courseid);
        if ($reasons) {
            throw new \moodle_exception(
                'coursesequencelocked',
                'local_trainingpathways',
                new \moodle_url('/local/trainingpathways/view.php'),
                s(implode('; ', $reasons))
            );
        }
    }
}
