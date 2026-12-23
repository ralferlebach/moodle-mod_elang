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
 * Tests for the player following its medium.
 *
 * Which cue is active and where it is shown, automatic scrolling, where
 * playback stops at a cue's end, and Enter moving on to the next gap. jsdom
 * plays nothing, so the medium here is a small fake clock that behaves like a
 * browser's in the respects the player depends on: setting currentTime is a
 * seek and reports `seeked` asynchronously, playing advances time and reports
 * `timeupdate`, play() returns a promise.
 *
 * @module     mod_elang/tests/amd/player-playback
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {compilePlayerFirst, press, settle, startPlayer, StartedPlayer, type, VIDEOFILE} from '../support/player';

compilePlayerFirst();

/** The fake medium's controls. */
interface Clock {
    /** Playback moves on to a time (seconds) by itself, as when playing. */
    playTo: (seconds: number) => void;
    /** The learner seeks with the medium's controls. */
    seek: (seconds: number) => Promise<void>;
    /** The learner presses play. */
    play: () => void;
    play$: jest.Mock;
    pause$: jest.Mock;
    seeks: number[];
}

/**
 * Turn the player's media element into a fake clock.
 *
 * @param media The element the player rendered
 * @param playResult What play() returns
 * @returns The clock
 */
const attachClock = (media: HTMLMediaElement, playResult: () => unknown = () => Promise.resolve()): Clock => {
    let time = 0;
    let paused = true;
    const seeks: number[] = [];
    Object.defineProperty(media, 'currentTime', {configurable: true,
        get: () => time,
        set: (value: number) => {
            time = value;
            seeks.push(value);
            setTimeout(() => media.dispatchEvent(new Event('seeked')), 0);
        }});
    Object.defineProperty(media, 'paused', {configurable: true, get: () => paused});
    const play$ = jest.fn(() => {
        paused = false;
        media.dispatchEvent(new Event('play'));
        return playResult();
    });
    const pause$ = jest.fn(() => {
        paused = true;
        media.dispatchEvent(new Event('pause'));
    });
    Object.defineProperty(media, 'play', {configurable: true, value: play$});
    Object.defineProperty(media, 'pause', {configurable: true, value: pause$});
    return {
        playTo: (seconds) => {
            time = seconds;
            media.dispatchEvent(new Event('timeupdate'));
        },
        seek: async(seconds) => {
            media.currentTime = seconds;
            await settle();
        },
        play: () => {
            media.play();
        },
        play$, pause$, seeks,
    };
};

const playback = (position: string, mode: string): Record<string, string> => ({subtitleposition: position,
    cuepausemode: mode, effectivesubtitleposition: position, effectivecuepausemode: mode});

/**
 * Start a player with a video and a fake clock.
 *
 * @param position Subtitle position
 * @param mode Cue pause mode
 * @param extra More scenario
 * @returns The player and its clock
 */
const start = async(position = 'below', mode = 'auto',
    extra: Parameters<typeof startPlayer>[0] = {}): Promise<StartedPlayer & {clock: Clock}> => {
    const p = await startPlayer({exercise: {media: VIDEOFILE, playback: playback(position, mode)}, ...extra});
    const clock = attachClock(p.media());
    return {...p, clock};
};

const current = (p: StartedPlayer): string | undefined =>
    (p.player.querySelector('.mod_elang-current') as HTMLElement | null)?.dataset.cueid;

let scroll: jest.SpyInstance;
let reported: jest.SpyInstance;

beforeEach(() => {
    scroll = jest.spyOn(Element.prototype, 'scrollIntoView');
    // An exception in a media event handler never reaches a promise or the
    // test; jsdom reports it as an uncaught error on the console, as a
    // browser does. None is acceptable.
    reported = jest.spyOn(console, 'error');
});

afterEach(async() => {
    // Seeks report asynchronously; let a test's last ones land in that test.
    jest.useRealTimers();
    await settle();
    const uncaught = reported.mock.calls.map((call) => String(call[0])).filter((text) => text.includes('Uncaught'));
    document.body.innerHTML = '';
    jest.restoreAllMocks();
    expect(uncaught).toEqual([]);
});

