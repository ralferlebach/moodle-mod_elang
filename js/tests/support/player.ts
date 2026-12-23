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
 * A player page and a small attempt server for the player tests.
 *
 * The server answers the attempt web services with the shapes their
 * execute_returns() declare and keeps the one rule the player depends on:
 * submit_response counts a try only when expectedtries is the stored count,
 * and returns the stored outcome for a retry of exactly the last answer
 * (attempt_manager::submit_response). Grading is deliberately trivial — equal
 * to the solution or not — because grading is not what these tests are about.
 *
 * @module     mod_elang/tests/support/player
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {loadAmd, settle, MoodleDoubles} from './amd';

/** A gap as get_attempt_cues returns it, plus its solution for the fake grader. */
interface GapFixture {
    id: number;
    gapkey: string;
    solution: string;
    maxlength?: number;
    linkurl?: string;
}

/** A cue as get_attempt_cues returns it. */
export interface CueFixture {
    id: number;
    starttime: number;
    endtime: number;
    transcript: string;
    gaps: GapFixture[];
}

/** A stored response as get_attempt_state returns it. */
interface ResponseFixture {
    gapid: number;
    responsetext: string;
    resultstate: string;
    tries: number;
    hintlevel: number;
}

/** The parts of get_attempt_exercise the player reads. */
interface ExerciseFixture {
    language: string;
    media: Record<string, unknown>;
    playback: Record<string, string> | null;
    outdated: boolean;
}

/** The player module's exports. */
export interface PlayerModule {
    init: (cmid: number) => void;
}

export const ATTEMPTID = 77;
export const LOADERROR = 'Die Übung konnte nicht geladen werden.';

/** No medium at all: the transcript is the whole exercise. */
export const NOMEDIA = {kind: '', provider: '', providerref: '', requiresconsent: false, url: '', mimetype: '',
    duration: 0, files: [], posterurl: ''};

/** A video file with one encoding. */
export const VIDEOFILE = {...NOMEDIA, kind: 'file', mimetype: 'video/mp4',
    files: [{url: 'https://moodle.test/pluginfile.php/1/mod_elang/media/clip.mp4', filename: 'clip.mp4', mimetype: 'video/mp4'}],
    posterurl: 'https://moodle.test/pluginfile.php/1/mod_elang/poster/poster.jpg'};

/** Two cues with two gaps in the first and one in the second, and a silence before a third. */
const CUES: CueFixture[] = [
    {id: 11, starttime: 0, endtime: 2000, transcript: 'Le {{gap:g1}} mange le {{gap:g2}}.',
        gaps: [{id: 101, gapkey: 'g1', solution: 'chat'}, {id: 102, gapkey: 'g2', solution: 'poisson'}]},
    {id: 12, starttime: 2000, endtime: 5000, transcript: '{{gap:g3}} dort',
        gaps: [{id: 103, gapkey: 'g3', solution: 'Il'}]},
    {id: 13, starttime: 7000, endtime: 9000, transcript: 'Fin.', gaps: []},
];

/** The fake attempt server. */
class AttemptServer {
    readonly responses = new Map<number, ResponseFixture>();
    score = 0;
    finished = false;

    /**
     * @param cues The attempt's cues
     * @param exercise The exercise description
     */
    constructor(readonly cues: CueFixture[], readonly exercise: ExerciseFixture) {
    }

    /** @returns Every gap of the version */
    get gaps(): GapFixture[] {
        return this.cues.flatMap((cue) => cue.gaps);
    }

    /**
     * Store a response as if given earlier.
     *
     * @param response The stored response
     */
    seed(response: ResponseFixture): void {
        this.responses.set(response.gapid, {...response});
    }

