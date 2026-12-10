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
 * The editor application against an in-memory server with the real revision
 * rule (#43, #49 AK2): what the author sees while loading, saving and
 * publishing; that every save and publish names the revision the editor last
 * received; that a refusal is shown with the server's words and never
 * reported as success; that publishing waits for a save in flight and never
 * overtakes it; that cues that cannot be saved block publishing; and that
 * deletions, including those an import makes by replacing, reach the server.
 *
 * @module     mod_elang/tests/editor-app
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {act, fireEvent, render} from '@testing-library/react';
import {ApiClient} from '../src/api/service';
import {EditorApp} from '../src/components/EditorApp';
import {Cue} from '../src/types';
import {fillString} from '../src/studio/format';
import {en, englishTranslator} from './helpers/strings';
import {FakeServer, MISMATCH, cue} from './helpers/server';

const SAVE = 'mod_elang_save_draft_cues';
const PUBLISH = 'mod_elang_publish_version';
const LOAD = 'mod_elang_get_version_content';

/** Let resolved promises and the React updates they cause run. */
async function settle(): Promise<void> {
    await act(async() => {
        for (let i = 0; i < 20; i++) {
            await Promise.resolve();
        }
    });
}

/**
 * Render the editor for a server and wait until the draft is loaded.
 *
 * @param server The fake server.
 * @param wait Whether to wait for the load.
 * @returns Query helpers.
 */
async function open(server: FakeServer, wait = true) {
    const {t} = englishTranslator();
    const view = render(<EditorApp api={new ApiClient(server.transport, 7)} t={t} mediauploadurl="" />);
    if (wait) {
        await settle();
    }
    const q = (selector: string): HTMLElement => {
        const element = view.container.querySelector(selector) as HTMLElement | null;
        if (element === null) {
            throw new Error('Nothing matches ' + selector);
        }
        return element;
    };
    const all = (selector: string): HTMLElement[] => Array.from(view.container.querySelectorAll(selector));
    const inspector = (): HTMLElement => q('[data-region="cueinspector"]');
    return {
        view,
        q,
        all,
        status: (): string => q('[data-region="status"]').textContent ?? '',
        savestate: (): string => q('[data-region="savestate"]').textContent ?? '',
        inspector,
        openCuekey: (): string | undefined => (inspector().querySelector('.mod_elang-editor-cue') as HTMLElement | null)
            ?.dataset.cuekey,
        transcript: (): HTMLTextAreaElement => inspector().querySelector('textarea') as HTMLTextAreaElement,
        timefields: (): HTMLInputElement[] =>
            Array.from(inspector().querySelectorAll('[data-region="timefield"]')) as HTMLInputElement[],
        click: async(selector: string): Promise<void> => {
            await act(async() => {
                fireEvent.click(q(selector));
            });
            await settle();
        },
        select: async(cuekey: string): Promise<void> => {
            await act(async() => {
                fireEvent.click(q('[data-cuekey="' + cuekey + '"] [data-action="selectcue"]'));
            });
        },
    };
}

type Editor = Awaited<ReturnType<typeof open>>;

/** Type into the open cue's transcript. */
async function typeTranscript(editor: Editor, value: string): Promise<void> {
    await act(async() => {
        fireEvent.change(editor.transcript(), {target: {value}});
    });
}

/** Set the open cue's end time through its field. */
async function setEnd(editor: Editor, value: string): Promise<void> {
    const field = editor.timefields()[1];
    await act(async() => {
        fireEvent.change(field, {target: {value}});
        fireEvent.blur(field);
    });
}

afterEach(() => {
    jest.useRealTimers();
});

describe('loading the draft', () => {
    it('says it is loading, then shows the cues with the first one open', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Bonjour'), cue('c2', 1000, 2000, 'le monde')], 5);
        server.hold(LOAD);
        const editor = await open(server);

        expect(editor.status()).toBe(en('editor_loading'));
        expect(editor.q('[data-region="nocueselected"]').textContent).toBe(en('editor_nocueselected'));

        server.release(LOAD);
        await settle();

        expect(editor.status()).toBe('');
        expect(editor.savestate()).toBe('');
        expect(editor.all('[data-region="cuelist"] .mod_elang-cuelist-item')).toHaveLength(2);
        expect(editor.openCuekey()).toBe('c1');
        expect(editor.transcript().value).toBe('Bonjour');
        expect(editor.q('[data-region="cuecount"]').textContent).toBe(fillString(en('editor_cuecount'), 2));
    });

    it('an empty draft opens nothing and shows the first steps', async() => {
        const server = new FakeServer([]);
        const editor = await open(server);

        expect(editor.q('[data-region="nocueselected"]')).toBeTruthy();
        const onboarding = editor.q('[data-region="onboarding"]');
        expect(onboarding.querySelector('h4')?.textContent).toBe(en('editor_onboardingtitle'));
        // No medium yet: the first step is not marked done.
        expect(onboarding.querySelector('.mod_elang-onboarding-done')).toBeNull();
    });

    it('shows a Moodle exception with the server\'s words', async() => {
        const server = new FakeServer([]);
        server.failNext(LOAD, {errorcode: 'nopermissions', message: 'Sorry, you may not edit this.'});
        const editor = await open(server);

        expect(editor.status()).toBe(fillString(en('editor_loaderrorreason'), 'Sorry, you may not edit this.'));
        // Nothing to edit was loaded, so no onboarding pretends otherwise.
        expect(editor.view.container.querySelector('[data-region="onboarding"]')).toBeNull();
    });

    // Only a Moodle exception carries a message written for the author; every
    // other rejection is replaced by the editor's own text (#46, #53).
    it.each([
        ['a script error', new Error('TypeError: x is undefined')],
        ['no reason at all', undefined],
        ['a bare string', 'timeout'],
        ['an error code that is not a string', {errorcode: 5, message: 'internal'}],
        ['an error code without a message', {errorcode: 'x'}],
        ['a message that is not a string', {errorcode: 'x', message: 42}],
        ['an empty message', {errorcode: 'x', message: ''}],
    ])('replaces %s with the generic load error', async(_name, reason) => {
        const server = new FakeServer([]);
        server.failNext(LOAD, reason);
        const editor = await open(server);

        expect(editor.status()).toBe(en('editor_loaderror'));
    });

    it('ignores a load that finishes after the editor was closed', async() => {
        const errors = jest.spyOn(console, 'error').mockImplementation(() => undefined);
        try {
            for (const fail of [false, true]) {
                const server = new FakeServer([cue('c1', 0, 1000, 'Bonjour')]);
                server.hold(LOAD);
                if (fail) {
                    server.failNext(LOAD, MISMATCH);
                }
                const editor = await open(server);
                editor.view.unmount();
                server.release(LOAD);
                await settle();
                expect(editor.view.container.innerHTML).toBe('');
            }
            expect(errors).not.toHaveBeenCalled();
        } finally {
            errors.mockRestore();
        }
    });
});

