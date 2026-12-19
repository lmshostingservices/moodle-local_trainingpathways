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
 * Ask before following links marked data-tp-confirm="<string id>".
 *
 * @module     local_trainingpathways/confirm
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import {getString} from 'core/str';

let initialised = false;

/**
 * Listen for clicks on confirm links.
 */
export const init = () => {
    if (initialised) {
        return;
    }
    initialised = true;
    document.addEventListener('click', (e) => {
        const link = e.target.closest('[data-tp-confirm]');
        if (!link) {
            return;
        }
        e.preventDefault();
        Notification.saveCancelPromise(
            getString('confirm', 'core'),
            getString(link.dataset.tpConfirm, 'local_trainingpathways'),
            getString('yes', 'core')
        ).then(() => {
            window.location.href = link.href;
            return null;
        }).catch(() => null);
    });
};
