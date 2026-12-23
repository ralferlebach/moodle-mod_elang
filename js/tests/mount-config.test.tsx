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
 * The embedding contract of mount() (#46, #49 AK2): strings come from the
 * injected resolver, else from Moodle's M.str store, else the raw key is
 * shown so a missing string is visible; without an injected transport the
 * editor reports that it could not load instead of hanging.
 *
 * @module     mod_elang/tests/mount-config
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {act} from 'react';
import mountdefault, {mount} from '../src/mount';
import {ServiceTransport} from '../src/types';

(globalThis as unknown as {IS_REACT_ACT_ENVIRONMENT: boolean}).IS_REACT_ACT_ENVIRONMENT = true;

const scope = window as unknown as {M?: {str?: {mod_elang?: Record<string, string>}}};

/** A transport that serves an empty draft. */
const empty: ServiceTransport = async() => ({
    versionid: 1, revision: 1, mediakind: '', mediaurl: '', mediaprovider: '', mediaproviderref: '',
    mediafilename: '', mediafileurl: '', cues: [],
});

/** Let the load settle. */
async function settle(): Promise<void> {
    await act(async() => {
        for (let i = 0; i < 10; i++) {
            await Promise.resolve();
        }
    });
}

describe('mount() configuration', () => {
    let host: HTMLDivElement;

    beforeEach(() => {
        host = document.createElement('div');
        document.body.appendChild(host);
    });

    afterEach(() => {
        host.remove();
        delete scope.M;
    });

    it('takes strings from the resolver, then from M.str, else shows the key', async() => {
        scope.M = {str: {mod_elang: {editor_addcue: 'Untertitel hinzufügen', editor_import: 'Importieren'}}};
        await act(async() => {
            mount(host, {
                versionid: 1,
                callService: empty,
                getString: (key) => key === 'editor_import' ? 'Import (injected)' : undefined as unknown as string,
            });
        });
        await settle();

        expect(host.querySelector('[data-action="openimport"]')?.textContent).toBe('Import (injected)');
        expect(host.querySelector('[data-action="addcue"]')?.textContent).toBe('Untertitel hinzufügen');
        expect(host.querySelector('[data-action="publish"]')?.textContent).toBe('editor_publish');
    });

    it('without a resolver uses M.str, and without M.str the keys', async() => {
        scope.M = {str: {mod_elang: {editor_publish: 'Veröffentlichen'}}};
        await act(async() => {
            mountdefault.mount(host, {versionid: 1, callService: empty, mediauploadurl: '/mod/elang/media.php?id=3'});
        });
        await settle();
        expect(host.querySelector('[data-action="publish"]')?.textContent).toBe('Veröffentlichen');
        expect(host.querySelector('[data-action="save"]')?.textContent).toBe('editor_save');

        const other = document.createElement('div');
        document.body.appendChild(other);
        delete scope.M;
        await act(async() => {
            mount(other, {versionid: 1, callService: empty});
        });
        await settle();
        expect(other.querySelector('[data-action="publish"]')?.textContent).toBe('editor_publish');
        other.remove();
    });

    it('without a transport the editor says it could not load', async() => {
        scope.M = {str: {mod_elang: {editor_loaderror: 'The editor could not be loaded.'}}};
        await act(async() => {
            mount(host, {versionid: 1});
        });
        await settle();
        expect(host.querySelector('[data-region="status"]')?.textContent).toBe('The editor could not be loaded.');
    });
});
