/**
 * @jest-environment node
 */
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
 * Number formatting where there is no document to take the language from
 * (a worker, a server-side render): the default locale is used instead of
 * failing on the missing html element.
 *
 * @module     mod_elang/tests/format-nodom
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {formatNumber} from '../src/studio/format';

test('formats with the default locale when there is no document', () => {
    expect(typeof document).toBe('undefined');
    expect(formatNumber(1.5, 1)).toBe(new Intl.NumberFormat(undefined, {
        minimumFractionDigits: 1,
        maximumFractionDigits: 1,
    }).format(1.5));
});
