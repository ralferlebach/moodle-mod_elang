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
 * Shared helpers for the mod_elang Playwright tests.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {Locator, Page, TestInfo, expect} from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import {readFileSync} from 'fs';
import {join} from 'path';

/**
 * Read a seeded environment variable, failing loudly when it is missing.
 *
 * The seed script prints these and CI copies them into the job environment. A
 * missing one used to surface as an empty id in a URL and a 404 three
 * assertions later, which reads as a broken page rather than as a broken
 * setup.
 *
 * @param name The variable name.
 * @returns Its value.
 */
export function requireEnv(name: string): string {
    const value = process.env[name];
    if (!value) {
        throw new Error(
            `${name} is not set. Run tests/playwright/seed.php and export what it prints.`
        );
    }

    return value;
}

/** The seeded course-module id under test. */
/**
 * The seeded activity every spec works against.
 *
 * Resolved through requireEnv rather than defaulted to an empty string. The
 * empty default let a whole spec file skip itself when the seed had not run,
 * and a skipped accessibility suite reports green — which is the same colour as
 * one that actually checked something.
 */
export const CMID = requireEnv('ELANG_CMID');
/** The seeded editing-teacher login. */
const USER = process.env.ELANG_USER || 'admin';
const PASS = process.env.ELANG_PASS || '';

/**
 * Log in through Moodle's standard login form.
 *
 * @param page The Playwright page.
 */
export async function login(page: Page): Promise<void> {
    await loginAs(page, USER, PASS);
}

/**
 * Log in as a specific person.
 *
 * Only the student archetype holds mod/elang:attempt, so the seeded teacher
 * cannot start an attempt and the player refuses to load for them. Anything
 * about what a learner sees has to be driven by the seeded learner.
 *
 * @param page The Playwright page.
 * @param username The username.
 * @param password The password.
 */
export async function loginAs(page: Page, username: string, password: string): Promise<void> {
    await page.goto('/login/index.php');

    // Wait for the page's own scripts before typing. Moodle initialises a
    // "show password" control on the login field after load, and that
    // initialisation resets the field: a value filled before it runs is
    // silently discarded, the form posts `password=` empty, and Moodle answers
    // with "Invalid login" — with the correct credentials.
    await page.waitForLoadState('networkidle');

    // Confirm the value survived to the moment of submitting, rather than
    // trusting that filling it was enough. "networkidle" is not always late
    // enough on a loaded site — the reset then lands after the fill — so the
    // fill is repeated until the value stays (still failing if it never does).
    await expect(async() => {
        await page.fill('#username', username);
        await page.fill('#password', password);
        await page.waitForTimeout(250);
        await expect(page.locator('#password')).toHaveValue(password, {timeout: 1000});
    }).toPass({timeout: 15000});

    await page.click('#loginbtn');

    // Assert we actually left the login page. The previous check accepted any
    // URL containing "/index.php", which matches /login/index.php?loginredirect=1
    // — precisely where a failed login lands. A wrong password therefore looked
    // like a successful one, and every later assertion failed against the login
    // page instead of the page under test.
    await expect(page).not.toHaveURL(/\/login\/index\.php/);
}

/**
 * Targets that WCAG 2.5.8 itself exempts, by rule and by element.
 *
 * The edges of a subtitle on the studio timeline are 6 px wide: they mark a
 * point in time, and a 24 px handle would cover a short subtitle entirely.
 * 2.5.8 makes an exception where "the function can be achieved through a
 * different control on the same page that meets this criterion" — and the
 * start and end time fields of the inspector are exactly that, full-size text
 * inputs for the same values (the timeline handles are also keyboard sliders).
 * Only this rule and only these elements are exempt; every other rule still
 * runs on them.
 */
const EQUIVALENT_CONTROLS: Array<{rule: string; element: RegExp}> = [
    {rule: 'target-size', element: /class="[^"]*\bmod_elang-editor-timeline-handle\b/},
];

/**
 * Whether a violation node is a target WCAG exempts (see EQUIVALENT_CONTROLS).
 *
 * @param rule The axe rule id.
 * @param html The node's HTML as axe reports it.
 * @returns True if exempt.
 */
function equivalentControl(rule: string, html: string): boolean {
    return EQUIVALENT_CONTROLS.some((entry) => entry.rule === rule && entry.element.test(html));
}

