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
 * Tests for the player's progress line and finishing the attempt.
 *
 * @module     mod_elang/tests/amd/player-controls
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {ATTEMPTID, compilePlayerFirst, CueFixture, settle, startPlayer, StartedPlayer, type} from '../support/player';

compilePlayerFirst();

afterEach(() => {
    document.body.innerHTML = '';
});

const finishButton = (p: StartedPlayer): HTMLButtonElement =>
    p.player.querySelector('.mod_elang-finishbtn') as HTMLButtonElement;

const progress = (p: StartedPlayer): HTMLElement => p.player.querySelector('[data-region="progress"]') as HTMLElement;

describe('progress', () => {
    test('counts answered gaps, announced politely beside the finish button', async() => {
        const p = await startPlayer({responses: [
            {gapid: 101, responsetext: 'chat', resultstate: 'exact', tries: 1, hintlevel: 0},
        ]});

        expect(progress(p).textContent).toBe('Gaps answered: 1 of 3');
        expect(progress(p).getAttribute('role')).toBe('status');
        expect(progress(p).getAttribute('aria-live')).toBe('polite');
        expect(progress(p).nextElementSibling).toBe(finishButton(p));
        expect(progress(p).className).toBe('mod_elang-progress mr-3 me-3');
        // Exactly these two, replacing whatever the region held.
        expect(progress(p).parentElement?.childNodes).toHaveLength(2);
        expect(finishButton(p).type).toBe('button');
        expect(finishButton(p).textContent).toBe(p.str.pack.player_finish);
        // Incomplete: finishing is possible but not the suggested action.
        expect(finishButton(p).classList.contains('btn-outline-primary')).toBe(true);
        expect(finishButton(p).classList.contains('btn-primary')).toBe(false);
    });

    test('follows what is typed, before anything is submitted', async() => {
        const p = await startPlayer();

        type(p.inputs()[0], 'chat');
        expect(progress(p).textContent).toBe('Gaps answered: 1 of 3');
        type(p.inputs()[1], 'x');
        type(p.inputs()[2], 'y');
        expect(progress(p).textContent).toBe('Gaps answered: 3 of 3');
        expect(finishButton(p).classList.contains('btn-primary')).toBe(true);
        expect(finishButton(p).classList.contains('btn-outline-primary')).toBe(false);

        type(p.inputs()[2], '  ');
        expect(progress(p).textContent).toBe('Gaps answered: 2 of 3');
    });

    test('input outside a gap does not recount', async() => {
        const p = await startPlayer();
        const other = document.createElement('input');
        p.player.appendChild(other);
        type(p.inputs()[0], 'chat');
        p.inputs()[0].value = '';

        type(other, 'x');

        expect(progress(p).textContent).toBe('Gaps answered: 1 of 3');
    });

    test('an exercise without gaps shows no count', async() => {
        const cues: CueFixture[] = [{id: 1, starttime: 0, endtime: 1000, transcript: 'Only listening.', gaps: []}];
        const p = await startPlayer({cues});

        expect(progress(p).textContent).toBe('');
        expect(finishButton(p)).not.toBeNull();
    });
});

