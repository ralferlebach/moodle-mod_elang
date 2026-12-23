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
 * Boundary decisions of the studio helpers the functional tests leave out
 * (#49 AK2): overlapping gaps in the learner preview never expose a
 * solution, an unchanged transcript keeps its gaps exactly, selection
 * offsets at the start, a timeline without width, clipped audio peaks and an
 * empty waveform.
 *
 * @module     mod_elang/tests/studio-edges
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {Gap} from '../src/types';
import {maskTranscript} from '../src/studio/mask';
import {resyncSpan} from '../src/studio/resync';
import {utf16ToCodepoint} from '../src/studio/text';
import {pxToMs} from '../src/studio/snapping';
import {parseTime} from '../src/studio/time';
import {extractPeaks, peaksToPolyline} from '../src/studio/waveform';

/** A gap over a range. */
function gap(charstart: number, charlength: number): Gap {
    return {gapkey: 'g' + charstart, sortorder: 1, charstart, charlength, solution: '', gradingalgorithm: 'exact',
        maxlength: 0, linkurl: '', answers: [], hints: []};
}

describe('maskTranscript()', () => {
    it('masks the first of two overlapping gaps and skips the second instead of splicing it in', () => {
        // "Hund" (4..8) and "undb" (5..9) overlap. Splicing the second after
        // the first would cut the text at a miscalculated position; the
        // overlap is reported in the inline view (inlinegapinvalid).
        expect(maskTranscript('Der Hundbellt', [gap(5, 4), gap(4, 4)], '_')).toBe('Der _bellt');
    });
});

describe('maskTranscript() ranges', () => {
    it('the placeholder is four full blocks', () => {
        expect(maskTranscript('Le chat', [gap(3, 4)])).toBe('Le \u2588\u2588\u2588\u2588');
    });

    it('masks two adjacent gaps both', () => {
        expect(maskTranscript('abcdef', [gap(0, 3), gap(3, 3)], '_')).toBe('__');
    });

    it('masks a gap at the very start and one ending exactly at the end', () => {
        expect(maskTranscript('abcdef', [gap(0, 1), gap(4, 2)], '_')).toBe('_bcd_');
    });

    it('ignores empty, negative and out-of-range gaps instead of inserting placeholders', () => {
        expect(maskTranscript('abcdef', [gap(2, 0)], '_')).toBe('abcdef');
        expect(maskTranscript('abcdef', [{...gap(0, 2), charstart: -1}], '_')).toBe('abcdef');
        expect(maskTranscript('abcdef', [gap(5, 2)], '_')).toBe('abcdef');
    });
});

describe('parseTime() edges', () => {
    it('reads a time with surrounding spaces', () => {
        expect(parseTime('  1:05  ')).toBe(65000);
    });

    it('accepts seconds above 59 when no minutes are given', () => {
        expect(parseTime('75')).toBe(75000);
    });
});

describe('resyncSpan()', () => {
    it('returns the span unchanged, as a copy, when the text did not change', () => {
        const span = {charstart: 4, charlength: 4};
        const result = resyncSpan(span, 'Der Hund', 'Der Hund');
        expect(result).toEqual(span);
        expect(result).not.toBe(span);
    });
});

describe('utf16ToCodepoint()', () => {
    it('maps the start and anything before it to zero', () => {
        expect(utf16ToCodepoint('😀 a', 0)).toBe(0);
        expect(utf16ToCodepoint('😀 a', -3)).toBe(0);
        expect(utf16ToCodepoint('😀 a', 2)).toBe(1);
    });
});

describe('pxToMs()', () => {
    it('maps every position of a strip without width to zero', () => {
        expect(pxToMs(50, 0, 10000)).toBe(0);
        expect(pxToMs(50, -10, 10000)).toBe(0);
    });
});

describe('waveform helpers', () => {
    it('clips peaks above full scale to 1', () => {
        expect(extractPeaks([0.2, -1.8, 0.5, 2.5], 2)).toEqual([1, 1]);
        expect(extractPeaks([0.2, -0.4], 1)).toEqual([0.4]);
    });

    it('draws nothing for no peaks or no area', () => {
        expect(peaksToPolyline([], 100, 10)).toBe('');
        expect(peaksToPolyline([0.5], 0, 10)).toBe('');
        expect(peaksToPolyline([0.5], 100, 0)).toBe('');
        expect(peaksToPolyline([0.5], 100, 10)).toBe('0.00,2.50 0.00,7.50');
    });
});