describe('the active cue below the medium', () => {
    test('starts on the first cue and marks it for assistive technology', async() => {
        const p = await start();

        expect(current(p)).toBe('11');
        expect(p.cue(11).getAttribute('aria-current')).toBe('true');
        expect(scroll).toHaveBeenCalledWith({block: 'nearest', behavior: 'smooth'});
    });

    test('follows playback, and is cleared in a silence between cues', async() => {
        const p = await start();

        p.clock.playTo(0.5);
        p.clock.playTo(1.5);
        // Still the same cue: nothing to activate, nothing to scroll to.
        expect(scroll).toHaveBeenCalledTimes(1);

        p.clock.playTo(2.5);
        expect(current(p)).toBe('12');
        expect(scroll).toHaveBeenCalledTimes(2);
        expect(p.cue(11).hasAttribute('aria-current')).toBe(false);
        expect(p.cue(11).classList.contains('mod_elang-current')).toBe(false);

        p.clock.playTo(6);
        expect(current(p)).toBeUndefined();
        expect(p.cue(12).hasAttribute('aria-current')).toBe(false);

        p.clock.playTo(8);
        expect(current(p)).toBe('13');
    });

    test('a seek while paused moves the active cue without any timeupdate', async() => {
        const p = await start();

        await p.clock.seek(7.5);

        expect(current(p)).toBe('13');
    });

    test('clicking a cue seeks to its start; clicking into its gap does not', async() => {
        const p = await start();

        p.cue(12).click();
        expect(p.clock.seeks).toEqual([2]);

        (p.wrap(101).querySelector('input') as HTMLInputElement).click();
        p.wrap(101).click();
        expect(p.clock.seeks).toEqual([2]);
    });

    test('a learner scrolling the transcript holds automatic scrolling off for a while', async() => {
        const p = await start();
        jest.useFakeTimers({now: 1000000});
        const region = p.player.querySelector('[data-region="transcript"]') as HTMLElement;

        // The scroll our own scrollIntoView() causes is not the learner's.
        p.clock.playTo(2.5);
        expect(scroll).toHaveBeenCalledTimes(2);
        region.dispatchEvent(new Event('scroll'));
        jest.advanceTimersByTime(700);
        p.clock.playTo(8);
        expect(scroll).toHaveBeenCalledTimes(3);

        jest.advanceTimersByTime(700);
        region.dispatchEvent(new Event('scroll'));
        p.clock.playTo(0.5);
        expect(scroll).toHaveBeenCalledTimes(3);
        expect(current(p)).toBe('11');

        jest.advanceTimersByTime(4001);
        p.clock.playTo(2.5);
        expect(scroll).toHaveBeenCalledTimes(4);
    });
});

describe('the active cue over the picture', () => {
    test('moves the very cue element into the caption, leaving an anchor in the list', async() => {
        const p = await start('overlaybottom');
        const caption = p.player.querySelector('[data-region="captionoverlay"]') as HTMLElement;
        const list = p.player.querySelector('ol.mod_elang-cues') as HTMLElement;

        expect(caption.childNodes).toHaveLength(1);
        expect(caption.firstElementChild).toBe(p.cue(11));
        expect((list.firstElementChild as HTMLElement).dataset.anchorfor).toBe('11');
        expect((list.firstElementChild as HTMLElement).className).toBe('mod_elang-cue-anchor');
        expect(scroll).not.toHaveBeenCalled();
    });

    test('puts the previous cue back in its place when the next one takes over', async() => {
        const p = await start('overlaytop');
        const caption = p.player.querySelector('[data-region="captionoverlay"]') as HTMLElement;
        const list = p.player.querySelector('ol.mod_elang-cues') as HTMLElement;
        type(p.inputs()[0], 'chat');

        p.clock.playTo(3);

        expect(caption.firstElementChild).toBe(p.cue(12));
        expect(Array.from(list.children).map((child) => (child as HTMLElement).dataset.cueid
            || 'anchor:' + (child as HTMLElement).dataset.anchorfor)).toEqual(['11', 'anchor:12', '13']);
        // Same element, same state: what was typed travels with it.
        expect((p.cue(11).querySelector('input') as HTMLInputElement).value).toBe('chat');
        expect(list.querySelectorAll('[data-anchorfor]')).toHaveLength(1);
    });

    test('keeps the caption in a silence instead of blanking it', async() => {
        const p = await start('overlaytop');
        const caption = p.player.querySelector('[data-region="captionoverlay"]') as HTMLElement;

        p.clock.playTo(3);
        p.clock.playTo(6);

        expect(caption.firstElementChild).toBe(p.cue(12));
        expect(current(p)).toBe('12');
    });

    test('puts the cursor in the first open gap, which is in the caption', async() => {
        const p = await start('overlaytop', 'auto', {responses: [
            {gapid: 101, responsetext: 'chat', resultstate: 'exact', tries: 1, hintlevel: 0},
        ]});

        expect(document.activeElement).toBe(p.wrap(102).querySelector('input'));
        expect(p.wrap(102).closest('[data-region="captionoverlay"]')).not.toBeNull();
    });

    test('with every gap answered nothing is focused', async() => {
        const p = await start('overlaytop', 'auto', {responses: [101, 102, 103].map((gapid) => (
            {gapid, responsetext: 'x', resultstate: 'incorrect', tries: 1, hintlevel: 0}))});

        expect(document.activeElement).toBe(document.body);
        expect(p.status()).toBe(p.str.pack.player_ready);
    });
});