describe('saving with the revision as concurrency token (#43)', () => {
    it('each save names the revision the previous one returned', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Bonjour')], 5);
        const editor = await open(server);

        await typeTranscript(editor, 'Bonjour le monde');
        expect(editor.savestate()).toBe(en('editor_unsaved'));
        await editor.click('[data-action="save"]');

        expect(editor.status()).toBe(en('editor_saved'));
        expect(editor.savestate()).toBe(en('editor_autosaved'));
        await typeTranscript(editor, 'Bonjour tout le monde');
        await editor.click('[data-action="save"]');

        const saves = server.callsOf(SAVE);
        expect(saves.map((call) => call.args.expectedrevision)).toEqual([5, 6]);
        expect(saves[1].args.removedcuekeys).toEqual([]);
        expect(server.cues.get('c1')?.transcript).toBe('Bonjour tout le monde');
        expect(server.revision).toBe(7);
    });

    it('a save refused because the draft changed elsewhere says so and is never reported as saved', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Bonjour')], 5);
        const editor = await open(server);

        server.writeElsewhere();
        await typeTranscript(editor, 'Mine');
        await editor.click('[data-action="save"]');

        expect(editor.status()).toBe(MISMATCH.message);
        expect(editor.status()).not.toBe(en('editor_saved'));
        expect(editor.savestate()).toBe(en('editor_autosaveerror'));
        // The other tab's state is kept; nothing was overwritten.
        expect(server.cues.get('c1')?.transcript).toBe('Bonjour');
        expect(server.revision).toBe(6);

        // Retrying cannot succeed either: the editor keeps the revision it
        // saw instead of silently adopting the newer one (no last write wins).
        await editor.click('[data-action="save"]');
        expect(server.callsOf(SAVE).map((call) => call.args.expectedrevision)).toEqual([5, 5]);
        expect(editor.status()).toBe(MISMATCH.message);
    });

    it('a save that never reached the server shows the editor\'s own error', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Bonjour')]);
        const editor = await open(server);

        server.failNext(SAVE, new Error('NetworkError when attempting to fetch resource.'));
        await typeTranscript(editor, 'Mine');
        await editor.click('[data-action="save"]');

        expect(editor.status()).toBe(en('editor_saveerror'));
        expect(editor.savestate()).toBe(en('editor_autosaveerror'));

        // The next attempt carries the same edit and the same revision.
        await editor.click('[data-action="save"]');
        expect(editor.status()).toBe(en('editor_saved'));
        expect(server.cues.get('c1')?.transcript).toBe('Mine');
    });

    it('edits are saved on their own after a quiet period, not on every keystroke', async() => {
        jest.useFakeTimers();
        const server = new FakeServer([cue('c1', 0, 1000, 'Bonjour')], 3);
        const editor = await open(server);

        // Loading the draft is not an edit.
        await act(async() => {
            jest.advanceTimersByTime(5000);
        });
        expect(server.callsOf(SAVE)).toHaveLength(0);

        await typeTranscript(editor, 'B');
        await typeTranscript(editor, 'Bo');
        await act(async() => {
            jest.advanceTimersByTime(1499);
        });
        expect(server.callsOf(SAVE)).toHaveLength(0);
        await act(async() => {
            jest.advanceTimersByTime(1);
        });
        await settle();

        expect(server.callsOf(SAVE)).toHaveLength(1);
        expect(server.callsOf(SAVE)[0].args.expectedrevision).toBe(3);
        expect(server.cues.get('c1')?.transcript).toBe('Bo');
        expect(editor.savestate()).toBe(en('editor_autosaved'));
    });

    it('only cues that pass the local checks are sent; the others are marked and not deleted', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins'), cue('c2', 1000, 2000, 'Zwei')]);
        const editor = await open(server);

        await setEnd(editor, '0');
        await editor.select('c2');
        await typeTranscript(editor, 'Zwei!');
        await editor.click('[data-action="save"]');

        const sent = server.callsOf(SAVE)[0].args;
        expect((sent.cues as Cue[]).map((c) => c.cuekey)).toEqual(['c2']);
        expect(sent.removedcuekeys).toEqual([]);
        // The last good state of c1 stays on the server.
        expect(server.cues.get('c1')?.endtime).toBe(1000);
        expect(editor.savestate()).toBe(en('editor_savedwithproblems'));
        const flagged = editor.q('[data-cuekey="c1"] [data-region="cuenotsaved"]');
        expect(flagged.textContent).toContain(en('editor_cuenotsaved'));
        expect(editor.all('[data-region="timelineunsaved"]')).toHaveLength(1);
    });

    it('sends nothing at all when no cue can be saved and none was deleted', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins')]);
        const editor = await open(server);

        await setEnd(editor, '0');
        await editor.click('[data-action="save"]');

        expect(server.callsOf(SAVE)).toHaveLength(0);
        const problem = editor.inspector().querySelector('[data-region="cueproblem"]') as HTMLElement;
        expect(problem.getAttribute('role')).toBe('alert');
        expect(problem.textContent).toContain(en('editor_problem_endbeforestart'));
    });
});

