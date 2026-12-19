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
 * Team dashboard showing pathway progress for assigned employees.
 *
 * @package    local_trainingpathways
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();
$context = context_system::instance();
$clientparam = optional_param('client', -1, PARAM_INT);
if ($clientparam >= 0 && has_capability('local/trainingpathways:viewall', $context)) {
    \local_trainingpathways\local\audience::current_filter($clientparam);
}
// Everyone's pathways (viewall), or a line manager's own team.
$audience = \local_trainingpathways\local\audience::current();
if (!$audience->oversees()) {
    require_capability('local/trainingpathways:viewall', $context);
}

$filterpathway = optional_param('filter_pathway', 0, PARAM_INT);
$filterstatus  = optional_param('filter_status', 'active', PARAM_ALPHA);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/trainingpathways/dashboard.php'));
$PAGE->set_title(get_string('page_dashboard', 'local_trainingpathways'));
$PAGE->set_pagelayout('standard');

// Load assignments.
[$where, $params] = $audience->user_condition('a.userid');

if ($filterpathway) {
    $where .= ' AND a.pathwayid = :fpid';
    $params['fpid'] = $filterpathway;
}
if ($filterstatus === 'completed') {
    $where .= " AND a.status = 'completed'";
} else {
    $where .= " AND a.status = 'active'";
}

$assignments = $DB->get_records_sql(
    "SELECT a.*, p.name AS pathwayname, p.colour AS pathwaycolour,
            " . $DB->sql_concat('u.firstname', "' '", 'u.lastname') . " AS fullname,
            u.email, " . \core_user\fields::for_userpic()->get_sql('u', false, 'u_', '', false)->selects . "
       FROM {local_trainingpathways_assignments} a
       JOIN {local_trainingpathways_pathways} p ON p.id = a.pathwayid
       JOIN {user} u              ON u.id = a.userid
      WHERE $where
      ORDER BY u.lastname ASC, u.firstname ASC",
    $params
);

// Summary stats (always from active assignments), for the people in the audience only.
[$audsql, $audparams] = $audience->user_condition('a.userid');
$totalactive = (int)$DB->count_records_sql(
    "SELECT COUNT(a.id) FROM {local_trainingpathways_assignments} a WHERE a.status = 'active' AND $audsql",
    $audparams
);
$totalcomplete = (int)$DB->count_records_sql(
    "SELECT COUNT(a.id) FROM {local_trainingpathways_assignments} a WHERE a.status = 'completed' AND $audsql",
    $audparams
);
$overduecount = (int)$DB->count_records_sql(
    "SELECT COUNT(a.id) FROM {local_trainingpathways_assignments} a
      WHERE a.status = 'active' AND a.targetdate IS NOT NULL AND a.targetdate < :now AND $audsql",
    ['now' => time()] + $audparams
);
$inprogress = (int)$DB->count_records_sql(
    "SELECT COUNT(DISTINCT a.id)
       FROM {local_trainingpathways_assignments} a
       JOIN {local_trainingpathways_progress} p ON p.assignmentid = a.id AND p.status = 'complete'
      WHERE a.status = 'active' AND $audsql",
    $audparams
);