describe('stopping at the end of a cue', () => {
    /**
     * Engage a cue by putting the focus in one of its gaps and play into it.
     *
     * @param p The started player
     * @param gapid The gap to focus
     * @param seconds Where playback is
     */
    const workOn = (p: StartedPlayer & {clock: Clock}, gapid: number, seconds: number): void => {
        (p.wrap(gapid).querySelector('input') as HTMLInputElement).focus();
        p.clock.play();
        p.clock.playTo(seconds);
    };

    test('auto: stops at the end of the cue being worked on and parks just inside it', async() => {
        const p = await start();
        workOn(p, 101, 1.5);

        p.clock.playTo(2.05);

        expect(p.clock.pause$).toHaveBeenCalledTimes(1);
        expect(p.clock.seeks).toEqual([1.999]);
        await settle();
        // Parked inside the crossed cue, so it stays the active one.
        expect(current(p)).toBe('11');
    });

    test('auto: pressing play after the stop carries on past that boundary', async() => {
        const p = await start();
        workOn(p, 101, 1.5);
        p.clock.playTo(2.05);
        await settle();

        p.clock.play();
        p.clock.playTo(2.1);
        p.clock.playTo(3);

        expect(p.clock.pause$).toHaveBeenCalledTimes(1);
        expect(current(p)).toBe('12');
    });

    test('auto: seeking back into the cue to hear it again stops at its end again', async() => {
        const p = await start();
        workOn(p, 101, 1.5);
        p.clock.playTo(2.05);
        await settle();
        p.clock.play();
        p.clock.playTo(2.5);

        // Back to the very beginning: as far from the stop's own landing as a
        // seek can be, and still the learner's choice.
        await p.clock.seek(0);
        (p.wrap(101).querySelector('input') as HTMLInputElement).focus();
        p.clock.play();
        p.clock.playTo(1.9);
        p.clock.playTo(2.02);

        expect(p.clock.pause$).toHaveBeenCalledTimes(2);
    });

    test('auto: a boundary reported exactly on the end time is crossed', async() => {
        const p = await start();
        workOn(p, 101, 1.5);

        p.clock.playTo(2.0);

        expect(p.clock.pause$).toHaveBeenCalledTimes(1);
    });

    test('auto: blank input is not an answer, so the cue still has open gaps', async() => {
        const p = await start();
        type(p.inputs()[0], '  ');
        type(p.inputs()[1], 'poisson');
        workOn(p, 102, 1.5);

        p.clock.playTo(2.05);

        expect(p.clock.pause$).toHaveBeenCalledTimes(1);
    });

    test('auto: seeking away and back is not working on the cue any more', async() => {
        const p = await start();
        workOn(p, 101, 0.5);
        (document.activeElement as HTMLElement).blur();

        await p.clock.seek(3);
        await p.clock.seek(0.5);
        p.clock.playTo(1.5);
        p.clock.playTo(2.05);

        expect(p.clock.pause$).not.toHaveBeenCalled();
    });

    test('auto: a cue nobody is working on plays through', async() => {
        const p = await start();
        p.clock.play();
        p.clock.playTo(1.5);

        p.clock.playTo(2.05);

        expect(p.clock.pause$).not.toHaveBeenCalled();
    });

    test('auto: clicking a cue engages it', async() => {
        const p = await start();
        p.cue(12).click();
        await settle();
        p.clock.play();
        p.clock.playTo(4);

        p.clock.playTo(5.1);

        expect(p.clock.pause$).toHaveBeenCalledTimes(1);
        expect(p.clock.seeks.slice(-1)).toEqual([4.999]);
    });

    test('auto: playing out of a cue into a silence is also a boundary', async() => {
        const p = await start();
        workOn(p, 103, 4);

        p.clock.playTo(5.5);

        expect(p.clock.pause$).toHaveBeenCalledTimes(1);
    });

    test('auto: a cue whose gaps are all filled in is finished work and plays through', async() => {
        const p = await start();
        type(p.inputs()[0], 'chat');
        type(p.inputs()[1], 'poisson');
        workOn(p, 101, 1.5);

        p.clock.playTo(2.05);

        expect(p.clock.pause$).not.toHaveBeenCalled();
    });

    test('auto: seeking into another cue ends the engagement with the previous one', async() => {
        const p = await start();
        workOn(p, 101, 0.5);
        (document.activeElement as HTMLElement).blur();

        await p.clock.seek(1.0);
        p.clock.playTo(1.5);
        p.clock.playTo(2.05);
        expect(p.clock.pause$).toHaveBeenCalledTimes(1);

        await p.clock.seek(2.5);
        p.clock.play();
        p.clock.playTo(4.5);
        p.clock.playTo(5.05);
        expect(p.clock.pause$).toHaveBeenCalledTimes(1);
    });

    test('stop: stops at every cue with an open gap without being engaged, but not at one without gaps', async() => {
        const p = await start('below', 'stop');
        p.clock.play();
        p.clock.playTo(1);

        p.clock.playTo(2.05);
        expect(p.clock.pause$).toHaveBeenCalledTimes(1);
        await settle();

        p.clock.play();
        p.clock.playTo(4);
        p.clock.playTo(5.05);
        expect(p.clock.pause$).toHaveBeenCalledTimes(2);
        await settle();

        p.clock.play();
        p.clock.playTo(8);
        p.clock.playTo(9.05);
        expect(p.clock.pause$).toHaveBeenCalledTimes(2);
    });

    test('stop: a seek back while playing crosses no boundary, even before seeked arrives', async() => {
        const p = await start('below', 'stop');
        p.clock.play();
        p.clock.playTo(1);
        p.clock.playTo(2.05);
        expect(p.clock.pause$).toHaveBeenCalledTimes(1);
        await settle();
        p.clock.play();
        p.clock.playTo(4);
        expect(current(p)).toBe('12');

        // A browser reports the new position with a timeupdate before the
        // seeked event: leaving cue 12 backwards is not reaching its end.
        p.media().currentTime = 0.5;
        p.clock.playTo(0.5);

        expect(p.clock.pause$).toHaveBeenCalledTimes(1);
        await settle();
        expect(current(p)).toBe('11');
    });

    test('nostop: never stops, even at the cue being worked on', async() => {
        const p = await start('below', 'nostop');
        workOn(p, 101, 1.5);

        p.clock.playTo(2.05);

        expect(p.clock.pause$).not.toHaveBeenCalled();
    });

    test('a paused medium reporting time does not stop anything', async() => {
        const p = await start('below', 'stop');
        p.clock.playTo(1.5);

        p.clock.playTo(2.05);

        expect(p.clock.pause$).not.toHaveBeenCalled();
    });

    test('without playback settings the mode is auto: the cue being worked on stops', async() => {
        const p = await startPlayer({exercise: {media: VIDEOFILE, playback: null}});
        const clock = attachClock(p.media());
        (p.wrap(101).querySelector('input') as HTMLInputElement).focus();
        clock.play();
        clock.playTo(1.5);

        clock.playTo(2.05);

        expect(clock.pause$).toHaveBeenCalledTimes(1);
    });

    test('without playback settings the mode is auto: other cues play through', async() => {
        const p = await startPlayer({exercise: {media: VIDEOFILE, playback: null}});
        const clock = attachClock(p.media());
        clock.play();
        clock.playTo(1.5);

        clock.playTo(2.05);

        expect(clock.pause$).not.toHaveBeenCalled();
    });
});