describe('deleting and inserting cues', () => {
    it('a deleted cue is named in the next save, and only in that one', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins'), cue('c2', 1000, 2000, 'Zwei')]);
        const editor = await open(server);

        await editor.click('[data-cuekey="c1"] [data-action="deletecue"]');
        // The open cue went with it; the inspector says so instead of showing
        // a cue that no longer exists.
        expect(editor.q('[data-region="nocueselected"]')).toBeTruthy();
        await editor.click('[data-action="save"]');
        await editor.select('c2');
        await typeTranscript(editor, 'Zwei!');
        await editor.click('[data-action="save"]');

        const saves = server.callsOf(SAVE);
        expect(saves[0].args.removedcuekeys).toEqual(['c1']);
        expect(saves[1].args.removedcuekeys).toEqual([]);
        expect(Array.from(server.cues.keys())).toEqual(['c2']);
    });

    it('deleting the last cue from the inspector is saved although nothing else is left', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins')]);
        const editor = await open(server);

        const remove = Array.from(editor.inspector().querySelectorAll('button'))
            .find((button) => button.textContent === en('editor_deletecue')) as HTMLButtonElement;
        await act(async() => {
            fireEvent.click(remove);
        });
        expect(editor.q('[data-region="onboarding"]')).toBeTruthy();
        expect(editor.q('[data-region="nocuesmatch"]').textContent).toBe(en('editor_nocues'));

        await editor.click('[data-action="save"]');
        expect(server.callsOf(SAVE)[0].args).toMatchObject({cues: [], removedcuekeys: ['c1']});
        expect(server.cues.size).toBe(0);
    });

    it('a new cue starts at the playhead, lasts two seconds and is opened', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins'), cue('c2', 1000, 2000, 'Zwei')]);
        const editor = await open(server);

        await editor.click('[data-cuekey="c2"] [data-action="insertbefore"]');
        let items = editor.all('[data-region="cuelist"] .mod_elang-cuelist-item');
        expect(items.map((item) => item.dataset.cuekey).filter((key) => key === 'c1' || key === 'c2')).toEqual(['c1', 'c2']);
        expect(items[1].dataset.cuekey).not.toMatch(/^c[12]$/);
        expect(editor.openCuekey()).toBe(items[1].dataset.cuekey);
        // No medium: the playhead is at zero.
        expect(editor.timefields().map((field) => field.value)).toEqual(['00:00.000', '00:02.000']);

        await editor.click('[data-cuekey="c2"] [data-action="insertafter"]');
        await editor.click('[data-action="addcue"]');
        items = editor.all('[data-region="cuelist"] .mod_elang-cuelist-item');
        expect(items).toHaveLength(5);
        expect(items[2].dataset.cuekey).toBe('c2');

        // An empty transcript is allowed while editing; a typed one is saved
        // with the order the list shows.
        await typeTranscript(editor, 'Fünf');
        await editor.click('[data-action="save"]');
        const sent = server.callsOf(SAVE)[0].args.cues as Cue[];
        expect(sent).toHaveLength(5);
        expect(sent.map((c) => c.sortorder)).toEqual([1, 2, 3, 4, 5]);
        expect(sent[4].transcript).toBe('Fünf');
    });
});

