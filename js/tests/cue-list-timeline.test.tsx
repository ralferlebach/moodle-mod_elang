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
 * The cue list, the timeline strip and the waveform (#49 AK2): which cues the
 * list shows and how it labels them, the actions it offers per cue, and how
 * dragging, snapping and keyboard nudging on the timeline turn into cue
 * times, with the waveform decoded from the medium and degrading to nothing
 * when the browser or the medium does not allow it.
 *
 * @module     mod_elang/tests/cue-list-timeline
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {act, fireEvent, render} from '@testing-library/react';
import {CueList} from '../src/components/CueList';
import {Timeline} from '../src/components/Timeline';
import {Waveform} from '../src/components/Waveform';
import {Cue} from '../src/types';
import {fillString} from '../src/studio/format';
import {en, englishTranslator} from './helpers/strings';
import {cue} from './helpers/server';

const {t} = englishTranslator();

/** A cue with a gap whose solution is the given text. */
function withGap(c: Cue, solution: string): Cue {
    return {...c, gaps: [{gapkey: 'g' + c.cuekey, sortorder: 1, charstart: 0, charlength: 1, solution,
        gradingalgorithm: 'exact', maxlength: 0, linkurl: '', answers: [], hints: []}]};
}

describe('CueList', () => {
    const cues = [
        cue('c1', 0, 1500, 'Bonjour le monde'),
        cue('c2', 2000, 2000, 'Au revoir'),
        cue('c3', 3000, 4000, '   '),
        withGap(cue('c4', 5000, 6000, 'Merci'), ' '),
        withGap(cue('c5', 3723000, 3724500, 'Encore'), 'E'),
    ];

    /** Render the list with recording callbacks. */
    function renderList(list: Cue[], problemkeys?: Set<string>) {
        const calls = {select: jest.fn(), add: jest.fn(), insert: jest.fn(), remove: jest.fn()};
        const view = render(<CueList
            cues={list}
            selectedkey="c2"
            t={t}
            onSelect={calls.select}
            onAdd={calls.add}
            onInsertAt={calls.insert}
            onDelete={calls.remove}
            problemkeys={problemkeys}
        />);
        const items = (): HTMLElement[] =>
            Array.from(view.container.querySelectorAll('.mod_elang-cuelist-item')) as HTMLElement[];
        return {...view, calls, items};
    }

    it('lists every cue with its times, text, gap count and the first warning that applies', () => {
        const list = renderList(cues, new Set(['c1']));
        const items = list.items();

        expect(items.map((item) => item.dataset.cuekey)).toEqual(['c1', 'c2', 'c3', 'c4', 'c5']);
        expect(items[0].querySelector('.mod_elang-cuelist-times')?.textContent)
            .toBe(fillString(en('editor_timerange'), {start: '00:00.000', end: '00:01.500'}));
        expect(items[4].querySelector('.mod_elang-cuelist-times')?.textContent)
            .toBe(fillString(en('editor_timerange'), {start: '01:02:03.000', end: '01:02:04.500'}));
        expect(items[2].querySelector('.mod_elang-cuelist-preview')?.textContent).toBe(en('editor_emptytranscript'));
        expect(items[3].querySelector('.badge-light')?.textContent).toBe(fillString(en('editor_gapcount'), 1));

        const warnings = items.map((item) => item.querySelector('[data-region="cuewarning"]')?.textContent ?? '');
        expect(warnings).toEqual(['', en('editor_warntiming'), en('editor_warnnotranscript'), en('editor_warnemptysolution'), '']);

        // A cue whose edit did not reach the server says so in words.
        expect(items[0].querySelector('[data-region="cuenotsaved"]')?.textContent).toContain(en('editor_cuenotsaved'));
        expect(items[1].querySelector('[data-region="cuenotsaved"]')).toBeNull();

        // The open cue is marked for assistive technology as well as visually.
        expect(items[1].className).toContain('selected');
        expect(items[1].querySelector('[aria-current="true"]')).not.toBeNull();
        expect(items[0].querySelector('[aria-current]')).toBeNull();
        expect(list.container.querySelector('[data-region="cuecount"]')?.textContent).toBe(fillString(en('editor_cuecount'), 5));
    });

    it('search is case-insensitive and ignores surrounding spaces; no match is said in words', () => {
        const list = renderList(cues);
        const search = list.container.querySelector('[data-region="cuesearch"]') as HTMLInputElement;
        expect(search.getAttribute('aria-label')).toBe(en('editor_searchcues'));

        fireEvent.change(search, {target: {value: '  BONJOUR '}});
        expect(list.items().map((item) => item.dataset.cuekey)).toEqual(['c1']);

        fireEvent.change(search, {target: {value: 'xyz'}});
        expect(list.items()).toHaveLength(0);
        expect(list.container.querySelector('[data-region="nocuesmatch"]')?.textContent).toBe(en('editor_nocuesmatch'));
    });

    it('can be narrowed to the cues with warnings, together with the search', () => {
        const list = renderList(cues);
        fireEvent.click(list.container.querySelector('[data-region="onlywarnings"]') as HTMLElement);
        expect(list.items().map((item) => item.dataset.cuekey)).toEqual(['c2', 'c3', 'c4']);

        fireEvent.change(list.container.querySelector('[data-region="cuesearch"]') as HTMLElement, {target: {value: 'merci'}});
        expect(list.items().map((item) => item.dataset.cuekey)).toEqual(['c4']);
    });

    it('an empty list invites the first cue', () => {
        const list = renderList([]);
        expect(list.container.querySelector('[data-region="nocuesmatch"]')?.textContent).toBe(en('editor_nocues'));
        fireEvent.click(list.container.querySelector('[data-action="addcue"]') as HTMLElement);
        expect(list.calls.add).toHaveBeenCalledTimes(1);
    });

    it('selecting, inserting and deleting address the cue\'s position in the full list, not in the filtered one', () => {
        const list = renderList(cues);
        fireEvent.change(list.container.querySelector('[data-region="cuesearch"]') as HTMLElement, {target: {value: 'merci'}});
        const item = list.items()[0];

        fireEvent.click(item.querySelector('[data-action="selectcue"]') as HTMLElement);
        fireEvent.click(item.querySelector('[data-action="insertbefore"]') as HTMLElement);
        fireEvent.click(item.querySelector('[data-action="insertafter"]') as HTMLElement);
        fireEvent.click(item.querySelector('[data-action="deletecue"]') as HTMLElement);

        expect(list.calls.select).toHaveBeenCalledWith(cues[3]);
        expect(list.calls.insert.mock.calls).toEqual([[3], [4]]);
        expect(list.calls.remove).toHaveBeenCalledWith(3);
        const toggle = item.querySelector('.dropdown-toggle') as HTMLElement;
        expect(toggle.getAttribute('aria-label')).toBe(en('editor_cueactions'));
        expect(item.querySelector('.dropdown-menu')?.getAttribute('aria-labelledby')).toBe(toggle.id);
    });
});

describe('Timeline', () => {
    const cues = [cue('c1', 0, 2000, 'Erste Zeile mit viel Text'), cue('c2', 3000, 5000, 'Zweite')];

    beforeAll(() => {
        // jsdom has no pointer capture; the handle calls it on pointerdown.
        (Element.prototype as unknown as {setPointerCapture: () => void}).setPointerCapture = jest.fn();
    });

    /** Render the strip, 1000 px wide at x = 100. */
    function renderTimeline(props: Partial<Parameters<typeof Timeline>[0]> = {}, width = 1000) {
        const calls = {seek: jest.fn(), edit: jest.fn()};
        const view = render(<Timeline
            cues={cues}
            durationms={10000}
            currentms={2600}
            mediasrc=""
            t={t}
            onSeek={calls.seek}
            onEdit={calls.edit}
            {...props}
        />);
        const strip = view.container.querySelector('[data-region="timeline"]') as HTMLElement;
        strip.getBoundingClientRect = () => ({left: 100, width, top: 0, right: 100 + width, bottom: 10, height: 10, x: 100, y: 0,
            toJSON: () => ({})});
        const handle = (cuekey: string, edge: string): HTMLElement => {
            const index = cues.findIndex((c) => c.cuekey === cuekey);
            const segment = view.container.querySelectorAll('.mod_elang-editor-timeline-cue')[index];
            return segment.querySelector('[data-edge="' + edge + '"]') as HTMLElement;
        };
        const drag = (element: HTMLElement, clientX: number, buttons = 1): void => {
            fireEvent.pointerDown(element, {pointerId: 1});
            act(() => {
                element.dispatchEvent(new MouseEvent('pointermove', {bubbles: true, buttons, clientX}));
            });
        };
        return {...view, calls, handle, drag};
    }

    it('lays cues out over the longer of the medium and the last cue, and marks the playing one', () => {
        const line = renderTimeline();
        const segments = Array.from(line.container.querySelectorAll('.mod_elang-editor-timeline-cue')) as HTMLElement[];
        expect(segments.map((segment) => [segment.style.left, segment.style.width])).toEqual([['0%', '20%'], ['30%', '20%']]);
        expect(segments.map((segment) => segment.className.includes('active'))).toEqual([false, false]);
        expect((line.container.querySelector('[data-region="playhead"]') as HTMLElement).style.left).toBe('26%');
        // The segment shows the first words; its accessible text is the whole
        // subtitle, not the cut-off that names no subtitle anyone wrote (#53).
        const label = segments[0].querySelector('.mod_elang-editor-timeline-label') as HTMLElement;
        expect(label.querySelector('[aria-hidden="true"]')?.textContent).toBe('Erste Zeile mit viel');
        expect(label.querySelector('.sr-only')?.textContent).toBe('Erste Zeile mit viel Text');

        const start = line.handle('c2', 'start');
        expect(start.getAttribute('role')).toBe('slider');
        expect(start.getAttribute('aria-label')).toBe(en('editor_starttime'));
        expect(line.handle('c2', 'end').getAttribute('aria-label')).toBe(en('editor_endtime'));
        expect([start.getAttribute('aria-valuemin'), start.getAttribute('aria-valuemax'), start.getAttribute('aria-valuenow')])
            .toEqual(['0', '10000', '3000']);
        // A screen reader reads the time, not "3000" (#53 DoD1).
        expect(start.getAttribute('aria-valuetext')).toBe('00:03.000');
        expect(line.handle('c2', 'end').getAttribute('aria-valuetext')).toBe('00:05.000');

        line.rerender(<Timeline cues={cues} durationms={0} currentms={4000} mediasrc="" t={t}
            onSeek={line.calls.seek} onEdit={line.calls.edit} />);
        expect(line.handle('c1', 'end').getAttribute('aria-valuemax')).toBe('5000');
        expect(line.container.querySelectorAll('.mod_elang-editor-timeline-cue')[1].className).toContain('active');
    });

    it('marks unsaved cues with a sign and words, not only colour', () => {
        const line = renderTimeline({problemkeys: new Set(['c2'])});
        const segments = line.container.querySelectorAll('.mod_elang-editor-timeline-cue');
        expect(segments[0].className).not.toContain('unsaved');
        expect(segments[1].className).toContain('unsaved');
        expect((segments[1] as HTMLElement).dataset.region).toBe('timelineunsaved');
        const warn = segments[1].querySelector('.mod_elang-editor-timeline-warn') as HTMLElement;
        expect(warn.title).toBe(en('editor_cuenotsaved'));
        expect(warn.querySelector('.sr-only')?.textContent).toBe(en('editor_cuenotsaved'));
    });

    it('dragging an edge sets the time under the pointer, snapping to nearby edges and the playhead', () => {
        const line = renderTimeline();
        const end = line.handle('c1', 'end');

        line.drag(end, 100 + 280);
        line.drag(end, 100 + 295);
        line.drag(end, 100 + 255);
        line.drag(line.handle('c2', 'start'), 100 + 50);
        expect(line.calls.edit.mock.calls).toEqual([
            ['c1', 0, 2800],
            // 50 ms from the next cue's start, within the 10 px threshold.
            ['c1', 0, 3000],
            // Onto the playhead.
            ['c1', 0, 2600],
            // The dragged cue's own edges are not candidates; c1's end is.
            ['c2', 500, 5000],
        ]);
    });

    it('an edge cannot be dragged across the other edge of its cue', () => {
        const line = renderTimeline();
        line.drag(line.handle('c2', 'start'), 100 + 800);
        line.drag(line.handle('c2', 'end'), 100 + 10);
        expect(line.calls.edit.mock.calls).toEqual([['c2', 5000, 5000], ['c2', 3000, 3000]]);
    });

    it('moving without the button pressed changes nothing', () => {
        const line = renderTimeline();
        line.drag(line.handle('c1', 'end'), 100 + 280, 0);
        expect(line.calls.edit).not.toHaveBeenCalled();
    });

    it('a strip without width maps every position to the start', () => {
        const line = renderTimeline({}, 0);
        line.drag(line.handle('c2', 'start'), 500);
        expect(line.calls.edit.mock.calls).toEqual([['c2', 0, 5000]]);
    });

    it('arrow keys nudge an edge by 100 ms, with Shift by a second, never below zero', () => {
        const line = renderTimeline();
        const keys: Array<[HTMLElement, {key: string; shiftKey?: boolean}]> = [
            [line.handle('c1', 'start'), {key: 'ArrowRight'}],
            [line.handle('c1', 'start'), {key: 'ArrowLeft'}],
            [line.handle('c2', 'end'), {key: 'ArrowLeft', shiftKey: true}],
            [line.handle('c2', 'end'), {key: 'ArrowRight', shiftKey: true}],
        ];
        const prevented = keys.map(([element, init]) => !fireEvent.keyDown(element, init));
        expect(prevented).toEqual([true, true, true, true]);
        expect(line.calls.edit.mock.calls).toEqual([['c1', 100, 2000], ['c1', 0, 2000], ['c2', 3000, 4000], ['c2', 3000, 6000]]);

        // Other keys keep their meaning (Tab moves on, Home scrolls).
        expect(fireEvent.keyDown(line.handle('c1', 'start'), {key: 'Home'})).toBe(true);
        expect(line.calls.edit).toHaveBeenCalledTimes(4);
    });

    it('a segment opens its cue by click, Enter or Space', () => {
        const line = renderTimeline();
        const label = line.container.querySelectorAll('.mod_elang-editor-timeline-label')[1] as HTMLElement;
        fireEvent.click(label);
        expect(fireEvent.keyDown(label, {key: 'Enter'})).toBe(false);
        expect(fireEvent.keyDown(label, {key: ' '})).toBe(false);
        expect(fireEvent.keyDown(label, {key: 'a'})).toBe(true);
        expect(line.calls.seek.mock.calls).toEqual([[cues[1]], [cues[1]], [cues[1]]]);
    });
});

/** A Web Audio stand-in that decodes to the given samples or fails. */
function installAudio(samples: Float32Array | null, withClose = true): {closed: jest.Mock; created: () => number} {
    const closed = jest.fn(() => Promise.resolve());
    let created = 0;
    class FakeContext {
        close?: () => Promise<void>;

        constructor() {
            created++;
            if (withClose) {
                this.close = closed;
            }
        }

        decodeAudioData(): Promise<{getChannelData: () => Float32Array}> {
            return samples === null
                ? Promise.reject(new Error('EncodingError'))
                : Promise.resolve({getChannelData: () => samples});
        }
    }
    (window as unknown as {AudioContext?: unknown}).AudioContext = FakeContext;
    return {closed, created: () => created};
}

describe('Waveform', () => {
    const scope = window as unknown as {AudioContext?: unknown; webkitAudioContext?: unknown};
    const originalFetch = globalThis.fetch;
    let fetched: string[];

    beforeEach(() => {
        fetched = [];
        globalThis.fetch = jest.fn(async(url: RequestInfo | URL) => {
            fetched.push(String(url));
            return {arrayBuffer: async() => new ArrayBuffer(8)} as Response;
        }) as typeof fetch;
    });

    afterEach(() => {
        delete scope.AudioContext;
        delete scope.webkitAudioContext;
        globalThis.fetch = originalFetch;
    });

    /** Let the decode chain finish. */
    async function decoded(): Promise<void> {
        await act(async() => {
            for (let i = 0; i < 10; i++) {
                await Promise.resolve();
            }
        });
    }

    it('draws the decoded peaks with the playhead and seeks where it is clicked', async() => {
        const audio = installAudio(new Float32Array(1600).fill(0.5));
        const seek = jest.fn();
        const {container} = render(<Waveform mediasrc="https://example.org/a.mp4" totalms={8000} currentms={2000} t={t}
            onSeek={seek} />);
        await decoded();

        const svg = container.querySelector('[data-region="waveform"]') as unknown as SVGSVGElement;
        expect(fetched).toEqual(['https://example.org/a.mp4']);
        expect(svg.getAttribute('aria-label')).toBe(en('editor_waveform'));
        expect(svg.getAttribute('role')).toBe('img');
        const points = (container.querySelector('polyline') as SVGPolylineElement).getAttribute('points') as string;
        expect(points.split(' ')).toHaveLength(1600);
        expect(points.startsWith('0.00,25.00 1.00,25.00')).toBe(true);
        expect(container.querySelector('[data-region="waveformplayhead"]')?.getAttribute('x1')).toBe('200');
        expect(audio.closed).toHaveBeenCalledTimes(1);

        svg.getBoundingClientRect = () => ({left: 10, width: 400} as DOMRect);
        fireEvent.click(svg, {clientX: 110});
        expect(seek).toHaveBeenCalledWith(2000);
    });

    it('is not clickable while the length is unknown', async() => {
        installAudio(new Float32Array(10).fill(0.2));
        const seek = jest.fn();
        const {container} = render(<Waveform mediasrc="a.mp4" totalms={0} currentms={0} t={t} onSeek={seek} />);
        await decoded();
        fireEvent.click(container.querySelector('svg') as Element, {clientX: 50});
        expect(seek).not.toHaveBeenCalled();
    });

    it('shows nothing when the medium cannot be decoded, and copes without close()', async() => {
        const audio = installAudio(null, false);
        const {container} = render(<Waveform mediasrc="a.mp4" totalms={1000} currentms={0} t={t} onSeek={jest.fn()} />);
        await decoded();
        expect(audio.created()).toBe(1);
        expect(container.innerHTML).toBe('');
    });

    it('uses the prefixed constructor of older WebKit', async() => {
        installAudio(new Float32Array(4).fill(1));
        scope.webkitAudioContext = scope.AudioContext;
        delete scope.AudioContext;
        const {container} = render(<Waveform mediasrc="a.mp4" totalms={1000} currentms={0} t={t} onSeek={jest.fn()} />);
        await decoded();
        expect(container.querySelector('svg')).not.toBeNull();
    });

    it('does nothing without Web Audio, without fetch, or without a source', async() => {
        const none = render(<Waveform mediasrc="a.mp4" totalms={1000} currentms={0} t={t} onSeek={jest.fn()} />);
        await decoded();
        expect(none.container.innerHTML).toBe('');

        const audio = installAudio(new Float32Array(4));
        globalThis.fetch = undefined as unknown as typeof fetch;
        const nofetch = render(<Waveform mediasrc="a.mp4" totalms={1000} currentms={0} t={t} onSeek={jest.fn()} />);
        const nosource = render(<Waveform mediasrc="" totalms={1000} currentms={0} t={t} onSeek={jest.fn()} />);
        await decoded();
        expect(nofetch.container.innerHTML).toBe('');
        expect(nosource.container.innerHTML).toBe('');
        expect(audio.created()).toBe(0);
    });

    it('a decode that finishes after unmounting or after the source changed is dropped', async() => {
        installAudio(new Float32Array(4).fill(1));
        const errors = jest.spyOn(console, 'error').mockImplementation(() => undefined);
        try {
            const gone = render(<Waveform mediasrc="a.mp4" totalms={1000} currentms={0} t={t} onSeek={jest.fn()} />);
            gone.unmount();
            installAudio(null);
            const failed = render(<Waveform mediasrc="b.mp4" totalms={1000} currentms={0} t={t} onSeek={jest.fn()} />);
            failed.unmount();
            await decoded();
            expect(errors).not.toHaveBeenCalled();

            // A new source clears the old picture at once.
            installAudio(new Float32Array(4).fill(1));
            const view = render(<Waveform mediasrc="c.mp4" totalms={1000} currentms={0} t={t} onSeek={jest.fn()} />);
            await decoded();
            expect(view.container.querySelector('svg')).not.toBeNull();
            installAudio(null);
            view.rerender(<Waveform mediasrc="d.mp4" totalms={1000} currentms={0} t={t} onSeek={jest.fn()} />);
            expect(view.container.querySelector('svg')).toBeNull();
            await decoded();
            expect(view.container.querySelector('svg')).toBeNull();
        } finally {
            errors.mockRestore();
        }
    });

    it('a click on the waveform opens the cue playing at that time, and nothing between cues', async() => {
        installAudio(new Float32Array(8).fill(0.3));
        const seek = jest.fn();
        const cues = [cue('c1', 0, 1000, 'Eins'), cue('c2', 3000, 4000, 'Zwei')];
        const {container} = render(<Timeline cues={cues} durationms={4000} currentms={0} mediasrc="a.mp4" t={t}
            onSeek={seek} onEdit={jest.fn()} />);
        await decoded();
        const svg = container.querySelector('[data-region="waveform"]') as unknown as SVGSVGElement;
        svg.getBoundingClientRect = () => ({left: 0, width: 400} as DOMRect);

        fireEvent.click(svg, {clientX: 350});
        fireEvent.click(svg, {clientX: 200});
        expect(seek.mock.calls).toEqual([[cues[1]]]);
    });
});