describe('Enter moves on to the next open gap', () => {
    test('within the same cue: focus moves on and playback continues without rewinding', async() => {
        const p = await start();
        const first = p.inputs()[0];
        first.focus();
        p.clock.playTo(0.8);
        type(first, 'chat');

        press(first, 'Enter');
        await settle();

        expect(document.activeElement).toBe(p.inputs()[1]);
        expect(p.clock.seeks).toEqual([]);
        expect(p.clock.play$).toHaveBeenCalledTimes(1);
    });

    test('within a later cue: no rewind to its start either', async() => {
        const cues = [
            {id: 1, starttime: 0, endtime: 2000, transcript: '{{gap:a}}', gaps: [{id: 1, gapkey: 'a', solution: 'a'}]},
            {id: 2, starttime: 2000, endtime: 5000, transcript: '{{gap:b}} {{gap:c}}',
                gaps: [{id: 2, gapkey: 'b', solution: 'b'}, {id: 3, gapkey: 'c', solution: 'c'}]},
        ];
        const p = await start('below', 'auto', {cues});
        const second = p.inputs()[1];
        second.focus();
        p.clock.playTo(3);
        type(second, 'b');

        press(second, 'Enter');
        await settle();

        expect(document.activeElement).toBe(p.inputs()[2]);
        expect(p.clock.seeks).toEqual([]);
    });

    test('a gap holding only spaces is still open and is where Enter goes next', async() => {
        const p = await start();
        type(p.inputs()[1], '   ');
        const first = p.inputs()[0];
        first.focus();
        type(first, 'chat');

        press(first, 'Enter');
        await settle();

        expect(document.activeElement).toBe(p.inputs()[1]);
    });

    test('moving the focus on does not send the same answer a second time', async() => {
        const p = await start();
        const first = p.inputs()[0];
        first.focus();
        type(first, 'chat');

        press(first, 'Enter');
        await settle();

        // The focus left the first gap (a blur), after its answer was graded.
        expect(document.activeElement).toBe(p.inputs()[1]);
        expect(p.ajax.argsOf('mod_elang_submit_response')).toHaveLength(1);
        expect(p.server.responses.get(101)?.tries).toBe(1);
    });

    test('into another cue: playback jumps to that cue and the jump does not end its engagement', async() => {
        const p = await start();
        type(p.inputs()[1], 'poisson');
        const first = p.inputs()[0];
        first.focus();
        p.clock.playTo(0.5);
        type(first, 'chat');

        press(first, 'Enter');
        await settle();

        expect(document.activeElement).toBe(p.inputs()[2]);
        expect(p.clock.seeks).toEqual([2]);
        expect(p.clock.play$).toHaveBeenCalledTimes(1);
        expect(current(p)).toBe('12');

        // Engaged: it stops at that cue's end marker.
        p.clock.playTo(4.5);
        p.clock.playTo(5.05);
        expect(p.clock.pause$).toHaveBeenCalledTimes(1);
    });

    test('after the last open gap Enter only checks the answer', async() => {
        const p = await start();
        const last = p.inputs()[2];
        last.focus();
        type(last, 'Il');

        press(last, 'Enter');
        await settle();

        expect(p.ajax.argsOf('mod_elang_submit_response')).toHaveLength(1);
        expect(document.activeElement).toBe(last);
        expect(p.clock.play$).not.toHaveBeenCalled();
        expect(p.log.error).not.toHaveBeenCalled();
    });

    test('playback refused by the browser\'s autoplay policy is not an error', async() => {
        const p = await startPlayer({exercise: {media: VIDEOFILE, playback: playback('below', 'auto')}});
        const clock = attachClock(p.media(), () => Promise.reject(new DOMException('play() failed', 'NotAllowedError')));
        type(p.inputs()[0], 'chat');

        press(p.inputs()[0], 'Enter');
        await settle();

        expect(clock.play$).toHaveBeenCalledTimes(1);
        expect(p.log.error).not.toHaveBeenCalled();
    });

    test('a browser whose play() returns nothing is fine too', async() => {
        const p = await startPlayer({exercise: {media: VIDEOFILE, playback: playback('below', 'auto')}});
        const clock = attachClock(p.media(), () => undefined);
        type(p.inputs()[0], 'chat');

        press(p.inputs()[0], 'Enter');
        await settle();

        expect(clock.play$).toHaveBeenCalledTimes(1);
        expect(document.activeElement).toBe(p.inputs()[1]);
        expect(p.log.error).not.toHaveBeenCalled();
    });

    test('without a medium Enter checks and stays put', async() => {
        const p = await startPlayer();
        const first = p.inputs()[0];
        first.focus();
        type(first, 'chat');

        press(first, 'Enter');
        await settle();

        expect(p.ajax.argsOf('mod_elang_submit_response')).toHaveLength(1);
        expect(document.activeElement).toBe(first);
        expect(p.log.error).not.toHaveBeenCalled();
    });
});
