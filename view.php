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
$PAGE->requires->css('/local/trainingpathways/styles.css');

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

echo $OUTPUT->header();
local_trainingpathways_render_header('view');

if ((int)$viewuserid !== (int)$USER->id) {
    echo '<div class="alert alert-info" style="font-size:0.9rem">&#128202; Viewing pathway for: '
        . '<strong>' . fullname($viewuser) . '</strong>'
        . ' &mdash; <a href="' . (new moodle_url('/local/trainingpathways/dashboard.php'))->out() . '">Back to dashboard</a></div>';
}

echo ' <div class="container-fluid" style="max-width:800px"> ';

if (empty($allassignments)) {
    echo ' <div class="tp-empty-state"> <div class="icon">&#127775;</div> <p>' .
        get_string('no_pathway_assigned', 'local_trainingpathways') . '</p> </div> ';
} else {
    // Multi-pathway switcher (if more than one).
    if (count($allassignments) > 1) {
        echo ' <div style="margin-bottom:1rem;display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap">' .
            ' <span style="font-size:0.88rem;color:#6c757d">Pathway:</span> ';

        foreach ($allassignments as $a) {
            $isactive = ($currentassignment && $a->id === $currentassignment->id);
            $colour   = local_trainingpathways_colour_class($a->pathwaycolour);
            $switchurl = new moodle_url(
                '/local/trainingpathways/view.php',
                array_filter(
                    [
                        'userid'       => ($viewuserid !== (int)$USER->id) ? $viewuserid : 0,
                        'assignmentid' => $a->id,
                    ]
                )
            );

            echo ' <a href="' . $switchurl->out() .
                '" style="display:inline-flex;align-items:center;gap:0.4rem;padding:0.3rem 0.75rem;' .
                ' border-radius:999px;text-decoration:none;font-size:0.85rem; ' .
                ($isactive ? "background:$colour;color:#fff;font-weight:600" : 'background:#f1f3f5;color:#495057') .
                '"> <span style="width:8px;height:8px;border-radius:50%;background:' .
                ($isactive ? '#fff' : $colour) . ';flex-shrink:0"></span> ' . s($a->pathwayname) . ' ';

            if ($a->status === 'completed') {
                echo ' &#10003;';
            }
            echo ' </a> ';
        }
        echo ' </div> ';
    }

    if (!$currentassignment) {
        echo ' <div class="alert alert-warning">No pathway found.</div> ';
    } else {
        $stages      = array_values(local_trainingpathways_get_pathway_structure($currentassignment->pathwayid));
        $progressmap = local_trainingpathways_get_progress_map($currentassignment->id);
        $prog        = local_trainingpathways_assignment_progress($currentassignment->id);
        $colour      = local_trainingpathways_colour_class($currentassignment->pathwaycolour);
        $cansignoff  = has_capability('local/trainingpathways:signoff', $context);

        // Target date info.
        $targetinfo = '';
        if ($currentassignment->targetdate) {
            $diff = (int)(($currentassignment->targetdate - time()) / 86400);
            if ($diff < 0) {
                $targetinfo = '<span style="color:#c62828">&#9888; ' . abs($diff) . ' days overdue</span>';
            } else {
                $targetinfo = '<span style="color:#6c757d">' . $diff . ' days remaining</span>';
            }
        }

        echo ' <div style="background:#fff;border:1px solid' .
            ' #dee2e6;border-radius:8px;overflow:hidden;margin-bottom:1.5rem">' .
            ' <div style="height:6px;background:' . $colour . '"></div> <div style="padding:1.25rem">' .
            ' <div style="display:flex;align-items:flex-start;justify-content:space-between;' .
            'flex-wrap:wrap;gap:0.5rem;margin-bottom:1rem">' .
            ' <div> <h1 style="font-size:1.3rem;font-weight:700;margin:0 0 0.2rem;color:#212529"> ' .
            s($currentassignment->pathwayname) . ' </h1> ';

        if ($currentassignment->pathwaydesc) {
            echo ' <p style="color:#6c757d;font-size:0.88rem;margin:0">' . s($currentassignment->pathwaydesc) .
                '</p> ';
        }
        echo ' </div> <div style="text-align:right;font-size:0.82rem;color:#6c757d"> <div>Assigned: ' .
            userdate($currentassignment->timeassigned, '%d %b %Y') . '</div> ';

        if ($targetinfo) {
            echo '<div>' . $targetinfo . '</div>';
        }
        echo ' </div> </div> <div style="display:flex;align-items:center;gap:0.75rem">' .
            ' <div style="flex:1"> <div' .
            ' style="display:flex;justify-content:space-between;margin-bottom:0.3rem">' .
            ' <span style="font-size:0.82rem;font-weight:600;color:#495057"> ' .
            get_string('overall_progress', 'local_trainingpathways') .
            ' </span> <span style="font-size:0.82rem;color:#6c757d"> ' . $prog['complete'] . '/' .
            $prog['total'] . ' tasks </span> </div> <div class="tp-progress-wrap">' .
            ' <div class="tp-progress-bar" style="width:' . $prog['percent'] . '%;background:' . $colour .
            '"></div> </div> </div> <div style="font-size:1.4rem;font-weight:700;color:' . $colour .
            ';min-width:3rem;text-align:right"> ' . $prog['percent'] . '% </div> </div> ';

        if ($currentassignment->status === 'revoked') {
            echo ' <div class="alert alert-warning">This allocation was revoked. Its history is retained;' .
                ' no further changes are allowed.</div> ';
        }
        echo ' ';

        if ($currentassignment->status === 'completed') {
            echo ' <div style="margin-top:0.75rem;background:#e8f5e9;border-radius:4px;padding:0.5rem' .
                ' 0.75rem;font-size:0.88rem;color:#1b5e20;font-weight:600">' .
                ' &#10003; Pathway Complete — well done! </div> ';
        }
        echo ' </div> </div> ';

        if ($viewuserid === (int)$USER->id) {
            echo ' <details class="tp-help-box"> <summary>&#9432; How to use your training' .
                ' pathway</summary> <div class="tp-help-box-body">' .
                ' <p class="tp-help-intro">Your training pathway is a structured learning journey set up' .
                ' by your manager. It is divided into <strong>Stages</strong>' .
                ' (phases or milestones) which each contain <strong>Tasks</strong>' .
                ' — individual actions for you to complete. Work through each stage in order to build' .
                ' your skills and track your progress.</p> <ul class="tp-help-steps">' .
                ' <li class="tp-help-step"><span class="tp-help-step-num">1</span><span><strong>Click on a' .
                ' stage</strong> in the timeline below to expand it and see the tasks inside.</span></li>' .
                ' <li class="tp-help-step"><span class="tp-help-step-num">2</span><span><strong>Complete' .
                ' tasks</strong> as you work through them — click <em>Mark Complete</em>' .
                ' on each task once done. Your overall progress bar updates automatically.</span></li>' .
                ' <li class="tp-help-step"><span class="tp-help-step-num">3</span><span><strong>Open' .
                ' linked resources</strong> — tasks with a course, video, or document attached will show' .
                ' an <em>Open Course</em> or <em>Open Resource</em>' .
                ' button. Click it to access the content directly.</span></li>' .
                ' <li class="tp-help-step"><span class="tp-help-step-num">4</span><span><strong>Sign-Off' .
                ' tasks</strong> require your manager to approve. When you are ready, let your manager' .
                ' know — they can sign it off from their view of your pathway. You will see it update to' .
                ' <em>Signed Off</em> once approved.</span></li> </ul>' . ' <div class="tp-help-tip"><span' .
                ' class="tp-help-tip-icon">&#128161;</span><span><strong>Required vs. Optional:</strong>' .
                ' Tasks labelled <em>Required</em>' .
                ' must be completed to finish the pathway and reach 100%. <em>Optional</em>' .
                ' tasks are shown for your benefit but do not affect your completion' .
                ' percentage.</span></div> </div> </details> ';
        }
        echo ' ';

        if (empty($stages)) {
            echo ' <div class="tp-empty-state"><p>This pathway has no stages configured yet.</p></div> ';
        } else {
            echo ' <ul class="tp-timeline"> ';

            foreach ($stages as $stageidx => $stage) {
                $taskarr    = array_values((array)$stage->tasks);
                $stagestatus = local_trainingpathways_stage_status($taskarr, $progressmap);
                $islast     = ($stageidx === count($stages) - 1);
                $domid      = 'tp-stage-' . $stage->id;
                $taskcount  = count($taskarr);
                $donecount  = 0;
                foreach ($taskarr as $t) {
                    if (isset($progressmap[$t->id]) && $progressmap[$t->id]->status === 'complete') {
                        $donecount++;
                    }
                }

                $iconhtml = match ($stagestatus) {
                    'complete'   => '&#10003;',
                    'inprogress' => '&#9654;',
                    default      => (string)($stageidx + 1),
                };
                $badgeclass = 'tp-badge-' . $stagestatus;
                $badgelabel = match ($stagestatus) {
                    'complete'   => get_string('stage_complete', 'local_trainingpathways'),
                    'inprogress' => get_string('stage_inprogress', 'local_trainingpathways'),
                    default      => get_string('stage_notstarted', 'local_trainingpathways'),
                };

                echo ' <li class="tp-stage"> ';

                if (!$islast) {
                    echo '<div class="tp-stage-connector"></div>';
                }
                echo ' <div class="tp-stage-header" onclick="tpToggleStage(\'' . $domid .
                    '\')"> <div class="tp-stage-icon ' . $stagestatus . '">' . $iconhtml .
                    '</div> <div class="tp-stage-body"> <div class="tp-stage-name">' . s($stage->name) . '</div> ';

                if ($stage->description) {
                    echo ' <div class="tp-stage-meta">' . s($stage->description) . '</div> ';
                }
                echo ' <div class="tp-stage-meta">' . $donecount . '/' . $taskcount .
                    ' tasks complete</div> </div> <span class="tp-stage-badge ' . $badgeclass . '">' . $badgelabel .
                    '</span> <span id="' . $domid .
                    '-arrow" style="color:#6c757d;font-size:0.8rem;flex-shrink:0">&#9654;</span> </div> ';

                if (!empty($taskarr)) {
                    echo ' <ul class="tp-tasks" id="' . $domid . '-tasks"> ';

                    foreach ($taskarr as $task) {
                        $sequencereasons = $task->courseid && in_array($task->tasktype, ['course', 'quiz'], true)
                        ? \local_trainingpathways\sequence_service::blockers($viewuserid, (int)$task->courseid) : [];
                        $prec   = $progressmap[$task->id] ?? null;
                        $tstatus = $prec ? $prec->status : 'notstarted';
                        $isdone = ($tstatus === 'complete');
                        $issignoff = ($task->tasktype === 'signoff');
                        $icon   = local_trainingpathways_task_icon($task->tasktype);
                        $viewurl = ($task->tasktype === 'course' || $task->tasktype === 'quiz') && $task->courseid
                        ? new moodle_url('/course/view.php', ['id' => $task->courseid]) : null;
                        $resurl = ($task->resourceurl && in_array($task->tasktype, ['video', 'document']))
                        ? $task->resourceurl : null;
                        $actionurl = new moodle_url(
                            '/local/trainingpathways/view.php',
                            array_filter(['userid' => ($viewuserid !== (int)$USER->id) ? $viewuserid : 0])
                        );

                        echo ' <li class="tp-task-row"> <span class="tp-task-icon">' . $icon .
                            '</span> <div style="flex:1;min-width:0"> <div class="tp-task-name ' . ($isdone ? 'complete' : '') .
                            '"> ' . s($task->name) . ' </div> ';

                        if ($task->description) {
                                    echo ' <div class="tp-task-desc">' . s($task->description) . '</div> ';
                        }
                        echo ' </div> ';

                        if ($task->required) {
                                echo ' <span class="tp-task-badge-required">Required</span> ';
                        } else {
                            echo ' <span class="tp-task-badge-optional">Optional</span> ';
                        }
                        echo ' <div class="tp-task-actions"> ';

                        if ($sequencereasons) {
                            echo ' <span class="tp-btn-sm">' . get_string('sequencelockedlabel', 'local_trainingpathways') .
                                '</span> <p class="small text-muted">' . s(implode('; ', $sequencereasons)) . '</p> ';
                        } else if ($viewurl) {
                            echo ' <a href="' . $viewurl->out() . '" class="tp-btn-sm primary" target="_blank"> ' .
                                get_string('task_open_course', 'local_trainingpathways') . ' </a> ';
                        }
                        echo ' ';

                        if ($resurl) {
                            echo ' <a href="' . s($resurl) . '" class="tp-btn-sm primary" target="_blank"> ' .
                                get_string('task_open_resource', 'local_trainingpathways') . ' </a> ';
                        }
                        echo ' ';

                        if ($issignoff) {
                            echo ' ';

                            if ($isdone) {
                                echo ' <span class="tp-btn-sm success" style="cursor:default">&#10003; ' .
                                    get_string('task_signed_off', 'local_trainingpathways') . '</span> ';
                            } else if (
                                $cansignoff && $viewuserid !== (int)$USER->id
                                && $currentassignment->status === 'active'
                            ) {
                                echo ' <form method="post" action="' . $actionurl->out() .
                                    '" style="display:inline"> <input type="hidden" name="sesskey"      value="' . sesskey() .
                                    '"> <input type="hidden" name="assignmentid" value="' . $currentassignment->id .
                                    '"> <input type="hidden" name="taskid"       value="' . $task->id .
                                    '"> <input type="hidden" name="status"       value="complete">' .
                                    ' <button type="submit" class="tp-btn-sm success">&#9997; Sign Off</button> </form> ';
                            } else {
                                echo ' <span class="tp-btn-sm" style="cursor:default;color:#6c757d"> ' .
                                    get_string('task_awaiting_signoff', 'local_trainingpathways') . ' </span> ';
                            }
                            echo ' ';
                        } else if (
                            !in_array($task->tasktype, ['course', 'quiz'], true)
                            && $currentassignment->status === 'active'
                            && ($viewuserid === (int)$USER->id || $cansignoff)
                        ) {
                            echo ' <form method="post" action="' . $actionurl->out() .
                                '" style="display:inline"> <input type="hidden" name="sesskey"      value="' . sesskey() .
                                '"> <input type="hidden" name="assignmentid" value="' . $currentassignment->id .
                                '"> <input type="hidden" name="taskid"       value="' . $task->id .
                                '"> <input type="hidden" name="status"       value="' . ($isdone ? 'notstarted' : 'complete') .
                                '"> <button type="submit" class="tp-btn-sm ' . ($isdone ? '' : 'success') . '"> ' .
                                get_string($isdone ? 'task_mark_incomplete' : 'task_mark_complete', 'local_trainingpathways') .
                                ' </button> </form> ';
                        }
                        echo ' </div> </li> ';
                    }
                    echo ' </ul> ';
                }
                echo ' </li> ';
            }
            echo ' </ul> ';
        }
        echo ' ';
    }
}
echo ' </div> <script>';
echo <<<'JS'

function tpToggleStage(domId) {
    var tasks = document.getElementById(domId + '-tasks');
    var arrow = document.getElementById(domId + '-arrow');
    if (!tasks) return;
    var isOpen = tasks.classList.contains('open');
    if (isOpen) {
        tasks.classList.remove('open');
        if (arrow) arrow.innerHTML = '&#9654;';
    } else {
        tasks.classList.add('open');
        if (arrow) arrow.innerHTML = '&#9660;';
    }
}
// Auto-open in-progress stages.
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.tp-stage-icon.inprogress').forEach(function (icon) {
        var hdr = icon.closest('.tp-stage-header');
        if (hdr) hdr.click();
    });
    // Also open first not-started stage if no in-progress stage found.
    var anyOpen = document.querySelector('.tp-tasks.open');
    if (!anyOpen) {
        var first = document.querySelector('.tp-stage-icon.notstarted');
        if (first) {
            var hdr = first.closest('.tp-stage-header');
            if (hdr) hdr.click();
        }
    }
});

JS;
echo '</script> ' . $OUTPUT->footer();