describe('publishing', () => {
    let reload: jest.Mock;
    const original = window.location;

    beforeEach(() => {
        reload = jest.fn();
        Object.defineProperty(window, 'location', {configurable: true, value: {...original, reload}});
    });

    afterEach(() => {
        Object.defineProperty(window, 'location', {configurable: true, value: original});
    });

    it('saves first, publishes exactly the revision that save returned, then reloads', async() => {
        jest.useFakeTimers();
        const server = new FakeServer([cue('c1', 0, 1000, 'Bonjour')], 4);
        const editor = await open(server);

        await typeTranscript(editor, 'Bonjour!');
        await editor.click('[data-action="publish"]');

        expect(server.callsOf(SAVE)[0].args.expectedrevision).toBe(4);
        expect(server.callsOf(PUBLISH)[0].args).toEqual({versionid: 7, expectedrevision: 5});
        expect(server.published?.[0].transcript).toBe('Bonjour!');
        expect(editor.status()).toBe(en('editor_published'));

        expect(reload).not.toHaveBeenCalled();
        act(() => {
            jest.advanceTimersByTime(1200);
        });
        expect(reload).toHaveBeenCalledTimes(1);
    });

    it('a refused publish is shown and nothing reloads', async() => {
        jest.useFakeTimers();
        const server = new FakeServer([cue('c1', 0, 1000, 'Bonjour')]);
        const editor = await open(server);

        server.failNext(PUBLISH, MISMATCH);
        await editor.click('[data-action="publish"]');

        expect(editor.status()).toBe(MISMATCH.message);
        expect(server.published).toBeNull();
        act(() => {
            jest.advanceTimersByTime(5000);
        });
        expect(reload).not.toHaveBeenCalled();
    });

    it('does not publish when the save before it failed', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Bonjour')]);
        const editor = await open(server);

        server.failNext(SAVE, new Error('offline'));
        await typeTranscript(editor, 'Bonjour!');
        await editor.click('[data-action="publish"]');

        // Publishing now would put the server's older content live and the
        // reload would throw the author's edit away.
        expect(server.callsOf(PUBLISH)).toHaveLength(0);
        expect(server.published).toBeNull();
        expect(editor.status()).toBe(en('editor_saveerror'));
        expect(reload).not.toHaveBeenCalled();
    });

    it('does not publish when the save was refused because another tab changed the draft', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Bonjour')]);
        const editor = await open(server);

        server.writeElsewhere();
        await typeTranscript(editor, 'Mine');
        await editor.click('[data-action="publish"]');

        expect(server.callsOf(PUBLISH)).toHaveLength(0);
        expect(editor.status()).toBe(MISMATCH.message);
    });

    it('waits for an autosave in flight instead of overtaking it', async() => {
        jest.useFakeTimers();
        const server = new FakeServer([cue('c1', 0, 1000, 'Bonjour')], 2);
        const editor = await open(server);

        await typeTranscript(editor, 'Bonjour!');
        server.hold(SAVE);
        await act(async() => {
            jest.advanceTimersByTime(1500);
        });
        expect(server.waiting(SAVE)).toBe(1);
        expect(editor.savestate()).toBe(en('editor_saving'));

        await editor.click('[data-action="publish"]');
        // Nothing is published while the author's edit is still on its way.
        expect(server.callsOf(PUBLISH)).toHaveLength(0);

        server.unhold(SAVE);
        server.release(SAVE);
        await settle();

        const publish = server.callsOf(PUBLISH);
        expect(publish).toHaveLength(1);
        expect(publish[0].args.expectedrevision).toBe(server.revision);
        expect(server.published?.[0].transcript).toBe('Bonjour!');
        expect(editor.status()).toBe(en('editor_published'));
    });

    it('a cue already known to be broken blocks publishing without a request and is opened', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins'), cue('c2', 1000, 2000, 'Zwei')]);
        const editor = await open(server);

        await setEnd(editor, '0');
        await editor.click('[data-action="save"]');
        await editor.select('c2');
        expect(editor.openCuekey()).toBe('c2');
        const before = server.calls.length;

        await editor.click('[data-action="publish"]');

        expect(server.calls.length).toBe(before);
        expect(editor.status()).toBe(en('editor_publishblocked'));
        expect(editor.openCuekey()).toBe('c1');
    });

    it('a cue broken a moment ago is caught by the save before publishing', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins'), cue('c2', 1000, 2000, 'Zwei')]);
        const editor = await open(server);

        await setEnd(editor, '0');
        await editor.select('c2');
        await editor.click('[data-action="publish"]');

        // The good cue was saved, the broken one held back, nothing published.
        expect((server.callsOf(SAVE)[0].args.cues as Cue[]).map((c) => c.cuekey)).toEqual(['c2']);
        expect(server.callsOf(PUBLISH)).toHaveLength(0);
        expect(editor.status()).toBe(en('editor_publishblocked'));
        expect(editor.openCuekey()).toBe('c1');
    });

    it('a problem found by the last save still blocks after its cue was deleted, until the next save', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins'), cue('c2', 1000, 2000, 'Zwei')]);
        const editor = await open(server);

        await setEnd(editor, '0');
        await editor.click('[data-action="save"]');
        await editor.click('[data-cuekey="c1"] [data-action="deletecue"]');
        await editor.select('c2');

        await editor.click('[data-action="publish"]');
        expect(editor.status()).toBe(en('editor_publishblocked'));
        expect(editor.openCuekey()).toBe('c2');

        await editor.click('[data-action="save"]');
        await editor.click('[data-action="publish"]');
        expect(server.callsOf(PUBLISH)).toHaveLength(1);
        expect(Array.from(server.cues.keys())).toEqual(['c2']);
    });
});

describe('repairing a cue on request', () => {
    it('offers the next cue\'s start as the end and applies it only when asked', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins'), cue('c2', 1500, 2000, 'Zwei')]);
        const editor = await open(server);

        await setEnd(editor, '0');
        // The problem is only known once a save has checked it.
        expect(editor.inspector().querySelector('[data-action="repaircue"]')).toBeNull();
        await editor.click('[data-action="save"]');

        const repair = editor.q('[data-action="repaircue"]');
        expect(repair.textContent).toBe(en('editor_repaircue'));
        expect(editor.timefields()[1].value).toBe('00:00.000');
        await editor.click('[data-action="repaircue"]');
        expect(editor.timefields()[1].value).toBe('00:01.500');

        await editor.click('[data-action="save"]');
        expect(server.cues.get('c1')?.endtime).toBe(1500);
        expect(editor.inspector().querySelector('[data-region="cueproblem"]')).toBeNull();
    });

    it('offers nothing when no correction can be derived', async() => {
        const server = new FakeServer([cue('c1', 1000, 2000, 'Eins')]);
        const editor = await open(server);

        await setEnd(editor, '0');
        await editor.click('[data-action="save"]');

        expect(editor.inspector().querySelector('[data-region="cueproblem"]')).toBeTruthy();
        expect(editor.inspector().querySelector('[data-action="repaircue"]')).toBeNull();
    });
});

