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
 * Pathway editor: colour picker, add and remove stages and tasks, and show the right field for each task type.
 *
 * New stages and tasks are copied from the server-rendered prototypes in <template> elements
 * (templates/editor_stage.mustache and templates/editor_task.mustache) with their placeholder indexes replaced.
 *
 * @module     local_trainingpathways/editor
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import {getString} from 'core/str';

/**
 * Copy a prototype, replacing its placeholders.
 *
 * @param {string} id Template element id.
 * @param {Object} replacements Placeholder => value.
 * @return {HTMLElement|null}
 */
const fromPrototype = (id, replacements) => {
    const proto = document.getElementById(id);
    if (!proto) {
        return null;
    }
    let html = proto.innerHTML;
    Object.keys(replacements).forEach((key) => {
        html = html.split(key).join(String(replacements[key]));
    });
    const wrap = document.createElement('div');
    wrap.innerHTML = html.trim();
    return wrap.firstElementChild;
};

/**
 * Ask, then remove an element.
 *
 * @param {HTMLElement} el Element to remove.
 * @param {string} stringid Confirmation string id.
 * @param {Function} after Called after removal.
 */
const confirmRemove = (el, stringid, after) => {
    Notification.saveCancelPromise(
        getString('confirm', 'core'),
        getString(stringid, 'local_trainingpathways'),
        getString('delete', 'core')
    ).then(() => {
        el.remove();
        after();
        return null;
    }).catch(() => null);
};

/**
 * Show the course or URL field for a task type.
 *
 * @param {HTMLSelectElement} select Task type select.
 */
const taskTypeChanged = (select) => {
    const row = select.closest('[data-region="tp-task"]');
    if (!row) {
        return;
    }
    const type = select.value;
    const course = row.querySelector('[data-region="tp-task-course"]');
    const url = row.querySelector('[data-region="tp-task-url"]');
    if (course) {
        course.hidden = !(type === 'course' || type === 'quiz');
    }
    if (url) {
        url.hidden = !(type === 'video' || type === 'document');
    }
};

/**
 * Set up the editor.
 */
export const init = () => {
    const form = document.getElementById('tp-editor-form');
    const list = document.getElementById('tp-stages-list');
    if (!form || !list) {
        return;
    }
    const emptyMsg = document.getElementById('tp-no-stages-msg');
    const refreshEmpty = () => {
        if (emptyMsg) {
            emptyMsg.hidden = list.querySelectorAll('[data-region="tp-stage"]').length > 0;
        }
    };

    form.addEventListener('change', (e) => {
        const select = e.target.closest('[data-action="tp-task-type"]');
        if (select) {
            taskTypeChanged(select);
        }
    });

    form.addEventListener('click', (e) => {
        const button = e.target.closest('[data-action]');
        if (!button || !form.contains(button)) {
            return;
        }
        const action = button.dataset.action;
        if (action === 'tp-colour') {
            e.preventDefault();
            form.querySelectorAll('[data-action="tp-colour"]').forEach((swatch) => {
                swatch.classList.remove('selected');
                swatch.setAttribute('aria-checked', 'false');
            });
            button.classList.add('selected');
            button.setAttribute('aria-checked', 'true');
            document.getElementById('pathway_colour_input').value = button.dataset.colour;
        } else if (action === 'tp-add-stage') {
            e.preventDefault();
            const si = parseInt(list.dataset.nextstage || '0', 10);
            list.dataset.nextstage = String(si + 1);
            const stage = fromPrototype('tp-stage-prototype', {'__si__': si});
            if (stage) {
                list.appendChild(stage);
                refreshEmpty();
                const input = stage.querySelector('input[type="text"]');
                if (input) {
                    input.focus();
                }
            }
        } else if (action === 'tp-remove-stage') {
            e.preventDefault();
            confirmRemove(button.closest('[data-region="tp-stage"]'), 'confirm_delete_stage', refreshEmpty);
        } else if (action === 'tp-collapse-stage') {
            e.preventDefault();
            const body = document.getElementById(button.getAttribute('aria-controls'));
            const open = button.getAttribute('aria-expanded') !== 'true';
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (body) {
                body.hidden = !open;
            }
        } else if (action === 'tp-add-task') {
            e.preventDefault();
            const stage = button.closest('[data-region="tp-stage"]');
            const tasks = stage ? stage.querySelector('[data-region="tp-task-list"]') : null;
            if (!tasks) {
                return;
            }
            const ti = parseInt(stage.dataset.nexttask || '0', 10);
            stage.dataset.nexttask = String(ti + 1);
            const row = fromPrototype('tp-task-prototype', {'__si__': stage.dataset.si, '__ti__': ti});
            if (row) {
                tasks.appendChild(row);
                const input = row.querySelector('input[type="text"]');
                if (input) {
                    input.focus();
                }
            }
        } else if (action === 'tp-remove-task') {
            e.preventDefault();
            confirmRemove(button.closest('[data-region="tp-task"]'), 'confirm_delete_task', () => null);
        }
    });
};
