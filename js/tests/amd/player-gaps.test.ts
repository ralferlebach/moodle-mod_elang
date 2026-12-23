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
 * Tests for answering and hints in the player.
 *
 * What is sent when, with which tries count, what the learner reads for each
 * result and for each kind of failure.
 *
 * @module     mod_elang/tests/amd/player-gaps
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {ATTEMPTID, compilePlayerFirst, press, settle, startPlayer, type} from '../support/player';

compilePlayerFirst();

afterEach(() => {
    document.body.innerHTML = '';
});

/**
 * Click an element.
 *
 * @param element The element
 */
const click = (element: Element): void => {
    (element as HTMLElement).click();
};

describe('submitting an answer', () => {
    test('Enter sends the trimmed answer with the tries count last seen and shows the result', async() => {
        const p = await startPlayer();
        const input = p.inputs()[0];
        type(input, '  chat ');

        press(input, 'Enter');
        await settle();

        expect(p.ajax.argsOf('mod_elang_submit_response')).toEqual([
            {attemptid: ATTEMPTID, gapid: 101, responsetext: 'chat', expectedtries: 0},
        ]);
        expect(p.wrap(101).dataset.tries).toBe('1');
        expect(p.wrap(101).classList.contains('mod_elang-correct')).toBe(true);
        const state = p.gapstate(101);
        expect(state.querySelector('i')?.className).toBe('fa fa-check');
        expect(state.querySelector('i')?.getAttribute('aria-hidden')).toBe('true');
        expect(state.querySelector('.sr-only')?.textContent).toBe('Correct');
        expect(state.getAttribute('title')).toBe('Correct');
        expect(p.score()).toBe('Score: 33%');
    });

    test('a second try carries the advanced count and replaces the previous result', async() => {
        const p = await startPlayer();
        const button = p.wrap(102).querySelector('.mod_elang-gapsubmit') as HTMLButtonElement;
        const input = p.inputs()[1];

        type(input, 'poison');
        click(button);
        await settle();
        expect(p.wrap(102).classList.contains('mod_elang-incorrect')).toBe(true);
        expect(p.gapstate(102).querySelector('i')?.className).toBe('fa fa-times');

        type(input, 'poisson');
        click(button);
        await settle();

        expect(p.ajax.argsOf('mod_elang_submit_response').map((args) => args.expectedtries)).toEqual([0, 1]);
        expect(p.wrap(102).classList.contains('mod_elang-incorrect')).toBe(false);
        expect(p.wrap(102).classList.contains('mod_elang-correct')).toBe(true);
        expect(p.server.responses.get(102)?.tries).toBe(2);
    });

    test('an accepted-but-not-exact result has its own icon and wording', async() => {
        const p = await startPlayer({before: (started) => {
            started.ajax.respond('mod_elang_submit_response', () => ({resultstate: 'wordrecognized', accepted: true, score: 1}));
        }});
        type(p.inputs()[0], 'chats');

        press(p.inputs()[0], 'Enter');
        await settle();

        expect(p.wrap(101).classList.contains('mod_elang-accepted')).toBe(true);
        expect(p.gapstate(101).querySelector('i')?.className).toBe('fa fa-exclamation-triangle');
        expect(p.gapstate(101).getAttribute('title')).toBe(p.str.pack.player_stateaccepted);
        expect(p.score()).toBe('Score: 100%');
    });

    test('a result that comes back empty clears the previous icon and tooltip', async() => {
        const results = ['incorrect', 'empty'];
        const p = await startPlayer({before: (started) => {
            started.ajax.respond('mod_elang_submit_response', () => ({resultstate: results.shift(), accepted: false}));
        }});
        const button = p.wrap(101).querySelector('.mod_elang-gapsubmit') as HTMLButtonElement;
        type(p.inputs()[0], 'x');
        button.click();
        await settle();
        expect(p.gapstate(101).hasAttribute('title')).toBe(true);

        button.click();
        await settle();

        expect(p.wrap(101).classList.contains('mod_elang-empty')).toBe(true);
        expect(p.wrap(101).classList.contains('mod_elang-incorrect')).toBe(false);
        expect(p.gapstate(101).hasAttribute('title')).toBe(false);
        expect(p.gapstate(101).textContent).toBe('');
        // No score in the answer: the score line keeps the resumed state's.
        expect(p.score()).toBe('Score: 0%');
    });

    test('an empty or blank gap is never sent', async() => {
        const p = await startPlayer();
        const input = p.inputs()[0];

        press(input, 'Enter');
        type(input, '   ');
        click(p.wrap(101).querySelector('.mod_elang-gapsubmit') as Element);
        input.dispatchEvent(new FocusEvent('blur'));
        await settle();

        expect(p.ajax.argsOf('mod_elang_submit_response')).toEqual([]);
    });

    test('other keys do not submit', async() => {
        const p = await startPlayer();
        type(p.inputs()[0], 'chat');

        press(p.inputs()[0], 'a');
        await settle();

        expect(p.ajax.argsOf('mod_elang_submit_response')).toEqual([]);
    });

    test('a submit while the previous one is still on its way is not sent twice', async() => {
        let release: (value: unknown) => void = () => undefined;
        const p = await startPlayer({before: (started) => {
            started.ajax.respond('mod_elang_submit_response', (args) => new Promise((resolve) => {
                release = () => resolve(started.server.submit(args));
            }));
        }});
        const input = p.inputs()[0];
        type(input, 'chat');

        press(input, 'Enter');
        press(input, 'Enter');
        input.dispatchEvent(new FocusEvent('blur'));
        await settle();
        expect(p.ajax.argsOf('mod_elang_submit_response')).toHaveLength(1);
        expect(p.wrap(101).dataset.submitting).toBe('1');

        release(null);
        await settle();
        expect(p.wrap(101).dataset.submitting).toBe('0');
        expect(p.server.responses.get(101)?.tries).toBe(1);
    });

    test('leaving the field submits a changed answer', async() => {
        const p = await startPlayer();
        const input = p.inputs()[2];
        type(input, 'Il');

        input.dispatchEvent(new FocusEvent('blur', {relatedTarget: document.body}));
        await settle();

        expect(p.ajax.argsOf('mod_elang_submit_response')).toEqual([
            {attemptid: ATTEMPTID, gapid: 103, responsetext: 'Il', expectedtries: 0},
        ]);
    });

    test.each(['mod_elang-gapsubmit', 'mod_elang-hintbtn'])(
        'leaving the field for its own %s button is not a second submit', async(cls) => {
            const p = await startPlayer();
            const input = p.inputs()[0];
            type(input, 'chat');
            const own = p.wrap(101).querySelector('.' + cls) as HTMLElement;

            input.dispatchEvent(new FocusEvent('blur', {relatedTarget: own}));
            await settle();

            expect(p.ajax.argsOf('mod_elang_submit_response')).toEqual([]);
        });

    test('leaving the field for another gap\'s button does submit', async() => {
        const p = await startPlayer();
        const input = p.inputs()[0];
        type(input, 'chat');
        const other = p.wrap(102).querySelector('.mod_elang-hintbtn') as HTMLElement;

        input.dispatchEvent(new FocusEvent('blur', {relatedTarget: other}));
        await settle();

        expect(p.ajax.argsOf('mod_elang_submit_response')).toHaveLength(1);
    });

    test('leaving a field whose answer was already graded does not count another try', async() => {
        const p = await startPlayer();
        const input = p.inputs()[0];
        type(input, 'chat');
        press(input, 'Enter');
        await settle();

        // Tabbing through the transcript passes every gap; an unchanged answer
        // is not a new try, and the teacher's report must not say it was.
        input.dispatchEvent(new FocusEvent('blur'));
        await settle();

        expect(p.ajax.argsOf('mod_elang_submit_response')).toHaveLength(1);
        expect(p.server.responses.get(101)?.tries).toBe(1);
    });

    test('leaving a field restored from an earlier session unchanged does not count another try', async() => {
        const p = await startPlayer({responses: [
            {gapid: 101, responsetext: 'chien', resultstate: 'incorrect', tries: 1, hintlevel: 0},
        ]});
        const input = p.inputs()[0];

        input.dispatchEvent(new FocusEvent('blur'));
        await settle();
        expect(p.ajax.argsOf('mod_elang_submit_response')).toEqual([]);

        type(input, 'chat');
        input.dispatchEvent(new FocusEvent('blur'));
        await settle();
        expect(p.ajax.argsOf('mod_elang_submit_response')).toEqual([
            {attemptid: ATTEMPTID, gapid: 101, responsetext: 'chat', expectedtries: 1},
        ]);
    });

    test('surrounding spaces do not make a graded answer a new one', async() => {
        const p = await startPlayer();
        const input = p.inputs()[0];
        type(input, 'chat');
        press(input, 'Enter');
        await settle();

        type(input, ' chat  ');
        input.dispatchEvent(new FocusEvent('blur'));
        await settle();

        expect(p.ajax.argsOf('mod_elang_submit_response')).toHaveLength(1);
    });

    test('leaving the field for its own link does submit: following a link is not checking the answer', async() => {
        const cues = [{id: 1, starttime: 0, endtime: 1000, transcript: '{{gap:a}}',
            gaps: [{id: 5, gapkey: 'a', solution: 'x', linkurl: 'https://dictionary.test/x'}]}];
        const p = await startPlayer({cues});
        const input = p.inputs()[0];
        type(input, 'x');

        input.dispatchEvent(new FocusEvent('blur', {relatedTarget: p.wrap(5).querySelector('a')}));
        await settle();

        expect(p.ajax.argsOf('mod_elang_submit_response')).toHaveLength(1);
    });

    test('Enter and the check button may resend an unchanged answer on purpose', async() => {
        const p = await startPlayer();
        const input = p.inputs()[0];
        type(input, 'chien');
        press(input, 'Enter');
        await settle();

        click(p.wrap(101).querySelector('.mod_elang-gapsubmit') as Element);
        await settle();

        expect(p.ajax.argsOf('mod_elang_submit_response').map((args) => args.expectedtries)).toEqual([0, 1]);
    });

    test('a failed submit can be retried by leaving the field again', async() => {
        let fail = true;
        const p = await startPlayer({before: (started) => {
            started.ajax.respond('mod_elang_submit_response', (args) => {
                if (fail) {
                    throw new Error('NetworkError when attempting to fetch resource.');
                }
                return started.server.submit(args);
            });
        }});
        const input = p.inputs()[0];
        type(input, 'chat');
        input.dispatchEvent(new FocusEvent('blur'));
        await settle();
        expect(p.gapstate(101).textContent).toBe(p.str.pack.player_submitfailed);

        fail = false;
        input.dispatchEvent(new FocusEvent('blur'));
        await settle();

        expect(p.ajax.argsOf('mod_elang_submit_response')).toHaveLength(2);
        expect(p.wrap(101).classList.contains('mod_elang-correct')).toBe(true);
    });
});