describe('importing subtitles', () => {
    /** Open the import dialog, paste text and have it checked. */
    async function check(editor: Editor): Promise<void> {
        await editor.click('[data-action="openimport"]');
        await editor.click('[data-action="importtabtext"]');
        await act(async() => {
            fireEvent.change(editor.q('[data-region="importtext"]'), {target: {value: 'WEBVTT\n\n00:01.000 --> 00:02.000\nNeu'}});
        });
        await editor.click('[data-action="importpreview"]');
    }

    const imported = {
        cuecount: 2,
        warnings: [],
        cues: [
            {sortorder: 1, starttime: 1000, endtime: 2000, transcript: 'Neu', transcriptformat: 2, gaps: []},
            {sortorder: 2, starttime: 2000, endtime: 3000, transcript: 'Der Hund', transcriptformat: 2,
                gaps: [{charstart: 4, charlength: 4, solution: 'Hund', hintsallowed: false}]},
        ],
    };

    it('appending keeps the existing cues, reports the count and opens the first new cue', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Alt')]);
        server.importResult = imported;
        const editor = await open(server);

        await check(editor);
        expect(editor.q('[data-action="importapply"]').textContent).toBe(en('editor_importappend'));
        await editor.click('[data-action="importapply"]');

        expect(editor.status()).toBe(fillString(en('editor_importedcues'), 2));
        expect(editor.view.container.querySelector('[data-region="importmodal"]')).toBeNull();
        const keys = editor.all('[data-region="cuelist"] .mod_elang-cuelist-item').map((item) => item.dataset.cuekey);
        expect(keys).toHaveLength(3);
        expect(keys[0]).toBe('c1');
        expect(editor.openCuekey()).toBe(keys[1]);
        expect(editor.transcript().value).toBe('Neu');

        await editor.click('[data-action="save"]');
        const sent = server.callsOf(SAVE)[0].args.cues as Cue[];
        expect(sent.map((c) => c.sortorder)).toEqual([1, 2, 3]);
        // A plain V1 marker becomes a gap without a hint.
        expect(sent[2].gaps[0]).toMatchObject({solution: 'Hund', charstart: 4, charlength: 4, hints: []});
    });

    it('replacing removes the previous cues on the server too', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Alt'), cue('c2', 1000, 2000, 'Auch alt')]);
        server.importResult = imported;
        const editor = await open(server);

        await check(editor);
        await editor.click('[data-action="importreplace"]');

        expect(editor.status()).toBe(fillString(en('editor_importreplacedcues'), 2));
        expect(editor.all('[data-region="cuelist"] .mod_elang-cuelist-item')).toHaveLength(2);

        await editor.click('[data-action="save"]');
        const sent = server.callsOf(SAVE)[0].args;
        expect(sent.removedcuekeys).toEqual(['c1', 'c2']);
        // What the author sees is what the server now holds.
        expect(Array.from(server.cues.values()).map((c) => c.transcript)).toEqual(['Neu', 'Der Hund']);
    });

    it('an imported cue without a gap list arrives without gaps', async() => {
        const server = new FakeServer([]);
        server.importResult = {cuecount: 1, warnings: [], cues: [
            {sortorder: 1, starttime: 0, endtime: 900, transcript: 'Nur Text', transcriptformat: 2},
        ]} as unknown as typeof server.importResult;
        const editor = await open(server);

        await check(editor);
        await editor.click('[data-action="importapply"]');
        await editor.click('[data-action="save"]');
        expect((server.callsOf(SAVE)[0].args.cues as Cue[])[0]).toMatchObject({transcript: 'Nur Text', gaps: []});
    });

    it('a failed check shows the server\'s reason and keeps the dialog open', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Alt')]);
        server.failNext('mod_elang_preview_import', {errorcode: 'invalidsubtitles', message: 'No cue found.'});
        const editor = await open(server);

        await check(editor);

        expect(editor.status()).toBe('No cue found.');
        expect(editor.q('[data-region="importerror"]').textContent).toBe(en('editor_importparseerror'));
        expect((editor.q('[data-action="importapply"]') as HTMLButtonElement).disabled).toBe(true);

        await editor.click('[data-action="importcancel"]');
        expect(editor.view.container.querySelector('[data-region="importmodal"]')).toBeNull();
    });
});

