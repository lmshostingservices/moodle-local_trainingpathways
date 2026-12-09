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
 * List, archive, restore and delete training pathways.
 *
 * @package    local_trainingpathways
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();
$context = context_system::instance();
require_capability('local/trainingpathways:manage', $context);

$action     = optional_param('action', '', PARAM_ALPHA);
$pathwayid  = optional_param('pathwayid', 0, PARAM_INT);
$showarchive = optional_param('archived', 0, PARAM_INT);
$clientparam = optional_param('client', -1, PARAM_INT);
if ($clientparam >= 0) {
    \local_trainingpathways\local\audience::current_filter($clientparam);
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/trainingpathways/manage.php'));
$PAGE->set_title(get_string('page_manage', 'local_trainingpathways'));
$PAGE->set_pagelayout('standard');
$PAGE->requires->css('/local/trainingpathways/styles.css');

// Actions.
if ($action === 'delete' && $pathwayid) {
    require_sesskey();
    if ($DB->record_exists('local_trainingpathways_assignments', ['pathwayid' => $pathwayid])) {
        throw new moodle_exception('allocatedpathwaylocked', 'local_trainingpathways');
    }
    $DB->delete_records('local_trainingpathways_progress', [
        'assignmentid' => $DB->get_field('local_trainingpathways_assignments', 'id', ['pathwayid' => $pathwayid]),
    ]);
    $DB->delete_records('local_trainingpathways_assignments', ['pathwayid' => $pathwayid]);
    // Delete tasks for all stages.
    $stages = $DB->get_records('local_trainingpathways_stages', ['pathwayid' => $pathwayid], '', 'id');
    foreach ($stages as $s) {
        $DB->delete_records('local_trainingpathways_tasks', ['stageid' => $s->id]);
    }
    $DB->delete_records('local_trainingpathways_stages', ['pathwayid' => $pathwayid]);
    $DB->delete_records('local_trainingpathways_pathways', ['id'        => $pathwayid]);
    redirect(
        new moodle_url('/local/trainingpathways/manage.php'),
        get_string('pathway_deleted', 'local_trainingpathways'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}
if ($action === 'archive' && $pathwayid) {
    require_sesskey();
    $DB->set_field('local_trainingpathways_pathways', 'status', 'archived', ['id' => $pathwayid]);
    redirect(
        new moodle_url('/local/trainingpathways/manage.php'),
        get_string('pathway_archived', 'local_trainingpathways'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}
if ($action === 'unarchive' && $pathwayid) {
    require_sesskey();
    $DB->set_field('local_trainingpathways_pathways', 'status', 'active', ['id' => $pathwayid]);
    redirect(
        new moodle_url('/local/trainingpathways/manage.php', ['archived' => 1]),
        get_string('pathway_unarchived', 'local_trainingpathways'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// Load pathways.
$statusfilter = $showarchive ? 'archived' : 'active';
$audience = \local_trainingpathways\local\audience::current();
[$pwsql, $pwparams] = $audience->pathway_condition('p');
$pathways = $DB->get_records_sql("SELECT p.* FROM {local_trainingpathways_pathways} p WHERE p.status = :status AND $pwsql
                                 ORDER BY p.sortorder ASC, p.name ASC", ['status' => $statusfilter] + $pwparams);

foreach ($pathways as &$pw) {
    $stagecount = $DB->count_records('local_trainingpathways_stages', ['pathwayid' => $pw->id]);
    $taskcount  = (int)$DB->count_records_sql(
        "SELECT COUNT(t.id) FROM {local_trainingpathways_tasks} t
           JOIN {local_trainingpathways_stages} s ON s.id = t.stageid WHERE s.pathwayid = :pid",
        ['pid' => $pw->id]
    );
    $assigncount = $DB->count_records('local_trainingpathways_assignments', ['pathwayid' => $pw->id, 'status' => 'active']);
    $pw->stagecount  = $stagecount;
    $pw->taskcount   = $taskcount;
    $pw->assigncount = $assigncount;
}
unset($pw);

echo $OUTPUT->header();
local_trainingpathways_render_header('manage');

echo ' <div class="container-fluid" style="max-width:1100px">' .
    ' <div style="display:flex;align-items:flex-start;justify-content:space-between;' .
    'flex-wrap:wrap;gap:0.75rem;margin-bottom:1rem">' .
    ' <div> <div class="tp-page-title">' . get_string('page_manage', 'local_trainingpathways') .
    '</div> <div class="tp-page-subtitle">' . get_string('manage_subtitle', 'local_trainingpathways') .
    '</div> ' .
    \local_trainingpathways\local\audience::filter_selector(
        new moodle_url('/local/trainingpathways/manage.php', $showarchive ? ['archived' => 1] : [])
    ) .
    ' </div> <div style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center"> ';

if ($showarchive) {
    echo ' <a href="' . (new moodle_url('/local/trainingpathways/manage.php'))->out() .
        '" class="btn btn-outline-secondary btn-sm">&#9668; Active Pathways</a> ';
} else {
    echo ' <a href="' . (new moodle_url('/local/trainingpathways/manage.php', ['archived' => 1]))->out() .
        '" class="btn btn-outline-secondary btn-sm">Archived</a> ';
}
echo ' ';

if (!$showarchive) {
    echo ' <a href="' . (new moodle_url('/local/trainingpathways/pathway_edit.php'))->out() .
        '" class="btn btn-primary btn-sm">&#43; ' . get_string('create_pathway', 'local_trainingpathways') .
        '</a> ';
}
echo ' </div> </div> <details class="tp-help-box" open>' .
    ' <summary>&#9432; How Training Pathways work</summary> <div class="tp-help-box-body">' .
    ' <p class="tp-help-intro">Training Pathways let you create structured, step-by-step' .
    ' training programs and assign them to your team. Each pathway is made up of' .
    ' <strong>Stages</strong> (phases or milestones) containing <strong>Tasks</strong>' .
    ' (individual learning actions).</p> <ul class="tp-help-steps">' .
    ' <li class="tp-help-step"><span class="tp-help-step-num">1</span><span><strong>Create a' .
    ' pathway</strong> — click <em>Create New Pathway</em>' .
    ' above. Give it a name, description, colour, and build out your stages and' .
    ' tasks.</span></li> <li class="tp-help-step"><span' .
    ' class="tp-help-step-num">2</span><span><strong>Assign it to employees</strong>' .
    ' — click the <em>Assign</em> button on any pathway card below. You can assign to' .
    ' multiple employees at once and optionally set a target completion date.</span></li>' .
    ' <li class="tp-help-step"><span class="tp-help-step-num">3</span><span><strong>Monitor' .
    ' progress</strong> — use the <em>Team Dashboard</em>' .
    ' (in the top navigation) to see each employee\'s stage-by-stage progress, spot overdue' .
    ' assignments, and view detailed breakdowns.</span></li>' .
    ' <li class="tp-help-step"><span class="tp-help-step-num">4</span><span><strong>Edit or' .
    ' archive</strong> — use the action buttons on each card to edit a pathway\'s content,' .
    ' archive ones no longer in use, or delete them entirely.</span></li> </ul>' .
    ' <div class="tp-help-tip"><span' .
    ' class="tp-help-tip-icon">&#128161;</span><span><strong>Tip:</strong>' .
    ' Archive pathways you are no longer assigning to keep this page tidy. Archived pathways' .
    ' and all their assignment history are preserved — you can restore them at any time by' .
    ' clicking <em>Archived</em>.</span></div> </div> </details> ';

if (empty($pathways)) {
    echo ' <div class="tp-empty-state"> <div class="icon">&#128218;</div> ';

    if ($showarchive) {
        echo ' <p>No archived pathways.</p> ';
    } else {
        echo ' <p>' . get_string('no_pathways', 'local_trainingpathways') . '</p> <a href="' .
            (new moodle_url('/local/trainingpathways/pathway_edit.php'))->out() .
            '" class="btn btn-primary">&#43; Create Your First Pathway</a> ';
    }
    echo ' </div> ';
} else {
    echo ' <div class="tp-pathway-grid"> ';

    foreach ($pathways as $pw) {
          $colour    = local_trainingpathways_colour_class($pw->colour);
          $editurl   = new moodle_url('/local/trainingpathways/pathway_edit.php', ['id' => $pw->id]);
          $assignurl = new moodle_url('/local/trainingpathways/assign.php', ['pathwayid' => $pw->id]);
          $archiveurl = new moodle_url(
              '/local/trainingpathways/manage.php',
              [
                  'action'    => $showarchive ? 'unarchive' : 'archive',
                  'pathwayid' => $pw->id,
                  'sesskey'   => sesskey(),
              ]
          );
              $deleteurl = new moodle_url(
                  '/local/trainingpathways/manage.php',
                  [
                  'action'    => 'delete',
                  'pathwayid' => $pw->id,
                  'sesskey'   => sesskey(),
                  ]
              );

        echo ' <div class="tp-pathway-card"> <div class="tp-pathway-card-stripe" style="background:' . $colour .
            '"></div> <div class="tp-pathway-card-body"> <div class="tp-pathway-card-name"> ' . s($pw->name) .
            ' ';

        if (\local_trainingpathways\local\audience::clients()) {
            echo ' <span class="badge ' . ($pw->clientid ? 'badge-primary' : 'badge-secondary') .
                '" style="font-size:0.72rem;font-weight:500">' .
                \local_trainingpathways\local\audience::client_name((int)$pw->clientid) . '</span> ';
        }
        echo ' ';

        if ($showarchive) {
            echo ' <span class="tp-archived-badge">' . get_string('status_archived', 'local_trainingpathways') . '</span> ';
        }
        echo ' </div> ';

        if ($pw->description) {
            echo ' <div class="tp-pathway-card-desc">' . s($pw->description) . '</div> ';
        }
        echo ' <div class="tp-pathway-card-stats"> <span><strong>' . $pw->stagecount .
            '</strong> stages</span> <span><strong>' . $pw->taskcount . '</strong> tasks</span> <span><strong>' .
            $pw->assigncount .
            '</strong> active assignments</span> </div> </div> <div class="tp-pathway-card-actions"> ';

        if (!$showarchive) {
            echo ' <a href="' . $editurl->out() . '" class="tp-btn-sm primary">&#9998; Edit</a> <a href="' .
                $assignurl->out() . '" class="tp-btn-sm">&#128100; Assign</a> <a href="' . $archiveurl->out() .
                '" class="tp-btn-sm" onclick="return confirm(\'Archive this pathway?\')">&#128230;' .
                ' Archive</a> ';
        } else {
            echo ' <a href="' . $archiveurl->out() . '" class="tp-btn-sm primary">&#8635; Restore</a> ';
        }
        echo ' <a href="' . $deleteurl->out() . '" class="tp-btn-sm danger" onclick="return confirm(' .
            s(json_encode(get_string('confirm_delete_pathway', 'local_trainingpathways'))) .
            ')"> &#128465; Delete</a> </div> </div> ';
    }
    echo ' </div> ';
}
echo '</div> ' . $OUTPUT->footer();
