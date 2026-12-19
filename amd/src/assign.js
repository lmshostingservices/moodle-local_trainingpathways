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
 * Employee picker on the Assign Pathways page: search, select visible, clear and count.
 *
 * @module     local_trainingpathways/assign
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';

/**
 * Set up the picker.
 */
export const init = () => {
    const searchEl = document.getElementById('tp-emp-search');
    const listEl = document.getElementById('tp-emp-list');
    const countEl = document.getElementById('tp-emp-count');
    const noResult = document.getElementById('tp-emp-noresult');
    const selAllBtn = document.getElementById('tp-emp-selectall');
    const clearBtn = document.getElementById('tp-emp-clearall');
    if (!searchEl || !listEl || !countEl) {
        return;
    }
    const items = () => listEl.querySelectorAll('.tp-emp-item');

    const updateCount = () => {
        const n = listEl.querySelectorAll('input[type="checkbox"]:checked').length;
        countEl.classList.remove('text-danger');
        getString('employees_selected', 'local_trainingpathways', n).then((text) => {
            countEl.textContent = text;
            return text;
        }).catch(() => null);
    };

    const setCheckedStyle = (item) => {
        const cb = item.querySelector('input[type="checkbox"]');
        item.classList.toggle('tp-emp-item-checked', !!(cb && cb.checked));
    };

    const setAll = (checked, visibleonly) => {
        items().forEach((item) => {
            if (visibleonly && item.hidden) {
                return;
            }
            const cb = item.querySelector('input[type="checkbox"]');
            if (cb) {
                cb.checked = checked;
                setCheckedStyle(item);
            }
        });
        updateCount();
    };

    searchEl.addEventListener('input', () => {
        const q = searchEl.value.toLowerCase().trim();
        let visible = 0;
        items().forEach((item) => {
            const show = !q || item.textContent.toLowerCase().indexOf(q) !== -1;
            item.hidden = !show;
            if (show) {
                visible++;
            }
        });
        if (noResult) {
            noResult.hidden = visible !== 0;
        }
    });

    listEl.addEventListener('change', (e) => {
        if (e.target && e.target.type === 'checkbox') {
            const item = e.target.closest('.tp-emp-item');
            if (item) {
                setCheckedStyle(item);
            }
            updateCount();
        }
    });

    if (selAllBtn) {
        selAllBtn.addEventListener('click', (e) => {
            e.preventDefault();
            setAll(true, true);
        });
    }
    if (clearBtn) {
        clearBtn.addEventListener('click', (e) => {
            e.preventDefault();
            setAll(false, false);
        });
    }

    const form = searchEl.closest('form');
    if (form) {
        form.addEventListener('submit', (e) => {
            if (listEl.querySelectorAll('input[type="checkbox"]:checked').length === 0) {
                e.preventDefault();
                searchEl.focus();
                countEl.classList.add('text-danger');
                getString('no_users_selected', 'local_trainingpathways').then((text) => {
                    countEl.textContent = text;
                    return text;
                }).catch(() => null);
            }
        });
    }
};
