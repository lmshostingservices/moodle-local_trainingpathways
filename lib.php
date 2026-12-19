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
 * Extend Moodle navigation with Training Pathways links.
 * @package    local_trainingpathways
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Apply sequential course restrictions to browser and validated external requests.
 *
 * @param mixed $courseorid Requested course or ID.
 * @param bool $autologinguest Guest flag.
 * @param mixed $cm Course module.
 * @param bool $setwantsurltome Return URL flag.
 * @param bool $preventredirect Redirect flag.
 * @return void
 */
function local_trainingpathways_after_require_login(
    $courseorid,
    $autologinguest,
    $cm,
    $setwantsurltome,
    $preventredirect
): void {
    global $USER;
    $courseid = is_object($courseorid) ? (int)$courseorid->id : (int)$courseorid;
    if ($cm && !empty($cm->course)) {
        $courseid = (int)$cm->course;
    }
    \local_trainingpathways\sequence_service::require_access((int)$USER->id, $courseid);
}

/**
 * Adds the Training Pathways links to the navigation.
 *
 * @param global_navigation $nav Navigation tree.
 * @return void
 */
function local_trainingpathways_extend_navigation(global_navigation $nav) {
    if (!isloggedin() || isguestuser()) {
        return;
    }
    $context = context_system::instance();
    $base = new moodle_url('/local/trainingpathways/');

    if (has_capability('local/trainingpathways:manage', $context)) {
        $node = $nav->add(
            get_string('trainingpathways', 'local_trainingpathways'),
            $base . 'manage.php',
            navigation_node::TYPE_CUSTOM,
            null,
            'trainingpathways_manage',
            new pix_icon('i/competencies', '')
        );
    } else if (
        has_capability('local/trainingpathways:viewall', $context) ||
            \local_trainingpathways\local\audience::current(0)->oversees()
    ) {
        $nav->add(
            get_string('trainingpathways', 'local_trainingpathways'),
            $base . 'dashboard.php',
            navigation_node::TYPE_CUSTOM,
            null,
            'trainingpathways_dashboard',
            new pix_icon('i/competencies', '')
        );
    } else if (has_capability('local/trainingpathways:view', $context)) {
        $nav->add(
            get_string('trainingpathways', 'local_trainingpathways'),
            $base . 'view.php',
            navigation_node::TYPE_CUSTOM,
            null,
            'trainingpathways_view',
            new pix_icon('i/competencies', '')
        );
    }
}

/**
 * Return all active assignments for a user, with pathway and stage data.
 *
 * @param int $userid User id.
 * @return array
 */
function local_trainingpathways_get_user_assignments(int $userid): array {
    global $DB;
    return $DB->get_records_sql(
        "SELECT a.*, p.name AS pathwayname, p.colour AS pathwaycolour
           FROM {local_trainingpathways_assignments} a
           JOIN {local_trainingpathways_pathways} p ON p.id = a.pathwayid
          WHERE a.userid = :userid AND a.status = 'active'
          ORDER BY a.timeassigned DESC",
        ['userid' => $userid]
    );
}

/**
 * Calculate overall % progress for an assignment.
 *
 * @param int $assignmentid Assignment id.
 * @return array
 */
function local_trainingpathways_assignment_progress(int $assignmentid): array {
    global $DB;

    // Required requirements alone determine completion; optional learning is not a blocker.
    $total = (int)$DB->count_records_sql(
        "SELECT COUNT(t.id)
           FROM {local_trainingpathways_tasks} t
           JOIN {local_trainingpathways_stages} s ON s.id = t.stageid
           JOIN {local_trainingpathways_assignments} a ON a.pathwayid = s.pathwayid
          WHERE a.id = :aid AND t.required = 1",
        ['aid' => $assignmentid]
    );

    if ($total === 0) {
        return ['total' => 0, 'complete' => 0, 'percent' => 0];
    }

    $complete = (int)$DB->count_records_sql(
        "SELECT COUNT(DISTINCT t.id)
           FROM {local_trainingpathways_progress} p
           JOIN {local_trainingpathways_assignments} a ON a.id = p.assignmentid
           JOIN {local_trainingpathways_tasks} t ON t.id = p.taskid
           JOIN {local_trainingpathways_stages} s ON s.id = t.stageid AND s.pathwayid = a.pathwayid
          WHERE p.assignmentid = :aid AND p.userid = a.userid
            AND t.required = 1 AND p.status = 'complete'",
        ['aid' => $assignmentid]
    );

    return [
        'total'   => $total,
        'complete' => $complete,
        'percent' => (int)round(($complete / $total) * 100),
    ];
}

