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
 * Accessibility scans (axe-core, WCAG 2.x A/AA) of the mod_elang pages: the
 * player as a learner uses it, and the report, the studio with its dialogs, the
 * media page and the export page as a teacher uses them. Each must be free of
 * serious or critical violations.
 *
 * Every scan says what it scans, and the scan refuses a page that is something
 * else (#61, helpers.expectPageIdentity). The second half of this file proves
 * that refusal on real wrong pages of the same site and on made-up ones.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {expect, Page, test} from '@playwright/test';
import {
    CMID, expectNoSeriousA11yViolations, expectPageIdentity, langString, learnerPlayer, login, loginAs, PageIdentity,
    requireEnv, studio,
} from './helpers';

const report = (page: Page): PageIdentity => ({
    script: 'report.php',
    cmid: CMID,
    shows: [
        [page.locator('[data-region="reportfigures"]'), langString('en', 'report_kpiattempts')],
        [page.locator('.mod_elang-report'), langString('en', 'report_export')],
    ],
});

const media = (page: Page): PageIdentity => ({
    script: 'media.php',
    cmid: CMID,
    shows: [[page.locator('.mod_elang-media h2'), langString('en', 'media_heading')]],
    controls: [page.locator('.mod_elang-media form.mform')],
});

const transcript = (page: Page): PageIdentity => ({
    script: 'transcript.php',
    cmid: CMID,
    shows: [[page.locator('.mod_elang-export [data-product]').first(), /PDF/]],
});

/**
 * Open the player as the seeded learner.
 *
 * @param page The Playwright page.
 */
async function openAsLearner(page: Page): Promise<void> {
    await loginAs(page, requireEnv('ELANG_STUDENT'), requireEnv('ELANG_STUDENT_PASS'));
    await page.goto(`/mod/elang/view.php?id=${CMID}`);
}

test('the player a learner works with is accessible', async({page}) => {
    await openAsLearner(page);
    await expectNoSeriousA11yViolations(page, 'view.php as a learner', learnerPlayer(page, CMID));
});

test.describe('teacher pages', () => {
    test.beforeEach(async({page}) => {
        await login(page);
    });

    test('the view for someone who cannot attempt is accessible', async({page}) => {
        // The teacher role does not hold mod/elang:attempt, so the player ends
        // in its own error message. That is the state scanned here, on purpose;
        // the working player is scanned as a learner above.
        await page.goto(`/mod/elang/view.php?id=${CMID}`);
        await expectNoSeriousA11yViolations(page, 'view.php without the right to attempt', {
            script: 'view.php',
            cmid: CMID,
            shows: [[page.locator('[data-region="mod_elang/player"] > [data-region="status"]'),
                langString('en', 'player_loaderror')]],
        });
    });

    test('attempt report is accessible', async({page}) => {
        await page.goto(`/mod/elang/report.php?id=${CMID}`);
        await expectNoSeriousA11yViolations(page, 'report.php', report(page));
    });

    test('subtitle studio editor is accessible', async({page}) => {
        await page.goto(`/mod/elang/edit.php?id=${CMID}`);
        await expectNoSeriousA11yViolations(page, 'edit.php', studio(page, CMID));
    });

    test('the media page is accessible', async({page}) => {
        await page.goto(`/mod/elang/media.php?id=${CMID}`);
        await expectNoSeriousA11yViolations(page, 'media.php', media(page));
    });

    test('the transcript export page is accessible', async({page}) => {
        await page.goto(`/mod/elang/transcript.php?id=${CMID}`);
        await expectNoSeriousA11yViolations(page, 'transcript.php', transcript(page));
    });

    test('the open import modal is accessible', async({page}) => {
        // A dialog is scanned in the state it is actually used in. Scanning the page
        // behind it says nothing about the dialog's own labels, roles or contrast.
        await page.goto(`/mod/elang/edit.php?id=${CMID}`);
        await page.locator('[data-action="openimport"]').click();
        await expectNoSeriousA11yViolations(page, 'import modal', {
            script: 'edit.php',
            cmid: CMID,
            shows: [[page.locator('[data-region="importmodal"]'), langString('en', 'editor_import')]],
        });
    });

    test('an error state in the import modal is accessible', async({page}) => {
        // The error is rendered dynamically and is the moment a person most needs to
        // be able to read it, so it gets its own scan rather than being assumed to
        // inherit the dialog's result.
        await page.goto(`/mod/elang/edit.php?id=${CMID}`);
        await page.locator('[data-action="openimport"]').click();
        await page.locator('[data-action="importtabtext"]').click();
        await page.locator('[data-region="importtext"]').fill('this is not a subtitle file');
        await page.locator('[data-action="importpreview"]').click();
        await expectNoSeriousA11yViolations(page, 'import modal error', {
            script: 'edit.php',
            cmid: CMID,
            shows: [[page.locator('[data-region="importmodal"] [data-region="importerror"]'), /\S/]],
        });
    });
});

// The guard itself (#61). Each case is a page axe could pass; the scan has to
// refuse it for the stated reason, before axe runs. The scans above are the
// positive control: the same guard on the real pages.
test.describe('a scan refuses a page that is not the one it is about', () => {
    const wait = 1500;

    test('an activity that does not exist (HTTP 404)', async({page}) => {
        await login(page);
        await page.goto('/mod/elang/view.php?id=99999999');
        await expect(expectNoSeriousA11yViolations(page, 'gone', learnerPlayer(page, '99999999')))
            .rejects.toThrow('gone: the page answered with HTTP status 404, not 200');
    });

    test('a redirect to the login form, which answers 200', async({page}) => {
        await page.goto(`/mod/elang/report.php?id=${CMID}`);
        await expect(expectNoSeriousA11yViolations(page, 'signed out', report(page)))
            .rejects.toThrow(/signed out: ended up on .*\/login\/index\.php.*, not on report\.php/);
    });

    test('the right script for another activity', async({page}) => {
        const other = requireEnv('ELANG_CMID_BELOW');
        await login(page);
        await page.goto(`/mod/elang/report.php?id=${other}`);
        await expect(expectNoSeriousA11yViolations(page, 'other', report(page)))
            .rejects.toThrow(`not on report.php of ${CMID}`);
    });

    test('the player in its error state when the working player is meant', async({page}) => {
        await login(page);
        await page.goto(`/mod/elang/view.php?id=${CMID}`);
        await expect(page.locator('[data-region="status"]')).toContainText(langString('en', 'player_loaderror'));
        await expect(expectPageIdentity(page, 'broken player', learnerPlayer(page, CMID), wait))
            .rejects.toThrow('broken player: the expected content');
    });

    // The same address with another answer. The address and, where it says so,
    // the status are right; only the content can tell.
    const answers: Array<[string, number, string, RegExp]> = [
        ['a server error that still draws the report', 500,
            '<main class="mod_elang-report">Export<div data-region="reportfigures">Attempts shown</div></main>',
            /HTTP status 500, not 200/],
        ['an empty page', 200, '', /the expected content/],
        ['a report without its figures', 200,
            '<main class="mod_elang-report">Export<div data-region="reportfigures" style="height:20px"></div></main>',
            /the expected content/],
        ['an error page that answers 200', 200,
            '<main class="mod_elang-report">Export<div data-region="reportfigures">Attempts shown</div>' +
            '<div class="errorbox" data-rel="fatalerror">Error</div></main>',
            /login form or an error page/],
    ];
    for (const [name, status, body, reason] of answers) {
        test(name, async({page}) => {
            await page.route(`**/mod/elang/report.php?id=${CMID}`, (route) => route.fulfill({
                status,
                contentType: 'text/html; charset=utf-8',
                body: `<!DOCTYPE html><html lang="en"><head><title>x</title></head><body>${body}</body></html>`,
            }));
            await page.goto(`/mod/elang/report.php?id=${CMID}`);
            await expect(expectPageIdentity(page, 'made up', report(page), wait)).rejects.toThrow(reason);
        });
    }

    test('the made-up answer passes once it is right (control)', async({page}) => {
        await page.route(`**/mod/elang/report.php?id=${CMID}`, (route) => route.fulfill({
            status: 200,
            contentType: 'text/html; charset=utf-8',
            body: '<!DOCTYPE html><html lang="en"><head><title>x</title></head><body><main class="mod_elang-report">'
                + `${langString('en', 'report_export')}<div data-region="reportfigures">`
                + `${langString('en', 'report_kpiattempts')}</div></main></body></html>`,
        }));
        await page.goto(`/mod/elang/report.php?id=${CMID}`);
        await expectPageIdentity(page, 'made up', report(page), wait);
    });
});


// What Orca 46 actually said in the automated screen-reader run of #53 DoD1
// (docs/dev/accessibility.md, "Automatisierter Screenreader-Lauf (Orca)"),
// kept as regressions. axe passed on all three before they were fixed.
test('names and values a screen reader reads out are the real ones', async({page}) => {
    await login(page);
    // The export toggle's name was "Export \uf078": the theme draws the caret
    // as an icon-font character in ::after, which counts as text content.
    await page.goto(`/mod/elang/report.php?id=${CMID}`);
    await expect(page.locator('#mod_elang-exportmenu')).toHaveAccessibleName(langString('en', 'report_export'));

    // The long exercise, because its subtitles are longer than the 20
    // characters a timeline segment shows.
    await page.goto(`/mod/elang/edit.php?id=${requireEnv('ELANG_CMID_LONG')}`);
    await page.getByRole('button', {name: langString('en', 'editor_save')}).waitFor();
    // A timeline edge was read as "slider 2000" — milliseconds, not a time.
    const handle = page.locator('[data-region="cuehandle"][role="slider"][data-edge="end"]').first();
    await expect(handle).toHaveAttribute('aria-valuetext', '00:02.000');
    // A timeline segment was named after its first 20 characters only.
    const segment = page.locator('.mod_elang-editor-timeline-label').first();
    await expect(segment).toHaveAccessibleName('Sentence number 1 of the long transcript');
});