describe('the medium', () => {
    /** Give the preview element the metadata a browser would report. */
    function metadata(video: HTMLVideoElement, duration: number, videoWidth: number): void {
        Object.defineProperty(video, 'duration', {configurable: true, value: duration});
        Object.defineProperty(video, 'videoWidth', {configurable: true, value: videoWidth});
        Object.defineProperty(video, 'readyState', {configurable: true, value: 1});
        fireEvent.loadedMetadata(video);
    }

    it('a file is previewed; a video track the browser cannot decode is reported', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins')]);
        server.media = {mediakind: 'file', mediafileurl: 'https://example.org/pluginfile.php/1/clip.mp4', mediaurl: ''};
        const editor = await open(server);

        const video = editor.q('[data-region="mediapreview"]') as HTMLVideoElement;
        expect(video.getAttribute('src')).toBe('https://example.org/pluginfile.php/1/clip.mp4');
        // Nothing is claimed about the picture before the medium reported its metadata.
        expect(editor.view.container.querySelector('[data-region="novideotrack"]')).toBeNull();
        await act(async() => {
            metadata(video, 12.5, 0);
        });
        expect(editor.q('[data-region="novideotrack"]').textContent).toBe(en('editor_novideotrack'));

        await act(async() => {
            metadata(video, 12.5, 640);
        });
        expect(editor.view.container.querySelector('[data-region="novideotrack"]')).toBeNull();
    });

    it('an audio file never reports a missing picture', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins')]);
        server.media = {mediakind: 'url', mediaurl: 'https://example.org/talk.mp3', mediafileurl: ''};
        const editor = await open(server);

        const video = editor.q('[data-region="mediapreview"]') as HTMLVideoElement;
        expect(video.getAttribute('src')).toBe('https://example.org/talk.mp3');
        await act(async() => {
            metadata(video, 3, 0);
        });
        expect(editor.view.container.querySelector('[data-region="novideotrack"]')).toBeNull();
    });

    it('a cue past the end of the medium is held back once the duration is known', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins'), cue('c2', 2000, 9000, 'Zwei')]);
        server.media = {mediakind: 'file', mediafileurl: 'https://example.org/clip.mp4', mediaurl: ''};
        const editor = await open(server);

        await act(async() => {
            metadata(editor.q('[data-region="mediapreview"]') as HTMLVideoElement, 5, 640);
        });
        await typeTranscript(editor, 'Eins!');
        await editor.click('[data-action="save"]');

        expect((server.callsOf(SAVE)[0].args.cues as Cue[]).map((c) => c.cuekey)).toEqual(['c1']);
        await editor.select('c2');
        expect(editor.inspector().textContent).toContain(en('editor_problem_afterduration'));
        // Clamped to the duration on request.
        await editor.click('[data-action="repaircue"]');
        expect(editor.timefields()[1].value).toBe('00:05.000');
    });

    it('playback drives the playhead, capture and new cues; selecting a cue seeks to it', async() => {
        jest.useFakeTimers();
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins'), cue('c2', 4000, 6000, 'Zwei')]);
        server.media = {mediakind: 'file', mediafileurl: 'https://example.org/clip.mp4', mediaurl: ''};
        const editor = await open(server);
        const video = editor.q('[data-region="mediapreview"]') as HTMLVideoElement;
        await act(async() => {
            metadata(video, 10, 640);
        });

        video.currentTime = 4.5;
        await act(async() => {
            fireEvent.timeUpdate(video);
        });
        const segments = editor.all('.mod_elang-editor-timeline-cue');
        expect(segments[1].className).toContain('active');
        expect(segments[0].className).not.toContain('active');

        // Capture takes the position from the medium.
        const captureend = Array.from(editor.inspector().querySelectorAll('button'))
            .find((button) => button.textContent === en('editor_captureend')) as HTMLButtonElement;
        await act(async() => {
            fireEvent.click(captureend);
        });
        expect(editor.timefields()[1].value).toBe('00:04.500');

        // A new cue starts at the playhead.
        await editor.click('[data-action="addcue"]');
        expect(editor.timefields().map((field) => field.value)).toEqual(['00:04.500', '00:06.500']);

        // Selecting a cue in the list opens it, marks it and moves the medium.
        await editor.select('c2');
        expect(video.currentTime).toBe(4);
        expect(editor.inspector().querySelector('.mod_elang-editor-cue')?.className).toContain('focused');
        await act(async() => {
            jest.advanceTimersByTime(1500);
        });
        await settle();
        expect(editor.inspector().querySelector('.mod_elang-editor-cue')?.className).not.toContain('focused');
        // The same quiet period saved the captured end and the new cue.
        expect(server.callsOf(SAVE)).toHaveLength(1);
        expect(server.cues.get('c1')?.endtime).toBe(4500);
        expect(server.cues.size).toBe(3);
    });

    it('a medium of unknown length checks no cue against a duration', async() => {
        const server = new FakeServer([cue('c1', 2000, 9000, 'Eins')]);
        server.media = {mediakind: 'url', mediaurl: 'https://example.org/live.mp4', mediafileurl: ''};
        const editor = await open(server);
        const video = editor.q('[data-region="mediapreview"]') as HTMLVideoElement;

        await act(async() => {
            metadata(video, NaN, 640);
        });
        video.currentTime = 0;
        await act(async() => {
            fireEvent.timeUpdate(video);
        });
        expect((editor.q('[data-region="playhead"]')).style.left).toBe('0%');

        await typeTranscript(editor, 'Eins!');
        await editor.click('[data-action="save"]');
        expect((server.callsOf(SAVE)[0].args.cues as Cue[]).map((c) => c.cuekey)).toEqual(['c1']);
    });

    it('a repair offered for a playhead that has since moved behind the start changes nothing', async() => {
        const server = new FakeServer([cue('c1', 1000, 2000, 'Eins')]);
        server.media = {mediakind: 'file', mediafileurl: 'https://example.org/clip.mp4', mediaurl: ''};
        const editor = await open(server);
        const video = editor.q('[data-region="mediapreview"]') as HTMLVideoElement;
        await act(async() => {
            metadata(video, 10, 640);
        });
        video.currentTime = 5;
        await act(async() => {
            fireEvent.timeUpdate(video);
        });
        await setEnd(editor, '0');
        await editor.click('[data-action="save"]');
        expect(editor.q('[data-action="repaircue"]')).toBeTruthy();

        // The medium moved before the click, without a rerender in between.
        video.currentTime = 0.5;
        await editor.click('[data-action="repaircue"]');
        expect(editor.timefields()[1].value).toBe('00:00.000');

        // With the playhead after the start again, the offer is applied.
        video.currentTime = 5;
        await editor.click('[data-action="repaircue"]');
        expect(editor.timefields()[1].value).toBe('00:05.000');
    });

    it('a provider medium is not previewed but counts as a first step done', async() => {
        const server = new FakeServer([]);
        server.media = {mediakind: 'provider', mediaurl: '', mediafileurl: ''};
        const editor = await open(server);

        expect(editor.view.container.querySelector('[data-region="mediapreview"]')).toBeNull();
        expect(editor.q('[data-region="onboarding"] .mod_elang-onboarding-done').textContent)
            .toBe(en('editor_onboardingmedia'));
    });

    it('a file without a URL is not previewed', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins')]);
        server.media = {mediakind: 'file', mediaurl: '', mediafileurl: ''};
        const editor = await open(server);

        expect(editor.view.container.querySelector('[data-region="mediapreview"]')).toBeNull();
    });
});

