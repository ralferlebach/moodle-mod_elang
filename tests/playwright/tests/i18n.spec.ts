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
 * The editor and the player when their strings cannot be loaded, in English
 * and German (#46 AK2, DoD2).
 *
 * The string service is made to fail in the browser — every core_get_string
 * request is aborted, everything else on the page goes through — and the test
 * checks what an author or learner then reads: the pack's own load-failure
 * message for the page's language, rendered by the server into the page, in a
 * live region a screen reader announces. Not the identifier, not an English
 * literal, not a "Loading" that never ends.
 *
 * The expected text is read from the language pack (helpers.langString), so a
 * native-review correction of the wording does not break the test while a page
 * in the wrong language still does.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {expect, test} from '@playwright/test';
import {CMID, failStringRequests, langString, login, loginAs, requireEnv} from './helpers';

const LANGUAGES: Array<{lang: string; other: string}> = [
    {lang: 'en', other: 'de'},
    {lang: 'de', other: 'en'},
];

for (const {lang, other} of LANGUAGES) {
    test.describe(`in ${lang}`, () => {
        test('the editor reports a failed string load in the page language', async({page}) => {
            await login(page);
            const aborted = await failStringRequests(page);

            await page.goto(`/mod/elang/edit.php?id=${CMID}&lang=${lang}`);
            await expect(page.locator('html')).toHaveAttribute('lang', lang);

            const status = page.locator('[data-region="editorroot"] [data-region="status"]');
            await expect(status).toHaveText(langString(lang, 'editor_loaderror'), {timeout: 20000});
            // The failure actually happened: without an aborted string request
            // the test would pass on a page that never needed the fallback.
            expect(aborted()).toBeGreaterThan(0);
            // Announced, not only shown.
            await expect(status).toHaveAttribute('role', 'status');
            await expect(status).toHaveAttribute('aria-live', 'polite');
            await expect(status).not.toContainText(langString(other, 'editor_loaderror'));
            await expect(status).not.toContainText('editor_loaderror');
            // The editor did not half-mount behind the message.
            await expect(page.locator('[data-action="save"]')).toHaveCount(0);
        });

        test('the player reports a failed string load in the page language', async({page}) => {
            await loginAs(page, requireEnv('ELANG_STUDENT'), requireEnv('ELANG_STUDENT_PASS'));
            const aborted = await failStringRequests(page);

            await page.goto(`/mod/elang/view.php?id=${requireEnv('ELANG_CMID_BELOW')}&lang=${lang}`);
            await expect(page.locator('html')).toHaveAttribute('lang', lang);

            const status = page.locator('[data-region="mod_elang/player"] > [data-region="status"]');
            await expect(status).toHaveText(langString(lang, 'player_loaderror'), {timeout: 20000});
            expect(aborted()).toBeGreaterThan(0);
            await expect(status).toHaveAttribute('aria-live', 'polite');
            await expect(status).not.toContainText(langString(other, 'player_loaderror'));
        });

        test('without a failure the editor speaks the page language', async({page}) => {
            // The counterpart: the same chain — server-rendered shell, strings
            // through core/str, React editor — delivers the pack's text.
            await login(page);
            await page.goto(`/mod/elang/edit.php?id=${CMID}&lang=${lang}`);
            await expect(page.locator('[data-action="save"]')).toHaveText(langString(lang, 'editor_save'), {timeout: 20000});
            await expect(page.locator('[data-action="publish"]')).toHaveText(langString(lang, 'editor_publish'));
            await expect(page.locator('.mod_elang-editor h3')).toHaveText(langString(lang, 'editor_heading'));
        });
    });
}
