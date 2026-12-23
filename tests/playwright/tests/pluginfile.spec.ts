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
 * The file delivery itself (#49 AK2): mod_elang_pluginfile() in lib.php ends in
 * send_stored_file(), which sends headers and exits, so PHPUnit stops at the
 * file lookup. Here a real HTTP request through the browser's session fetches
 * the seeded uploaded media and compares the bytes:
 *
 * - learner, published version: delivered, recorded type, nosniff, same bytes;
 * - learner, draft version: refused (no bytes of the draft file);
 * - user outside the course: refused for both;
 * - author: both versions delivered.
 *
 * The decision behind it is tested on its own in PHPUnit
 * (version_manager::user_can_access_version_file, media_policy::is_servable,
 * lib_test::test_pluginfile_refuses_a_foreign_versions_media).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {APIResponse, Page, expect, test} from '@playwright/test';
import {createHash} from 'crypto';
import {login, loginAs, requireEnv} from './helpers';

const FILES = {
    published: {url: requireEnv('ELANG_FILE_PUBLISHED_URL'), sha256: requireEnv('ELANG_FILE_PUBLISHED_SHA256')},
    draft: {url: requireEnv('ELANG_FILE_DRAFT_URL'), sha256: requireEnv('ELANG_FILE_DRAFT_SHA256')},
};

/**
 * Fetch a URL with the page's session, without following redirects.
 *
 * @param page A logged-in page.
 * @param url The pluginfile URL.
 * @returns The response.
 */
async function fetchAs(page: Page, url: string): Promise<APIResponse> {
    return page.request.get(url, {maxRedirects: 0, failOnStatusCode: false});
}

/**
 * The SHA-256 of a response body.
 *
 * @param response The response.
 * @returns The hex digest.
 */
async function digest(response: APIResponse): Promise<string> {
    return createHash('sha256').update(await response.body()).digest('hex');
}

/**
 * Assert that a response delivered exactly the seeded file.
 *
 * @param response The response.
 * @param sha256 The seeded file's digest.
 */
async function expectDelivered(response: APIResponse, sha256: string): Promise<void> {
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toContain('video/mp4');
    expect(response.headers()['x-content-type-options']).toBe('nosniff');
    expect(await digest(response)).toBe(sha256);
}

/**
 * Assert that a response refused the file: not a success, no media type, and
 * not one byte sequence equal to the file.
 *
 * @param response The response.
 * @param sha256 The file's digest.
 */
async function expectRefused(response: APIResponse, sha256: string): Promise<void> {
    expect(response.status()).not.toBe(200);
    expect(response.headers()['content-type'] ?? '').not.toContain('video/');
    expect(await digest(response)).not.toBe(sha256);
}

test('a learner receives the published medium and not the draft one', async({page}) => {
    await loginAs(page, requireEnv('ELANG_STUDENT'), requireEnv('ELANG_STUDENT_PASS'));
    await expectDelivered(await fetchAs(page, FILES.published.url), FILES.published.sha256);
    await expectRefused(await fetchAs(page, FILES.draft.url), FILES.draft.sha256);
});

test('a user outside the course receives neither medium', async({page}) => {
    await loginAs(page, requireEnv('ELANG_STRANGER'), requireEnv('ELANG_STRANGER_PASS'));
    await expectRefused(await fetchAs(page, FILES.published.url), FILES.published.sha256);
    await expectRefused(await fetchAs(page, FILES.draft.url), FILES.draft.sha256);
});

test('without a session no medium is delivered', async({playwright}) => {
    const anonymous = await playwright.request.newContext();
    try {
        for (const file of Object.values(FILES)) {
            const response = await anonymous.get(file.url, {maxRedirects: 0, failOnStatusCode: false});
            await expectRefused(response, file.sha256);
        }
    } finally {
        await anonymous.dispose();
    }
});

test('the author receives both versions', async({page}) => {
    await login(page);
    await expectDelivered(await fetchAs(page, FILES.published.url), FILES.published.sha256);
    await expectDelivered(await fetchAs(page, FILES.draft.url), FILES.draft.sha256);
});
