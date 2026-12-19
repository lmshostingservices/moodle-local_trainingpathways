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
 * My Training Pathway page: open and close stages, and mark tasks without a page reload.
 *
 * @module     local_trainingpathways/pathways
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import {getString, getStrings} from 'core/str';

/**
 * Open or close a stage.
 *
 * @param {HTMLElement} header The stage header button.
 * @param {boolean} open Whether to open it.
 */
const setStageOpen = (header, open) => {
    const tasks = document.getElementById(header.getAttribute('aria-controls'));
    header.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (tasks) {
        tasks.classList.toggle('open', open);
    }
};

/**
 * Update a stage's icon, badge and counts from the task rows on the page.
 *
 * @param {HTMLElement} stageEl The stage list item.
 * @param {Object} labels Status labels.
 */
const updateStage = (stageEl, labels) => {
    const rows = stageEl.querySelectorAll('.tp-task-row');
    if (!rows.length) {
        return;
    }
    let required = 0;
    let requireddone = 0;
    rows.forEach((row) => {
        const done = row.querySelector('.tp-task-name.complete') !== null;
        if (row.dataset.required === '1') {
            required++;
            if (done) {
                requireddone++;
            }
        }
    });
    let status = 'notstarted';
    if (required > 0 && requireddone === required) {
        status = 'complete';
    } else if (requireddone > 0) {
        status = 'inprogress';
    }
    const icon = stageEl.querySelector('.tp-stage-icon');
    if (icon) {
        icon.className = 'tp-stage-icon ' + status;
        if (status === 'complete') {
            icon.textContent = '\u2713';
        } else if (status === 'inprogress') {
            icon.textContent = '\u25B6';
        } else {
            icon.textContent = icon.dataset.number;
        }
    }
    const badge = stageEl.querySelector('.tp-stage-badge');
    if (badge) {
        badge.className = 'tp-stage-badge tp-badge-' + status;
        badge.textContent = labels[status];
    }
};

/**
 * Send the change to the server and update the page.
 *
 * @param {HTMLFormElement} form The task form.
 * @param {Object} labels Strings used on the page.
 */
const markTask = (form, labels) => {
    const btn = form.querySelector('button[type="submit"]');
    const statusInput = form.querySelector('[name="status"]');
    const status = statusInput.value;
    if (btn) {
        btn.disabled = true;
    }
    Ajax.call([{
        methodname: 'local_trainingpathways_mark_task',
        args: {
            assignmentid: parseInt(form.querySelector('[name="assignmentid"]').value, 10),
            taskid: parseInt(form.querySelector('[name="taskid"]').value, 10),
            status: status,
        },
    }])[0].then((progress) => {
        const done = status === 'complete';
        const row = form.closest('.tp-task-row');
        const name = row ? row.querySelector('.tp-task-name') : null;
        if (name) {
            name.classList.toggle('complete', done);
        }
        statusInput.value = done ? 'notstarted' : 'complete';
        if (btn) {
            btn.classList.toggle('success', !done);
            btn.textContent = done ? labels.markincomplete : labels.markcomplete;
            btn.disabled = false;
        }
        const bar = document.querySelector('.tp-progress-bar');
        if (bar) {
            bar.style.width = progress.percent + '%';
        }
        const pct = document.querySelector('.tp-progress-percent');
        if (pct) {
            pct.textContent = progress.percent + '%';
        }
        const stageEl = form.closest('.tp-stage');
        if (stageEl) {
            updateStage(stageEl, labels);
        }
        return getString('tasks_done_count', 'local_trainingpathways', progress);
    }).then((text) => {
        const count = document.querySelector('.tp-progress-count');
        if (count) {
            count.textContent = text;
        }
        return text;
    }).catch((error) => {
        if (btn) {
            btn.disabled = false;
        }
        Notification.exception(error);
    });
};

/**
 * Set up the page.
 */
export const init = () => {
    const headers = document.querySelectorAll('[data-action="tp-toggle-stage"]');
    headers.forEach((header) => {
        header.addEventListener('click', () => {
            setStageOpen(header, header.getAttribute('aria-expanded') !== 'true');
        });
    });

    // Open the stages in progress, or else the first stage not started.
    let opened = false;
    headers.forEach((header) => {
        if (header.querySelector('.tp-stage-icon.inprogress')) {
            setStageOpen(header, true);
            opened = true;
        }
    });
    if (!opened) {
        const first = document.querySelector('.tp-stage-icon.notstarted');
        if (first) {
            setStageOpen(first.closest('[data-action="tp-toggle-stage"]'), true);
        }
    }

    const forms = document.querySelectorAll('form[data-tp-task]');
    if (!forms.length) {
        return;
    }
    getStrings([
        {key: 'task_mark_complete', component: 'local_trainingpathways'},
        {key: 'task_mark_incomplete', component: 'local_trainingpathways'},
        {key: 'stage_complete', component: 'local_trainingpathways'},
        {key: 'stage_inprogress', component: 'local_trainingpathways'},
        {key: 'stage_notstarted', component: 'local_trainingpathways'},
    ]).then((strings) => {
        const labels = {
            markcomplete: strings[0],
            markincomplete: strings[1],
            complete: strings[2],
            inprogress: strings[3],
            notstarted: strings[4],
        };
        forms.forEach((form) => {
            form.addEventListener('submit', (e) => {
                e.preventDefault();
                markTask(form, labels);
            });
        });
        return labels;
    }).catch(Notification.exception);
};
