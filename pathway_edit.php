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
 * Create or edit a training pathway with its stages and tasks.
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

// Task fields are posted as name[stageindex_taskindex] so optional_param_array() can clean them,
// then grouped per stage.
$poststagenames  = optional_param_array('stage_name', [], PARAM_TEXT);
$poststagedescs  = optional_param_array('stage_desc', [], PARAM_TEXT);
$posttasknames   = local_trainingpathways_group_tasks(optional_param_array('task_name', [], PARAM_TEXT));
$posttaskdescs   = local_trainingpathways_group_tasks(optional_param_array('task_desc', [], PARAM_TEXT));
$posttasktypes   = local_trainingpathways_group_tasks(optional_param_array('task_type', [], PARAM_ALPHA));
$posttaskcourses = local_trainingpathways_group_tasks(optional_param_array('task_course', [], PARAM_INT));
$posttaskurls    = local_trainingpathways_group_tasks(optional_param_array('task_url', [], PARAM_URL));
$posttaskreqs    = local_trainingpathways_group_tasks(optional_param_array('task_required', [], PARAM_BOOL));

$pathwayid = optional_param('id', 0, PARAM_INT);
if ($pathwayid && $DB->record_exists('local_trainingpathways_assignments', ['pathwayid' => $pathwayid])) {
    // A pathway with learner history is locked: go back to the list with an explanation instead of an error page.
    redirect(
        new moodle_url('/local/trainingpathways/manage.php'),
        get_string('allocatedpathwaylocked', 'local_trainingpathways'),
        null,
        \core\output\notification::NOTIFY_WARNING
    );
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/trainingpathways/pathway_edit.php', $pathwayid ? ['id' => $pathwayid] : []));
$PAGE->set_pagelayout('standard');

// Load existing or create scaffold.
if ($pathwayid) {
    $pathway = $DB->get_record('local_trainingpathways_pathways', ['id' => $pathwayid], '*', MUST_EXIST);
    $stages  = local_trainingpathways_get_pathway_structure($pathwayid);
    $PAGE->set_title(get_string('edit_pathway', 'local_trainingpathways') . ': ' . $pathway->name);
} else {
    $pathway         = new stdClass();
    $pathway->id     = 0;
    $pathway->name   = '';
    $pathway->description = '';
    $pathway->colour = 'blue';
    $pathway->clientid = \local_trainingpathways\local\audience::current_filter();
    $stages = [];
    $PAGE->set_title(get_string('page_new_pathway', 'local_trainingpathways'));
}

// All Moodle courses for course-type task dropdown.
$allcourses = $DB->get_records_menu('course', null, 'fullname ASC', 'id, fullname');
unset($allcourses[SITEID]); // Remove site course.

$tasktypes = [
    'course'   => get_string('tasktype_course', 'local_trainingpathways'),
    'quiz'     => get_string('tasktype_quiz', 'local_trainingpathways'),
    'video'    => get_string('tasktype_video', 'local_trainingpathways'),
    'document' => get_string('tasktype_document', 'local_trainingpathways'),
    'signoff'  => get_string('tasktype_signoff', 'local_trainingpathways'),
    'task'     => get_string('tasktype_task', 'local_trainingpathways'),
];

// Handle form submission.
if (data_submitted()) {
    require_sesskey();

    $name        = required_param('pathway_name', PARAM_TEXT);
    $description = optional_param('pathway_description', '', PARAM_TEXT);
    $colour      = optional_param('pathway_colour', 'blue', PARAM_ALPHA);
    $sequential  = optional_param('pathway_sequential', 0, PARAM_INT);
    if (!in_array($sequential, [0, 1, 2], true)) {
        throw new invalid_parameter_exception('Invalid course progression mode');
    }
    // Shared (0) or one client's own pathway. Kept as-is when there are no Client portal clients.
    $clientid = \local_trainingpathways\local\audience::clients()
        ? optional_param('pathway_clientid', 0, PARAM_INT)
        : (int)($pathway->clientid ?? 0);
    if ($clientid && !\local_trainingpathways\local\audience::client_exists($clientid)) {
        throw new invalid_parameter_exception('Unknown client');
    }
    $now         = time();
    $releasedates = optional_param_array('stage_releaseat', [], PARAM_TEXT);
    $releasedays = optional_param_array('stage_delaydays', [], PARAM_INT);
    $releaseanchors = optional_param_array('stage_delayfrom', [], PARAM_ALPHA);
    $releaserules = [];
    foreach ($poststagenames as $index => $stagename) {
        $releaserules[$index] = \local_trainingpathways\stage_release::validate(
            $releasedates[$index] ?? '',
            $releasedays[$index] ?? 0,
            $releaseanchors[$index] ?? 'allocation'
        );
    }
    $transaction = $DB->start_delegated_transaction();

    if ($pathwayid) {
        $DB->update_record(
            'local_trainingpathways_pathways',
            (object)[
                'id'           => $pathwayid,
                'name'         => $name,
                'description'  => $description,
                'sequential'   => $sequential,
                'colour'       => $colour,
                'clientid'     => $clientid,
                'timemodified' => $now,
            ]
        );
    } else {
        $pathwayid = $DB->insert_record(
            'local_trainingpathways_pathways',
            (object)[
                'name'         => $name,
                'description'  => $description,
                'colour'       => $colour,
                'status'       => 'active',
                'sequential'   => $sequential,
                'sortorder'    => 0,
                'timecreated'  => $now,
                'timemodified' => $now,
                'createdby'    => $USER->id,
                'clientid'     => $clientid,
            ]
        );
    }

    // Stages: delete all existing and re-insert from POST (simplest reliable approach).
    $existingstages = $DB->get_records('local_trainingpathways_stages', ['pathwayid' => $pathwayid], '', 'id');
    foreach ($existingstages as $es) {
        $DB->delete_records('local_trainingpathways_tasks', ['stageid' => $es->id]);
    }
    $DB->delete_records('local_trainingpathways_stages', ['pathwayid' => $pathwayid]);

    $stagenames = $poststagenames;
    $stagedescs = $poststagedescs;
    $sortorder = 0;

    foreach ($stagenames as $sidx => $sname) {
        $sname = clean_param($sname, PARAM_TEXT);
        if ($sname === '') {
            continue;
        }

        $stageid = $DB->insert_record(
            'local_trainingpathways_stages',
            (object)[
                'pathwayid'   => $pathwayid,
                'name'        => $sname,
                'description' => clean_param($stagedescs[$sidx] ?? '', PARAM_TEXT),
                'releaseat'   => $releaserules[$sidx]['releaseat'],
                'delaydays'   => $releaserules[$sidx]['delaydays'],
                'delayfrom'   => $releaserules[$sidx]['delayfrom'],
                'sortorder'   => $sortorder++,
                'timecreated' => $now,
            ]
        );
        $tasksort = 0;

        $tasknames  = $posttasknames[$sidx] ?? [];
        $taskdescs  = $posttaskdescs[$sidx] ?? [];
        $tasktypes2 = $posttasktypes[$sidx] ?? [];
        $taskcourse = $posttaskcourses[$sidx] ?? [];
        $taskurl    = $posttaskurls[$sidx] ?? [];
        $taskreq    = $posttaskreqs[$sidx] ?? [];

        foreach ($tasknames as $tidx => $tname) {
            $tname = clean_param($tname, PARAM_TEXT);
            if ($tname === '') {
                continue;
            }
            $ttype = clean_param($tasktypes2[$tidx] ?? 'task', PARAM_ALPHA);
            if (!array_key_exists($ttype, $tasktypes)) {
                $ttype = 'task';
            }
            $tcourseid = (int)($taskcourse[$tidx] ?? 0);
            $turl      = clean_param($taskurl[$tidx] ?? '', PARAM_URL);
            $trequired = !empty($taskreq[$tidx]) ? 1 : 0;
            if ($tcourseid > 0 && !$DB->record_exists('course', ['id' => $tcourseid])) {
                $tcourseid = 0;
            }

            $DB->insert_record(
                'local_trainingpathways_tasks',
                (object)[
                    'stageid'     => $stageid,
                    'name'        => $tname,
                    'description' => clean_param($taskdescs[$tidx] ?? '', PARAM_TEXT),
                    'tasktype'    => $ttype,
                    'courseid'    => $tcourseid > 0 ? $tcourseid : null,
                    'resourceurl' => $turl ?: null,
                    'required'    => $trequired,
                    'sortorder'   => $tasksort++,
                    'timecreated' => $now,
                ]
            );
        }
    }

    $transaction->allow_commit();
    redirect(
        new moodle_url('/local/trainingpathways/manage.php'),
        get_string('pathway_saved', 'local_trainingpathways'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$c = 'local_trainingpathways';

$stagectx = [];
foreach (array_values($stages) as $si => $stage) {
    $tasks = [];
    foreach (array_values($stage->tasks) as $ti => $task) {
        $tasks[] = local_trainingpathways_editor_task_context((string)$si, (string)$ti, $task, $tasktypes, $allcourses);
    }
    $stagectx[] = [
        'si' => $si,
        'name' => $stage->name,
        'description' => $stage->description,
        'releasefields' => \local_trainingpathways\stage_release::fields((string)$si, $stage),
        'tasks' => $tasks,
        'nexttask' => count($tasks),
    ];
}

$colourctx = [];
foreach (array_keys(local_trainingpathways_colours()) as $colourname) {
    $colourctx[] = [
        'name' => $colourname,
        'label' => get_string('colour_' . $colourname, $c),
        'selected' => local_trainingpathways_colour_name($pathway->colour) === $colourname,
    ];
}
$sequenceoptions = [];
foreach ([0 => 'sequenceoff', 1 => 'sequencecompleted', 2 => 'sequencesubmitted'] as $value => $key) {
    $sequenceoptions[] = [
        'value' => $value,
        'label' => get_string($key, $c),
        'selected' => (int)($pathway->sequential ?? 0) === $value,
    ];
}
$clientoptions = [];
if (\local_trainingpathways\local\audience::clients()) {
    foreach (\local_trainingpathways\local\audience::client_options() as $value => $label) {
        $clientoptions[] = ['value' => $value, 'label' => $label, 'selected' => (int)($pathway->clientid ?? 0) === (int)$value];
    }
}

$help = local_trainingpathways_help_context('editor', 4, true);
$help['gridtitle'] = get_string('help_editor_types', $c);
$help['grid'] = [];
foreach (array_keys($tasktypes) as $type) {
    $help['grid'][] = ['title' => $tasktypes[$type], 'text' => get_string('help_editor_type_' . $type, $c)];
}
$help['sections'] = [
    ['title' => get_string('help_editor_benchmarks_title', $c), 'html' => get_string('help_editor_benchmarks', $c)],
    ['title' => get_string('help_editor_compare_title', $c), 'html' => get_string('help_editor_compare', $c)],
];

$templatecontext = [
    'tabs' => local_trainingpathways_header_html('manage'),
    'manageurl' => (new moodle_url('/local/trainingpathways/manage.php'))->out(false),
    'title' => $pathway->id ? format_string($pathway->name) : get_string('page_new_pathway', $c),
    'help' => $help,
    'actionurl' => (new moodle_url(
        '/local/trainingpathways/pathway_edit.php',
        $pathway->id ? ['id' => $pathway->id] : []
    ))->out(false),
    'sesskey' => sesskey(),
    'name' => $pathway->name,
    'description' => $pathway->description,
    'sequenceoptions' => $sequenceoptions,
    'clientoptions' => $clientoptions,
    'hasclients' => !empty($clientoptions),
    'colours' => $colourctx,
    'colour' => local_trainingpathways_colour_name($pathway->colour),
    'stages' => $stagectx,
    'hasstages' => !empty($stagectx),
    'nextstage' => count($stagectx),
    'stageprototype' => [
        'si' => '__si__',
        'name' => '',
        'description' => '',
        'releasefields' => \local_trainingpathways\stage_release::fields('__si__'),
        'tasks' => [],
        'nexttask' => 0,
    ],
    'taskprototype' => local_trainingpathways_editor_task_context('__si__', '__ti__', null, $tasktypes, $allcourses),
];

$PAGE->requires->js_call_amd('local_trainingpathways/editor', 'init');
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_trainingpathways/pathway_edit', $templatecontext);
echo $OUTPUT->footer();
