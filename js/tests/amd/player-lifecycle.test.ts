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
 * Tests for the player's start-up: attempt, exercise, transcript, resume, failure.
 *
 * @module     mod_elang/tests/amd/player-lifecycle
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {loadAmd} from '../support/amd';
import {ATTEMPTID, compilePlayerFirst, CueFixture, LOADERROR, PlayerModule, settle, startPlayer} from '../support/player';

compilePlayerFirst();

afterEach(() => {
    document.body.innerHTML = '';
});

describe('init()', () => {
    test('does nothing on a page without a player', async() => {
        const amd = loadAmd<PlayerModule>('player');

        amd.module.init(4);
        await settle();

        expect(amd.str.batches).toHaveLength(0);
        expect(amd.ajax.requests).toHaveLength(0);
    });

    test('starts the attempt for the course module and reads only that attempt', async() => {
        const p = await startPlayer();

        expect(p.ajax.argsOf('mod_elang_start_attempt')).toEqual([{cmid: 4}]);
        expect(p.ajax.argsOf('mod_elang_get_attempt_exercise')).toEqual([{attemptid: ATTEMPTID}]);
        expect(p.ajax.argsOf('mod_elang_get_attempt_cues')).toEqual([{attemptid: ATTEMPTID, offset: 0, limit: 50}]);
        expect(p.ajax.argsOf('mod_elang_get_attempt_state')).toEqual([{attemptid: ATTEMPTID}]);
        expect(p.status()).toBe(p.str.pack.player_ready);
        expect(p.log.error).not.toHaveBeenCalled();
    });

    test('asks for its strings once, and every one exists in the English pack', async() => {
        const p = await startPlayer();

        expect(p.str.batches).toHaveLength(1);
        expect(p.str.batches[0].every((request) => request.component === 'mod_elang')).toBe(true);
        expect(p.str.missing).toEqual([]);
    });

    test.each([
        ['core/str', (p: {str: {failWith: (e: Error) => void}}) => p.str.failWith(new Error('string service down'))],
        ['start_attempt', (p: {ajax: {respond: (m: string, h: () => unknown) => void}}) =>
            p.ajax.respond('mod_elang_start_attempt', () => {
                throw {errorcode: 'nopermissions', message: 'Sorry, but you do not currently have permissions'};
            })],
    ])('a failing %s shows the message the server rendered into the page', async(_name, breakit) => {
        const p = await startPlayer({before: (started) => breakit(started as never)});

        expect(p.log.error).toHaveBeenCalledTimes(1);
        expect(p.status()).toBe(LOADERROR);
        const status = p.player.querySelector('[data-region="status"]') as HTMLElement;
        expect(status.classList.contains('alert')).toBe(true);
        expect(status.classList.contains('alert-danger')).toBe(true);
    });

    test('without a rendered message the loading text stays rather than an English fallback', async() => {
        const p = await startPlayer({loaderror: null, before: (started) => started.str.failWith(new Error('down'))});

        expect(p.log.error).toHaveBeenCalledTimes(1);
        expect(p.status()).toBe('Loading the exercise…');
    });

    test('a failure on a page without a status line is logged and nothing else breaks', async() => {
        const p = await startPlayer({regions: ['media', 'transcript'],
            before: (started) => started.str.failWith(new Error('down'))});

        expect(p.log.error).toHaveBeenCalledTimes(1);
        expect(p.player.textContent).toBe('');
    });

    test('a page without status, score or controls regions still renders the exercise', async() => {
        const p = await startPlayer({regions: ['media', 'transcript']});

        expect(p.log.error).not.toHaveBeenCalled();
        expect(p.inputs()).toHaveLength(3);
        expect(p.player.querySelector('.mod_elang-finishbtn')).toBeNull();
    });
});