describe('the timeline and the rule generator are wired to the draft', () => {
    it('nudging a cue edge on the timeline changes the cue that is saved', async() => {
        const server = new FakeServer([cue('c1', 1000, 2000, 'Eins'), cue('c2', 4000, 5000, 'Zwei')]);
        const editor = await open(server);

        const end = editor.all('[data-region="cuehandle"]').find((handle) => handle.dataset.edge === 'end') as HTMLElement;
        await act(async() => {
            fireEvent.keyDown(end, {key: 'ArrowRight', shiftKey: true});
        });
        expect(editor.timefields()[1].value).toBe('00:03.000');

        // Clicking the segment opens its cue.
        await act(async() => {
            fireEvent.click(editor.q('.mod_elang-editor-timeline-label'));
        });
        await editor.click('[data-action="save"]');
        expect(server.cues.get('c1')?.endtime).toBe(3000);
        // The other cue is untouched.
        expect(server.cues.get('c2')).toMatchObject({starttime: 4000, endtime: 5000});
    });

    it('generated gaps come from the server for the open cue\'s transcript', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Der Hund bellt')]);
        server.ruleGaps = [{charstart: 4, charlength: 4, solution: 'Hund'}];
        const editor = await open(server);

        await act(async() => {
            fireEvent.change(editor.inspector().querySelector('[data-region="rulegaps"] input') as HTMLInputElement,
                {target: {value: 'Hund'}});
        });
        const generate = Array.from(editor.inspector().querySelectorAll('[data-region="rulegaps"] button'))
            .find((button) => button.textContent === en('editor_rulegenerate')) as HTMLButtonElement;
        await act(async() => {
            fireEvent.click(generate);
        });
        await settle();
        expect(server.callsOf('mod_elang_generate_rule_gaps')[0].args).toMatchObject({
            versionid: 7, transcript: 'Der Hund bellt', rule: {type: 'words', words: ['Hund']},
        });
        expect(editor.status()).toBe(en('editor_rulefound').replace('%count%', '1'));
        await editor.click('[data-action="applyrule"]');
        await editor.click('[data-action="save"]');
        expect(server.cues.get('c1')?.gaps.map((gap) => gap.solution)).toEqual(['Hund']);
    });
});

