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
 * Assign training pathways to employees and manage current assignments.
 *
 * @package    local_trainingpathways
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();
$context = context_system::instance();
require_capability('local/trainingpathways:assign', $context);

$pathwayid  = optional_param('pathwayid', 0, PARAM_INT);
$revokeid   = optional_param('revoke', 0, PARAM_INT);
$filterpath = optional_param('filter_pathway', 0, PARAM_INT);
$clientparam = optional_param('client', -1, PARAM_INT);
if ($clientparam >= 0) {
    \local_trainingpathways\local\audience::current_filter($clientparam);
}
// Who may be given a pathway: everyone (viewall), or the assigner's own team. Access checks ignore the client filter.
$audience = \local_trainingpathways\local\audience::current();
$accessaudience = \local_trainingpathways\local\audience::current(0);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/trainingpathways/assign.php'));
$PAGE->set_title(get_string('page_assign', 'local_trainingpathways'));
$PAGE->set_pagelayout('standard');

// Revoke assignment.
if ($revokeid) {
    require_sesskey();
    $asgn = $DB->get_record('local_trainingpathways_assignments', ['id' => $revokeid]);
    if ($asgn && !$accessaudience->contains_user((int)$asgn->userid)) {
        throw new required_capability_exception($context, 'local/trainingpathways:viewall', 'nopermissions', '');
    }
    if ($asgn) {
        \local_trainingpathways\progress_service::revoke($revokeid);
    }
    redirect(
        new moodle_url('/local/trainingpathways/assign.php'),
        get_string('assignment_revoked', 'local_trainingpathways'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// Handle form submission.
$notice = '';
if (data_submitted()) {
    require_sesskey();
    $pid        = required_param('pathwayid', PARAM_INT);
    $assignpathway = $DB->get_record('local_trainingpathways_pathways', ['id' => $pid, 'status' => 'active'], '*', MUST_EXIST);
    $userids    = optional_param_array('userids', [], PARAM_INT);
    $targetdate = optional_param('targetdate', '', PARAM_TEXT);
    $now        = time();
    $tdts       = $targetdate ? strtotime($targetdate) : null;

    if (empty($userids)) {
        $notice = get_string('no_users_selected', 'local_trainingpathways');
    } else {
        $skipped = 0;
        $refused = 0;
        foreach ($userids as $uid) {
            $uid = (int)$uid;
            if (!$uid) {
                continue;
            }
            $DB->get_record('user', ['id' => $uid, 'deleted' => 0, 'suspended' => 0], '*', MUST_EXIST);
            // Only people in the assigner's audience, and a client's own pathway only to that client's learners.
            if (
                !$accessaudience->contains_user($uid) ||
                    !\local_trainingpathways\local\audience::pathway_fits_user((int)$assignpathway->clientid, $uid)
            ) {
                $refused++;
                continue;
            }
            // Check for existing active assignment.
            $active = ['pathwayid' => $pid, 'userid' => $uid, 'status' => 'active'];
            if ($DB->record_exists('local_trainingpathways_assignments', $active)) {
                $skipped++;
                continue;
            }
            \local_trainingpathways\progress_service::allocate($pid, $uid, $tdts ?: null);
        }
        $msg = get_string('assigned_ok', 'local_trainingpathways');
        if ($skipped) {
            $msg .= ' ' . get_string('already_assigned', 'local_trainingpathways');
        }
        if ($refused) {
            $msg .= ' ' . get_string('assign_refused', 'local_trainingpathways', $refused);
        }
        redirect(
            new moodle_url('/local/trainingpathways/assign.php', ['pathwayid' => $pid]),
            $msg,
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

// Load data.
[$pwsql, $pwparams] = $audience->pathway_condition('p');
$pathways = $DB->get_records_sql("SELECT p.* FROM {local_trainingpathways_pathways} p WHERE p.status = :status AND $pwsql
                                 ORDER BY p.name ASC", ['status' => 'active'] + $pwparams);

// Current assignments (filtered if pathway selected), only for people in the audience.
[$assignwhere, $assignparams] = $audience->user_condition('a.userid');
if ($filterpath) {
    $assignwhere .= ' AND a.pathwayid = :fpid';
    $assignparams['fpid'] = $filterpath;
}
$assignments = $DB->get_records_sql(
    "SELECT a.*, p.name AS pathwayname, p.colour AS pathwaycolour,
            " . $DB->sql_concat('u.firstname', "' '", 'u.lastname') . " AS fullname,
            u.email
       FROM {local_trainingpathways_assignments} a
       JOIN {local_trainingpathways_pathways} p ON p.id = a.pathwayid
       JOIN {user} u              ON u.id = a.userid
      WHERE $assignwhere
      ORDER BY a.timeassigned DESC",
    $assignparams
);

// All site users for the multi-select (students/other roles).
[$usersql, $userparams] = $audience->user_condition('u.id');
$siteusers = $DB->get_records_sql(
    "SELECT u.id, " . $DB->sql_concat('u.firstname', "' '", 'u.lastname') . " AS fullname, u.email
       FROM {user} u
      WHERE u.deleted = 0 AND u.suspended = 0 AND u.confirmed = 1 AND u.id != :guestid AND $usersql
      ORDER BY u.lastname ASC, u.firstname ASC",
    ['guestid' => $CFG->siteguest ?? 1] + $userparams
);

$strdate = get_string('strftimedate', 'core_langconfig');
$pathwayoptions = [];
foreach ($pathways as $pw) {
    $pathwayoptions[] = [
        'id' => $pw->id,
        'name' => format_string($pw->name),
        'client' => $pw->clientid ? \local_trainingpathways\local\audience::client_name((int)$pw->clientid) : '',
        'selected' => ((int)$pathwayid === (int)$pw->id),
        'filtered' => ((int)$filterpath === (int)$pw->id),
    ];
}
$users = [];
foreach ($siteusers as $u) {
    $users[] = ['id' => $u->id, 'fullname' => $u->fullname, 'email' => $u->email];
}
$rows = [];
foreach ($assignments as $a) {
    $prog = local_trainingpathways_assignment_progress($a->id);
    $rows[] = [
        'fullname' => $a->fullname,
        'email' => $a->email,
        'pathwayname' => format_string($a->pathwayname),
        'colour' => local_trainingpathways_colour_name($a->pathwaycolour),
        'assigned' => userdate($a->timeassigned, $strdate),
        'target' => $a->targetdate ? userdate($a->targetdate, $strdate) : '',
        'overdue' => $a->targetdate && $a->targetdate < time() && $prog['percent'] < 100,
        'percent' => $prog['percent'],
        'viewurl' => (new moodle_url(
            '/local/trainingpathways/view.php',
            ['userid' => $a->userid, 'assignmentid' => $a->id]
        ))->out(false),
        'revokeurl' => (new moodle_url(
            '/local/trainingpathways/assign.php',
            ['revoke' => $a->id, 'sesskey' => sesskey()]
        ))->out(false),
    ];
}

$scopenote = '';
$clientfilter = '';
if ($audience->mode() === \local_trainingpathways\local\audience::ALL) {
    $clientfilter = \local_trainingpathways\local\audience::filter_selector(new moodle_url('/local/trainingpathways/assign.php'));
} else if ($audience->mode() === \local_trainingpathways\local\audience::TEAM) {
    $scopenote = get_string('team_scope_note', 'local_trainingpathways');
}

$templatecontext = [
    'tabs' => local_trainingpathways_header_html('assign'),
    'clientfilter' => $clientfilter,
    'scopenote' => $scopenote,
    'help' => local_trainingpathways_help_context('assign', 4, true),
    'notice' => $notice,
    'actionurl' => (new moodle_url('/local/trainingpathways/assign.php'))->out(false),
    'sesskey' => sesskey(),
    'pathways' => $pathwayoptions,
    'users' => $users,
    'assignments' => $rows,
    'hasassignments' => !empty($rows),
    'assignmentcount' => count($rows),
];

$PAGE->requires->js_call_amd('local_trainingpathways/confirm', 'init');
$PAGE->requires->js_call_amd('local_trainingpathways/assign', 'init');
$PAGE->requires->js_call_amd('local_trainingpathways/filters', 'init');
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_trainingpathways/assign', $templatecontext);
echo $OUTPUT->footer();