    /**
     * Wire this server into the core/ajax double.
     *
     * @param amd The doubles of the loaded player
     */
    install(amd: MoodleDoubles): void {
        amd.ajax.respond('mod_elang_start_attempt', () => ({attemptid: ATTEMPTID, versionid: 5, state: 'inprogress',
            attemptnumber: 1, totalgaps: this.gaps.length, answeredgaps: 0}));
        amd.ajax.respond('mod_elang_get_attempt_exercise', () => ({attemptid: ATTEMPTID, elangid: 3, versionid: 5,
            totalcues: this.cues.length, totalgaps: this.gaps.length, ...this.exercise}));
        amd.ajax.respond('mod_elang_get_attempt_cues', (args) => {
            const offset = args.offset as number;
            const limit = args.limit as number;
            return {
                cues: this.cues.slice(offset, offset + limit).map((cue) => ({...cue,
                    gaps: cue.gaps.map(({solution: _solution, ...gap}) => ({maxlength: 0, linkurl: '', ...gap}))})),
                totalcues: this.cues.length, offset, limit,
            };
        });
        amd.ajax.respond('mod_elang_get_attempt_state', () => ({
            responses: Array.from(this.responses.values()),
            score: this.score,
        }));
        amd.ajax.respond('mod_elang_submit_response', (args) => this.submit(args));
        amd.ajax.respond('mod_elang_request_hint', (args) => this.hint(args));
        amd.ajax.respond('mod_elang_finish_attempt', () => {
            this.finished = true;
            return {attemptid: ATTEMPTID, state: 'finished', correctgaps: 0, totalgaps: this.gaps.length,
                score: this.score, timefinish: 1765000000};
        });
    }

    /**
     * submit_response with the retry guard of attempt_manager.
     *
     * @param args The call arguments
     * @returns The grading result and aggregates
     */
    submit(args: Record<string, unknown>): Record<string, unknown> {
        const gapid = args.gapid as number;
        const text = args.responsetext as string;
        const expected = args.expectedtries as number;
        const gap = this.gaps.find((candidate) => candidate.id === gapid);
        if (!gap || this.finished) {
            throw {errorcode: 'invalidrecord', message: 'Not found'};
        }
        const existing = this.responses.get(gapid);
        const tries = existing ? existing.tries : 0;
        if (expected < tries) {
            if (existing && expected === tries - 1 && existing.responsetext === text) {
                return {resultstate: existing.resultstate, accepted: existing.resultstate === 'exact', score: this.score};
            }
            throw {errorcode: 'error_staleattemptstate', message: 'Your answers changed elsewhere. Please reload.'};
        }
        const resultstate = text === gap.solution ? 'exact' : 'incorrect';
        this.responses.set(gapid, {gapid, responsetext: text, resultstate, tries: tries + 1,
            hintlevel: existing ? existing.hintlevel : 0});
        const exact = Array.from(this.responses.values()).filter((response) => response.resultstate === 'exact').length;
        this.score = exact / this.gaps.length;
        return {resultstate, accepted: resultstate === 'exact', answeredgaps: this.responses.size,
            correctgaps: exact, exactgaps: exact, score: this.score};
    }

    /**
     * request_hint: reveals the next level, the first letters of the solution.
     *
     * @param args The call arguments
     * @returns The hint
     */
    hint(args: Record<string, unknown>): Record<string, unknown> {
        const gapid = args.gapid as number;
        const gap = this.gaps.find((candidate) => candidate.id === gapid) as GapFixture;
        const existing = this.responses.get(gapid) || {gapid, responsetext: '', resultstate: 'empty', tries: 0, hintlevel: 0};
        const level = existing.hintlevel + 1;
        this.responses.set(gapid, {...existing, hintlevel: level});
        this.score = Math.max(0, this.score - 0.05);
        return {level, hinttype: 'partial', hinttext: gap.solution.slice(0, level), penalty: 0.05,
            hintedgaps: 1, score: this.score};
    }
}

/** Options for the page the player is started on. */
interface PageOptions {
    loaderror?: string | null;
    regions?: string[];
}

const ALLREGIONS = ['media', 'status', 'transcript', 'score', 'controls'];

/**
 * Put the server-rendered player shell on the page (templates/player.mustache).
 *
 * @param options Which regions exist and the load-failure message
 * @returns The player root
 */
const renderShell = (options: PageOptions = {}): HTMLElement => {
    const player = document.createElement('div');
    player.className = 'mod_elang-player';
    player.dataset.region = 'mod_elang/player';
    const loaderror = options.loaderror === undefined ? LOADERROR : options.loaderror;
    if (loaderror !== null) {
        player.dataset.loaderror = loaderror;
    }
    (options.regions || ALLREGIONS).forEach((region) => {
        const element = document.createElement(region === 'transcript' ? 'section' : 'div');
        element.dataset.region = region;
        if (region === 'status') {
            element.textContent = 'Loading the exercise…';
        }
        player.appendChild(element);
    });
    document.body.appendChild(player);
    return player;
};