/**
 * What a page must be before a scan of it means anything (#61).
 *
 * An empty page, a login form or an error message can be perfectly accessible.
 * Everything here is therefore checked first, and text is mandatory: a page
 * that is unexpectedly empty must not look like one that has nothing to show.
 */
export interface PageIdentity {
    /** The script that has to have answered, e.g. view.php. */
    script: string;
    /** The course module it has to have answered for. */
    cmid: string;
    /** Regions only this page in this state has, each with text it must show. At least one. */
    shows: [[Locator, string | RegExp], ...Array<[Locator, string | RegExp]>];
    /** Controls that must be there to be used in this state. */
    controls?: Locator[];
}

/**
 * Fail unless the page is the one, and in the state, the test is about (#61).
 *
 * Checked: the document answered with HTTP 200, the address after every
 * redirect is the expected script for the expected activity, Moodle shows
 * neither its login form nor an error page, and the regions and controls of the
 * expected state are visible.
 *
 * @param page The Playwright page.
 * @param label A short label for the page under test.
 * @param identity What it has to be.
 * @param timeout How long content may take to appear, in milliseconds.
 */
export async function expectPageIdentity(
    page: Page,
    label: string,
    identity: PageIdentity,
    timeout = 20000
): Promise<void> {
    // The browser's own record of the current document, so it also covers a page
    // that was opened long before, or reached through a redirect.
    const status = await page.evaluate(() => {
        const [entry] = performance.getEntriesByType('navigation');
        return (entry as PerformanceNavigationTiming | undefined)?.responseStatus;
    });
    if (status !== 200) {
        throw new Error(`${label}: the page answered with HTTP status ${status}, not 200`);
    }
    const url = new URL(page.url());
    if (!url.pathname.endsWith(`/mod/elang/${identity.script}`) || url.searchParams.get('id') !== identity.cmid) {
        throw new Error(`${label}: ended up on ${url.pathname}${url.search}, not on ${identity.script} of ${identity.cmid}`);
    }
    if (await page.locator('#page-login-index, #loginbtn, .errorbox, [data-rel="fatalerror"]').count()) {
        throw new Error(`${label}: Moodle shows its login form or an error page`);
    }
    for (const [region, text] of identity.shows) {
        await expect(region, `${label}: the expected content`).toBeVisible({timeout});
        await expect(region, `${label}: the expected content`).toContainText(text, {timeout});
    }
    for (const control of identity.controls ?? []) {
        await expect(control, `${label}: the expected control`).toBeVisible({timeout});
    }
}

/**
 * The player as a learner works with it: an attempt has started and there is a
 * gap to fill.
 *
 * @param page The Playwright page.
 * @param cmid The course module.
 * @param status The status line the state has, the ready message by default.
 * @returns The identity to scan against.
 */
export function learnerPlayer(
    page: Page,
    cmid: string,
    status: string | RegExp = langString('en', 'player_ready')
): PageIdentity {
    const player = page.locator('[data-region="mod_elang/player"]');
    return {
        script: 'view.php',
        cmid,
        shows: [[player.locator('> [data-region="status"]'), status]],
        controls: [player.locator('.mod_elang-gapwrap input').first()],
    };
}

/**
 * The studio with its toolbar mounted.
 *
 * @param page The Playwright page.
 * @param cmid The course module.
 * @returns The identity to scan against.
 */
export function studio(page: Page, cmid: string): PageIdentity {
    return {
        script: 'edit.php',
        cmid,
        shows: [[page.locator('[data-region="editorroot"] [data-action="save"]'), langString('en', 'editor_save')]],
    };
}

/**
 * Fail with a readable message listing the serious/critical accessibility
 * violations axe found, if any.
 *
 * The page is identified first, always: there is no way to scan without saying
 * what is being scanned (#61).
 *
 * @param page The Playwright page.
 * @param label A short label for the page under test.
 * @param identity What the page has to be.
 */
