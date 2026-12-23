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
 * Right-to-left and CJK interfaces, small screens, 200 % zoom, focus and
 * content in several scripts (#53 AK2, DoD2).
 *
 * The interface languages are real Moodle languages on the test site: the
 * seed writes their langconfig (tests/fixtures/language_stub.php), so Moodle
 * sets lang and dir on the page exactly as with the downloaded pack, and the
 * plugin's own Arabic, Persian, Japanese and Chinese strings are on screen.
 * Moodle core's strings stay English, which is what such a site shows for
 * anything its pack does not translate.
 *
 * The content is the per-browser "Unicode" activity: a precomposed accent
 * typed in decomposed form, Japanese, Arabic inside a left-to-right page, an
 * emoji outside the Basic Multilingual Plane before a gap — where UTF-16 and
 * code-point offsets part ways — and Upper Sorbian.
 *
 * Native-speaker review of the translations is a separate, human step
 * (docs/dev/accessibility.md, docs/dev/terminology.md); these tests check
 * what a machine can: the right pack, the right direction, nothing cut off,
 * nothing unreachable.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {expect, Page, test} from '@playwright/test';
import {cmidForProject, expectNoSeriousA11yViolations, langString, learnerPlayer, loginAs, requireEnv} from './helpers';

/**
 * How far the page scrolls sideways, in pixels.
 *
 * @param page The Playwright page.
 * @returns Overflow of the document beyond the viewport width.
 */
async function sidewaysOverflow(page: Page): Promise<number> {
    return page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
}

/**
 * The elements that stick out past the right edge of the viewport, for the
 * failure message: a number alone does not say what to fix.
 *
 * @param page The Playwright page.
 * @returns Short descriptions of the offending elements.
 */
async function overflowingElements(page: Page): Promise<string[]> {
    return page.evaluate(() => {
        const width = document.documentElement.clientWidth;
        return Array.from(document.querySelectorAll('body *'))
            .filter((element) => element.getBoundingClientRect().right > width + 1)
            .slice(0, 8)
            .map((element) => `${element.tagName.toLowerCase()}.${(element.className || '').toString().split(' ').join('.')}`
                + ` → ${Math.round(element.getBoundingClientRect().right)}px`);
    });
}

/**
 * Whether the focused element draws a visible focus indicator.
 *
 * @param page The Playwright page.
 * @returns True when an outline or a box shadow is drawn.
 */
async function focusIsVisible(page: Page): Promise<boolean> {
    return page.evaluate(() => {
        const element = document.activeElement;
        if (!element || element === document.body) {
            return false;
        }
        const style = window.getComputedStyle(element);
        const outline = style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0;
        return outline || (style.boxShadow !== '' && style.boxShadow !== 'none');
    });
}

const INTERFACES = [
    // Phone width for two of them, 200 % zoom (1280 px shown in 640 px) for the
    // other two: every language meets one of the two narrow layouts.
    {lang: 'ar', htmllang: 'ar', dir: 'rtl', width: 390, height: 844},
    {lang: 'fa', htmllang: 'fa', dir: 'rtl', width: 640, height: 512},
    {lang: 'ja', htmllang: 'ja', dir: 'ltr', width: 390, height: 844},
    // Moodle declares Simplified Chinese as "zh" or "zh-cn", depending on the
    // pack's iso6391 setting.
    {lang: 'zh_cn', htmllang: /^zh(-cn)?$/i, dir: 'ltr', width: 640, height: 512},
];

test.describe('interface languages', () => {
    test.beforeEach(async({page}) => {
        await loginAs(page, requireEnv('ELANG_STUDENT'), requireEnv('ELANG_STUDENT_PASS'));
    });

    for (const ui of INTERFACES) {
        test(`${ui.lang} (${ui.dir}) at ${ui.width}×${ui.height}: right pack, right direction, nothing cut off`,
            async({page}, testInfo) => {
                await page.setViewportSize({width: ui.width, height: ui.height});
                await page.goto(`/mod/elang/view.php?id=${cmidForProject('UNICODE', testInfo)}&lang=${ui.lang}`);

                const html = page.locator('html');
                await expect(html).toHaveAttribute('lang', ui.htmllang);
                await expect(html).toHaveAttribute('dir', ui.dir);

                const status = page.locator('[data-region="mod_elang/player"] > [data-region="status"]');
                await expect(status).toHaveText(langString(ui.lang, 'player_ready'), {timeout: 20000});
                await expect(page.locator('[data-region="transcript"]'))
                    .toHaveAttribute('aria-label', langString(ui.lang, 'player_transcriptheading'));
                await expect(page.locator('.mod_elang-finishbtn'))
                    .toHaveText(langString(ui.lang, 'player_finish'));

                expect(await sidewaysOverflow(page), `no sideways scrolling: ${(await overflowingElements(page)).join(', ')}`)
                    .toBeLessThanOrEqual(2);

                // The first gap is reachable from the keyboard and shows where
                // the focus is.
                const gap = page.locator('.mod_elang-gapwrap input').first();
                await gap.focus();
                await expect(gap).toBeFocused();
                expect(await focusIsVisible(page), 'the focused gap draws a focus indicator').toBe(true);
                const box = await gap.boundingBox();
                expect(box, 'the gap is laid out').not.toBeNull();
                expect(box!.x).toBeGreaterThanOrEqual(0);
                expect(box!.x + box!.width).toBeLessThanOrEqual(ui.width + 1);

                await expectNoSeriousA11yViolations(page, `view.php in ${ui.lang}`,
                    learnerPlayer(page, cmidForProject('UNICODE', testInfo), langString(ui.lang, 'player_ready')));
            });
    }
});

test.describe('content in several scripts', () => {
    test.beforeEach(async({page}) => {
        await loginAs(page, requireEnv('ELANG_STUDENT'), requireEnv('ELANG_STUDENT_PASS'));
    });

    test('each cue keeps its own direction and language, and every script is graded', async({page}, testInfo) => {
        test.setTimeout(90000);
        await page.goto(`/mod/elang/view.php?id=${cmidForProject('UNICODE', testInfo)}&lang=en`);
        await expect(page.locator('[data-region="mod_elang/player"] > [data-region="status"]'))
            .toHaveText(langString('en', 'player_ready'), {timeout: 20000});

        const cues = page.locator('li.mod_elang-cue');
        await expect(cues).toHaveCount(5);
        // Language of parts (WCAG 3.1.2): the content carries the activity's
        // language, whatever the interface language is.
        await expect(cues.first()).toHaveAttribute('lang', 'en');

        const direction = (index: number): Promise<string> =>
            cues.nth(index).evaluate((element) => window.getComputedStyle(element).direction);
        expect(await direction(0)).toBe('ltr');
        expect(await direction(1)).toBe('ltr');
        // The Arabic sentence reads right to left inside the left-to-right page.
        expect(await direction(2)).toBe('rtl');

        // The emoji before the gap is one code point and two UTF-16 units; the
        // text around the gap is intact only if the offsets were counted in code
        // points on both sides.
        await expect(cues.nth(3)).toContainText('Hallo 👋');
        await expect(cues.nth(4)).toContainText('Dobry');
        await expect(cues.nth(4)).toContainText('kak so maš?');

        // A hint on the Arabic gap: the hint text is filled into the string,
        // not glued to it, and arrives in the gap's live region.
        const arabic = cues.nth(2).locator('.mod_elang-gapwrap');
        const hintbutton = arabic.locator('button.mod_elang-hintbtn');
        // The icon button is named for assistive technology by the pack's text.
        await expect(hintbutton).toHaveAttribute('aria-label', langString('en', 'player_hint'));
        await hintbutton.click();
        const hintstate = arabic.locator('.mod_elang-gapstate');
        await expect(hintstate).toHaveAttribute('role', 'status');
        await expect(hintstate).toHaveText(langString('en', 'player_statehintedwith').replace('{$a}', 'العالم'));

        // Answers in every script, typed the way a keyboard may produce them:
        // "café" with a combining accent (NFD) must equal the stored NFC form.
        const answers = ['café', '首都', 'بالعالم', 'Welt', 'dźeń'];
        const correct = langString('en', 'player_statecorrect');
        for (let index = 0; index < answers.length; index++) {
            const wrap = cues.nth(index).locator('.mod_elang-gapwrap');
            const input = wrap.locator('input');
            await input.fill(answers[index]);
            await input.press('Enter');
            await expect(wrap.locator('.mod_elang-gapstate .sr-only'), `gap ${index + 1}`).toContainText(correct);
        }

        // What the learner typed is shown in its own direction.
        const typed = await cues.nth(2).locator('.mod_elang-gapwrap input')
            .evaluate((element) => window.getComputedStyle(element).direction);
        expect(typed).toBe('rtl');
    });
});

test.describe('the editor at 200 % zoom', () => {
    test('authoring tools stay reachable without sideways scrolling', async({page}) => {
        await loginAs(page, requireEnv('ELANG_USER'), requireEnv('ELANG_PASS'));
        await page.setViewportSize({width: 640, height: 512});
        await page.goto(`/mod/elang/edit.php?id=${requireEnv('ELANG_CMID')}`);
        const save = page.locator('[data-action="save"]');
        await expect(save).toBeVisible({timeout: 20000});

        expect(await sidewaysOverflow(page), `no sideways scrolling: ${(await overflowingElements(page)).join(', ')}`)
            .toBeLessThanOrEqual(2);
        for (const action of ['save', 'openimport', 'publish']) {
            const button = page.locator(`[data-action="${action}"]`);
            await button.focus();
            await expect(button).toBeFocused();
            expect(await focusIsVisible(page), `${action} draws a focus indicator`).toBe(true);
        }
    });
});