describe('what a learner reads when a request fails', () => {
    test.each([
        ['a Moodle exception shows its own, localised message',
            {errorcode: 'error_attemptnotinprogress', message: 'Dieser Versuch ist bereits abgeschlossen.'},
            'Dieser Versuch ist bereits abgeschlossen.'],
        ['a network error shows the plugin\'s message, not the browser\'s', new TypeError('Failed to fetch'), null],
        ['an exception without a code is not trusted', {message: 'Internal: SELECT * FROM mdl_elang'}, null],
        ['a code without a string message is not trusted', {errorcode: 'x', message: 42}, null],
        ['an empty message is replaced', {errorcode: 'x', message: ''}, null],
        ['a rejection with nothing at all', null, null],
    ])('%s', async(_name, rejection, expected) => {
        const p = await startPlayer({before: (started) => {
            started.ajax.respond('mod_elang_submit_response', () => Promise.reject(rejection));
        }});
        type(p.inputs()[0], 'chat');

        press(p.inputs()[0], 'Enter');
        await settle();

        expect(p.gapstate(101).textContent).toBe(expected === null ? p.str.pack.player_submitfailed : expected);
        expect(p.log.error).toHaveBeenCalledWith(rejection);
        expect(p.wrap(101).dataset.tries).toBe('0');
        expect(p.wrap(101).dataset.submitting).toBe('0');
    });
});

