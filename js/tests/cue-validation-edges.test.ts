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
 * Exact edges of cue validation, cue repair, the player's stop decision and
 * autosave cancellation (#49 AK4). Written from the mutants Stryker left
 * alive: each case sits on one comparison so that an off-by-one or a
 * loosened condition changes its result. A wrong repair proposes timing the
 * author never wrote; a wrong cancel saves after the author left.
 *
 * @module     mod_elang/tests/cue-validation-edges
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {findCueProblems, repairCue} from '../src/studio/cue-validation';
import {createAutosave} from '../src/studio/autosave';
import {shouldStopAtBoundary} from '../../amd/src/playback';
import {Cue} from '../src/types';

const cue = (starttime: number, endtime: number): Cue => ({
    cuekey: 'k', sortorder: 1, starttime, endtime, transcript: 'x', transcriptformat: 2, gaps: [],
} as unknown as Cue);

describe('findCueProblems at the duration edge', () => {
    test('ending exactly at the end of the medium is fine, one millisecond later is not', () => {
        expect(findCueProblems(cue(0, 5000), 5000)).toEqual([]);
        expect(findCueProblems(cue(0, 5001), 5000).map((p) => p.code)).toEqual(['afterduration']);
    });
    test('an unknown or zero duration never marks a cue', () => {
        expect(findCueProblems(cue(0, 5001), null)).toEqual([]);
        expect(findCueProblems(cue(0, 5001), 0)).toEqual([]);
    });
});

describe('repairCue edges', () => {
    test('a cue that only runs past the medium is clamped to its end', () => {
        expect(repairCue(cue(1000, 6000), null, null, 5000)?.endtime).toBe(5000);
    });
    test('a zero-length cue counts as ending before it starts', () => {
        expect(repairCue(cue(2000, 2000), 3000, null)?.endtime).toBe(3000);
    });
    test('a next cue starting exactly here is no end; the playhead is used instead', () => {
        expect(repairCue(cue(2000, 1000), 2000, 2500)?.endtime).toBe(2500);
    });
    test('a next cue starting earlier is no end either', () => {
        expect(repairCue(cue(2000, 1000), 1500, 2600)?.endtime).toBe(2600);
    });
    test('a playhead exactly at the start is no end', () => {
        expect(repairCue(cue(2000, 1000), null, 2000)).toBeNull();
    });
    test('without next cue and playhead there is nothing to propose', () => {
        expect(repairCue(cue(2000, 1000), null, null)).toBeNull();
    });
    test('a known duration only clamps an end that runs past it', () => {
        expect(repairCue(cue(2000, 1000), 3000, null, 5000)?.endtime).toBe(3000);
    });
    test('an unknown or zero duration does not clamp', () => {
        expect(repairCue(cue(2000, 1000), 9000, null, null)?.endtime).toBe(9000);
        expect(repairCue(cue(2000, 1000), 9000, null, 0)?.endtime).toBe(9000);
    });
    test('a correction that would end at or before the start after clamping is not offered', () => {
        expect(repairCue(cue(6000, 1000), 7000, null, 5500)).toBeNull();
        expect(repairCue(cue(5500, 1000), 7000, null, 5500)).toBeNull();
    });
    test('one unrepairable problem among repairable ones means no proposal', () => {
        expect(repairCue(cue(-500, -1000), 5000, null)).toBeNull();
    });
});

describe('shouldStopAtBoundary for an unknown mode', () => {
    test('a mode that is neither stop nor auto never stops', () => {
        expect(shouldStopAtBoundary({mode: '', engaged: true, hasopengaps: true})).toBe(false);
        expect(shouldStopAtBoundary({mode: 'bogus', engaged: true, hasopengaps: true})).toBe(false);
    });
});

describe('autosave state and cancellation', () => {
    test('a fresh controller is idle', () => {
        const autosave = createAutosave({save: () => Promise.resolve(), onState: () => undefined,
            setTimer: () => 1, clearTimer: () => undefined});
        expect(autosave.state()).toBe('idle');
    });
    test('cancel during a running save drops the queued follow-up save', async() => {
        const resolvers: Array<() => void> = [];
        const save = jest.fn(() => new Promise<void>((resolve) => {
            resolvers.push(resolve);
        }));
        const autosave = createAutosave({save, onState: () => undefined, setTimer: () => 1, clearTimer: () => undefined});
        const running = autosave.flush();
        autosave.markDirty();
        autosave.cancel();
        resolvers.shift()?.();
        await running;
        expect(save).toHaveBeenCalledTimes(1);
        expect(autosave.state()).toBe('saved');
    });
});
