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
 * Learner view of an assigned training pathway, with manager sign-off.
 *
 * @package    local_trainingpathways
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();
$context = context_system::instance();
require_capability('local/trainingpathways:view', $context);

// Managers/admins can view any user's pathway.
$viewuserid   = (int)optional_param('userid', $USER->id, PARAM_INT);
$assignmentid = optional_param('assignmentid', 0, PARAM_INT);

// Others' pathways only for people in the viewer's audience (everyone, or their own team).
if ($viewuserid !== (int)$USER->id && !\local_trainingpathways\local\audience::can_view_user($viewuserid)) {
    $viewuserid = (int)$USER->id;
}

$viewuser = $DB->get_record('user', ['id' => $viewuserid], '*', MUST_EXIST);

$PAGE->set_context($context);
$PAGE->set_url(
    new moodle_url(
        '/local/trainingpathways/view.php',
        $viewuserid !== (int)$USER->id ? ['userid' => $viewuserid] : []
    )
);
$PAGE->set_title(get_string('page_my_pathway', 'local_trainingpathways'));
$PAGE->set_pagelayout('standard');

// Handle AJAX-style task-toggle (non-JS fallback POST).
if (data_submitted()) {
    require_sesskey();
    $postaid  = required_param('assignmentid', PARAM_INT);
    $posttid  = required_param('taskid', PARAM_INT);
    $newstatus = required_param('status', PARAM_ALPHA);
    $asgn     = $DB->get_record('local_trainingpathways_assignments', ['id' => $postaid, 'userid' => $viewuserid], '*', MUST_EXIST);
    \local_trainingpathways\progress_service::mark($postaid, $posttid, $newstatus);
    redirect(
        new moodle_url(
            '/local/trainingpathways/view.php',
            $viewuserid !== (int)$USER->id ? ['userid' => $viewuserid, 'assignmentid' => $postaid] : []
        ),
        get_string('task_updated', 'local_trainingpathways'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// Load assignments for this user.
$allassignments = $DB->get_records_sql(
    "SELECT a.*, p.name AS pathwayname, p.colour AS pathwaycolour, p.description AS pathwaydesc
       FROM {local_trainingpathways_assignments} a
       JOIN {local_trainingpathways_pathways} p ON p.id = a.pathwayid
      WHERE a.userid = :uid AND a.status IN ('active','completed','revoked')
      ORDER BY a.timeassigned DESC",
    ['uid' => $viewuserid]
);

// Pick active assignment.
$currentassignment = null;
if ($assignmentid) {
    $currentassignment = $allassignments[$assignmentid] ?? null;
}
if (!$currentassignment) {
    foreach ($allassignments as $a) {
        if ($a->status === 'active') {
            $currentassignment = $a;
            break;
        }
    }
}
if (!$currentassignment && !empty($allassignments)) {
    $currentassignment = reset($allassignments);
}

$c = 'local_trainingpathways';
$strdate = get_string('strftimedate', 'core_langconfig');
$ownview = ((int)$viewuserid === (int)$USER->id);
$userparam = $ownview ? [] : ['userid' => $viewuserid];

$templatecontext = [
    'tabs' => local_trainingpathways_header_html('view'),
    'viewingother' => $ownview ? '' : get_string('viewing_pathway_for', $c, fullname($viewuser)),
    'dashboardurl' => (new moodle_url('/local/trainingpathways/dashboard.php'))->out(false),
    'hasassignments' => !empty($allassignments),
    'switcher' => [],
    'current' => null,
];

if (count($allassignments) > 1) {
    foreach ($allassignments as $a) {
        $templatecontext['switcher'][] = [
            'name' => format_string($a->pathwayname),
            'colour' => local_trainingpathways_colour_name($a->pathwaycolour),
            'active' => ($currentassignment && (int)$a->id === (int)$currentassignment->id),
            'completed' => $a->status === 'completed',
            'url' => (new moodle_url('/local/trainingpathways/view.php', $userparam + ['assignmentid' => $a->id]))->out(false),
        ];
    }
}

if ($currentassignment) {
    $stages      = array_values(local_trainingpathways_get_pathway_structure($currentassignment->pathwayid));
    $progressmap = local_trainingpathways_get_progress_map($currentassignment->id);
    $prog        = local_trainingpathways_assignment_progress($currentassignment->id);
    $cansignoff  = has_capability('local/trainingpathways:signoff', $context);
    $isactive    = $currentassignment->status === 'active';
    $actionurl   = (new moodle_url('/local/trainingpathways/view.php', $userparam))->out(false);

    $target = '';
    $overdue = false;
    if ($currentassignment->targetdate) {
        $diff = (int)(($currentassignment->targetdate - time()) / 86400);
        $overdue = $diff < 0;
        $target = $overdue ? get_string('overdue_by', $c, abs($diff)) : get_string('days_remaining', $c, $diff);
    }

    $stagectx = [];
    foreach ($stages as $stageidx => $stage) {
        $taskarr = array_values((array)$stage->tasks);
        $stagestatus = local_trainingpathways_stage_status($taskarr, $progressmap);
        $donecount = 0;
        $tasks = [];
        foreach ($taskarr as $task) {
            $prec = $progressmap[$task->id] ?? null;
            $isdone = $prec && $prec->status === 'complete';
            if ($isdone) {
                $donecount++;
            }
            $iscourse = in_array($task->tasktype, ['course', 'quiz'], true);
            $reasons = $task->courseid && $iscourse
                ? \local_trainingpathways\sequence_service::blockers($viewuserid, (int)$task->courseid) : [];
            $issignoff = $task->tasktype === 'signoff';
            $tasks[] = [
                'id' => $task->id,
                'icon' => local_trainingpathways_task_icon($task->tasktype),
                'name' => format_string($task->name),
                'description' => (string)$task->description,
                'done' => $isdone,
                'required' => !empty($task->required),
                'locked' => !empty($reasons),
                'lockreasons' => implode('; ', $reasons),
                'courseurl' => (!$reasons && $iscourse && $task->courseid)
                    ? (new moodle_url('/course/view.php', ['id' => $task->courseid]))->out(false) : '',
                'resourceurl' => ($task->resourceurl && in_array($task->tasktype, ['video', 'document'], true))
                    ? clean_param($task->resourceurl, PARAM_URL) : '',
                'issignoff' => $issignoff,
                'signedoff' => $issignoff && $isdone,
                'cansignoff' => $issignoff && !$isdone && $cansignoff && !$ownview && $isactive,
                'awaitingsignoff' => $issignoff && !$isdone && !($cansignoff && !$ownview && $isactive),
                'cantoggle' => !$issignoff && !$iscourse && $isactive && ($ownview || $cansignoff),
                'nextstatus' => $isdone ? 'notstarted' : 'complete',
            ];
        }
        $stagectx[] = [
            'id' => $stage->id,
            'number' => $stageidx + 1,
            'name' => format_string($stage->name),
            'description' => (string)$stage->description,
            'status' => $stagestatus,
            'iscomplete' => $stagestatus === 'complete',
            'isinprogress' => $stagestatus === 'inprogress',
            'statuslabel' => get_string('stage_' . $stagestatus, $c),
            'taskcount' => get_string('tasks_complete_count', $c, (object)['complete' => $donecount, 'total' => count($taskarr)]),
            'tasks' => $tasks,
            'hastasks' => !empty($tasks),
        ];
    }

    $help = null;
    if ($ownview) {
        $help = local_trainingpathways_help_context('view', 4);
    }
    $templatecontext['current'] = [
        'assignmentid' => $currentassignment->id,
        'name' => format_string($currentassignment->pathwayname),
        'description' => (string)$currentassignment->pathwaydesc,
        'colour' => local_trainingpathways_colour_name($currentassignment->pathwaycolour),
        'assigned' => get_string('assigned_date', $c, userdate($currentassignment->timeassigned, $strdate)),
        'target' => $target,
        'overdue' => $overdue,
        'percent' => $prog['percent'],
        'tasksdone' => get_string('tasks_done_count', $c, (object)$prog),
        'revoked' => $currentassignment->status === 'revoked',
        'completed' => $currentassignment->status === 'completed',
        'help' => $help,
        'stages' => $stagectx,
        'hasstages' => !empty($stagectx),
        'actionurl' => $actionurl,
        'sesskey' => sesskey(),
    ];
    $PAGE->requires->js_call_amd('local_trainingpathways/pathways', 'init');
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_trainingpathways/view', $templatecontext);
echo $OUTPUT->footer();
