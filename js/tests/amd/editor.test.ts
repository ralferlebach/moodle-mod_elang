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
 * Tests for the editor bootstrap (amd/src/editor.js).
 *
 * The bootstrap is the seam between Moodle and the React editor: which strings
 * it hands over, which transport it builds, how long it waits for the bundle,
 * and what the author reads when any of that fails (#46 AK2).
 *
 * @module     mod_elang/tests/amd/editor
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {loadAmd, settle} from '../support/amd';

interface EditorModule {
    init: (draftVersionId: number) => Promise<void>;
}

interface MountProps {
    versionid: number;
    mediauploadurl: string;
    callService: (methodname: string, args: Record<string, unknown>) => Promise<unknown>;
    getString: (key: string) => string;
}

type Global = typeof window & {mod_elang_editor?: unknown};

const LOADERROR = 'Der Editor konnte nicht geladen werden.';

/**
 * Put the server-rendered editor shell on the page (templates/editor.mustache).
 *
 * @param attributes Data attributes of the editorroot region
 * @param withstatus Whether the status paragraph is there
 * @returns The editorroot region
 */
const renderShell = (attributes: Record<string, string>, withstatus = true): HTMLElement => {
    const root = document.createElement('div');
    root.dataset.region = 'editorroot';
    Object.entries(attributes).forEach(([name, value]) => {
        root.setAttribute('data-' + name, value);
    });
    if (withstatus) {
        const status = document.createElement('p');
        status.dataset.region = 'status';
        status.setAttribute('role', 'status');
        status.textContent = 'Loading the editor…';
        root.appendChild(status);
    }
    document.body.appendChild(root);
    return root;
};

const status = (): HTMLElement => document.querySelector('[data-region="status"]') as HTMLElement;

afterEach(() => {
    document.body.innerHTML = '';
    delete (window as Global).mod_elang_editor;
    jest.useRealTimers();
});

describe('init()', () => {
    test('does nothing on a page without the editor region', async() => {
        const amd = loadAmd<EditorModule>('editor');

        await amd.module.init(5);

        expect(amd.str.batches).toHaveLength(0);
        expect(amd.ajax.requests).toHaveLength(0);
    });

    test('mounts the bundle into the region with the draft id, upload URL, transport and strings', async() => {
        const amd = loadAmd<EditorModule>('editor');
        const root = renderShell({mediauploadurl: 'https://moodle.test/mod/elang/media.php?id=4', loaderror: LOADERROR});
        const mount = jest.fn();
        (window as Global).mod_elang_editor = {mount};
        amd.ajax.respond('mod_elang_get_version_content', (args) => ({echoed: args}));

        await amd.module.init(42);

        expect(mount).toHaveBeenCalledTimes(1);
        const [element, props] = mount.mock.calls[0] as [HTMLElement, MountProps];
        expect(element).toBe(root);
        expect(props.versionid).toBe(42);
        expect(props.mediauploadurl).toBe('https://moodle.test/mod/elang/media.php?id=4');

        // The transport is a single core/ajax request, its promise handed back
        // unchanged: the React app sees the web service's own result or error.
        await expect(props.callService('mod_elang_get_version_content', {versionid: 42}))
            .resolves.toEqual({echoed: {versionid: 42}});
        expect(amd.ajax.requests).toEqual([
            {methodname: 'mod_elang_get_version_content', args: {versionid: 42}},
        ]);

        // Strings are the real English pack, looked up by key.
        expect(props.getString('editor_save')).toBe(amd.str.pack.editor_save);
        expect(props.getString('editor_loaderror')).toBe(amd.str.pack.editor_loaderror);
        expect(amd.log.error).not.toHaveBeenCalled();
        // Nothing failed, so the region is not marked as an error.
        expect(status().classList.contains('alert-danger')).toBe(false);
    });

    test('requests every editor string from mod_elang in one batch, and the pack defines all of them', async() => {
        const amd = loadAmd<EditorModule>('editor');
        renderShell({});
        (window as Global).mod_elang_editor = {mount: jest.fn()};

        await amd.module.init(1);

        expect(amd.str.batches).toHaveLength(1);
        const batch = amd.str.batches[0];
        expect(batch.length).toBeGreaterThan(100);
        expect(batch.every((request) => request.component === 'mod_elang')).toBe(true);
        expect(batch.every((request) => request.key.startsWith('editor_'))).toBe(true);
        // A key missing from the pack would put "[[editor_x]]" on the author's screen.
        expect(amd.str.missing).toEqual([]);
    });

    test('a missing upload URL is handed over as an empty string, not undefined', async() => {
        const amd = loadAmd<EditorModule>('editor');
        renderShell({});
        const mount = jest.fn();
        (window as Global).mod_elang_editor = {mount};

        await amd.module.init(3);

        expect((mount.mock.calls[0] as [HTMLElement, MountProps])[1].mediauploadurl).toBe('');
    });

    test('waits for a bundle that executes after the AMD module', async() => {
        jest.useFakeTimers();
        const amd = loadAmd<EditorModule>('editor');
        renderShell({loaderror: LOADERROR});
        const mount = jest.fn();

        const done = amd.module.init(7);
        await jest.advanceTimersByTimeAsync(500);
        expect(mount).not.toHaveBeenCalled();

        // A global without mount is not the bundle yet.
        (window as Global).mod_elang_editor = {};
        await jest.advanceTimersByTimeAsync(500);
        expect(mount).not.toHaveBeenCalled();

        (window as Global).mod_elang_editor = {mount};
        await jest.advanceTimersByTimeAsync(50);
        await done;

        expect(mount).toHaveBeenCalledTimes(1);
        expect(amd.log.error).not.toHaveBeenCalled();
        expect(status().textContent).toBe('Loading the editor…');
    });

    test('gives up after ten seconds and shows the server-rendered message', async() => {
        jest.useFakeTimers();
        const amd = loadAmd<EditorModule>('editor');
        renderShell({loaderror: LOADERROR});

        const done = amd.module.init(7);
        await jest.advanceTimersByTimeAsync(9900);
        expect(status().textContent).toBe('Loading the editor…');

        await jest.advanceTimersByTimeAsync(200);
        await done;

        expect(amd.log.error).toHaveBeenCalledWith(new Error('eLang editor bundle did not load.'));
        expect(status().textContent).toBe(LOADERROR);
        expect(status().classList.contains('alert')).toBe(true);
        expect(status().classList.contains('alert-danger')).toBe(true);
    });

    test('a failing core/str shows the message rendered by the server, without asking core/str again', async() => {
        const amd = loadAmd<EditorModule>('editor');
        renderShell({loaderror: LOADERROR});
        (window as Global).mod_elang_editor = {mount: jest.fn()};
        const failure = new Error('string service unavailable');
        amd.str.failWith(failure);

        await amd.module.init(9);

        expect(amd.log.error).toHaveBeenCalledWith(failure);
        expect(amd.str.batches).toHaveLength(1);
        expect(status().textContent).toBe(LOADERROR);
        expect(status().classList.contains('alert-danger')).toBe(true);
    });

    test('a mount that throws is reported the same way', async() => {
        const amd = loadAmd<EditorModule>('editor');
        renderShell({loaderror: LOADERROR});
        const failure = new TypeError('cannot read properties of undefined');
        (window as Global).mod_elang_editor = {mount: () => {
            throw failure;
        }};

        await amd.module.init(9);

        expect(amd.log.error).toHaveBeenCalledWith(failure);
        expect(status().textContent).toBe(LOADERROR);
    });

    test('without a server-rendered message the status is left alone rather than emptied', async() => {
        const amd = loadAmd<EditorModule>('editor');
        renderShell({});
        amd.str.failWith(new Error('offline'));

        await amd.module.init(9);

        expect(amd.log.error).toHaveBeenCalledTimes(1);
        expect(status().textContent).toBe('Loading the editor…');
        expect(status().classList.contains('alert-danger')).toBe(false);
    });

    test('a region without a status paragraph still fails quietly', async() => {
        const amd = loadAmd<EditorModule>('editor');
        const root = renderShell({loaderror: LOADERROR}, false);
        amd.str.failWith(new Error('offline'));

        await expect(amd.module.init(9)).resolves.toBeUndefined();
        await settle();

        expect(amd.log.error).toHaveBeenCalledTimes(1);
        expect(root.textContent).toBe('');
    });
});
