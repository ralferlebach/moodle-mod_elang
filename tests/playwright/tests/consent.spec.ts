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
 * Provider embeds and consent, observed on the network (#44).
 *
 * Every request to a provider host is answered by a local stand-in inside the
 * test, so the run never contacts YouTube or Vimeo. What is asserted is what
 * the browser tried to load: nothing from the provider while the consent
 * prompt is showing, and exactly the privacy-enhanced embed once the learner
 * has agreed.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {expect, test} from '@playwright/test';
import {loginAs, requireEnv} from './helpers';

/** Hosts of the supported providers and the content networks they load from. */
const PROVIDER_HOSTS =
    /^https?:\/\/([a-z0-9-]+\.)*(youtube(-nocookie)?\.com|youtu\.be|ytimg\.com|googlevideo\.com|vimeo\.com|vimeocdn\.com)(:\d+)?\//i;

test.describe('provider consent', () => {
    test('nothing is requested from the provider before consent, and the embed only after it', async({page}) => {
        const requested: string[] = [];
        await page.route(PROVIDER_HOSTS, async(route) => {
            requested.push(route.request().url());
            await route.fulfill({
                status: 200,
                contentType: 'text/html',
                body: '<!DOCTYPE html><html lang="en"><title>Local provider stand-in</title><p>stand-in</p></html>',
            });
        });

        await loginAs(page, requireEnv('ELANG_STUDENT'), requireEnv('ELANG_STUDENT_PASS'));
        await page.goto(`/mod/elang/view.php?id=${requireEnv('ELANG_CMID_PROVIDER')}`);

        const prompt = page.locator('[data-region="providerconsent"]');
        await expect(prompt).toBeVisible({timeout: 15000});
        await expect(page.locator('iframe.mod_elang-embed')).toHaveCount(0);
        // Let anything that would have been fetched early have its chance.
        await page.waitForLoadState('networkidle');
        expect(requested).toEqual([]);

        await prompt.locator('[data-action="acceptprovider"]').click();

        const frame = page.locator('iframe.mod_elang-embed');
        await expect(frame).toHaveAttribute('src', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ');
        await expect(frame).toHaveAttribute('referrerpolicy', 'strict-origin');
        await expect.poll(() => requested.length, {timeout: 10000}).toBeGreaterThan(0);
        for (const url of requested) {
            expect(url.startsWith('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ')).toBe(true);
        }
    });

    test('a direct media URL is loaded only from the address the author stored', async({page}) => {
        const external: string[] = [];
        const site = new URL(requireEnv('ELANG_BASE_URL')).host;
        await page.route((url: URL) => url.host !== site, async(route) => {
            external.push(route.request().url());
            await route.fulfill({status: 404, body: ''});
        });

        await loginAs(page, requireEnv('ELANG_STUDENT'), requireEnv('ELANG_STUDENT_PASS'));
        await page.goto(`/mod/elang/view.php?id=${requireEnv('ELANG_CMID_BELOW')}`);
        await expect(page.locator('[data-region="status"]')).toContainText(/ready|bereit/i, {timeout: 15000});
        await page.waitForLoadState('networkidle');

        for (const url of external) {
            expect(url).toBe('https://example.org/pw.mp4');
        }
    });
});
