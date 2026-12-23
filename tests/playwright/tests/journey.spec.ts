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
 * The core journey end to end, with its error paths, accessibility scans,
 * keyboard operation and the roles, names and live regions a screen reader
 * relies on (#53 DoD1).
 *
 * Authoring → publish → attempt → hint → finish → report → export → backup →
 * restore, on one activity per browser that starts as a draft with a local
 * medium and nothing else, so everything the learner answers was authored in
 * this test. The learner part is driven from the keyboard only.
 *
 * axe runs where the page is in a state someone works in, including the error
 * states; its scope is the whole page minus Moodle's course index drawer
 * (helpers.expectNoSeriousA11yViolations explains why). The screen-reader
 * checks assert what can be asserted in a browser — role, accessible name,
 * live region — and say nothing about what a screen reader makes of it; the
 * limits are listed in docs/dev/accessibility.md.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {expect, Page, test} from '@playwright/test';
import {readFileSync} from 'fs';
import {
    cmidForProject, expectNoSeriousA11yViolations, langString, learnerPlayer, loginAs, requireEnv, studio,
} from './helpers';

const VTT = `WEBVTT

00:00.000 --> 00:02.000
Le [chat] dort ici
`;

/**
 * A language string with its %name% or {$a} tokens turned into a pattern.
 *
 * @param id The string identifier.
 * @returns A regular expression matching the filled string.
 */
function filled(id: string): RegExp {
    const text = langString('en', id).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    return new RegExp(text.replace(/%[a-z]+%|\\\{\\\$a(->[a-z]+)?\\\}/g, '.+'));
}

/**
 * Press Tab until the focus is inside the given locator, bounded so a broken
 * tab order fails instead of hanging.
 *
 * @param page The Playwright page.
 * @param selector A CSS selector the focused element must match or sit in.
 */
async function tabTo(page: Page, selector: string): Promise<void> {
    for (let step = 0; step < 80; step++) {
        const inside = await page.evaluate(
            (css) => document.activeElement?.closest(css) !== null && document.activeElement !== document.body,
            selector
        );
        if (inside) {
            return;
        }
        await page.keyboard.press('Tab');
    }
    throw new Error(`Tab never reached ${selector}`);
}

test('authoring, publishing, attempting, reporting, exporting and restoring', async({browser, page}, testInfo) => {
    test.setTimeout(300000);
    const cmid = cmidForProject('E2E', testInfo);
    const contextoptions = {baseURL: requireEnv('ELANG_BASE_URL'), ignoreHTTPSErrors: true};

    // Authoring --------------------------------------------------------------
    const author = page;
    await loginAs(author, requireEnv('ELANG_USER'), requireEnv('ELANG_PASS'));

    await test.step('the empty draft opens in the editor', async() => {
        await author.goto(`/mod/elang/edit.php?id=${cmid}`);
        await expect(author.locator('[data-action="save"]')).toBeVisible({timeout: 20000});
        const status = author.locator('[data-region="editorroot"] [data-region="status"]').first();
        await expect(status).toHaveAttribute('role', 'status');
        await expect(status).toHaveAttribute('aria-live', 'polite');
        await expectNoSeriousA11yViolations(author, 'empty editor', studio(author, cmid));
    });

    await test.step('the import dialog is a named modal dialog and reports a broken file', async() => {
        const opener = author.locator('[data-action="openimport"]');
        await opener.focus();
        await author.keyboard.press('Enter');
        const dialog = author.getByRole('dialog', {name: langString('en', 'editor_import')});
        await expect(dialog).toBeVisible();
        await expect(dialog).toHaveAttribute('aria-modal', 'true');
        // The focus moves into the dialog. It moves once the dialog has
        // rendered, which can be a frame after it became visible: poll, do not
        // read once (a single read failed once on Moodle 5.3/Chromium in run
        // 50018327766 while the same step passed on Firefox and on 4.5).
        await expect.poll(() => author.evaluate(() => document.activeElement?.closest('[role="dialog"]') !== null))
            .toBe(true);

        const texttab = dialog.locator('[data-action="importtabtext"]');
        await expect(texttab).toHaveAttribute('role', 'tab');
        await texttab.click();
        await expect(texttab).toHaveAttribute('aria-selected', 'true');

        // Error path: not a subtitle file. The message is an alert, so it is
        // announced without anyone having to look for it.
        await dialog.locator('[data-region="importtext"]').fill('this is not a subtitle file');
        await dialog.locator('[data-action="importpreview"]').click();
        const error = dialog.locator('[data-region="importerror"]');
        await expect(error).toBeVisible();
        await expect(error).toHaveAttribute('role', 'alert');
        await expectNoSeriousA11yViolations(author, 'import dialog with an error', {
            script: 'edit.php',
            cmid,
            shows: [[error, /\S/]],
        });

        // The real file, with a [gap] marker that allows a hint.
        await dialog.locator('[data-region="importtext"]').fill(VTT);
        await dialog.locator('[data-region="parsegaps"]').check();
        await dialog.locator('[data-action="importpreview"]').click();
        await expect(dialog.locator('[data-region="summarycues"]')).toContainText('1');
        await expect(dialog.locator('[data-region="summarygaps"]')).toContainText('1');
        await dialog.locator('[data-action="importapply"]').click();
        await expect(dialog).toHaveCount(0);
        // Back where the author left off.
        await expect(opener).toBeFocused();
    });

    await test.step('the draft is saved and published', async() => {
        await author.locator('[data-action="save"]').click();
        // Saved by hand or already by the autosave that runs alongside: either
        // way the save state says so, in the live region next to the button.
        const savestate = author.locator('[data-region="savestate"]');
        await expect(savestate).toHaveAttribute('role', 'status');
        await expect(savestate).toHaveText(
            new RegExp(`^(${[langString('en', 'editor_saved'), langString('en', 'editor_autosaved')]
                .map((text) => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|')})$`),
            {timeout: 20000}
        );
        await author.locator('[data-action="publish"]').click();
        await expect(author.locator('[data-region="editorroot"] [data-region="status"]').first())
            .toHaveText(langString('en', 'editor_published'), {timeout: 20000});
    });

    // Attempt, from the keyboard only ----------------------------------------
    const learnercontext = await browser.newContext(contextoptions);
    const learner = await learnercontext.newPage();
    await loginAs(learner, requireEnv('ELANG_STUDENT'), requireEnv('ELANG_STUDENT_PASS'));

    await test.step('the learner reaches the gap from the keyboard; a wrong answer is announced', async() => {
        await learner.goto(`/mod/elang/view.php?id=${cmid}`);
        await expect(learner.locator('[data-region="mod_elang/player"] > [data-region="status"]'))
            .toHaveText(langString('en', 'player_ready'), {timeout: 20000});

        const gapname = langString('en', 'player_gaplabel').replace('%gap%', '1');
        const gap = learner.getByRole('textbox', {name: gapname});
        await expect(gap).toHaveCount(1);
        await tabTo(learner, '.mod_elang-gapwrap input');
        await expect(gap).toBeFocused();

        await learner.keyboard.type('chien');
        await learner.keyboard.press('Enter');
        const state = learner.locator('.mod_elang-gapwrap .mod_elang-gapstate').first();
        await expect(state).toHaveAttribute('role', 'status');
        await expect(state).toHaveAttribute('aria-live', 'polite');
        await expect(state).toContainText(langString('en', 'player_stateincorrect'));
        await expectNoSeriousA11yViolations(learner, 'player with an incorrect answer', {
            ...learnerPlayer(learner, cmid),
            shows: [[state, langString('en', 'player_stateincorrect')]],
        });
    });

    await test.step('a hint is requested with the keyboard and announced with its text', async() => {
        const hint = learner.getByRole('button', {name: langString('en', 'player_hint')}).first();
        await hint.focus();
        await learner.keyboard.press('Enter');
        const state = learner.locator('.mod_elang-gapwrap .mod_elang-gapstate').first();
        await expect(state).toHaveText(langString('en', 'player_statehintedwith').replace('{$a}', 'chat'));
        // The focus is back in the gap, ready for the next try.
        await expect(learner.locator('.mod_elang-gapwrap input').first()).toBeFocused();
    });

    await test.step('the right answer and finishing the attempt', async() => {
        const input = learner.locator('.mod_elang-gapwrap input').first();
        await input.fill('');
        await learner.keyboard.type('chat');
        await learner.keyboard.press('Enter');
        const state = learner.locator('.mod_elang-gapwrap .mod_elang-gapstate').first();
        await expect(state).toContainText(langString('en', 'player_statecorrect'));
        await expect(state).toContainText(langString('en', 'player_statehinted'));

        const finish = learner.getByRole('button', {name: langString('en', 'player_finish')});
        await finish.focus();
        await learner.keyboard.press('Enter');
        const status = learner.locator('[data-region="mod_elang/player"] > [data-region="status"]');
        await expect(status).toHaveText(filled('player_finished'), {timeout: 20000});
        await expectNoSeriousA11yViolations(learner, 'player after finishing',
            learnerPlayer(learner, cmid, filled('player_finished')));
    });
    await learnercontext.close();

    // Report and export -------------------------------------------------------
    await test.step('the attempt is in the report, which is accessible', async() => {
        await author.goto(`/mod/elang/report.php?id=${cmid}`);
        const table = author.locator('table.generaltable');
        await expect(table).toContainText('Elang Learner');
        await expect(table.locator('th[scope="col"]').first()).toBeVisible();
        // A progress bar needs a name to be announced as more than "progress
        // bar" (axe aria-progressbar-name, WCAG 4.1.2).
        const progress = table.getByRole('progressbar', {name: langString('en', 'report_answered')}).first();
        await expect(progress).toHaveAttribute('aria-valuenow', '100');
        await expectNoSeriousA11yViolations(author, 'report with an attempt', {
            script: 'report.php',
            cmid,
            shows: [[table, 'Elang Learner']],
        });
    });

    await test.step('the report exports with the attempt in it', async() => {
        const menu = author.locator('#mod_elang-exportmenu');
        await menu.focus();
        await author.keyboard.press('Enter');
        await expect(menu).toHaveAttribute('aria-expanded', 'true');
        const csv = author.locator('.mod_elang-exportformats a[href*="dataformat=csv"]');
        const [download] = await Promise.all([author.waitForEvent('download'), csv.click()]);
        const path = await download.path();
        expect(path).not.toBeNull();
        const content = readFileSync(path!, 'utf8');
        expect(content).toContain('Learner');
    });

    // Backup and restore ------------------------------------------------------
    let restoredcmid = '';
    await test.step('the activity is backed up and restored into its course', async() => {
        await author.goto(`/backup/backup.php?id=${requireEnv('ELANG_COURSEID')}&cm=${cmid}`);
        await author.locator('input[name="oneclickbackup"], button[name="oneclickbackup"]').click();
        // Final stage: the file exists; continue to the backup area.
        await author.locator('#region-main form [type="submit"]').first().click();
        await expect(author).toHaveURL(/restorefile\.php/);

        // The new file is listed — for a teacher without the right to back up
        // user data, in the private backup area — with a restore link.
        // Each browser's journey backs up its own activity into the same
        // area; the file names carry the course module id
        // (backup-moodle2-activity-<cmid>-elang<cmid>-…), so pick this one's.
        const files = author.locator('#region-main table a[href*="action=choosebackupfile"]');
        const own = author.locator(`#region-main table a[href*="action=choosebackupfile"][href*="activity-${cmid}-elang${cmid}-"]`);
        await ((await own.count()) ? own.last() : files.last()).click();
        // Confirm stage.
        await author.locator('#region-main form .btn-primary[type="submit"]').first().click();
        // Destination: an activity is restored into an existing course — this one.
        const existing = author.locator('.bcs-existing-course');
        await existing.locator(`input[name="targetid"][value="${requireEnv('ELANG_COURSEID')}"]`).check();
        await existing.locator('input.btn-primary[type="submit"]').click();
        // Settings, schema, review ("Perform restore"), then the completion page.
        for (let stage = 0; stage < 5 && /\/backup\/restore\.php/.test(author.url()); stage++) {
            // The stage's own primary button: "Next", "Perform restore",
            // "Continue" — never "Cancel", which is a submit button too.
            // Stage forms name it id_submitbutton ("Previous" is primary too);
            // the completion page has a single primary "Continue".
            const next = author.locator('#region-main #id_submitbutton');
            const submit = (await next.count()) ? next : author.locator('#region-main form .btn-primary[type="submit"]').first();
            if (!(await submit.count())) {
                break;
            }
            // Recorded in the report, so a failing restore says which stage it reached.
            testInfo.annotations.push({type: 'restore stage', description: `${author.url()} — ${await submit.getAttribute('value') ?? await submit.innerText()}`});
            await submit.click();
            await author.waitForLoadState('load');
        }
        testInfo.annotations.push({type: 'restore ended at', description: author.url()});

        // Only the course content: the course index draws the same links
        // from JavaScript, and its text is not reliably there yet.
        const links = author.locator(`#region-main a[href*="/mod/elang/view.php?id="]`);
        await author.goto(`/course/view.php?id=${requireEnv('ELANG_COURSEID')}`);
        const hrefs = await links.evaluateAll((anchors) => anchors.map((a) => (a as HTMLAnchorElement).href));
        const name = async(href: string) => ((await author.locator(`#region-main a[href="${href}"]`).first().textContent()) ?? '')
            .replace(/\s+/g, ' ').trim();
        await expect(author.locator(`#region-main a[href$="/mod/elang/view.php?id=${cmid}"]`).first()).toBeVisible();
        const journeyname = await name(`${new URL(author.url()).origin}/mod/elang/view.php?id=${cmid}`);
        const ids = [];
        for (const href of hrefs) {
            const id = new URL(href).searchParams.get('id') ?? '';
            if (id !== cmid && await name(href) === journeyname) {
                ids.push(id);
            }
        }
        expect(ids.length, `a restored copy of the activity is in the course; links: ${hrefs.join(' ')}; `
            + `stages: ${testInfo.annotations.map((a) => a.description).join(' | ')}`).toBeGreaterThan(0);
        restoredcmid = ids[ids.length - 1];
    });

    await test.step('the restored activity plays its published content', async() => {
        const context = await browser.newContext(contextoptions);
        const page = await context.newPage();
        await loginAs(page, requireEnv('ELANG_STUDENT'), requireEnv('ELANG_STUDENT_PASS'));
        await page.goto(`/mod/elang/view.php?id=${restoredcmid}`);
        await expect(page.locator('[data-region="mod_elang/player"] > [data-region="status"]'))
            .toHaveText(langString('en', 'player_ready'), {timeout: 20000});
        await expect(page.locator('li.mod_elang-cue')).toContainText('dort ici');
        // A restore without user data: the learner starts afresh.
        await expect(page.locator('.mod_elang-gapwrap input').first()).toHaveValue('');
        await context.close();
    });

});