[$pwsql, $pwparams] = $audience->pathway_condition('p');
$pathways = $DB->get_records_sql("SELECT p.* FROM {local_trainingpathways_pathways} p WHERE p.status = :status AND $pwsql
                                 ORDER BY p.name ASC", ['status' => 'active'] + $pwparams);

$strdate = get_string('strftimedate', 'core_langconfig');
$rows = [];
foreach ($assignments as $a) {
    $prog = local_trainingpathways_assignment_progress($a->id);
    // Current stage = first in-progress or next not-started stage.
    $stages = local_trainingpathways_get_pathway_structure($a->pathwayid);
    $pmap = local_trainingpathways_get_progress_map($a->id);
    $curstage = '';
    foreach ($stages as $s) {
        $ss = local_trainingpathways_stage_status(array_values((array)$s->tasks), $pmap);
        if ($ss === 'inprogress') {
            $curstage = format_string($s->name);
            break;
        }
        if ($ss === 'notstarted' && $curstage === '') {
            $curstage = format_string($s->name);
        }
    }
    if ($prog['percent'] >= 100) {
        $curstage = get_string('stage_complete', 'local_trainingpathways') . ' &#10003;';
    }
    $userpicture = new user_picture(user_picture::unalias($a, null, 'u_id', 'u_'));
    $userpicture->size = 32;
    $rows[] = [
        'picture' => $OUTPUT->render($userpicture),
        'fullname' => $a->fullname,
        'email' => $a->email,
        'pathwayname' => format_string($a->pathwayname),
        'colour' => local_trainingpathways_colour_name($a->pathwaycolour),
        'percent' => $prog['percent'],
        'tasks' => get_string('tasks_done_count', 'local_trainingpathways', (object)$prog),
        'stage' => $curstage,
        'assigned' => userdate($a->timeassigned, $strdate),
        'target' => $a->targetdate ? userdate($a->targetdate, $strdate) : '',
        'overdue' => $a->targetdate && $a->targetdate < time() && $prog['percent'] < 100,
        'viewurl' => (new moodle_url(
            '/local/trainingpathways/view.php',
            ['userid' => $a->userid, 'assignmentid' => $a->id]
        ))->out(false),
    ];
}

$pathwayoptions = [];
foreach ($pathways as $pw) {
    $pathwayoptions[] = [
        'id' => $pw->id,
        'name' => format_string($pw->name),
        'selected' => ((int)$filterpathway === (int)$pw->id),
    ];
}
$baseurl = new moodle_url('/local/trainingpathways/dashboard.php');
$help = local_trainingpathways_help_context('dashboard', 3, false, false);
$help['gridtitle'] = get_string('help_dashboard_cards', 'local_trainingpathways');
$help['grid'] = [];
foreach (['total', 'complete', 'inprogress', 'overdue'] as $stat) {
    $help['grid'][] = [
        'title' => get_string('stat_' . $stat, 'local_trainingpathways'),
        'text' => get_string('help_dashboard_stat_' . $stat, 'local_trainingpathways'),
    ];
}

$templatecontext = [
    'tabs' => local_trainingpathways_header_html('dashboard'),
    'clientfilter' => $audience->mode() === \local_trainingpathways\local\audience::ALL
        ? \local_trainingpathways\local\audience::filter_selector($baseurl) : '',
    'scopenote' => $audience->mode() === \local_trainingpathways\local\audience::ALL
        ? '' : get_string('team_scope_note', 'local_trainingpathways'),
    'help' => $help,
    'stats' => [
        ['key' => 'total', 'value' => $totalactive, 'label' => get_string('stat_total', 'local_trainingpathways')],
        ['key' => 'complete', 'value' => $totalcomplete, 'label' => get_string('stat_complete', 'local_trainingpathways')],
        ['key' => 'inprogress', 'value' => $inprogress, 'label' => get_string('stat_inprogress', 'local_trainingpathways')],
        ['key' => 'overdue', 'value' => $overduecount, 'label' => get_string('stat_overdue', 'local_trainingpathways')],
    ],
    'actionurl' => $baseurl->out(false),
    'filterstatus' => $filterstatus === 'completed' ? 'completed' : 'active',
    'pathways' => $pathwayoptions,
    'nofilter' => !$filterpathway,
    'activeurl' => (new moodle_url($baseurl, ['filter_pathway' => $filterpathway, 'filter_status' => 'active']))->out(false),
    'completedurl' => (new moodle_url($baseurl, ['filter_pathway' => $filterpathway, 'filter_status' => 'completed']))->out(false),
    'showingcompleted' => $filterstatus === 'completed',
    'assignurl' => has_capability('local/trainingpathways:assign', $context)
        ? (new moodle_url('/local/trainingpathways/assign.php'))->out(false) : '',
    'assignments' => $rows,
    'hasassignments' => !empty($rows),
];

$PAGE->requires->js_call_amd('local_trainingpathways/filters', 'init');
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_trainingpathways/dashboard', $templatecontext);
echo $OUTPUT->footer();
