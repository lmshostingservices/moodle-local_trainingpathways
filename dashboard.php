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
$PAGE->requires->css('/local/trainingpathways/styles.css');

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

// Build progress for each assignment.
$progdata = [];
foreach ($assignments as $a) {
    $progdata[$a->id] = local_trainingpathways_assignment_progress($a->id);
}

echo $OUTPUT->header();
local_trainingpathways_render_header('dashboard');

echo ' <div class="container-fluid" style="max-width:1200px"> <div class="tp-page-title">' .
    get_string('page_dashboard', 'local_trainingpathways') . '</div> <div class="tp-page-subtitle">' .
    get_string('dashboard_subtitle', 'local_trainingpathways') . '</div> ';

if ($audience->mode() === \local_trainingpathways\local\audience::ALL) {
    echo \local_trainingpathways\local\audience::filter_selector(new moodle_url('/local/trainingpathways/dashboard.php'));
} else {
    echo html_writer::tag('p', get_string('team_scope_note', 'local_trainingpathways'), ['class' => 'text-muted']);
}
echo ' <details class="tp-help-box"> <summary>&#9432; How to read this dashboard</summary>' .
    ' <div class="tp-help-box-body">' .
    ' <p class="tp-help-intro">The Team Training Dashboard gives you a real-time snapshot of' .
    ' every active and completed pathway assignment across your organisation. Use it to track' .
    ' progress, spot employees who are falling behind, and identify training bottlenecks.</p>' .
    ' <div class="tp-help-section-label">What the stat cards mean</div>' .
    ' <div class="tp-help-grid" style="margin-bottom:0.75rem">' .
    ' <div class="tp-help-grid-item"><strong>&#128100; Assigned Employees</strong>Total number' .
    ' of currently active pathway assignments (one employee may appear multiple times if' .
    ' assigned to multiple pathways).</div>' .
    ' <div class="tp-help-grid-item"><strong>&#10003; Completed</strong>Assignments where the' .
    ' employee has completed all required tasks.</div>' .
    ' <div class="tp-help-grid-item"><strong>&#9654; In Progress</strong>Active assignments' .
    ' where the employee has completed at least one task.</div>' .
    ' <div class="tp-help-grid-item"><strong>&#9888; Overdue</strong>Active assignments where' .
    ' the target completion date has passed but the pathway is not yet complete.</div> </div>' .
    ' <ul class="tp-help-steps"> <li class="tp-help-step"><span' .
    ' class="tp-help-step-num">&#9670;</span><span><strong>Filter by pathway</strong>' .
    ' using the dropdown on the left to focus on a single training program.</span></li>' .
    ' <li class="tp-help-step"><span' .
    ' class="tp-help-step-num">&#9670;</span><span><strong>Switch between Active and' .
    ' Completed</strong> views using the toggle buttons.</span></li>' .
    ' <li class="tp-help-step"><span' .
    ' class="tp-help-step-num">&#9670;</span><span><strong>Click View</strong>' .
    ' on any row to open that employee\'s detailed stage-by-stage progress page, where managers' .
    ' can also sign off on approval tasks.</span></li> </ul> </div> </details>' .
    ' <div class="tp-stat-cards"> <div class="tp-stat-card">' .
    ' <div class="tp-stat-value" style="color:#1565c0">' . $totalactive .
    '</div> <div class="tp-stat-label">' . get_string('stat_total', 'local_trainingpathways') .
    '</div> </div> <div class="tp-stat-card"> <div class="tp-stat-value" style="color:#2e7d32">' .
    $totalcomplete . '</div> <div class="tp-stat-label">' .
    get_string('stat_complete', 'local_trainingpathways') .
    '</div> </div> <div class="tp-stat-card"> <div class="tp-stat-value" style="color:#f9a825">' .
    $inprogress . '</div> <div class="tp-stat-label">' .
    get_string('stat_inprogress', 'local_trainingpathways') .
    '</div> </div> <div class="tp-stat-card"> <div class="tp-stat-value" style="color:#c62828">' .
    $overduecount . '</div> <div class="tp-stat-label">' .
    get_string('stat_overdue', 'local_trainingpathways') . '</div> </div> </div> <div' .
    ' style="display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap;margin-bottom:1rem">' .
    ' <select onchange="location.href=tpFilterUrl({filter_pathway:this.value})"' .
    ' style="border:1px solid #ced4da;border-radius:4px;padding:0.3rem' .
    ' 0.6rem;font-size:0.88rem"> <option value="0" ' . (!$filterpathway ? 'selected' : '') . '>' .
    get_string('filter_all', 'local_trainingpathways') . '</option> ';

foreach ($pathways as $pw) {
    echo ' <option value="' . $pw->id . '" ' . (($filterpathway == $pw->id) ? 'selected' : '') . '> ' .
        s($pw->name) . ' </option> ';
}
echo ' </select> <div style="display:flex;border:1px solid' .
    ' #ced4da;border-radius:4px;overflow:hidden;font-size:0.85rem"> <a href="?filter_pathway=' .
    $filterpathway . '&filter_status=active" style="padding:0.3rem 0.75rem;text-decoration:none; ' .
    ($filterstatus !== 'completed' ? 'background:#1565c0;color:#fff' : 'background:#fff;color:#495057') .
    '"> Active </a> <a href="?filter_pathway=' . $filterpathway .
    '&filter_status=completed" style="padding:0.3rem' .
    ' 0.75rem;text-decoration:none;border-left:1px solid #ced4da; ' .
    ($filterstatus === 'completed' ? 'background:#1565c0;color:#fff' : 'background:#fff;color:#495057') .
    '"> Completed </a> </div> ';