/**
 * Load all stages + tasks for a pathway, keyed by stage id.
 *
 * @param int $pathwayid Pathway id.
 * @return array
 */
function local_trainingpathways_get_pathway_structure(int $pathwayid): array {
    global $DB;

    $stages = $DB->get_records(
        'local_trainingpathways_stages',
        ['pathwayid' => $pathwayid],
        'sortorder ASC, id ASC',
        'id, pathwayid, name, description, sortorder, timecreated, releaseat, delaydays, delayfrom'
    );
    foreach ($stages as &$stage) {
        $stage->tasks = $DB->get_records('local_trainingpathways_tasks', ['stageid' => $stage->id], 'sortorder ASC, id ASC');
    }
    unset($stage);
    return $stages;
}

/**
 * Load progress map for an assignment: taskid => progress record.
 *
 * @param int $assignmentid Assignment id.
 * @return array
 */
function local_trainingpathways_get_progress_map(int $assignmentid): array {
    global $DB;
    $rows = $DB->get_records('local_trainingpathways_progress', ['assignmentid' => $assignmentid]);
    $map = [];
    foreach ($rows as $r) {
        $map[$r->taskid] = $r;
    }
    return $map;
}

/**
 * Determine the display status of a stage given task progress.
 * Returns: 'complete' | 'inprogress' | 'notstarted'
 *
 * @param array $tasks Tasks in the stage.
 * @param array $progressmap Task id => progress record.
 * @return string
 */
function local_trainingpathways_stage_status(array $tasks, array $progressmap): string {
    $tasks = array_filter(
        $tasks,
        static function ($task) {
            return !empty($task->required);
        }
    );
    if (empty($tasks)) {
        return 'notstarted';
    }
    $total    = count($tasks);
    $complete = 0;
    $started  = 0;
    foreach ($tasks as $t) {
        $p = $progressmap[$t->id] ?? null;
        if ($p && $p->status === 'complete') {
            $complete++;
        } else if ($p && $p->status === 'inprogress') {
            $started++;
        }
    }
    if ($complete === $total) {
        return 'complete';
    }
    if ($complete > 0 || $started > 0) {
        return 'inprogress';
    }
    return 'notstarted';
}

/**
 * The pathway colours offered in the editor, name => hex.
 *
 * @return array<string, string>
 */
function local_trainingpathways_colours(): array {
    return [
        'blue'   => '#1565c0',
        'green'  => '#2e7d32',
        'purple' => '#6a1b9a',
        'orange' => '#e65100',
        'teal'   => '#00695c',
        'red'    => '#c62828',
        'grey'   => '#546e7a',
    ];
}

/**
 * A known colour name for a stored pathway colour (blue when unknown).
 *
 * The name is used in the CSS class tp-colour-<name>, defined in styles.css.
 *
 * @param string|null $colour Pathway colour name.
 * @return string
 */
function local_trainingpathways_colour_name(?string $colour): string {
    return array_key_exists((string)$colour, local_trainingpathways_colours()) ? (string)$colour : 'blue';
}

/**
 * Hex value of a pathway colour (kept for other LMS Labs plugins that call it).
 *
 * @param string $colour Pathway colour name.
 * @return string
 */
function local_trainingpathways_colour_class(string $colour): string {
    return local_trainingpathways_colours()[local_trainingpathways_colour_name($colour)];
}

/**
 * Task type icon (a text symbol, no image dependencies).
 *
 * @param string $tasktype Task type.
 * @return string HTML entity.
 */
function local_trainingpathways_task_icon(string $tasktype): string {
    $icons = [
        'course'   => '&#128218;',
        'quiz'     => '&#128203;',
        'video'    => '&#127909;',
        'document' => '&#128196;',
        'signoff'  => '&#9997;',
        'task'     => '&#9745;',
    ];
    return $icons[$tasktype] ?? '&#9745;';
}

/**
 * The plugin's navigation tabs, rendered from templates/tabs.mustache.
 *
 * @param string $activetab Tab to show as active.
 * @return string HTML.
 */
