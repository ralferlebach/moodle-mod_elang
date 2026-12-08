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
import {assertExactExternalRequests, loginAs, requireEnv} from './helpers';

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
        // Recording starts after login: the login page is Moodle's, not the
        // player's, and is not what this test is about. From the activity
        // page on, every off-site request is answered locally and recorded,
        // whatever its type or initiator. The seed switches off the one core
        // feature that fetches from a CDN (MathJax), so nothing has to be
        // excused here.
        await loginAs(page, requireEnv('ELANG_STUDENT'), requireEnv('ELANG_STUDENT_PASS'));
        const external: string[] = [];
        const mediarequests: string[] = [];
        const site = new URL(requireEnv('ELANG_BASE_URL')).host;
        await page.route((url: URL) => url.host !== site, async(route) => {
            external.push(route.request().url());
            if (route.request().resourceType() === 'media') {
                mediarequests.push(route.request().url());
            }
            await route.fulfill({status: 404, body: ''});
        });

        await page.goto(`/mod/elang/view.php?id=${requireEnv('ELANG_CMID_BELOW')}`);
        await expect(page.locator('[data-region="status"]')).toContainText(/ready|bereit/i, {timeout: 15000});
        // The player must actually ask for the stored medium; an empty list
        // would otherwise pass for "nothing unexpected".
        await expect.poll(() => mediarequests.length, {timeout: 10000}).toBeGreaterThan(0);
        await page.waitForLoadState('networkidle');

        assertExactExternalRequests(external, ['https://example.org/pw.mp4']);
        expect([...new Set(mediarequests)]).toEqual(['https://example.org/pw.mp4']);
    });
});

// The check used above has to fail for each way the traffic can be wrong,
// or a green run would say nothing.
test.describe('the off-site request check', () => {
    const want = ['https://example.org/pw.mp4'];
    test('accepts exactly the expected request, repeated or not', () => {
        assertExactExternalRequests(['https://example.org/pw.mp4'], want);
        assertExactExternalRequests(['https://example.org/pw.mp4', 'https://example.org/pw.mp4'], want);
    });
    test('refuses no request at all', () => {
        expect(() => assertExactExternalRequests([], want)).toThrow(/missing \[https:\/\/example.org\/pw.mp4\]/);
    });
    test('refuses the wrong medium', () => {
        expect(() => assertExactExternalRequests(['https://example.org/other.mp4'], want)).toThrow(/unexpected \[https:\/\/example.org\/other.mp4\]/);
    });
    test('refuses an extra third-party request next to the right one', () => {
        expect(() => assertExactExternalRequests(
            ['https://example.org/pw.mp4', 'https://cdn.jsdelivr.net/npm/mathjax@2.7.9/MathJax.js'], want
        )).toThrow(/unexpected \[https:\/\/cdn.jsdelivr.net/);
    });
});