export async function expectNoSeriousA11yViolations(page: Page, label: string, identity: PageIdentity): Promise<void> {
    await expectPageIdentity(page, label, identity);

    // Moodle's own course index drawer is left out. In Firefox it becomes a
    // scrollable region without a focusable element as soon as the course
    // lists more activities than fit — axe reports that as
    // scrollable-region-focusable against core markup
    // (#theme_boost-drawers-courseindex) whatever page of this plugin is open.
    // Everything the plugin renders, and the rest of the page, is still checked.
    // WCAG 2.0, 2.1 and 2.2, levels A and AA (#53 AK1): axe tags its rules by
    // the version that introduced the criterion, so naming only wcag2a/wcag2aa
    // would leave out everything added since 2.0 — target size among them.
    const results = await new AxeBuilder({page})
        .exclude('#theme_boost-drawers-courseindex')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
        .analyze();
    const serious = results.violations
        .filter((v) => v.impact === 'serious' || v.impact === 'critical')
        .map((v) => ({...v, nodes: v.nodes.filter((node) => !equivalentControl(v.id, node.html))}))
        .filter((v) => v.nodes.length > 0);
    const summary = serious.map((v) => `${v.id} (${v.nodes.length})`).join(', ');
    expect(serious, `${label} has serious a11y violations: ${summary}`).toEqual([]);
}

/**
 * Check the off-site requests a page made against exactly what was expected.
 *
 * Every expected URL must have been requested (an empty list is a failure,
 * not a pass), and nothing else may have been: there is no allowlist of
 * "harmless" hosts. Throws with the offending URLs otherwise.
 *
 * @param requested URLs of the off-site requests, in order
 * @param expected the URLs the page is supposed to load
 */
export function assertExactExternalRequests(requested: string[], expected: string[]): void {
    const missing = expected.filter((url) => !requested.includes(url));
    const unexpected = requested.filter((url) => !expected.includes(url));
    if (missing.length || unexpected.length) {
        throw new Error(
            `off-site requests differ from the expected set: missing [${missing.join(', ')}], ` +
            `unexpected [${unexpected.join(', ')}]`
        );
    }
}

/**
 * The seeded activity of the running browser project.
 *
 * Tests that write — answers, attempts, published versions — get their own
 * activity per browser, because the suite runs once per browser over one
 * seeding.
 *
 * @param prefix The variable name after ELANG_CMID_, e.g. E2E.
 * @param testInfo The running test.
 * @returns The course-module id.
 */
export function cmidForProject(prefix: string, testInfo: TestInfo): string {
    return requireEnv(`ELANG_CMID_${prefix}_${testInfo.project.name.toUpperCase()}`);
}

/**
 * A string of this plugin's language pack, read from the pack itself.
 *
 * The browser tests compare the page with the pack rather than with a copy of
 * its wording, so they check that the page is in the right language without
 * breaking on every native-review correction. A regional pack falls back to
 * its parent and everything to English, as Moodle does.
 *
 * @param lang The language code, e.g. de or zh_cn.
 * @param id The string identifier.
 * @returns The string, placeholders unfilled.
 */
export function langString(lang: string, id: string): string {
    const chain = [lang];
    if (lang.includes('_')) {
        chain.push(lang.split('_')[0]);
    }
    chain.push('en');
    for (const code of chain) {
        let source = '';
        try {
            source = readFileSync(join(__dirname, '..', '..', '..', 'lang', code, 'elang.php'), 'utf8');
        } catch {
            continue;
        }
        const escaped = id.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        const match = source.match(new RegExp(`^\\$string\\['${escaped}'\\] = '((?:[^'\\\\]|\\\\.)*)';`, 'm'));
        if (match) {
            return match[1].replace(/\\(['\\])/g, '$1');
        }
    }
    throw new Error(`String ${id} not found for ${lang}.`);
}

/**
 * Abort every request for language strings, as a failing string service would.
 *
 * core/str fetches strings through core_get_string on the AJAX service
 * endpoints. Everything else on the page is let through, so what fails is
 * exactly the string load the editor and player depend on.
 *
 * @param page The Playwright page.
 * @returns A function that tells how many string requests were aborted.
 */
export async function failStringRequests(page: Page): Promise<() => number> {
    let aborted = 0;
    await page.route(/\/lib\/ajax\/service(-nologin)?\.php/, async(route) => {
        const request = route.request();
        const body = `${request.url()} ${request.postData() ?? ''}`;
        if (decodeURIComponent(body).includes('core_get_string')) {
            aborted += 1;
            await route.abort('failed');
            return;
        }
        await route.continue();
    });

    return () => aborted;
}