describe('finishing', () => {
    test('a complete attempt finishes without asking, locks the gaps and shows the score', async() => {
        const p = await startPlayer();
        type(p.inputs()[0], 'chat');
        type(p.inputs()[1], 'poisson');
        type(p.inputs()[2], 'Il');
        p.server.score = 0.666;

        finishButton(p).click();
        await settle();

        expect(p.notification.default.saveCancelPromise).not.toHaveBeenCalled();
        expect(p.ajax.argsOf('mod_elang_finish_attempt')).toEqual([{attemptid: ATTEMPTID}]);
        expect(p.status()).toBe('Attempt finished. Score: 67%');
        expect(p.score()).toBe('Score: 67%');
        expect(p.inputs().every((input) => input.disabled)).toBe(true);
        expect(Array.from(p.player.querySelectorAll('.mod_elang-hintbtn'))
            .every((button) => (button as HTMLButtonElement).disabled)).toBe(true);
        // The check buttons as well: Orca's keyboard run reached them after
        // finishing, still enabled (#53 DoD1).
        const checks = Array.from(p.player.querySelectorAll('.mod_elang-gapsubmit')) as HTMLButtonElement[];
        expect(checks.length).toBeGreaterThan(0);
        expect(checks.every((button) => button.disabled)).toBe(true);
        expect(finishButton(p).disabled).toBe(true);
    });

    // Disabling the focused button dropped the focus to the document: Orca 46
    // said the page title and the next Tab went to the footer (#53 DoD1).
    test('the focus on the finish button moves to the result instead of being lost', async() => {
        const p = await startPlayer();
        type(p.inputs()[0], 'chat');
        type(p.inputs()[1], 'poisson');
        type(p.inputs()[2], 'Il');
        finishButton(p).focus();

        finishButton(p).click();
        await settle();

        const status = p.player.querySelector('[data-region="status"]') as HTMLElement;
        expect(document.activeElement).toBe(status);
        expect(status.getAttribute('tabindex')).toBe('-1');
        expect(status.textContent).toBe('Attempt finished. Score: 0%');
    });

    test('a focus outside the player is left where it is', async() => {
        const p = await startPlayer();
        type(p.inputs()[0], 'chat');
        type(p.inputs()[1], 'poisson');
        type(p.inputs()[2], 'Il');
        const elsewhere = document.createElement('button');
        document.body.appendChild(elsewhere);
        elsewhere.focus();

        finishButton(p).click();
        await settle();

        expect(document.activeElement).toBe(elsewhere);
        expect((p.player.querySelector('[data-region="status"]') as HTMLElement).hasAttribute('tabindex')).toBe(false);
        elsewhere.remove();
    });

    // A pointer click on a button that takes no focus (Safari) or a finish
    // after the focus was lost leaves it on the page itself; disabling the
    // gaps must not leave it there either (#53 DoD1).
    test('a focus that is on the page itself also moves to the result', async() => {
        const p = await startPlayer();
        type(p.inputs()[0], 'chat');
        type(p.inputs()[1], 'poisson');
        type(p.inputs()[2], 'Il');
        (document.activeElement as HTMLElement | null)?.blur();
        expect(document.activeElement).toBe(document.body);

        finishButton(p).click();
        await settle();

        const status = p.player.querySelector('[data-region="status"]') as HTMLElement;
        expect(document.activeElement).toBe(status);
        expect(status.getAttribute('tabindex')).toBe('-1');
    });

    test('an incomplete attempt asks first, in Moodle\'s dialogue, naming how many gaps are empty', async() => {
        const p = await startPlayer();
        type(p.inputs()[0], 'chat');

        finishButton(p).click();
        await settle();

        expect(p.notification.default.saveCancelPromise).toHaveBeenCalledWith(
            p.str.pack.player_finish,
            'Empty gaps remaining: 2. Finish the attempt anyway?',
            p.str.pack.player_finish,
            {triggerElement: finishButton(p)},
        );
        expect(p.ajax.argsOf('mod_elang_finish_attempt')).toHaveLength(1);
        expect(p.status()).toBe('Attempt finished. Score: 0%');
    });

    test('cancelling the question finishes nothing and is not an error', async() => {
        const p = await startPlayer();
        p.notification.answer(false);

        finishButton(p).click();
        await settle();

        expect(p.ajax.argsOf('mod_elang_finish_attempt')).toEqual([]);
        expect(p.log.error).not.toHaveBeenCalled();
        expect(finishButton(p).disabled).toBe(false);
        expect(p.status()).toBe(p.str.pack.player_ready);
    });

    test('waits for an answer still being sent, so it is not refused as late', async() => {
        let release: () => void = () => undefined;
        const p = await startPlayer({before: (started) => {
            started.ajax.respond('mod_elang_submit_response', (args) => new Promise((resolve) => {
                release = () => resolve(started.server.submit(args));
            }));
        }});
        type(p.inputs()[0], 'chat');
        type(p.inputs()[1], 'poisson');
        type(p.inputs()[2], 'Il');
        p.inputs()[2].dispatchEvent(new FocusEvent('blur'));

        finishButton(p).click();
        await settle();
        expect(p.ajax.argsOf('mod_elang_finish_attempt')).toEqual([]);

        release();
        await settle();

        const order = p.ajax.requests.map((request) => request.methodname).slice(-2);
        expect(order).toEqual(['mod_elang_submit_response', 'mod_elang_finish_attempt']);
        expect(p.server.responses.get(103)?.resultstate).toBe('exact');
        expect(p.status()).toBe('Attempt finished. Score: 33%');
    });

    test('a failed submit does not stop finishing', async() => {
        const p = await startPlayer({before: (started) => {
            started.ajax.respond('mod_elang_submit_response', () => Promise.reject(new Error('offline')));
        }});
        type(p.inputs()[0], 'chat');
        type(p.inputs()[1], 'poisson');
        type(p.inputs()[2], 'Il');
        p.inputs()[2].dispatchEvent(new FocusEvent('blur'));

        finishButton(p).click();
        await settle();

        expect(p.ajax.argsOf('mod_elang_finish_attempt')).toHaveLength(1);
    });

    test('a refused finish shows the server\'s reason and leaves the attempt open', async() => {
        const p = await startPlayer({before: (started) => {
            started.ajax.respond('mod_elang_finish_attempt', () => {
                throw {errorcode: 'error_attemptnotinprogress', message: 'Dieser Versuch ist bereits abgeschlossen.'};
            });
        }});
        p.inputs().forEach((input) => type(input, 'x'));

        finishButton(p).click();
        await settle();

        expect(p.status()).toBe('Dieser Versuch ist bereits abgeschlossen.');
        expect(p.log.error).toHaveBeenCalledTimes(1);
        expect(p.inputs().some((input) => input.disabled)).toBe(false);
    });

    test('a failed finish on a page without a status line is only logged', async() => {
        const p = await startPlayer({regions: ['media', 'transcript', 'controls'], before: (started) => {
            started.ajax.respond('mod_elang_finish_attempt', () => Promise.reject(new TypeError('Failed to fetch')));
        }});
        p.inputs().forEach((input) => type(input, 'x'));

        finishButton(p).click();
        await settle();

        expect(p.log.error).toHaveBeenCalledWith(new TypeError('Failed to fetch'));
    });

    test('finishing on a page without a status line still locks the gaps', async() => {
        const p = await startPlayer({regions: ['media', 'transcript', 'controls']});
        p.inputs().forEach((input) => type(input, 'x'));

        finishButton(p).click();
        await settle();

        expect(p.inputs().every((input) => input.disabled)).toBe(true);
        expect(p.log.error).not.toHaveBeenCalled();
    });
});