describe('hints', () => {
    test('asks for the next level with the level last seen, shows the hint and returns the focus', async() => {
        const p = await startPlayer({score: 0.5});
        const input = p.inputs()[0];
        const button = p.wrap(101).querySelector('.mod_elang-hintbtn') as HTMLButtonElement;

        click(button);
        await settle();

        expect(p.ajax.argsOf('mod_elang_request_hint')).toEqual([{attemptid: ATTEMPTID, gapid: 101, expectedlevel: 0}]);
        expect(p.wrap(101).dataset.hintlevel).toBe('1');
        expect(p.wrap(101).classList.contains('mod_elang-hinted')).toBe(true);
        expect(p.gapstate(101).textContent).toBe('Hint used: c');
        expect(document.activeElement).toBe(input);
        expect(p.score()).toBe('Score: 45%');

        click(button);
        await settle();
        expect(p.ajax.argsOf('mod_elang_request_hint')[1].expectedlevel).toBe(1);
        expect(p.gapstate(101).textContent).toBe('Hint used: ch');
    });

    test('a hint text with replacement patterns is shown as written', async() => {
        const p = await startPlayer({before: (started) => {
            started.ajax.respond('mod_elang_request_hint', () => ({level: 1, hinttype: 'text', hinttext: 'costs $& or $1',
                penalty: 0, hintedgaps: 1, score: 0}));
        }});

        click(p.wrap(101).querySelector('.mod_elang-hintbtn') as Element);
        await settle();

        expect(p.gapstate(101).textContent).toBe('Hint used: costs $& or $1');
    });

    test('a graded answer after a hint names both', async() => {
        const p = await startPlayer();
        click(p.wrap(101).querySelector('.mod_elang-hintbtn') as Element);
        await settle();
        type(p.inputs()[0], 'chat');

        press(p.inputs()[0], 'Enter');
        await settle();

        expect(p.gapstate(101).getAttribute('title')).toBe('Correct — Hint used');
        expect(p.gapstate(101).querySelector('.sr-only')?.textContent).toBe('Correct — Hint used');
        // The hint text it showed before is replaced, not added to.
        expect(p.gapstate(101).textContent).toBe('Correct — Hint used');
    });

    test('a refused hint shows the reason and changes nothing', async() => {
        const p = await startPlayer({before: (started) => {
            started.ajax.respond('mod_elang_request_hint', () => {
                throw {errorcode: 'error_nomorehints', message: 'Keine weiteren Hinweise.'};
            });
        }});

        click(p.wrap(101).querySelector('.mod_elang-hintbtn') as Element);
        await settle();

        expect(p.gapstate(101).textContent).toBe('Keine weiteren Hinweise.');
        expect(p.wrap(101).dataset.hintlevel).toBe('0');
        expect(p.wrap(101).classList.contains('mod_elang-hinted')).toBe(false);
        expect(p.log.error).toHaveBeenCalledTimes(1);
    });
});

describe('buttons', () => {
    test('check and hint are icon buttons whose wording is their accessible name', async() => {
        const p = await startPlayer();

        const check = p.wrap(101).querySelector('.mod_elang-gapsubmit') as HTMLButtonElement;
        const hint = p.wrap(101).querySelector('.mod_elang-hintbtn') as HTMLButtonElement;
        expect(check.type).toBe('button');
        expect(check.className).toBe('mod_elang-gapsubmit btn btn-link btn-sm mod_elang-iconbtn');
        expect(hint.className).toBe('mod_elang-hintbtn btn btn-link btn-sm mod_elang-iconbtn');
        expect(check.getAttribute('aria-label')).toBe(p.str.pack.player_check);
        expect(check.getAttribute('title')).toBe(p.str.pack.player_check);
        expect(check.querySelector('i')?.className).toBe('fa fa-check-circle');
        expect(check.querySelector('i')?.getAttribute('aria-hidden')).toBe('true');
        expect(hint.getAttribute('aria-label')).toBe(p.str.pack.player_hint);
        expect(hint.querySelector('i')?.className).toBe('fa fa-lightbulb-o');
    });
});