/** A started player and what it talks to. */
export interface StartedPlayer extends MoodleDoubles {
    module: PlayerModule;
    server: AttemptServer;
    player: HTMLElement;
    /** The status line's text. */
    status: () => string;
    /** The score line's text. */
    score: () => string;
    /** Every gap input, in document order. */
    inputs: () => HTMLInputElement[];
    /** The gap wrapper of a gap id. */
    wrap: (gapid: number) => HTMLElement;
    /** The status element of a gap id. */
    gapstate: (gapid: number) => HTMLElement;
    /** The cue list item of a cue id. */
    cue: (cueid: number) => HTMLElement;
    /** The media element, if one was rendered. */
    media: () => HTMLMediaElement;
}

/** What a test may change about the scenario. */
export interface Scenario extends PageOptions {
    cues?: CueFixture[];
    exercise?: Partial<ExerciseFixture>;
    responses?: ResponseFixture[];
    score?: number;
    /** Runs after the doubles are wired and before init(). */
    before?: (started: StartedPlayer) => void;
}

/**
 * Load the player, render the page, wire the server and run init().
 *
 * @param scenario What differs from the default exercise
 * @returns The started player
 */
export const startPlayer = async(scenario: Scenario = {}): Promise<StartedPlayer> => {
    const amd = loadAmd<PlayerModule>('player');
    const exercise: ExerciseFixture = {language: 'fr', media: NOMEDIA, playback: {subtitleposition: 'below',
        cuepausemode: 'auto', effectivesubtitleposition: 'below', effectivecuepausemode: 'auto'}, outdated: false,
        ...scenario.exercise};
    const server = new AttemptServer(scenario.cues || CUES, exercise);
    (scenario.responses || []).forEach((response) => server.seed(response));
    server.score = scenario.score || 0;
    server.install(amd);
    const player = renderShell(scenario);

    const region = (name: string): HTMLElement => player.querySelector('[data-region="' + name + '"]') as HTMLElement;
    const wrap = (gapid: number): HTMLElement =>
        player.querySelector('.mod_elang-gapwrap[data-gapid="' + gapid + '"]') as HTMLElement;
    const started: StartedPlayer = {
        ...amd, server, player,
        status: () => region('status').textContent || '',
        score: () => region('score').textContent || '',
        inputs: () => Array.from(player.querySelectorAll('input.mod_elang-gap')),
        wrap,
        gapstate: (gapid) => wrap(gapid).querySelector('.mod_elang-gapstate') as HTMLElement,
        cue: (cueid) => player.querySelector('.mod_elang-cue[data-cueid="' + cueid + '"]') as HTMLElement,
        media: () => player.querySelector('video, audio') as HTMLMediaElement,
    };
    if (scenario.before) {
        scenario.before(started);
    }
    amd.module.init(4);
    await settle();
    return started;
};

/**
 * Type into a gap the way a learner does: set the value and fire input.
 *
 * @param input The gap input
 * @param text The text
 */
export const type = (input: HTMLInputElement, text: string): void => {
    input.value = text;
    input.dispatchEvent(new Event('input', {bubbles: true}));
};

/**
 * Press a key in an element.
 *
 * @param element The element
 * @param key The key name
 */
export const press = (element: Element, key: string): void => {
    element.dispatchEvent(new KeyboardEvent('keydown', {key, bubbles: true, cancelable: true}));
};

/**
 * Compile the player once before the first test of a file.
 *
 * The first require() of amd/src/player.js runs it through ts-jest and, under
 * --coverage, through Istanbul; on a cold cache that alone can take longer
 * than a test's timeout. Doing it here keeps the tests' own timeouts about
 * the behaviour they wait for.
 */
export const compilePlayerFirst = (): void => {
    beforeAll(() => {
        loadAmd<PlayerModule>('player');
    }, 60000);
};

export {settle};
