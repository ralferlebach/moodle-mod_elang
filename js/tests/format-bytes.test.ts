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
 * File sizes for people (#49 AK2): every unit of formatBytes and its boundaries.
 *
 * The import dialog only ever shows the 2 MB limit and a larger file, so the
 * byte and kilobyte units used to be excluded from coverage. They are part
 * of the function's contract and are tested here instead, at the exact
 * boundaries 1024 B and 1 MB.
 *
 * @module     mod_elang/tests/format-bytes
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {formatBytes} from '../src/components/ImportModal';
import {englishTranslator} from './helpers/strings';

const {t} = englishTranslator();

describe('formatBytes', () => {
    beforeEach(() => {
        document.documentElement.lang = 'en';
    });

    it.each([
        [0, '0 B'],
        [512, '512 B'],
        [1023, '1,023 B'],
        [1024, '1 KB'],
        [1536, '2 KB'],
        [10 * 1024, '10 KB'],
        [1024 * 1024 - 1, '1,024 KB'],
        [1024 * 1024, '1.0 MB'],
        [3.5 * 1024 * 1024, '3.5 MB'],
    ])('%d bytes are %s', (bytes, expected) => {
        expect(formatBytes(bytes, t)).toBe(expected);
    });

    it('formats the number for the page language', () => {
        document.documentElement.lang = 'de';
        expect(formatBytes(1023, t)).toBe('1.023 B');
        expect(formatBytes(1536 * 1024, t)).toBe('1,5 MB');
    });
});
