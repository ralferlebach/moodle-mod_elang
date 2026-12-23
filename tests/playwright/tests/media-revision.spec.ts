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
 * Two authors in two isolated browser contexts (#43 DoD2): a media change in
 * one is never silently overwritten by a stale form or editor in the other.
 * The stale side is refused with a message, the stored medium stays, and a
 * reload recovers. Media are local fixture files, so nothing leaves the test
 * site. Traces are kept for every run of this file.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {Browser, BrowserContext, Page, expect, test} from '@playwright/test';
import {CMID, login} from './helpers';

test.use({trace: 'on'});
// Two logged-in contexts and several full page loads each: generous, the
// assertions themselves keep their own short timeouts.
test.setTimeout(300000);

/**
 * One author: an isolated context (own cookies, own session) that is logged in.
 *
 * @param browser The browser.
 * @returns The context and its page.
 */
async function author(browser: Browser): Promise<{context: BrowserContext; page: Page}> {
    const context = await browser.newContext();
    const page = await context.newPage();
    await login(page);
    return {context, page};
}

/**
 * A local media URL on the test site itself.
 *
 * @param page Any page of the site.
 * @param name The fixture file.
 * @returns The absolute URL.
 */
function localMedia(page: Page, name: string): string {
    return new URL(`/mod/elang/tests/fixtures/media/${name}`, page.url()).toString();
}

/**
 * Submit the media page with a source URL.
 *
 * @param page The page showing media.php.
 * @param url The source URL.
 */
async function saveSource(page: Page, url: string): Promise<void> {
    const field = page.locator('#id_mediaurl');
    if (!await field.isVisible()) {
        // "Other source" is a collapsed section of the form.
        await page.locator('#id_othersource a[data-bs-toggle="collapse"], #id_othersource a[data-toggle="collapse"]').first().click();
        await expect(field).toBeVisible();
    }
    await field.fill(url);
    await page.locator('#id_submitbutton').click();
    await page.waitForLoadState('load');
}

test('a stale media form in a second context is refused, not applied', async({browser}) => {
    const a = await author(browser);
    const b = await author(browser);
    try {
        const media = `/mod/elang/media.php?id=${CMID}`;
        await a.page.goto(media);
        await b.page.goto(media);

        const first = localMedia(b.page, 'ratio-4x3.mp4');
        const second = localMedia(a.page, 'ratio-21x9.mp4');

        // B saves first.
        await saveSource(b.page, first);
        await expect(b.page.getByText('Medium saved.')).toBeVisible();

        // A still shows the form from before B's change: refused.
        await saveSource(a.page, second);
        await expect(a.page.locator('.alert-danger')).toContainText('The medium was not saved');
        await expect(a.page.locator('#id_mediaurl')).toHaveValue(first);

        // Recovery: the reloaded form carries the current revision.
        await saveSource(a.page, second);
        await expect(a.page.getByText('Medium saved.')).toBeVisible();
        await expect(a.page.locator('.alert-danger')).toHaveCount(0);
        // A fresh load, not reload(): a reload lets the browser restore what
        // was typed into the form before.
        await b.page.goto(media);
        await expect(b.page.locator('#id_mediaurl')).toHaveValue(second);
    } finally {
        await a.context.close();
        await b.context.close();
    }
});

test('an editor whose draft changed elsewhere cannot publish it unseen', async({browser}) => {
    const a = await author(browser);
    const b = await author(browser);
    try {
        await a.page.goto(`/mod/elang/edit.php?id=${CMID}`);
        await expect(a.page.getByRole('button', {name: 'Publish'})).toBeVisible();

        // B changes the medium of the same draft meanwhile.
        await b.page.goto(`/mod/elang/media.php?id=${CMID}`);
        await saveSource(b.page, localMedia(b.page, 'ratio-16x9.mp4'));
        await expect(b.page.locator('.alert-danger')).toHaveCount(0);

        // A publishes the revision it loaded: refused with the reload message.
        // The editor saves pending work first; that save is already refused
        // for the stale revision, so publishing stops there. Whichever call
        // is refused, no publish may succeed.
        const calls: {method: string, body: string}[] = [];
        a.page.on('response', async(response) => {
            if (!response.url().includes('service.php')) {
                return;
            }
            const method = /info=([a-z0-9_]+)/.exec(response.url())?.[1] ?? '';
            calls.push({method, body: await response.text().catch(() => '')});
        });
        await a.page.getByRole('button', {name: 'Publish'}).click();
        await expect(a.page.getByText('This draft was changed since you loaded it')).toBeVisible();
        await expect.poll(() => calls.some((call) => call.body.includes('error_draftrevisionmismatch'))).toBe(true);
        for (const call of calls.filter((call) => call.method.includes('publish_version'))) {
            expect(call.body).toContain('error_draftrevisionmismatch');
        }

        // Recovery: reloading shows the current draft, with B's medium.
        await a.page.goto(`/mod/elang/edit.php?id=${CMID}`);
        await expect(a.page.getByRole('button', {name: 'Publish'})).toBeVisible();
        await expect(a.page.locator('video').first()).toHaveAttribute('src', /ratio-16x9\.mp4/);
    } finally {
        await a.context.close();
        await b.context.close();
    }
});