describe('transcript', () => {
    test('renders each cue as a list item with its times, its language and its own direction', async() => {
        const p = await startPlayer({exercise: {language: 'pt_br'}});

        const items = Array.from(p.player.querySelectorAll('ol.mod_elang-cues > li.mod_elang-cue')) as HTMLElement[];
        expect(items.map((item) => item.dataset.cueid)).toEqual(['11', '12', '13']);
        expect(items.map((item) => [item.dataset.starttime, item.dataset.endtime]))
            .toEqual([['0', '2000'], ['2000', '5000'], ['7000', '9000']]);
        // Moodle's pt_br becomes the BCP 47 tag pt-br (WCAG 3.1.2).
        expect(items.every((item) => item.lang === 'pt-br')).toBe(true);
        expect(items.every((item) => item.dir === 'auto')).toBe(true);
        expect(items[0].textContent).toBe('Le  mange le .');
        expect(items[2].textContent).toBe('Fin.');
    });

    test('an exercise without a known language puts no lang attribute on the cues', async() => {
        const p = await startPlayer({exercise: {language: ''}});

        expect(p.cue(11).hasAttribute('lang')).toBe(false);
    });

    test('transcript text is inserted as text, never as markup', async() => {
        const cues: CueFixture[] = [{id: 1, starttime: 0, endtime: 1000,
            transcript: '<img src=x onerror="alert(1)">{{gap:a}}<b>bold</b> $& $1', gaps: [{id: 5, gapkey: 'a', solution: 'x'}]}];
        const p = await startPlayer({cues});

        const item = p.cue(1);
        expect(item.querySelector('img, b')).toBeNull();
        expect(item.textContent).toBe('<img src=x onerror="alert(1)"><b>bold</b> $& $1');
    });

    test('numbers the gaps across cues for their accessible names', async() => {
        const p = await startPlayer();

        expect(p.inputs().map((input) => input.getAttribute('aria-label'))).toEqual(['Gap 1', 'Gap 2', 'Gap 3']);
    });

    test('a token without a gap record becomes a disabled field with no controls', async() => {
        const cues: CueFixture[] = [{id: 1, starttime: 0, endtime: 1000, transcript: 'a {{gap:gone}} b', gaps: []}];
        const p = await startPlayer({cues});

        const input = p.player.querySelector('input.mod_elang-gap') as HTMLInputElement;
        expect(input.disabled).toBe(true);
        const wrap = input.closest('.mod_elang-gapwrap') as HTMLElement;
        expect(wrap.hasAttribute('data-gapid')).toBe(false);
        expect(wrap.querySelector('button')).toBeNull();
    });

    test('loads every page of a long transcript at once and appends them in order', async() => {
        const cues: CueFixture[] = Array.from({length: 120}, (_, index) => ({
            id: 1000 + index, starttime: index * 1000, endtime: index * 1000 + 900, transcript: 'cue ' + index, gaps: []}));
        const p = await startPlayer({cues});

        expect(p.ajax.argsOf('mod_elang_get_attempt_cues').map((args) => args.offset)).toEqual([0, 50, 100]);
        const ids = Array.from(p.player.querySelectorAll('.mod_elang-cue')).map((item) => (item as HTMLElement).dataset.cueid);
        expect(ids).toEqual(cues.map((cue) => String(cue.id)));
    });

    test('an empty page does not break the transcript', async() => {
        const p = await startPlayer({before: (started) => {
            started.ajax.respond('mod_elang_get_attempt_cues', () => ({cues: [], totalcues: 3, offset: 0, limit: 50}));
        }});

        expect(p.player.querySelectorAll('.mod_elang-cue')).toHaveLength(0);
        expect(p.status()).toBe(p.str.pack.player_ready);
    });

    test('a version without cues asks for no page at all', async() => {
        const p = await startPlayer({cues: []});

        expect(p.ajax.argsOf('mod_elang_get_attempt_cues')).toEqual([]);
        expect(p.status()).toBe(p.str.pack.player_ready);
    });

    test('a gap with a per-gap maximum length limits the field, one without does not', async() => {
        const cues: CueFixture[] = [{id: 1, starttime: 0, endtime: 1000, transcript: '{{gap:a}} {{gap:b}}',
            gaps: [{id: 5, gapkey: 'a', solution: 'x', maxlength: 12}, {id: 6, gapkey: 'b', solution: 'y'}]}];
        const p = await startPlayer({cues});

        expect(p.inputs()[0].maxLength).toBe(12);
        expect(p.inputs()[1].hasAttribute('maxlength')).toBe(false);
    });

    test('a gap link opens in a new tab without an opener or referrer and names its gap', async() => {
        const cues: CueFixture[] = [{id: 1, starttime: 0, endtime: 1000, transcript: '{{gap:a}} {{gap:b}}',
            gaps: [{id: 5, gapkey: 'a', solution: 'x', linkurl: 'https://dictionary.test/chat'},
                {id: 6, gapkey: 'b', solution: 'y'}]}];
        const p = await startPlayer({cues});

        const link = p.wrap(5).querySelector('a.mod_elang-gaplink') as HTMLAnchorElement;
        expect(link.href).toBe('https://dictionary.test/chat');
        expect(link.target).toBe('_blank');
        expect(link.rel).toBe('noopener noreferrer');
        expect(link.textContent).toBe(p.str.pack.player_gaplink);
        expect(link.getAttribute('aria-label')).toBe('Open link: Gap 1');
        expect(p.wrap(6).querySelector('a')).toBeNull();
    });

    test('gap inputs take the direction of what is typed and do not autocomplete', async() => {
        const p = await startPlayer();

        const input = p.inputs()[0];
        expect(input.dir).toBe('auto');
        expect(input.getAttribute('autocomplete')).toBe('off');
        expect(input.type).toBe('text');
        const state = p.gapstate(101);
        expect(state.getAttribute('role')).toBe('status');
        expect(state.getAttribute('aria-live')).toBe('polite');
    });
});

