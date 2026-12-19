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

$clients = (bool)\local_trainingpathways\local\audience::clients();
$cards = [];
foreach ($pathways as $pw) {
    $actionparams = ['pathwayid' => $pw->id, 'sesskey' => sesskey()];
    $cards[] = [
        'name' => format_string($pw->name),
        'description' => (string)$pw->description,
        'colour' => local_trainingpathways_colour_name($pw->colour),
        'showclient' => $clients,
        'clientname' => $clients ? \local_trainingpathways\local\audience::client_name((int)$pw->clientid) : '',
        'ownclient' => !empty($pw->clientid),
        'archived' => (bool)$showarchive,
        'stats' => get_string('manage_card_stats', 'local_trainingpathways', (object)[
            'stages' => (int)$pw->stagecount,
            'tasks' => (int)$pw->taskcount,
            'assignments' => (int)$pw->assigncount,
        ]),
        'editurl' => (new moodle_url('/local/trainingpathways/pathway_edit.php', ['id' => $pw->id]))->out(false),
        'assignurl' => (new moodle_url('/local/trainingpathways/assign.php', ['pathwayid' => $pw->id]))->out(false),
        'archiveurl' => (new moodle_url(
            '/local/trainingpathways/manage.php',
            ['action' => $showarchive ? 'unarchive' : 'archive'] + $actionparams
        ))->out(false),
        'deleteurl' => (new moodle_url('/local/trainingpathways/manage.php', ['action' => 'delete'] + $actionparams))->out(false),
    ];
}

$templatecontext = [
    'tabs' => local_trainingpathways_header_html('manage'),
    'clientfilter' => \local_trainingpathways\local\audience::filter_selector(
        new moodle_url('/local/trainingpathways/manage.php', $showarchive ? ['archived' => 1] : [])
    ),
    'archived' => (bool)$showarchive,
    'activeurl' => (new moodle_url('/local/trainingpathways/manage.php'))->out(false),
    'archivedurl' => (new moodle_url('/local/trainingpathways/manage.php', ['archived' => 1]))->out(false),
    'createurl' => (new moodle_url('/local/trainingpathways/pathway_edit.php'))->out(false),
    'help' => local_trainingpathways_help_context('manage', 4, true),
    'pathways' => $cards,
    'haspathways' => !empty($cards),
];

$PAGE->requires->js_call_amd('local_trainingpathways/confirm', 'init');
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_trainingpathways/manage', $templatecontext);
echo $OUTPUT->footer();
