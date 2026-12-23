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
 * The cue inspector and what it contains (#49 AK2): problem reporting and the
 * repair offer, time entry and its validation, capture from playback, gaps
 * made from a selection in codepoints (the server's offsets), the inline gap
 * view, the learner preview, every control of a gap row and the rule-based
 * gap generator. Each test renders the component with the shipped English
 * strings and asserts what the author sees and what the component reports.
 *
 * @module     mod_elang/tests/cue-row
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useState} from 'react';
import {act, fireEvent, render} from '@testing-library/react';
import {CueRow} from '../src/components/CueRow';
import {GapRow} from '../src/components/GapRow';
import {InlineGaps} from '../src/components/InlineGaps';
import {RuleGapControl, spansToGaps} from '../src/components/RuleGapControl';
import {TimeField} from '../src/components/TimeField';
import {Cue, Gap, GapRule, RuleGapSpan} from '../src/types';
import {CueProblem} from '../src/studio/cue-validation';
import {GAP_PLACEHOLDER} from '../src/studio/mask';
import {fillString} from '../src/studio/format';
import {en, englishTranslator} from './helpers/strings';
import {cue} from './helpers/server';

/** A gap with the defaults a test does not care about. */
function gap(gapkey: string, charstart: number, charlength: number, solution: string, extra: Partial<Gap> = {}): Gap {
    return {
        gapkey, sortorder: 1, charstart, charlength, solution, gradingalgorithm: 'exact', maxlength: 0, linkurl: '',
        answers: [], hints: [], ...extra,
    };
}

/** A button by its visible text. */
function button(container: HTMLElement, text: string): HTMLButtonElement {
    const found = Array.from(container.querySelectorAll('button')).find((b) => b.textContent === text);
    if (!found) {
        throw new Error('No button ' + text);
    }
    return found as HTMLButtonElement;
}

interface Harness {
    container: HTMLElement;
    current: () => Cue;
    statuses: string[];
    deleted: jest.Mock;
    generate: jest.Mock;
}

/**
 * Render a CueRow that owns its cue, the way EditorApp does.
 */
function renderCueRow(initial: Cue, options: {
    capturems?: () => number | null;
    problems?: CueProblem[];
    onRepair?: () => void;
    generate?: (transcript: string, rule: GapRule) => Promise<RuleGapSpan[]>;
    focused?: boolean;
} = {}): Harness {
    const {t} = englishTranslator();
    let latest = initial;
    const statuses: string[] = [];
    const deleted = jest.fn();
    const generate = jest.fn(options.generate ?? (async() => []));

    /** The owner of the cue state. */
    function Host(): JSX.Element {
        const [value, setValue] = useState(initial);
        latest = value;
        return (
            <CueRow
                cue={value}
                t={t}
                focused={options.focused ?? false}
                capturems={options.capturems ?? (() => null)}
                onChange={setValue}
                onDelete={deleted}
                onStatus={(text) => statuses.push(text)}
                onGenerateGaps={generate}
                problems={options.problems}
                onRepair={options.onRepair}
            />
        );
    }

    const {container} = render(<Host />);
    return {container, current: () => latest, statuses, deleted, generate};
}

describe('CueRow', () => {
    it('names every problem in words and offers a repair only when all of them are repairable', () => {
        const repair = jest.fn();
        const one = renderCueRow(cue('c1', 1000, 500, 'Eins'), {
            problems: [{code: 'endbeforestart', repairable: true}, {code: 'afterduration', repairable: true}],
            onRepair: repair,
        });
        const alert = one.container.querySelector('[data-region="cueproblem"]') as HTMLElement;
        expect(alert.getAttribute('role')).toBe('alert');
        expect(alert.textContent).toContain(en('editor_cuenotsaved'));
        expect(alert.textContent).toContain(en('editor_problem_endbeforestart') + ' ' + en('editor_problem_afterduration'));
        fireEvent.click(one.container.querySelector('[data-action="repaircue"]') as HTMLElement);
        expect(repair).toHaveBeenCalledTimes(1);

        const two = renderCueRow(cue('c2', -5, 500, 'Zwei'), {
            problems: [{code: 'negativestart', repairable: false}, {code: 'endbeforestart', repairable: true}],
            onRepair: repair,
        });
        expect(two.container.querySelector('[data-region="cueproblem"]')?.textContent)
            .toContain(en('editor_problem_negativestart'));
        expect(two.container.querySelector('[data-action="repaircue"]')).toBeNull();
    });

    it('shows no problem block for an empty problem list', () => {
        const row = renderCueRow(cue('c1', 0, 500, 'Eins'), {problems: []});
        expect(row.container.querySelector('[data-region="cueproblem"]')).toBeNull();
        expect(row.container.querySelector('.mod_elang-editor-cue')?.className).not.toContain('focused');
    });

    it('marks the cue that was just reached from the list or the timeline', () => {
        const row = renderCueRow(cue('c1', 0, 500, 'Eins'), {focused: true});
        expect(row.container.querySelector('.mod_elang-editor-cue')?.className).toContain('focused');
    });

    it('captures start and end from playback, and does nothing without a medium', () => {
        let position: number | null = 2500;
        const row = renderCueRow(cue('c1', 0, 1000, 'Eins'), {capturems: () => position});

        fireEvent.click(button(row.container, en('editor_capturestart')));
        expect(row.current().starttime).toBe(2500);
        position = 4000;
        fireEvent.click(button(row.container, en('editor_captureend')));
        expect(row.current().endtime).toBe(4000);

        position = null;
        fireEvent.click(button(row.container, en('editor_capturestart')));
        expect(row.current()).toMatchObject({starttime: 2500, endtime: 4000});
    });

    it('typed times are committed, invalid ones refused with a message', () => {
        const row = renderCueRow(cue('c1', 0, 1000, 'Eins'));
        const [start, end] = Array.from(row.container.querySelectorAll('[data-region="timefield"]')) as HTMLInputElement[];
        expect(start.getAttribute('aria-label')).toBe(en('editor_starttime'));

        fireEvent.change(start, {target: {value: '1:05.4'}});
        fireEvent.blur(start);
        expect(row.current().starttime).toBe(65400);

        fireEvent.change(end, {target: {value: '1:75'}});
        fireEvent.keyDown(end, {key: 'Enter'});
        expect(row.current().endtime).toBe(1000);
        expect(row.container.querySelector('[role="alert"]')?.textContent).toBe(en('editor_invalidtime'));
    });

    it('editing the transcript keeps every gap on its word and drops a gap whose word was deleted', () => {
        const row = renderCueRow(cue('c1', 0, 1000, 'Der Hund bellt laut', {
            gaps: [gap('g1', 4, 4, 'Hund'), gap('g2', 15, 4, 'laut')],
        }));
        const textarea = row.container.querySelector('textarea') as HTMLTextAreaElement;

        fireEvent.change(textarea, {target: {value: 'Der kleine Hund bellt laut'}});
        expect(row.current().gaps.map((g) => [g.gapkey, g.charstart, g.charlength])).toEqual([['g1', 11, 4], ['g2', 22, 4]]);

        fireEvent.change(textarea, {target: {value: 'Der kleine Hund bellt'}});
        expect(row.current().gaps.map((g) => g.gapkey)).toEqual(['g1']);
    });

    it('a gap is made from the selection, in codepoints even after an emoji', () => {
        const row = renderCueRow(cue('c1', 0, 1000, '😀 Der Hund'));
        const textarea = row.container.querySelector('textarea') as HTMLTextAreaElement;

        // Nothing selected: the author is told what to do, no gap appears.
        textarea.setSelectionRange(3, 3);
        fireEvent.click(button(row.container, en('editor_addgap')));
        expect(row.statuses).toEqual([en('editor_selecttext')]);
        expect(row.current().gaps).toHaveLength(0);
        expect(row.container.textContent).toContain(en('editor_nogaps'));

        // "Hund" is UTF-16 offset 7..11 but codepoint offset 6..10.
        textarea.setSelectionRange(7, 11);
        fireEvent.click(button(row.container, en('editor_addgap')));
        expect(row.current().gaps).toHaveLength(1);
        expect(row.current().gaps[0]).toMatchObject({
            charstart: 6, charlength: 4, solution: 'Hund', gradingalgorithm: 'exact', sortorder: 1, hints: [], answers: [],
        });
        expect(row.current().gaps[0].gapkey).toMatch(/^g[a-z0-9]+$/);

        // The inline view and the row show the new gap.
        expect(row.container.querySelector('[data-region="inlinegap"]')?.textContent).toBe('Hund');
        expect(row.container.querySelectorAll('.mod_elang-editor-gap')).toHaveLength(1);
    });

    it('the learner preview masks every gap and can be closed again', () => {
        const row = renderCueRow(cue('c1', 0, 1000, 'Der Hund bellt', {gaps: [gap('g1', 4, 4, 'Hund')]}));
        const toggle = button(row.container, en('editor_preview'));
        expect(toggle.getAttribute('aria-expanded')).toBe('false');
        expect(row.container.querySelector('[data-region="maskedpreview"]')).toBeNull();

        fireEvent.click(toggle);
        expect(toggle.getAttribute('aria-expanded')).toBe('true');
        expect(row.container.querySelector('[data-region="maskedpreview"]')?.textContent)
            .toBe('Der ' + GAP_PLACEHOLDER + ' bellt');

        fireEvent.click(toggle);
        expect(row.container.querySelector('[data-region="maskedpreview"]')).toBeNull();
    });

    it('clicking a gap in the text selects its row and moves the focus into it', () => {
        const frames: FrameRequestCallback[] = [];
        const raf = jest.spyOn(window, 'requestAnimationFrame').mockImplementation((callback) => {
            frames.push(callback);
            return frames.length;
        });
        try {
            const row = renderCueRow(cue('c1', 0, 1000, 'Der Hund bellt', {
                gaps: [gap('g1', 4, 4, 'Hund'), gap('g2', 9, 5, 'bellt')],
            }));
            const marks = Array.from(row.container.querySelectorAll('[data-region="inlinegap"]')) as HTMLElement[];

            act(() => {
                fireEvent.click(marks[1]);
            });
            expect(row.container.querySelector('[data-gaprow="g2"]')?.className).toContain('selected');
            expect(row.container.querySelector('[data-gaprow="g1"]')?.className).not.toContain('selected');
            expect(row.container.querySelector('[data-gapkey="g2"]')?.className).toContain('selected');

            act(() => {
                frames.forEach((frame) => frame(0));
            });
            expect(document.activeElement).toBe(row.container.querySelector('[data-gaprow="g2"] input'));
        } finally {
            raf.mockRestore();
        }
    });

    it('a gap row that has gone by the next frame is not an error', () => {
        const frames: FrameRequestCallback[] = [];
        const raf = jest.spyOn(window, 'requestAnimationFrame').mockImplementation((callback) => {
            frames.push(callback);
            return 1;
        });
        try {
            const row = renderCueRow(cue('c1', 0, 1000, 'Der Hund', {gaps: [gap('g1', 4, 4, 'Hund')]}));
            act(() => {
                fireEvent.click(row.container.querySelector('[data-region="inlinegap"]') as HTMLElement);
            });
            // The gap is deleted before the frame runs.
            act(() => {
                fireEvent.click(button(row.container, en('editor_deletegap')));
            });
            const focused = document.activeElement;
            expect(() => act(() => frames.forEach((frame) => frame(0)))).not.toThrow();
            expect(document.activeElement).toBe(focused);
            expect(row.current().gaps).toHaveLength(0);
        } finally {
            raf.mockRestore();
        }
    });

    it('editing and deleting a gap row changes only that gap; deleting the cue is reported up', () => {
        const row = renderCueRow(cue('c1', 0, 1000, 'Der Hund bellt', {
            gaps: [gap('g1', 4, 4, 'Hund'), gap('g2', 9, 5, 'bellt')],
        }));
        const solution = row.container.querySelector('[data-gaprow="g2"] input') as HTMLInputElement;
        fireEvent.change(solution, {target: {value: 'Bellt'}});
        expect(row.current().gaps.map((g) => g.solution)).toEqual(['Hund', 'Bellt']);

        fireEvent.click(button(row.container.querySelector('[data-gaprow="g1"]') as HTMLElement, en('editor_deletegap')));
        expect(row.current().gaps.map((g) => g.gapkey)).toEqual(['g2']);

        fireEvent.click(button(row.container, en('editor_deletecue')));
        expect(row.deleted).toHaveBeenCalledTimes(1);
    });

    it('generated gaps replace the cue\'s gaps only when applied', async() => {
        const row = renderCueRow(cue('c1', 0, 1000, 'Der Hund bellt', {gaps: [gap('old', 0, 3, 'Der')]}), {
            generate: async() => [{charstart: 4, charlength: 4, solution: 'Hund'}, {charstart: 9, charlength: 5, solution: 'bellt'}],
        });
        await act(async() => {
            fireEvent.click(button(row.container, en('editor_rulegenerate')));
        });
        expect(row.generate).toHaveBeenCalledWith('Der Hund bellt', {type: 'words', words: []});
        expect(row.current().gaps.map((g) => g.gapkey)).toEqual(['old']);

        act(() => {
            fireEvent.click(row.container.querySelector('[data-action="applyrule"]') as HTMLElement);
        });
        expect(row.current().gaps.map((g) => g.solution)).toEqual(['Hund', 'bellt']);
        expect(row.statuses).toEqual([
            en('editor_rulefound').replace('%count%', '2'),
            en('editor_ruleapplied').replace('%count%', '2'),
        ]);
    });
});

/** Render a GapRow that owns its gap. */
function renderGapRow(initial: Gap, selected = false) {
    const {t} = englishTranslator();
    let latest = initial;
    const deleted = jest.fn();

    /** The owner of the gap state. */
    function Host(): JSX.Element {
        const [value, setValue] = useState(initial);
        latest = value;
        return <GapRow gap={value} t={t} selected={selected} onChange={setValue} onDelete={deleted} />;
    }

    const {container} = render(<Host />);
    return {container, current: () => latest, deleted};
}

describe('GapRow', () => {
    it('shows the range in words for screen readers and the support attribute, never as a field', () => {
        const row = renderGapRow(gap('g1', 4, 4, 'Hund'), true);
        const range = row.container.querySelector('[data-gaprange]') as HTMLElement;
        expect(range.dataset.gaprange).toBe('4-8');
        expect(range.textContent).toBe(fillString(en('editor_gaprangevalue'), {start: 4, end: 8}));
        expect(row.container.querySelector('.mod_elang-editor-gap')?.className).toContain('selected');
    });

    it('solution and matching mode are edited in place', () => {
        const row = renderGapRow(gap('g1', 4, 4, 'Hund'));
        const [solution] = Array.from(row.container.querySelectorAll('input[type="text"]')) as HTMLInputElement[];
        fireEvent.change(solution, {target: {value: 'Hunde'}});
        const algorithm = row.container.querySelector('select') as HTMLSelectElement;
        expect(Array.from(algorithm.options).map((option) => option.textContent))
            .toEqual([en('editor_algoexact'), en('editor_algowordrecognized')]);
        fireEvent.change(algorithm, {target: {value: 'wordrecognized'}});
        expect(row.current()).toMatchObject({solution: 'Hunde', gradingalgorithm: 'wordrecognized'});
    });

    it('accepted variants are added, edited, matched as regex on request and removed', () => {
        const row = renderGapRow(gap('g1', 4, 4, 'Hund'));
        expect(row.container.querySelector('[data-region="variantregex"]')).toBeNull();

        fireEvent.click(row.container.querySelector('[data-action="addvariant"]') as HTMLElement);
        fireEvent.click(row.container.querySelector('[data-action="addvariant"]') as HTMLElement);
        expect(row.current().answers).toEqual([
            {sortorder: 1, answer: '', isregex: 0},
            {sortorder: 2, answer: '', isregex: 0},
        ]);
        const variants = Array.from(row.container.querySelectorAll('[data-region="variants"] input')) as HTMLInputElement[];
        expect(variants[0].getAttribute('aria-label')).toBe(en('editor_answers'));
        fireEvent.change(variants[0], {target: {value: 'Hunde?'}});

        // An empty variant is named by its number in the regex option.
        const labels = Array.from(row.container.querySelectorAll('[data-region="variantregex"] label'))
            .map((label) => label.textContent);
        expect(labels).toEqual([fillString(en('editor_variantisregex'), 'Hunde?'), fillString(en('editor_variantisregex'), '2')]);

        const regex = row.container.querySelectorAll('[data-region="variantregex"] input')[0] as HTMLInputElement;
        fireEvent.click(regex);
        expect(row.current().answers[0]).toMatchObject({answer: 'Hunde?', isregex: 1});
        expect(regex.checked).toBe(true);
        fireEvent.click(regex);
        expect(row.current().answers[0].isregex).toBe(0);

        const remove = row.container.querySelectorAll('[data-action="removevariant"]')[0] as HTMLElement;
        expect(remove.getAttribute('aria-label')).toBe(en('editor_removevariant'));
        fireEvent.click(remove);
        expect(row.current().answers).toEqual([{sortorder: 2, answer: '', isregex: 0}]);
    });

    it('hints are added in order, edited, and renumbered when one is removed', () => {
        const row = renderGapRow(gap('g1', 4, 4, 'Hund'));
        const add = row.container.querySelector('[data-action="addhint"]') as HTMLElement;
        fireEvent.click(add);
        fireEvent.click(add);
        fireEvent.click(add);
        expect(row.current().hints.map((hint) => [hint.level, hint.hinttype])).toEqual([[1, 'text'], [2, 'text'], [3, 'text']]);

        const hint = (index: number): HTMLElement => row.container.querySelectorAll('.mod_elang-editor-hint')[index] as HTMLElement;
        const type = hint(1).querySelector('select') as HTMLSelectElement;
        expect(Array.from(type.options).map((option) => option.textContent)).toEqual([
            en('editor_hinttype_text'), en('editor_hinttype_firstletter'), en('editor_hinttype_wordlength'),
            en('editor_hinttype_partial'), en('editor_hinttype_solution'), en('editor_hinttype_translation'),
        ]);
        fireEvent.change(type, {target: {value: 'firstletter'}});
        fireEvent.change(hint(1).querySelector('input[type="text"]') as HTMLElement, {target: {value: 'H…'}});
        const penalty = hint(1).querySelector('input[type="number"]') as HTMLInputElement;
        fireEvent.change(penalty, {target: {value: '0.5'}});
        expect(row.current().hints[1]).toMatchObject({hinttype: 'firstletter', hinttext: 'H…', penalty: 0.5});

        // An unreadable penalty is no penalty rather than NaN.
        fireEvent.change(penalty, {target: {value: ''}});
        expect(row.current().hints[1].penalty).toBe(0);

        fireEvent.click(hint(0).querySelector('[data-action="removehint"]') as HTMLElement);
        expect(row.current().hints.map((h) => [h.level, h.hinttype])).toEqual([[1, 'firstletter'], [2, 'text']]);
        expect(hint(0).querySelector('.badge')?.textContent).toBe('1');
    });

    it('the advanced settings hold maximum length and link, both validated', () => {
        const row = renderGapRow(gap('g1', 4, 4, 'Hund'));
        const advanced = row.container.querySelector('[data-region="gapadvanced"]') as HTMLDetailsElement;
        expect(advanced.open).toBe(false);
        expect(advanced.querySelector('summary')?.textContent).toBe(en('editor_advanced'));

        const maxlength = row.container.querySelector('[data-region="maxlength"]') as HTMLInputElement;
        fireEvent.change(maxlength, {target: {value: '12'}});
        expect(row.current().maxlength).toBe(12);
        fireEvent.change(maxlength, {target: {value: '-3'}});
        expect(row.current().maxlength).toBe(0);
        fireEvent.change(maxlength, {target: {value: ''}});
        expect(row.current().maxlength).toBe(0);

        fireEvent.change(row.container.querySelector('[data-region="linkurl"]') as HTMLElement,
            {target: {value: 'https://example.org/dict/Hund'}});
        expect(row.current().linkurl).toBe('https://example.org/dict/Hund');
    });

    it('the delete button reports up', () => {
        const row = renderGapRow(gap('g1', 4, 4, 'Hund'));
        fireEvent.click(button(row.container, en('editor_deletegap')));
        expect(row.deleted).toHaveBeenCalledTimes(1);
    });
});

describe('InlineGaps', () => {
    const {t} = englishTranslator();

    it('renders nothing without gaps', () => {
        const {container} = render(<InlineGaps transcript="Der Hund" gaps={[]} t={t} onSelectGap={() => undefined} />);
        expect(container.innerHTML).toBe('');
    });

    it('names each gap with its matching mode, variants and hints, and reports broken ranges', () => {
        const select = jest.fn();
        const {container} = render(<InlineGaps
            transcript="Der Hund bellt laut"
            t={t}
            selectedgapkey="g2"
            onSelectGap={select}
            gaps={[
                gap('g1', 4, 4, 'Hund'),
                gap('g2', 9, 5, 'bellt', {
                    gradingalgorithm: 'wordrecognized',
                    answers: [{sortorder: 1, answer: 'bellen', isregex: 0}],
                    hints: [{level: 1, hinttype: 'text', hinttext: 'Laut', penalty: 0}],
                }),
                gap('g3', 10, 3, 'ell'),
                gap('g4', 18, 9, 'laut und'),
            ]}
        />);

        const marks = Array.from(container.querySelectorAll('[data-region="inlinegap"]')) as HTMLElement[];
        expect(marks.map((mark) => mark.getAttribute('aria-label'))).toEqual([
            'Hund — ' + en('editor_gapmode_exact'),
            'bellt — ' + en('editor_gapmode_wordrecognized') + ' — ' + en('editor_gaphasalternatives')
                + ' — ' + en('editor_gaphashints'),
        ]);
        expect(marks[0].className).toBe('mod_elang-inline-gap exact');
        expect(marks[1].className).toBe('mod_elang-inline-gap recognized selected');
        expect(marks[1].querySelectorAll('.mod_elang-inline-gap-icon')).toHaveLength(2);
        // Text, marks with their icons, and the unplaceable gaps at the end.
        expect(container.querySelector('.mod_elang-inline-gaps-text')?.textContent)
            .toBe('Der Hund bellt\u21C4\u2726 laut\u26A0\u26A0');

        const invalid = Array.from(container.querySelectorAll('[data-region="inlinegapinvalid"]')) as HTMLElement[];
        expect(invalid.map((mark) => [mark.dataset.gapkey, mark.getAttribute('aria-label')])).toEqual([
            ['g3', en('editor_gapunplaceable_overlap')],
            ['g4', en('editor_gapunplaceable_outofrange')],
        ]);

        fireEvent.click(invalid[1]);
        fireEvent.click(marks[0]);
        expect(select.mock.calls).toEqual([['g4'], ['g1']]);
    });
});

describe('TimeField', () => {
    it('follows a value changed elsewhere and clears a previous refusal', () => {
        const changed = jest.fn();
        const {container, rerender} = render(
            <TimeField value={1000} label="Start" invalidmessage="Wrong" onChange={changed} />
        );
        const input = container.querySelector('input') as HTMLInputElement;
        expect(input.value).toBe('00:01.000');

        fireEvent.change(input, {target: {value: 'soon'}});
        fireEvent.blur(input);
        expect(input.value).toBe('00:01.000');
        expect(input.className).toContain('is-invalid');
        expect(input.getAttribute('aria-invalid')).toBe('true');
        expect(container.querySelector('[role="alert"]')?.textContent).toBe('Wrong');

        rerender(<TimeField value={3723456} label="Start" invalidmessage="Wrong" onChange={changed} />);
        expect(input.value).toBe('01:02:03.456');
        expect(input.className).not.toContain('is-invalid');
        expect(input.getAttribute('aria-invalid')).toBeNull();
        expect(changed).not.toHaveBeenCalled();
    });

    it('commits on Enter only, and not when the time did not change', () => {
        const changed = jest.fn();
        const {container} = render(<TimeField value={1000} label="Start" invalidmessage="Wrong" onChange={changed} />);
        const input = container.querySelector('input') as HTMLInputElement;

        fireEvent.change(input, {target: {value: '1'}});
        fireEvent.keyDown(input, {key: 'Tab'});
        expect(changed).not.toHaveBeenCalled();
        fireEvent.keyDown(input, {key: 'Enter'});
        expect(changed).not.toHaveBeenCalled();

        fireEvent.change(input, {target: {value: '2,5'}});
        fireEvent.keyDown(input, {key: 'Enter'});
        expect(changed).toHaveBeenCalledWith(2500);
    });
});

describe('RuleGapControl', () => {
    const {t} = englishTranslator();

    /** Render the control with a generator. */
    function renderControl(generate: (transcript: string, rule: GapRule) => Promise<RuleGapSpan[]>) {
        const applied = jest.fn();
        const statuses: string[] = [];
        const onGenerate = jest.fn(generate);
        const view = render(<RuleGapControl
            cue={cue('c1', 0, 1000, 'eins zwei drei vier')}
            t={t}
            onGenerate={onGenerate}
            onApply={applied}
            onStatus={(text) => statuses.push(text)}
        />);
        const generateButton = (): HTMLButtonElement => button(view.container, en('editor_rulegenerate'));
        return {...view, applied, statuses, onGenerate, generateButton};
    }

    it('a word list is split on spaces and commas', async() => {
        const control = renderControl(async() => []);
        const words = control.container.querySelector('input') as HTMLInputElement;
        expect(words.getAttribute('aria-label')).toBe(en('editor_rulewordlist'));
        fireEvent.change(words, {target: {value: ' zwei, vier  drei,,'}});
        await act(async() => {
            fireEvent.click(control.generateButton());
        });
        expect(control.onGenerate).toHaveBeenCalledWith('eins zwei drei vier', {type: 'words', words: ['zwei', 'vier', 'drei']});
        expect(control.statuses).toEqual([en('editor_rulefound').replace('%count%', '0')]);
        expect(control.container.querySelector('[data-action="applyrule"]')?.textContent)
            .toBe(en('editor_ruleapply').replace('%count%', '0'));
    });

    it('every nth word takes an interval of at least one', async() => {
        const control = renderControl(async() => [{charstart: 5, charlength: 4, solution: 'zwei'}]);
        const type = control.container.querySelector('select') as HTMLSelectElement;
        expect(Array.from(type.options).map((option) => option.textContent))
            .toEqual([en('editor_rulewords'), en('editor_ruleeverynth')]);
        fireEvent.change(type, {target: {value: 'everynth'}});

        const interval = control.container.querySelector('input') as HTMLInputElement;
        expect(interval.getAttribute('aria-label')).toBe(en('editor_ruleinterval'));
        expect(interval.value).toBe('2');
        fireEvent.change(interval, {target: {value: '0'}});
        expect(interval.value).toBe('1');
        fireEvent.change(interval, {target: {value: 'x'}});
        expect(interval.value).toBe('1');
        fireEvent.change(interval, {target: {value: '3'}});

        await act(async() => {
            fireEvent.click(control.generateButton());
        });
        expect(control.onGenerate).toHaveBeenCalledWith('eins zwei drei vier', {type: 'everynth', n: 3});
        fireEvent.click(control.container.querySelector('[data-action="applyrule"]') as HTMLElement);
        expect(control.applied.mock.calls[0][0].map((g: Gap) => g.solution)).toEqual(['zwei']);
        expect(control.container.querySelector('[data-action="applyrule"]')).toBeNull();
    });

    it('is busy while generating, reports a failure and offers nothing to apply', async() => {
        let fail: (error: Error) => void = () => undefined;
        const control = renderControl(() => new Promise((_resolve, reject) => {
            fail = reject;
        }));
        act(() => {
            fireEvent.click(control.generateButton());
        });
        expect(control.generateButton().disabled).toBe(true);

        await act(async() => {
            fail(new Error('server down'));
        });
        expect(control.generateButton().disabled).toBe(false);
        expect(control.statuses).toEqual([en('editor_ruleerror')]);
        expect(control.container.querySelector('[data-action="applyrule"]')).toBeNull();
    });

    it('changing the rule throws away a result that belonged to the old one', async() => {
        const control = renderControl(async() => [{charstart: 0, charlength: 4, solution: 'eins'}]);
        for (const change of [
            () => fireEvent.change(control.container.querySelector('input') as HTMLElement, {target: {value: 'eins'}}),
            () => fireEvent.change(control.container.querySelector('select') as HTMLElement, {target: {value: 'everynth'}}),
            () => fireEvent.change(control.container.querySelector('input') as HTMLElement, {target: {value: '4'}}),
        ]) {
            await act(async() => {
                fireEvent.click(control.generateButton());
            });
            expect(control.container.querySelector('[data-action="applyrule"]')).not.toBeNull();
            act(change);
            expect(control.container.querySelector('[data-action="applyrule"]')).toBeNull();
        }
        expect(control.applied).not.toHaveBeenCalled();
    });

    it('spansToGaps makes complete exact-match gaps with fresh keys', () => {
        const gaps = spansToGaps([{charstart: 1, charlength: 2, solution: 'ab'}, {charstart: 4, charlength: 1, solution: 'c'}]);
        expect(gaps.map((g) => ({...g, gapkey: ''}))).toEqual([
            {gapkey: '', sortorder: 1, charstart: 1, charlength: 2, solution: 'ab', gradingalgorithm: 'exact',
                maxlength: 0, linkurl: '', answers: [], hints: []},
            {gapkey: '', sortorder: 2, charstart: 4, charlength: 1, solution: 'c', gradingalgorithm: 'exact',
                maxlength: 0, linkurl: '', answers: [], hints: []},
        ]);
        expect(new Set(gaps.map((g) => g.gapkey)).size).toBe(2);
    });
});