describe('outdated attempts', () => {
    test('an attempt on an earlier version says so first, as a status', async() => {
        const p = await startPlayer({exercise: {outdated: true}});

        const notice = p.player.firstElementChild as HTMLElement;
        expect(notice.classList.contains('mod_elang-outdated')).toBe(true);
        expect(notice.getAttribute('role')).toBe('status');
        expect(notice.textContent).toBe(p.str.pack.player_outdatedattempt);
    });

    test('a current attempt shows no such notice', async() => {
        const p = await startPlayer();

        expect(p.player.querySelector('.mod_elang-outdated')).toBeNull();
    });
});

describe('resuming an attempt', () => {
    test('restores text, tries, hint level and result of each answered gap', async() => {
        const p = await startPlayer({score: 0.5, responses: [
            {gapid: 101, responsetext: 'chat', resultstate: 'exact', tries: 2, hintlevel: 1},
            {gapid: 102, responsetext: 'poison', resultstate: 'incorrect', tries: 1, hintlevel: 0},
        ]});

        const [first, second, third] = p.inputs();
        expect(first.value).toBe('chat');
        expect(second.value).toBe('poison');
        expect(third.value).toBe('');

        expect(p.wrap(101).dataset.tries).toBe('2');
        expect(p.wrap(101).dataset.hintlevel).toBe('1');
        expect(p.wrap(101).classList.contains('mod_elang-correct')).toBe(true);
        expect(p.wrap(101).classList.contains('mod_elang-hinted')).toBe(true);
        expect(p.gapstate(101).getAttribute('title')).toBe('Correct — Hint used');

        expect(p.wrap(102).classList.contains('mod_elang-incorrect')).toBe(true);
        expect(p.wrap(102).classList.contains('mod_elang-hinted')).toBe(false);
        expect(p.gapstate(102).getAttribute('title')).toBe('Incorrect');

        expect(p.wrap(103).dataset.tries).toBe('0');
        expect(p.score()).toBe('Score: 50%');
    });

    test('a hint taken before any answer is shown as hint used, not as a result', async() => {
        const p = await startPlayer({responses: [
            {gapid: 103, responsetext: '', resultstate: 'empty', tries: 0, hintlevel: 2},
        ]});

        expect(p.wrap(103).dataset.hintlevel).toBe('2');
        expect(p.wrap(103).classList.contains('mod_elang-hinted')).toBe(true);
        expect(p.gapstate(103).textContent).toBe(p.str.pack.player_statehinted);
        expect(p.inputs()[2].value).toBe('');
    });

    test('a stored row with neither tries nor hints shows nothing', async() => {
        const p = await startPlayer({responses: [
            {gapid: 101, responsetext: '', resultstate: 'empty', tries: 0, hintlevel: 0},
        ]});

        expect(p.gapstate(101).textContent).toBe('');
        expect(p.wrap(101).classList.contains('mod_elang-hinted')).toBe(false);
        expect(p.wrap(101).classList.contains('mod_elang-empty')).toBe(false);
    });

    test('a stored response for a gap that is not on the page is ignored', async() => {
        const p = await startPlayer({responses: [
            {gapid: 999, responsetext: 'x', resultstate: 'exact', tries: 1, hintlevel: 0},
        ]});

        expect(p.log.error).not.toHaveBeenCalled();
        expect(p.inputs().every((input) => input.value === '')).toBe(true);
    });

    test('a response stored as empty after a try shows the empty state without an icon', async() => {
        const p = await startPlayer({responses: [
            {gapid: 101, responsetext: '', resultstate: 'empty', tries: 1, hintlevel: 0},
        ]});

        expect(p.wrap(101).classList.contains('mod_elang-empty')).toBe(true);
        expect(p.gapstate(101).querySelector('i')).toBeNull();
        expect(p.gapstate(101).hasAttribute('title')).toBe(false);
    });

    test('an unknown result state from the server falls back to empty', async() => {
        const p = await startPlayer({responses: [
            {gapid: 101, responsetext: 'x', resultstate: 'partial', tries: 1, hintlevel: 0},
        ]});

        expect(p.wrap(101).classList.contains('mod_elang-empty')).toBe(true);
    });

    test('a state without a score leaves the score line alone', async() => {
        const p = await startPlayer({before: (started) => {
            started.ajax.respond('mod_elang_get_attempt_state', () => ({responses: []}));
        }});

        expect(p.score()).toBe('');
    });
});
