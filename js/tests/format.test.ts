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
 * Tests for filling language strings and formatting numbers (#46).
 *
 * @module     mod_elang/tests/format
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {fillString, formatNumber} from '../src/studio/format';

describe('fillString()', () => {
    test('fills a single placeholder', () => {
        expect(fillString('The editor could not be loaded: {$a}', 'denied')).toBe('The editor could not be loaded: denied');
    });

    test('fills named placeholders in the order the language puts them', () => {
        // A translation may reverse the order; the code must not care.
        expect(fillString('{$a->end} ← {$a->start}', {start: '00:01.000', end: '00:02.000'}))
            .toBe('00:02.000 ← 00:01.000');
    });

    test('inserts replacement patterns in a value as typed', () => {
        // "$&" would otherwise repeat the placeholder itself.
        expect(fillString('Hint used: {$a}', 'costs $& or $1')).toBe('Hint used: costs $& or $1');
    });

    test('leaves an unknown named placeholder visible instead of blank', () => {
        expect(fillString('{$a->size} / {$a->max}', {size: '1 KB'})).toBe('1 KB / {$a->max}');
    });

    test('keeps right-to-left and CJK text intact', () => {
        expect(fillString('{$a} :تلميح', 'مرحبا')).toBe('مرحبا :تلميح');
        expect(fillString('ヒント：{$a}', '東京')).toBe('ヒント：東京');
    });
});

describe('formatNumber()', () => {
    afterEach(() => {
        document.documentElement.lang = '';
    });

    test('uses the decimal separator of the page language', () => {
        document.documentElement.lang = 'de';
        expect(formatNumber(1.5, 1)).toBe('1,5');
        document.documentElement.lang = 'en';
        expect(formatNumber(1.5, 1)).toBe('1.5');
    });

    test('accepts the region-tagged languages Moodle declares', () => {
        document.documentElement.lang = 'pt-br';
        expect(formatNumber(1234.5, 1)).toBe('1.234,5');
    });

    test('falls back to the default locale for a tag Intl rejects', () => {
        document.documentElement.lang = 'not a language';
        expect(formatNumber(2)).toBe('2');
    });
});
