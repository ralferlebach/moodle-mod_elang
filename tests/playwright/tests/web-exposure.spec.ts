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
 * Nothing but the pages of mod_elang does anything over HTTP on a real site
 * that holds the whole checkout, development files included (#60).
 *
 * tools/web_exposure.php proves this for every file without Moodle, on every
 * push; here the same files are requested from the Moodle under test, where a
 * script that slipped through would find a database.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {expect, test} from '@playwright/test';
import {existsSync, readdirSync, readFileSync} from 'fs';
import {join, relative} from 'path';
import {CMID} from './helpers';

const PLUGIN = join(__dirname, '..', '..', '..');

/**
 * Every PHP file below a directory of the plugin.
 *
 * @param dir The directory, relative to the plugin.
 * @returns Paths relative to the plugin.
 */
function phpFiles(dir: string): string[] {
    return readdirSync(join(PLUGIN, dir), {withFileTypes: true})
        .filter((entry) => !['node_modules', 'vendor', 'build'].includes(entry.name))
        .flatMap((entry) => {
            const path = relative(PLUGIN, join(PLUGIN, dir, entry.name));
            return entry.isDirectory() ? phpFiles(path) : [path];
        })
        .filter((path) => path.endsWith('.php'));
}

/** Command-line scripts: they refuse as their first statement. */
const scripts = ['cli', 'tests', 'tools'].flatMap(phpFiles)
    .filter((path) => readFileSync(join(PLUGIN, path), 'utf8').includes("\nif (PHP_SAPI !== 'cli') {"));

test('command-line and development scripts answer 404 and nothing else', async({request}) => {
    expect(scripts).toEqual(expect.arrayContaining([
        'cli/migrate_v1.php', 'cli/decommission_v1.php', 'tests/playwright/seed.php', 'tools/web_exposure.php',
    ]));
    for (const path of scripts) {
        for (const query of ['', '?--execute+--approve+--yes']) {
            const response = await request.get(`/mod/elang/${path}${query}`);
            expect(response.status(), `${path}${query}`).toBe(404);
            expect(await response.text(), `${path}${query}`).toBe('');
        }
    }
    // Control: the same address space does run PHP.
    const page = await request.get(`/mod/elang/view.php?id=${CMID}`);
    expect(page.status()).toBe(200);
    expect(await page.text()).toContain('<html');
});

test('the samples of the static analysis do not run', async({request}) => {
    const dir = 'tools/sast/fixtures';
    expect(existsSync(join(PLUGIN, dir)), 'the checkout is installed, not the archive').toBe(true);
    expect(phpFiles(dir)).toEqual([]);

    const marker = '<b>elangmarker</b>';
    // As stored: the source text, not the output of the program in it.
    const stored = await request.get(`/mod/elang/${dir}/psalm-taint/bad-echo.txt?q=${encodeURIComponent(marker)}`);
    expect(stored.status()).toBe(200);
    expect(stored.headers()['content-type']).toContain('text/plain');
    const source = await stored.text();
    expect(source).toContain('<?php');
    expect(source).not.toContain(marker);
    // Under the old name there is nothing (PHP's web server then answers with a
    // page further up, so the status says little).
    const gone = await request.get(`/mod/elang/${dir}/psalm-taint/bad-echo.php?q=${encodeURIComponent(marker)}`);
    expect(await gone.text()).not.toContain(marker);
});