function local_trainingpathways_header_html(string $activetab = 'view'): string {
    global $OUTPUT;
    $context = context_system::instance();
    $canmanage  = has_capability('local/trainingpathways:manage', $context);
    $canviewall = has_capability('local/trainingpathways:viewall', $context);

    $tabs = [];
    if (has_capability('local/trainingpathways:view', $context)) {
        $tabs[] = ['key' => 'view', 'url' => 'view.php', 'label' => get_string('nav_my_pathway', 'local_trainingpathways')];
    }
    $oversees = $canviewall || \local_trainingpathways\local\audience::current(0)->oversees();
    if ($oversees || $canmanage) {
        $tabs[] = ['key' => 'dashboard', 'url' => 'dashboard.php', 'label' => get_string('nav_team', 'local_trainingpathways')];
    }
    if ($canmanage) {
        $tabs[] = ['key' => 'manage', 'url' => 'manage.php', 'label' => get_string('nav_manage', 'local_trainingpathways')];
    }
    if ($canmanage || ($oversees && has_capability('local/trainingpathways:assign', $context))) {
        $tabs[] = ['key' => 'assign', 'url' => 'assign.php', 'label' => get_string('nav_assign', 'local_trainingpathways')];
    }
    foreach ($tabs as &$tab) {
        $tab['active'] = ($tab['key'] === $activetab);
        $tab['url'] = (new moodle_url('/local/trainingpathways/' . $tab['url']))->out(false);
    }
    unset($tab);
    return $OUTPUT->render_from_template('local_trainingpathways/tabs', ['tabs' => $tabs]);
}

/**
 * Print the plugin's navigation tabs.
 *
 * @param string $activetab Tab to show as active.
 */
function local_trainingpathways_render_header(string $activetab = 'view'): void {
    echo local_trainingpathways_header_html($activetab);
}

/**
 * Context for templates/help_box.mustache from language strings.
 *
 * Strings used: help_<key>_title, help_<key>_intro, help_<key>_step1..N, help_<key>_tip (optional).
 *
 * @param string $key Help box key.
 * @param int $steps Number of steps.
 * @param bool $open Whether the box starts open.
 * @param bool $tip Whether there is a tip string.
 * @return array
 */
function local_trainingpathways_help_context(string $key, int $steps, bool $open = false, bool $tip = true): array {
    $c = 'local_trainingpathways';
    $context = [
        'open' => $open,
        'title' => get_string("help_{$key}_title", $c),
        'intro' => get_string("help_{$key}_intro", $c),
        'steps' => [],
        'tip' => $tip ? get_string("help_{$key}_tip", $c) : '',
    ];
    for ($i = 1; $i <= $steps; $i++) {
        $context['steps'][] = ['num' => $i, 'text' => get_string("help_{$key}_step{$i}", $c)];
    }
    return $context;
}

/**
 * Group cleaned task fields posted as name[stageindex_taskindex] into [stageindex][taskindex].
 *
 * @param array $values Values from optional_param_array(), keyed "stage_task".
 * @return array<int, array<int, mixed>>
 */
function local_trainingpathways_group_tasks(array $values): array {
    $grouped = [];
    foreach ($values as $key => $value) {
        if (!preg_match('/^(\d+)_(\d+)$/', (string)$key, $m)) {
            continue;
        }
        $grouped[(int)$m[1]][(int)$m[2]] = $value;
    }
    ksort($grouped);
    foreach ($grouped as &$tasks) {
        ksort($tasks);
    }
    unset($tasks);
    return $grouped;
}

/**
 * Template context for one task row of the pathway editor.
 *
 * @param string $si Stage index (or a placeholder).
 * @param string $ti Task index (or a placeholder).
 * @param stdClass|null $task Task record, or null for an empty row.
 * @param array $tasktypes Task type => label.
 * @param array $allcourses Course id => name.
 * @return array
 */
function local_trainingpathways_editor_task_context(string $si, string $ti, $task, array $tasktypes, array $allcourses): array {
    $type = $task->tasktype ?? 'task';
    $types = [];
    foreach ($tasktypes as $value => $label) {
        $types[] = ['value' => $value, 'label' => $label, 'selected' => $type === $value];
    }
    $courses = [];
    foreach ($allcourses as $cid => $cname) {
        $courses[] = ['id' => $cid, 'name' => format_string($cname), 'selected' => (int)($task->courseid ?? 0) === (int)$cid];
    }
    return [
        'si' => $si,
        'ti' => $ti,
        'name' => $task->name ?? '',
        'types' => $types,
        'courses' => $courses,
        'showcourse' => in_array($type, ['course', 'quiz'], true),
        'showurl' => in_array($type, ['video', 'document'], true),
        'url' => $task->resourceurl ?? '',
        'required' => (bool)($task->required ?? 1),
    ];
}
