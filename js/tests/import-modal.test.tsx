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
 * The subtitle import dialog (#49 AK2, #46, #53): which files are refused
 * before anything is read (extension, claimed type, size with localised
 * units), reading and checking content, the summary that has to be seen
 * before anything is applied, append versus replace, and the dialog's
 * keyboard behaviour (initial focus, focus trap, Escape, focus returned).
 *
 * @module     mod_elang/tests/import-modal
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {act, fireEvent, render, waitFor} from '@testing-library/react';
import {ImportModal} from '../src/components/ImportModal';
import {ImportResult} from '../src/types';
import {fillString} from '../src/studio/format';
import {en, englishTranslator} from './helpers/strings';

const {t} = englishTranslator();

const VTT = 'WEBVTT\n\n00:00:01.000 --> 00:00:02.000\nBonjour';

const RESULT: ImportResult = {
    cuecount: 2,
    warnings: ['Block 3 skipped: no timing line'],
    cues: [
        {sortorder: 1, starttime: 1000, endtime: 2000, transcript: 'Bonjour', transcriptformat: 2,
            gaps: [{charstart: 0, charlength: 3, solution: 'Bon', hintsallowed: true}]},
        {sortorder: 2, starttime: 2000, endtime: 3723456, transcript: 'le monde', transcriptformat: 2,
            gaps: [{charstart: 3, charlength: 5, solution: 'monde', hintsallowed: false}]},
    ],
};

/** Render the dialog with recording callbacks. */
function renderModal(options: {hascues?: boolean; preview?: (text: string, parsegaps: boolean) => Promise<ImportResult | null>} = {}) {
    const calls = {
        preview: jest.fn(options.preview ?? (async() => RESULT)),
        apply: jest.fn(),
        close: jest.fn(),
    };
    const view = render(<ImportModal
        t={t}
        hascues={options.hascues ?? false}
        onPreview={calls.preview}
        onApply={calls.apply}
        onClose={calls.close}
    />);
    const q = (selector: string): HTMLElement => view.container.querySelector(selector) as HTMLElement;
    return {...view, calls, q};
}

type Modal = ReturnType<typeof renderModal>;

/** Choose a file in the file tab. */
async function choose(modal: Modal, file: File): Promise<void> {
    const input = modal.q('[data-region="importfileinput"]') as HTMLInputElement;
    await act(async() => {
        fireEvent.change(input, {target: {files: [file]}});
    });
}

/** Paste text in the text tab. */
function paste(modal: Modal, text: string): void {
    fireEvent.click(modal.q('[data-action="importtabtext"]'));
    fireEvent.change(modal.q('[data-region="importtext"]'), {target: {value: text}});
}

/** Press the check button and let the preview finish. */
async function check(modal: Modal): Promise<void> {
    await act(async() => {
        fireEvent.click(modal.q('[data-action="importpreview"]'));
    });
}

afterEach(() => {
    document.documentElement.lang = '';
});

describe('choosing a file', () => {
    it('a subtitle file is read, checked and summarised with its own name and detected format', async() => {
        const modal = renderModal();
        expect(modal.q('[role="dialog"]').getAttribute('aria-label')).toBe(en('editor_import'));
        expect(modal.q('[data-region="importfile"]').textContent).toContain(en('editor_importfilehint'));
        expect((modal.q('[data-action="importpreview"]') as HTMLButtonElement).disabled).toBe(true);

        await choose(modal, new File([VTT], 'Lesson 1.VTT', {type: 'text/vtt'}));
        await waitFor(() => expect((modal.q('[data-action="importpreview"]') as HTMLButtonElement).disabled).toBe(false));
        // Cleared so the same file can be chosen again.
        expect((modal.q('[data-region="importfileinput"]') as HTMLInputElement).value).toBe('');

        fireEvent.click(modal.q('[data-region="parsegaps"]'));
        await check(modal);

        expect(modal.calls.preview).toHaveBeenCalledWith(VTT, true);
        expect(modal.q('[data-region="summaryfilename"]').textContent).toBe('Lesson 1.VTT');
        expect(modal.q('[data-region="summaryformat"]').textContent).toBe(en('editor_formatwebvtt'));
        expect(modal.q('[data-region="summarycues"]').textContent).toBe('2');
        expect(modal.q('[data-region="summarygaps"]').textContent).toBe('2');
        expect(modal.q('[data-region="summaryduration"]').textContent).toBe('01:02:03.456');
        expect(modal.q('[data-region="importwarnings"]').textContent).toBe('Block 3 skipped: no timing line');
        expect(modal.q('[data-action="importapply"]').textContent).toBe(en('editor_importapply'));
        // Nothing to replace on an empty version.
        expect(modal.q('[data-action="importreplace"]')).toBeNull();

        fireEvent.click(modal.q('[data-action="importapply"]'));
        expect(modal.calls.apply).toHaveBeenCalledWith(RESULT, false);
    });

    it.each([
        ['a file of another kind', new File(['x'], 'notes.docx', {type: 'application/msword'})],
        ['a file without an extension', new File(['x'], 'subtitles', {type: ''})],
        ['a subtitle name with a type that says otherwise', new File(['x'], 'clip.srt', {type: 'video/mp4'})],
    ])('refuses %s before reading it', async(_name, file) => {
        const read = jest.spyOn(FileReader.prototype, 'readAsText');
        try {
            const modal = renderModal();
            await choose(modal, file);
            expect(modal.q('[data-region="importerror"]').textContent)
                .toBe(fillString(en('editor_importwrongtype'), 'vtt, srt'));
            expect(read).not.toHaveBeenCalled();
        } finally {
            read.mockRestore();
        }
    });

    it('accepts a subtitle file the browser reports without a type', async() => {
        const modal = renderModal();
        await choose(modal, new File(['1\n00:00:01,000 --> 00:00:02,000\nHallo'], 'a.srt', {type: ''}));
        await waitFor(() => expect((modal.q('[data-action="importpreview"]') as HTMLButtonElement).disabled).toBe(false));
        await check(modal);
        expect(modal.q('[data-region="summaryformat"]').textContent).toBe(en('editor_formatsubrip'));
    });

    it('refuses a file over 2 MB with both sizes in the page\'s number format', async() => {
        document.documentElement.lang = 'de';
        const read = jest.spyOn(FileReader.prototype, 'readAsText');
        try {
            const modal = renderModal();
            const file = new File(['x'], 'huge.vtt', {type: 'text/vtt'});
            Object.defineProperty(file, 'size', {value: 3.5 * 1024 * 1024});
            await choose(modal, file);
            expect(modal.q('[data-region="importerror"]').textContent).toBe(fillString(en('editor_importtoolarge'), {
                size: fillString(en('editor_sizemb'), '3,5'),
                max: fillString(en('editor_sizemb'), '2,0'),
            }));
            expect(read).not.toHaveBeenCalled();
        } finally {
            read.mockRestore();
        }
    });

    it('a read failure is reported; an empty read leaves nothing to check', async() => {
        const original = window.FileReader;
        let outcome: 'error' | 'empty' = 'error';

        /** A reader that fails or returns nothing. */
        class FakeReader {
            result: string | null = null;
            onload: (() => void) | null = null;
            onerror: (() => void) | null = null;

            readAsText(): void {
                if (outcome === 'error') {
                    this.onerror?.();
                } else {
                    this.onload?.();
                }
            }
        }
        (window as unknown as {FileReader: unknown}).FileReader = FakeReader;
        try {
            const modal = renderModal();
            await choose(modal, new File(['x'], 'a.vtt', {type: 'text/vtt'}));
            expect(modal.q('[data-region="importerror"]').textContent).toBe(en('editor_importreaderror'));

            outcome = 'empty';
            await choose(modal, new File(['x'], 'a.vtt', {type: 'text/vtt'}));
            expect(modal.q('[data-region="importerror"]')).toBeNull();
            expect((modal.q('[data-action="importpreview"]') as HTMLButtonElement).disabled).toBe(true);

            // A change without a file (dialog cancelled) does nothing.
            await act(async() => {
                fireEvent.change(modal.q('[data-region="importfileinput"]'), {target: {files: []}});
            });
            expect(modal.q('[data-region="importerror"]')).toBeNull();
        } finally {
            (window as unknown as {FileReader: unknown}).FileReader = original;
        }
    });
});

describe('what is accepted', () => {
    it.each(['text/vtt', 'text/plain', 'application/x-subrip', 'text/srt'])('accepts a .srt reported as %s', async(type) => {
        const modal = renderModal();
        await choose(modal, new File(['1\n00:00:01,000 --> 00:00:02,000\nHallo'], 'a.srt', {type}));
        await waitFor(() => expect((modal.q('[data-action="importpreview"]') as HTMLButtonElement).disabled).toBe(false));
        expect(modal.q('[data-region="importerror"]')).toBeNull();
    });

    it('accepts a file of exactly 2 MB', async() => {
        const read = jest.spyOn(FileReader.prototype, 'readAsText').mockImplementation(() => undefined);
        try {
            const modal = renderModal();
            const file = new File(['x'], 'big.vtt', {type: 'text/vtt'});
            Object.defineProperty(file, 'size', {value: 2 * 1024 * 1024});
            await choose(modal, file);
            expect(modal.q('[data-region="importerror"]')).toBeNull();
            expect(read).toHaveBeenCalledTimes(1);
        } finally {
            read.mockRestore();
        }
    });

    it('recognises WebVTT after leading blank lines, and does not offer to check blank text', async() => {
        const modal = renderModal();
        paste(modal, '   \n  ');
        expect((modal.q('[data-action="importpreview"]') as HTMLButtonElement).disabled).toBe(true);
        fireEvent.change(modal.q('[data-region="importtext"]'), {target: {value: '\n  ' + VTT}});
        await check(modal);
        expect(modal.q('[data-region="summaryformat"]').textContent).toBe(en('editor_formatwebvtt'));
        // A successful check leaves no error on screen.
        expect(modal.q('[data-region="importerror"]')).toBeNull();
    });

    it('a successful check clears the error of a failed one', async() => {
        let result: ImportResult | null = null;
        const modal = renderModal({preview: async() => result});
        paste(modal, VTT);
        await check(modal);
        expect(modal.q('[data-region="importerror"]')).not.toBeNull();
        result = RESULT;
        await check(modal);
        expect(modal.q('[data-region="importerror"]')).toBeNull();
        expect(modal.q('[data-region="importsummary"]')).not.toBeNull();
    });

    it('shows exactly the pane of the selected tab, marked as such', () => {
        const modal = renderModal();
        const tabs = (): Array<[string | null, string]> => ['importtabfile', 'importtabtext'].map((action) => {
            const tab = modal.q('[data-action="' + action + '"]');
            return [tab.getAttribute('aria-selected'), tab.className];
        });
        expect(tabs()).toEqual([['true', 'nav-link active'], ['false', 'nav-link']]);
        expect(modal.q('[data-region="importfile"]')).not.toBeNull();
        expect(modal.q('[data-region="importtextpane"]')).toBeNull();

        fireEvent.click(modal.q('[data-action="importtabtext"]'));
        expect(tabs()).toEqual([['false', 'nav-link'], ['true', 'nav-link active']]);
        expect(modal.q('[data-region="importfile"]')).toBeNull();
        expect(modal.q('[data-region="importtextpane"]')).not.toBeNull();
    });
});

describe('pasting text', () => {
    it('pasted text is named as such; the check result has to be seen before applying', async() => {
        let finish: (result: ImportResult) => void = () => undefined;
        const modal = renderModal({
            hascues: true,
            preview: () => new Promise((resolve) => {
                finish = resolve;
            }),
        });
        paste(modal, '1\n00:00:01,000 --> 00:00:02,000\nHallo');
        expect(modal.q('[data-region="importtextpane"]').textContent).toContain(en('editor_importhint'));
        expect((modal.q('[data-action="importapply"]') as HTMLButtonElement).disabled).toBe(true);
        expect((modal.q('[data-action="importreplace"]') as HTMLButtonElement).disabled).toBe(true);

        act(() => {
            fireEvent.click(modal.q('[data-action="importpreview"]'));
        });
        expect(modal.q('[data-action="importpreview"]').textContent).toBe(en('editor_importchecking'));
        expect((modal.q('[data-action="importpreview"]') as HTMLButtonElement).disabled).toBe(true);
        await act(async() => {
            finish({cuecount: 1, warnings: [], cues: [
                {sortorder: 1, starttime: 1000, endtime: 2000, transcript: 'Hallo', transcriptformat: 2, gaps: []},
            ]});
        });
        expect(modal.q('[data-action="importpreview"]').textContent).toBe(en('editor_importcheck'));
        expect(modal.calls.preview).toHaveBeenCalledWith('1\n00:00:01,000 --> 00:00:02,000\nHallo', false);
        expect(modal.q('[data-region="summaryfilename"]').textContent).toBe(en('editor_importpastedtext'));
        expect(modal.q('[data-region="summaryformat"]').textContent).toBe(en('editor_formatsubrip'));
        expect(modal.q('[data-region="summaryduration"]').textContent).toBe('00:00:02.000');
        expect(modal.q('[data-region="importwarnings"]')).toBeNull();

        expect(modal.q('[data-action="importapply"]').textContent).toBe(en('editor_importappend'));
        fireEvent.click(modal.q('[data-action="importreplace"]'));
        expect(modal.calls.apply.mock.calls[0][1]).toBe(true);
    });

    it('any change to the source, the option or the tab discards the previous summary', async() => {
        const modal = renderModal();
        const changes = [
            () => fireEvent.change(modal.q('[data-region="importtext"]'), {target: {value: VTT + '\n'}}),
            () => fireEvent.click(modal.q('[data-region="parsegaps"]')),
            () => fireEvent.click(modal.q('[data-action="importtabtext"]')),
        ];
        for (const change of changes) {
            paste(modal, VTT);
            await check(modal);
            expect(modal.q('[data-region="importsummary"]')).not.toBeNull();
            act(change);
            expect(modal.q('[data-region="importsummary"]')).toBeNull();
            expect((modal.q('[data-action="importapply"]') as HTMLButtonElement).disabled).toBe(true);
        }
        // Switching tabs also empties the pasted text.
        expect((modal.q('[data-region="importtext"]') as HTMLTextAreaElement).value).toBe('');
        fireEvent.click(modal.q('[data-action="importtabfile"]'));
        expect(modal.q('[data-action="importtabfile"]').getAttribute('aria-selected')).toBe('true');
        expect(modal.q('[data-action="importtabtext"]').getAttribute('aria-selected')).toBe('false');
    });

    it('content that cannot be read is said in words and nothing can be applied', async() => {
        const modal = renderModal({preview: async() => null});
        paste(modal, 'not subtitles');
        await check(modal);
        expect(modal.q('[data-region="importerror"]').getAttribute('role')).toBe('alert');
        expect(modal.q('[data-region="importerror"]').textContent).toBe(en('editor_importparseerror'));
        expect(modal.q('[data-region="importsummary"]')).toBeNull();
        expect((modal.q('[data-action="importapply"]') as HTMLButtonElement).disabled).toBe(true);
    });

    it('tolerates a result without the optional gap and warning lists', async() => {
        const modal = renderModal({preview: async() => ({cuecount: 1, cues: [
            {sortorder: 1, starttime: 0, endtime: 500, transcript: 'x', transcriptformat: 2},
        ]} as unknown as ImportResult)});
        paste(modal, VTT);
        await check(modal);
        expect(modal.q('[data-region="summarygaps"]').textContent).toBe('0');
        expect(modal.q('[data-region="importwarnings"]')).toBeNull();
    });
});

describe('dialog behaviour', () => {
    let layout: PropertyDescriptor | undefined;

    beforeAll(() => {
        // jsdom does no layout, so offsetParent is always null; give every
        // attached element its parent, as a browser does for visible ones.
        layout = Object.getOwnPropertyDescriptor(HTMLElement.prototype, 'offsetParent');
        Object.defineProperty(HTMLElement.prototype, 'offsetParent', {
            configurable: true,
            get(this: HTMLElement) {
                return this.closest('[hidden]') ? null : this.parentNode;
            },
        });
    });

    afterAll(() => {
        Object.defineProperty(HTMLElement.prototype, 'offsetParent', layout as PropertyDescriptor);
    });

    it('takes the focus on opening and gives it back on closing', () => {
        const opener = document.createElement('button');
        document.body.appendChild(opener);
        opener.focus();
        const modal = renderModal();
        expect(document.activeElement).toBe(modal.q('[data-action="importclose"]'));
        expect(modal.q('[data-action="importclose"]').getAttribute('aria-label')).toBe(en('editor_importcancel'));

        modal.unmount();
        expect(document.activeElement).toBe(opener);
        opener.remove();
    });

    it('keeps Tab and Shift+Tab inside the dialog and pulls a stray focus back in', () => {
        const outside = document.createElement('button');
        document.body.appendChild(outside);
        const modal = renderModal();
        const close = modal.q('[data-action="importclose"]');
        const last = modal.q('[data-action="importcancel"]');

        // Last enabled control: apply is disabled until a check.
        last.focus();
        expect(fireEvent.keyDown(document, {key: 'Tab'})).toBe(false);
        expect(document.activeElement).toBe(close);

        expect(fireEvent.keyDown(document, {key: 'Tab', shiftKey: true})).toBe(false);
        expect(document.activeElement).toBe(last);

        // In the middle the browser moves the focus itself.
        modal.q('[data-action="importtabtext"]').focus();
        expect(fireEvent.keyDown(document, {key: 'Tab'})).toBe(true);
        expect(fireEvent.keyDown(document, {key: 'Tab', shiftKey: true})).toBe(true);

        outside.focus();
        expect(fireEvent.keyDown(document, {key: 'Tab'})).toBe(false);
        expect(document.activeElement).toBe(close);

        // Other keys are left alone.
        expect(fireEvent.keyDown(document, {key: 'a'})).toBe(true);
        expect(modal.calls.close).not.toHaveBeenCalled();
        outside.remove();
    });

    it('does not trap when nothing in it can be focused', () => {
        const modal = renderModal();
        const all = Array.from(modal.container.querySelectorAll('button, input, textarea')) as HTMLButtonElement[];
        all.forEach((element) => element.setAttribute('disabled', ''));
        expect(fireEvent.keyDown(document, {key: 'Tab'})).toBe(true);
        // Not even when the focus is outside: there is nothing to pull it to.
        const outside = document.createElement('button');
        document.body.appendChild(outside);
        outside.focus();
        expect(fireEvent.keyDown(document, {key: 'Tab'})).toBe(true);
        expect(document.activeElement).toBe(outside);
        outside.remove();
    });

    it('a control that is not displayed is skipped when wrapping', () => {
        const modal = renderModal();
        modal.q('[data-action="importcancel"]').setAttribute('hidden', '');
        const parsegaps = modal.q('[data-region="parsegaps"]');
        parsegaps.focus();
        expect(fireEvent.keyDown(document, {key: 'Tab'})).toBe(false);
        expect(document.activeElement).toBe(modal.q('[data-action="importclose"]'));
    });

    it('other keys on the last control are left to the browser', () => {
        const modal = renderModal();
        const last = modal.q('[data-action="importcancel"]');
        last.focus();
        expect(fireEvent.keyDown(document, {key: 'Enter'})).toBe(true);
        expect(document.activeElement).toBe(last);
    });

    it('stops listening once closed, and always calls the current close handler', () => {
        const first = jest.fn();
        const second = jest.fn();
        const view = render(<ImportModal t={t} hascues={false} onPreview={async() => null} onApply={jest.fn()} onClose={first} />);
        view.rerender(<ImportModal t={t} hascues={false} onPreview={async() => null} onApply={jest.fn()} onClose={second} />);
        fireEvent.keyDown(document, {key: 'Escape'});
        expect(first).not.toHaveBeenCalled();
        expect(second).toHaveBeenCalledTimes(1);

        view.unmount();
        fireEvent.keyDown(document, {key: 'Escape'});
        expect(second).toHaveBeenCalledTimes(1);
    });

    it('closes on Escape, the close and cancel buttons and the backdrop, not on a click inside', () => {
        const modal = renderModal();
        fireEvent.keyDown(document, {key: 'Escape'});
        fireEvent.click(modal.q('[data-action="importclose"]'));
        fireEvent.click(modal.q('[data-action="importcancel"]'));
        fireEvent.click(modal.q('[role="dialog"]'));
        expect(modal.calls.close).toHaveBeenCalledTimes(3);
        fireEvent.click(modal.q('[data-region="importmodal"]'));
        expect(modal.calls.close).toHaveBeenCalledTimes(4);
    });
});