describe('what the editor shows and sends in detail', () => {
    it('the inspector placeholder and the first steps appear only when they apply', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins')]);
        server.hold(LOAD);
        const editor = await open(server);
        // While loading: no first steps for a draft that may well have cues.
        expect(editor.view.container.querySelector('[data-region="onboarding"]')).toBeNull();
        server.release(LOAD);
        await settle();

        expect(editor.view.container.querySelector('[data-region="onboarding"]')).toBeNull();
        expect(editor.view.container.querySelector('[data-region="nocueselected"]')).toBeNull();
        // No picture warning before the medium reported anything.
        expect(editor.view.container.querySelector('[data-region="novideotrack"]')).toBeNull();
    });

    it('a medium of kind none is not a first step done', async() => {
        const server = new FakeServer([]);
        server.media = {mediakind: 'none', mediaurl: '', mediafileurl: ''};
        const editor = await open(server);
        expect(editor.q('[data-region="onboarding"]').querySelector('.mod_elang-onboarding-done')).toBeNull();
    });

    it('on an empty draft the import offers a plain import and no replace', async() => {
        const server = new FakeServer([]);
        const editor = await open(server);
        await editor.click('[data-action="openimport"]');
        expect(editor.q('[data-action="importapply"]').textContent).toBe(en('editor_importapply'));
        expect(editor.view.container.querySelector('[data-action="importreplace"]')).toBeNull();
    });

    it('a new cue has an empty text and a key marking it as a cue', async() => {
        const server = new FakeServer([]);
        const editor = await open(server);
        await editor.click('[data-action="addcue"]');
        expect(editor.transcript().value).toBe('');
        expect(editor.openCuekey()).toMatch(/^c[a-z0-9]+$/);
    });

    it('appending names nothing as removed; imported cues and gaps are complete and keyed by kind', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Alt')]);
        server.importResult = {cuecount: 1, warnings: [], cues: [
            {sortorder: 1, starttime: 1000, endtime: 2000, transcript: 'Der Hund', transcriptformat: 2,
                gaps: [{charstart: 4, charlength: 4, solution: 'Hund', hintsallowed: true}]},
        ]};
        const editor = await open(server);
        await editor.click('[data-action="openimport"]');
        await editor.click('[data-action="importtabtext"]');
        await act(async() => {
            fireEvent.change(editor.q('[data-region="importtext"]'), {target: {value: 'WEBVTT'}});
        });
        await editor.click('[data-action="importpreview"]');
        await editor.click('[data-action="importapply"]');
        await editor.click('[data-action="save"]');

        const sent = server.callsOf(SAVE)[0].args;
        expect(sent.removedcuekeys).toEqual([]);
        expect(Array.from(server.cues.keys())[0]).toBe('c1');
        const imported = (sent.cues as Cue[])[1];
        expect(imported.cuekey).toMatch(/^c[a-z0-9]+$/);
        expect(imported.gaps[0].gapkey).toMatch(/^g[a-z0-9]+$/);
        expect(imported.gaps[0]).toMatchObject({
            charstart: 4, charlength: 4, solution: 'Hund', gradingalgorithm: 'exact', maxlength: 0, linkurl: '',
            answers: [], hints: [{level: 1, hinttype: 'solution', hinttext: 'Hund', penalty: 0}],
        });
    });

    it('the save state is shown with its own class, and problems do not hide that edits are pending', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins'), cue('c2', 1000, 2000, 'Zwei')]);
        const editor = await open(server);

        await setEnd(editor, '0');
        await editor.click('[data-action="save"]');
        expect(editor.savestate()).toBe(en('editor_savedwithproblems'));
        expect(editor.q('[data-region="savestate"]').className).toContain(' saved');

        await editor.select('c2');
        await typeTranscript(editor, 'Zwei!');
        expect(editor.savestate()).toBe(en('editor_unsaved'));
        expect(editor.q('[data-region="savestate"]').className).toContain(' dirty');

        server.failNext(SAVE, new Error('offline'));
        await editor.click('[data-action="save"]');
        expect(editor.savestate()).toBe(en('editor_autosaveerror'));
        expect(editor.q('[data-region="savestate"]').className).toContain(' error');
    });

    it('closing the editor cancels a pending autosave', async() => {
        jest.useFakeTimers();
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins')]);
        const editor = await open(server);
        await typeTranscript(editor, 'Eins!');
        editor.view.unmount();
        await act(async() => {
            jest.advanceTimersByTime(5000);
        });
        await settle();
        expect(server.callsOf(SAVE)).toHaveLength(0);
    });

    it('selecting a cue scrolls its list entry into view', async() => {
        const server = new FakeServer([cue('c1', 0, 1000, 'Eins'), cue('c2', 1000, 2000, 'Zwei')]);
        const editor = await open(server);
        const scrolled: Array<{element: Element; options: unknown}> = [];
        const original = Element.prototype.scrollIntoView;
        Element.prototype.scrollIntoView = function(this: Element, options?: unknown): void {
            scrolled.push({element: this, options});
        };
        try {
            await editor.select('c2');
            expect(scrolled).toEqual([{
                element: editor.q('[data-region="cuelist"] [data-cuekey="c2"]'),
                options: {behavior: 'smooth', block: 'nearest'},
            }]);

            // A cue the search hides has no entry to scroll to; opening it
            // from the timeline still works.
            await act(async() => {
                fireEvent.change(editor.q('[data-region="cuesearch"]'), {target: {value: 'Zwei'}});
            });
            await act(async() => {
                fireEvent.click(editor.all('.mod_elang-editor-timeline-label')[0]);
            });
            expect(editor.openCuekey()).toBe('c1');
            expect(scrolled).toHaveLength(1);
        } finally {
            Element.prototype.scrollIntoView = original;
        }
    });

    it('no waveform is fetched for a medium that is not previewed', async() => {
        const scope = window as unknown as {AudioContext?: unknown};
        const originalFetch = globalThis.fetch;
        const fetched = jest.fn(async() => ({arrayBuffer: async() => new ArrayBuffer(4)}) as unknown as Response);
        scope.AudioContext = class {
            decodeAudioData(): Promise<never> {
                return Promise.reject(new Error('no'));
            }
        };
        globalThis.fetch = fetched as unknown as typeof fetch;
        try {
            const server = new FakeServer([cue('c1', 0, 1000, 'Eins')]);
            server.media = {mediakind: 'provider', mediaurl: '', mediafileurl: ''};
            await open(server);
            expect(fetched).not.toHaveBeenCalled();

            const other = new FakeServer([cue('c1', 0, 1000, 'Eins')]);
            other.media = {mediakind: 'file', mediafileurl: 'https://example.org/clip.mp4', mediaurl: ''};
            await open(other);
            expect(fetched).toHaveBeenCalledWith('https://example.org/clip.mp4');
        } finally {
            delete scope.AudioContext;
            globalThis.fetch = originalFetch;
        }
    });
});
