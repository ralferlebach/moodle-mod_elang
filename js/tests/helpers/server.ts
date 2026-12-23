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
 * An in-memory stand-in for the authoring web services, with the server's
 * revision rule: a save or publish that names a revision other than the
 * draft's current one is refused with error_draftrevisionmismatch, exactly as
 * version_manager does (#43). Calls can be held open or made to fail, so a
 * test can put a save in flight, let another tab write, or drop the network.
 *
 * @module     mod_elang/tests/helpers/server
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {Cue, ImportResult, RuleGapSpan, ServiceTransport, VersionContent} from '../../src/types';

/** The rejection core/ajax produces for a Moodle exception. */
export interface MoodleException {
    errorcode: string;
    message: string;
}

export const MISMATCH: MoodleException = {
    errorcode: 'error_draftrevisionmismatch',
    message: 'This draft was changed since you loaded it. Please reload and try again.',
};

/** One recorded call. */
export interface Call {
    method: string;
    args: Record<string, unknown>;
}

/** A cue with the defaults a test does not care about. */
export function cue(cuekey: string, starttime: number, endtime: number, transcript: string, extra: Partial<Cue> = {}): Cue {
    return {cuekey, sortorder: 1, starttime, endtime, transcript, transcriptformat: 2, gaps: [], ...extra};
}

export class FakeServer {
    revision: number;
    cues: Map<string, Cue>;
    published: Cue[] | null = null;
    publishedRevision: number | null = null;
    calls: Call[] = [];
    media: Partial<VersionContent> = {mediakind: '', mediaurl: '', mediafileurl: ''};
    importResult: ImportResult = {cues: [], cuecount: 0, warnings: []};
    ruleGaps: RuleGapSpan[] = [];

    private failures = new Map<string, unknown[]>();
    private holds = new Map<string, Array<() => void>>();
    private held = new Set<string>();

    constructor(cues: Cue[], revision = 1) {
        this.revision = revision;
        this.cues = new Map(cues.map((c) => [c.cuekey, c]));
    }

    /** The next call of a method rejects with this reason (queue). */
    failNext(method: string, reason: unknown): void {
        const queue = this.failures.get(method) ?? [];
        queue.push(reason);
        this.failures.set(method, queue);
    }

    /** Calls of a method wait until release() is called. */
    hold(method: string): void {
        this.held.add(method);
    }

    /** Let the oldest held call of a method proceed. */
    release(method: string): void {
        const waiting = this.holds.get(method) ?? [];
        const next = waiting.shift();
        if (next) {
            next();
        }
    }

    /** Stop holding a method; later calls proceed at once. */
    unhold(method: string): void {
        this.held.delete(method);
    }

    /** How many calls of a method are waiting. */
    waiting(method: string): number {
        return (this.holds.get(method) ?? []).length;
    }

    /** Another tab or the media page wrote the draft. */
    writeElsewhere(): void {
        this.revision++;
    }

    /** Calls of one method, in order. */
    callsOf(method: string): Call[] {
        return this.calls.filter((call) => call.method === method);
    }

    /** The transport the ApiClient uses. */
    transport: ServiceTransport = async(method, args) => {
        this.calls.push({method, args});
        if (this.held.has(method)) {
            await new Promise<void>((resolve) => {
                const waiting = this.holds.get(method) ?? [];
                waiting.push(resolve);
                this.holds.set(method, waiting);
            });
        }
        const queue = this.failures.get(method);
        if (queue && queue.length > 0) {
            throw queue.shift();
        }
        return this.handle(method, args);
    };

    private handle(method: string, args: Record<string, unknown>): unknown {
        switch (method) {
            case 'mod_elang_get_version_content':
                return {
                    versionid: args.versionid,
                    revision: this.revision,
                    mediakind: '', mediaurl: '', mediaprovider: '', mediaproviderref: '',
                    mediafilename: '', mediafileurl: '',
                    ...this.media,
                    cues: Array.from(this.cues.values()),
                };
            case 'mod_elang_save_draft_cues': {
                if (args.expectedrevision !== this.revision) {
                    throw MISMATCH;
                }
                (args.removedcuekeys as string[]).forEach((key) => this.cues.delete(key));
                (args.cues as Cue[]).forEach((c) => this.cues.set(c.cuekey, c));
                this.revision++;
                return {versionid: args.versionid, revision: this.revision};
            }
            case 'mod_elang_publish_version':
                if (args.expectedrevision !== this.revision) {
                    throw MISMATCH;
                }
                this.published = Array.from(this.cues.values());
                this.publishedRevision = this.revision;
                return {};
            case 'mod_elang_preview_import':
                return this.importResult;
            case 'mod_elang_generate_rule_gaps':
                return {gaps: this.ruleGaps};
            default:
                throw new Error('Unexpected web service ' + method);
        }
    }
}
