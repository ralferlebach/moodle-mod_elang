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
 * Accessibility scans (axe-core, WCAG 2.1 A/AA) of the three mod_elang pages a
 * teacher touches: the activity view (with the player), the attempt report and
 * the Subtitle Studio editor. Each must be free of serious or critical
 * violations.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {expect, test} from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import {CMID, expectNoSeriousA11yViolations, langString, login, requireEnv} from './helpers';

test.beforeEach(async ({page}) => {
    await login(page);
});

test('activity view is accessible', async ({page}) => {
    await page.goto(`/mod/elang/view.php?id=${CMID}`);
    await expectNoSeriousA11yViolations(new AxeBuilder({page}), 'view.php');
});

test('attempt report is accessible', async ({page}) => {
    await page.goto(`/mod/elang/report.php?id=${CMID}`);
    await expectNoSeriousA11yViolations(new AxeBuilder({page}), 'report.php');
});

test('subtitle studio editor is accessible', async ({page}) => {
    await page.goto(`/mod/elang/edit.php?id=${CMID}`);
    // Wait for the editor bundle to mount its toolbar before scanning.
    await page.getByRole('button', {name: 'Save draft'}).waitFor();
    await expectNoSeriousA11yViolations(new AxeBuilder({page}), 'edit.php');
});

test('the media page is accessible', async({page}) => {
    await page.goto(`/mod/elang/media.php?id=${CMID}`);
    await expectNoSeriousA11yViolations(new AxeBuilder({page}), 'media.php');
});

test('the transcript export page is accessible', async({page}) => {
    await page.goto(`/mod/elang/transcript.php?id=${CMID}`);
    await expectNoSeriousA11yViolations(new AxeBuilder({page}), 'transcript.php');
});

test('the open import modal is accessible', async({page}) => {
    // A dialog is scanned in the state it is actually used in. Scanning the page
    // behind it says nothing about the dialog's own labels, roles or contrast.
    await page.goto(`/mod/elang/edit.php?id=${CMID}`);
    await page.getByRole('button', {name: 'Save draft'}).waitFor();
    await page.locator('[data-action="openimport"]').click();
    await page.locator('[data-region="importmodal"]').waitFor();

    await expectNoSeriousA11yViolations(new AxeBuilder({page}), 'import modal');
});

test('an error state in the import modal is accessible', async({page}) => {
    // The error is rendered dynamically and is the moment a person most needs to
    // be able to read it, so it gets its own scan rather than being assumed to
    // inherit the dialog's result.
    await page.goto(`/mod/elang/edit.php?id=${CMID}`);
    await page.getByRole('button', {name: 'Save draft'}).waitFor();
    await page.locator('[data-action="openimport"]').click();
    await page.locator('[data-action="importtabtext"]').click();
    await page.locator('[data-region="importtext"]').fill('this is not a subtitle file');
    await page.locator('[data-action="importpreview"]').click();
    await page.locator('[data-region="importerror"]').waitFor();

    await expectNoSeriousA11yViolations(new AxeBuilder({page}), 'import modal error');
});


// What Orca 46 actually said in the manual screen-reader run of #53 DoD1
// (docs/dev/accessibility.md, "Manuelle Tastatur- und Screenreader-Abnahme"),
// kept as regressions. axe passed on all three before they were fixed.
test('names and values a screen reader reads out are the real ones', async({page}) => {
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
