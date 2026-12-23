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
 * Test double for core/notification.
 *
 * saveCancelPromise resolves when the user confirms and rejects when they
 * cancel, as Moodle's does; a test decides which with `answer`.
 *
 * @module     mod_elang/tests/support/core/notification
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

let confirmed = true;

/**
 * Decide how the next confirmation dialogues are answered.
 *
 * @param confirm True to confirm, false to cancel
 */
export const answer = (confirm: boolean): void => {
    confirmed = confirm;
};

const Notification = {
    saveCancelPromise: jest.fn((): Promise<void> => (confirmed ? Promise.resolve() : Promise.reject(new Error('cancelled')))),
    exception: jest.fn(),
};

export default Notification;