if (has_capability('local/trainingpathways:assign', $context)) {
    echo ' <a href="' . (new moodle_url('/local/trainingpathways/assign.php'))->out() .
        '" class="btn btn-sm btn-outline-primary" style="margin-left:auto">' .
        ' &#128100; Assign Pathway </a> ';
}
echo '</div> ';

if (empty($assignments)) {
    echo ' <div class="tp-empty-state"><div class="icon">&#128100;</div><p>' .
        get_string('no_assignments', 'local_trainingpathways') . '</p></div> ';
} else {
    echo '<div style="overflow-x:auto"> <table class="tp-team-table"> <thead> <tr> <th>' .
        get_string('col_employee', 'local_trainingpathways') . '</th> <th>' .
        get_string('col_pathway', 'local_trainingpathways') . '</th> <th style="width:160px">' .
        get_string('col_progress', 'local_trainingpathways') . '</th> <th>' .
        get_string('col_stage', 'local_trainingpathways') . '</th> <th>' .
        get_string('col_assigned', 'local_trainingpathways') . '</th> <th>' .
        get_string('col_target', 'local_trainingpathways') .
        '</th> <th style="width:80px"></th> </tr> </thead> <tbody> ';

    foreach ($assignments as $a) {
        $prog   = $progdata[$a->id];
        $colour = local_trainingpathways_colour_class($a->pathwaycolour);
        $isoverdue = $a->targetdate && $a->targetdate < time() && $prog['percent'] < 100;
        $targetstr = $a->targetdate ? userdate($a->targetdate, '%d %b %Y') : '—';

        // Current stage = first in-progress or next not-started stage.
        $stages    = local_trainingpathways_get_pathway_structure($a->pathwayid);
        $pmap      = local_trainingpathways_get_progress_map($a->id);
        $curstage  = '';
        foreach ($stages as $s) {
            $taskarr = array_values((array)$s->tasks);
            $ss = local_trainingpathways_stage_status($taskarr, $pmap);
            if ($ss === 'inprogress') {
                $curstage = $s->name;
                break;
            }
            if ($ss === 'notstarted' && $curstage === '') {
                $curstage = $s->name;
            }
        }
        if ($prog['percent'] >= 100) {
            $curstage = get_string('stage_complete', 'local_trainingpathways') . ' ✓';
        }

        echo ' <tr> <td> <div style="display:flex;align-items:center;gap:0.5rem"> ';

          $userpicture = new user_picture(user_picture::unalias($a, null, 'u_id', 'u_'));
          $userpicture->size = 32;
          echo $OUTPUT->render($userpicture);

        echo ' <div> <strong style="font-size:0.9rem">' . s($a->fullname) .
            '</strong><br> <small style="color:#6c757d">' . s($a->email) . '</small> </div> </div> </td> <td>' .
            ' <span style="display:inline-flex;align-items:center;gap:0.4rem;font-size:0.88rem">' .
            ' <span style="width:10px;height:10px;border-radius:50%;background:' . $colour .
            ';flex-shrink:0"></span> ' . s($a->pathwayname) .
            ' </span> </td> <td> <div style="display:flex;align-items:center;gap:0.4rem">' .
            ' <div class="tp-mini-bar-wrap" style="flex:1"> <div class="tp-mini-bar" style="width:' .
            $prog['percent'] . '%;background:' . $colour .
            '"></div> </div> <small style="white-space:nowrap;font-weight:600;color:' . $colour . '">' .
            $prog['percent'] . '%</small> </div> <small style="color:#6c757d;font-size:0.75rem">' .
            $prog['complete'] . '/' . $prog['total'] .
            ' tasks</small> </td> <td style="font-size:0.85rem;color:#495057">' .
            ($curstage ? s($curstage) : '—') . '</td> <td><small>' . userdate($a->timeassigned, '%d %b %Y') .
            '</small></td> <td> ';

        if ($isoverdue) {
            echo ' <span style="color:#c62828;font-size:0.82rem;white-space:nowrap">&#9888; ' . $targetstr .
                '</span> ';
        } else {
            echo ' <small>' . $targetstr . '</small> ';
        }
        echo ' </td> <td> <a href="' .
            (new moodle_url('/local/trainingpathways/view.php', ['userid' => $a->userid, 'assignmentid' => $a->id]))->out() .
            '" class="tp-btn-sm">View</a> </td> </tr> ';
    }
    echo ' </tbody> </table> </div> ';
}
echo ' </div> <script>';
echo <<<'JS'

function tpFilterUrl(overrides) {
    var params = {
        filter_pathway: 
JS;
echo $filterpathway;
echo <<<'JS'
,
        filter_status:  '
JS;
echo s($filterstatus);
echo <<<'JS'
'
    };
    for (var k in overrides) { params[k] = overrides[k]; }
    return '
JS;
echo (new moodle_url('/local/trainingpathways/dashboard.php'))->out();
echo <<<'JS'
'
        + '?filter_pathway=' + params.filter_pathway
        + '&filter_status=' + params.filter_status;
}

JS;
echo '</script> ' . $OUTPUT->footer();
