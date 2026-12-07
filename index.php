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
 * Training Pathways entry point; redirects to the page that suits the user.
 *
 * @package    local_trainingpathways
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();
$context = context_system::instance();

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/trainingpathways/'));
$PAGE->set_pagelayout('standard');

if (has_capability('local/trainingpathways:manage', $context)) {
    redirect(new moodle_url('/local/trainingpathways/manage.php'));
} else if (
    has_capability('local/trainingpathways:viewall', $context) ||
        \local_trainingpathways\local\audience::current(0)->oversees()
) {
    redirect(new moodle_url('/local/trainingpathways/dashboard.php'));
} else {
    redirect(new moodle_url('/local/trainingpathways/view.php'));
}
