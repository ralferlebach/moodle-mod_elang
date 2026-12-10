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
 * Decisions of the editor's critical modules that the functional tests leave
 * out (#49 AK2): a save requested while one is in flight, the real timers,
 * and the defaults the web service client fills in. A wrong decision here
 * loses an author's edits or sends the server a rule it did not ask for.
 *
 * @module     mod_elang/tests/critical-decisions
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {AutosaveState, createAutosave} from '../src/studio/autosave';
import {ApiClient} from '../src/api/service';
import {ServiceTransport} from '../src/types';

/** A save whose completion the test controls. */
function deferredSave() {
    const resolvers: Array<() => void> = [];
    let calls = 0;
    const save = (): Promise<void> => {
        calls++;
        return new Promise<void>((resolve) => {
            resolvers.push(resolve);
        });
    };
    return {save, calls: () => calls, finishNext: () => resolvers.shift()?.()};
}

describe('autosave while a save is in flight', () => {
    it('a flush during a running save queues exactly one more save, never a parallel one', async() => {
        const saves = deferredSave();
        const states: AutosaveState[] = [];
        const autosave = createAutosave({save: saves.save, onState: (s) => states.push(s),
            setTimer: () => 1, clearTimer: () => undefined});

        const first = autosave.flush();
        expect(saves.calls()).toBe(1);
        let secondDone = false;
        const second = autosave.flush().then(() => {
            secondDone = true;
        });
        await Promise.resolve();
        await Promise.resolve();
        expect(saves.calls()).toBe(1);
        expect(autosave.state()).toBe('saving');
        // The second request is answered only once the content as of that
        // request is stored: a publish waiting on it must not overtake it.
        expect(secondDone).toBe(false);

        saves.finishNext();
        await Promise.resolve();
        await Promise.resolve();
        expect(saves.calls()).toBe(2);
        expect(secondDone).toBe(false);
        saves.finishNext();
        await first;
        await second;
        expect(secondDone).toBe(true);
        expect(autosave.state()).toBe('saved');
        expect(states).toEqual(['saving', 'dirty', 'saving', 'saved']);
    });

    it('a flush rejects with the save\'s own reason, and so does a flush that waited on it', async() => {
        const pending: Array<{resolve: () => void; reject: (error: unknown) => void}> = [];
        let calls = 0;
        const autosave = createAutosave({
            save: () => {
                calls++;
                return new Promise<void>((resolve, reject) => {
                    pending.push({resolve, reject});
                });
            },
            onState: () => undefined,
            setTimer: () => 1,
            clearTimer: () => undefined,
        });
        const refusal = {errorcode: 'error_draftrevisionmismatch', message: 'changed elsewhere'};

        const first = autosave.flush();
        const second = autosave.flush();
        pending[0].reject(refusal);
        await expect(first).rejects.toBe(refusal);
        await expect(second).rejects.toBe(refusal);
        // The waiting request is not replayed after the failure.
        expect(calls).toBe(1);
        expect(autosave.state()).toBe('error');

        // A follow-up save that fails rejects the cycle as well.
        const third = autosave.flush();
        void autosave.flush();
        pending[1].resolve();
        await Promise.resolve();
        await Promise.resolve();
        expect(calls).toBe(3);
        pending[2].reject(refusal);
        await expect(third).rejects.toBe(refusal);
        expect(autosave.state()).toBe('error');
    });

    it('a background save that fails is reported through the state, not as an unhandled rejection', async() => {
        let fire: () => void = () => undefined;
        const states: AutosaveState[] = [];
        const autosave = createAutosave({
            save: () => Promise.reject(new Error('offline')),
            onState: (s) => states.push(s),
            setTimer: (callback) => {
                fire = callback;
                return 1;
            },
            clearTimer: () => undefined,
        });
        const unhandled = jest.fn();
        process.on('unhandledRejection', unhandled);
        try {
            autosave.markDirty();
            fire();
            await new Promise((resolve) => setTimeout(resolve, 0));
            expect(states).toEqual(['dirty', 'saving', 'error']);
            expect(unhandled).not.toHaveBeenCalled();
        } finally {
            process.off('unhandledRejection', unhandled);
        }
    });

    it('uses the window timers and the 1.5 s default delay when none are injected', async() => {
        jest.useFakeTimers();
        try {
            const save = jest.fn(() => Promise.resolve());
            const autosave = createAutosave({save, onState: () => undefined});
            autosave.markDirty();
            jest.advanceTimersByTime(1499);
            expect(save).not.toHaveBeenCalled();
            autosave.markDirty();
            jest.advanceTimersByTime(1499);
            expect(save).not.toHaveBeenCalled();
            jest.advanceTimersByTime(1);
            expect(save).toHaveBeenCalledTimes(1);
            autosave.markDirty();
            autosave.cancel();
            jest.advanceTimersByTime(5000);
            expect(save).toHaveBeenCalledTimes(1);
        } finally {
            jest.useRealTimers();
        }
    });
});

describe('web service client defaults', () => {
    const recording = () => {
        const calls: Array<{method: string; args: Record<string, unknown>}> = [];
        const transport: ServiceTransport = async(method, args) => {
            calls.push({method, args});
            if (method === 'mod_elang_generate_rule_gaps') {
                return {gaps: []};
            }
            return {revision: 9};
        };
        return {transport, calls};
    };

    it('saveDraftCues removes nothing unless asked', async() => {
        const {transport, calls} = recording();
        const revision = await new ApiClient(transport, 3).saveDraftCues(8, []);
        expect(revision).toBe(9);
        expect(calls[0].args.removedcuekeys).toEqual([]);
        expect(calls[0].args.expectedrevision).toBe(8);
    });

    it('a rule without words gets explicit, conservative defaults', async() => {
        const {transport, calls} = recording();
        await new ApiClient(transport, 3).generateRuleGaps('Der Hund', {type: 'nth'} as never);
        expect(calls[0].args.rule).toEqual({type: 'nth', words: [], n: 1, offset: 0, casesensitive: false});
    });

    it('given values are passed through unchanged, including falsy ones', async() => {
        const {transport, calls} = recording();
        await new ApiClient(transport, 3).generateRuleGaps('Der Hund',
            {type: 'nth', words: ['x'], n: 3, offset: 0, casesensitive: true} as never);
        expect(calls[0].args.rule).toEqual({type: 'nth', words: ['x'], n: 3, offset: 0, casesensitive: true});
    });
});
