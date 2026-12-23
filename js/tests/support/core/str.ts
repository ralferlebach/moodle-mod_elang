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
 * Test double for core/str, answering from the plugin's real English pack.
 *
 * The strings are read from lang/en/elang.php rather than invented, so a test
 * that checks what a learner reads also checks that the placeholder the AMD
 * code fills (%score%, {$a}, {$a->done}) is the one the string actually has.
 * A key the pack does not define comes back the way Moodle shows it, as
 * [[key]], and is recorded in `missing`.
 *
 * @module     mod_elang/tests/support/core/str
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {readFileSync} from 'fs';
import {join} from 'path';

/** One string request as core/str takes it. */
export interface StringRequest {
    key: string;
    component: string;
}

/**
 * Parse the single-quoted $string assignments of a Moodle language file.
 *
 * @param source The PHP source
 * @returns Key to text
 */
export const parseLangFile = (source: string): Record<string, string> => {
    const pack: Record<string, string> = {};
    const assignment = /\$string\['([^']+)'\]\s*=\s*'((?:[^'\\]|\\.)*)'\s*;/g;
    let match: RegExpExecArray | null;
    while ((match = assignment.exec(source)) !== null) {
        pack[match[1]] = match[2].replace(/\\(['\\])/g, '$1');
    }
    return pack;
};

/** The plugin's English pack. */
export const pack = parseLangFile(readFileSync(join(__dirname, '../../../../lang/en/elang.php'), 'utf8'));

/** Keys requested that the pack does not define. */
export const missing: string[] = [];

/** Every batch requested, in order. */
export const batches: StringRequest[][] = [];

let failure: Error | null = null;

/**
 * Make the next request fail, as core/str does when the server is unreachable.
 *
 * @param error The rejection, or null to answer normally again
 */
export const failWith = (error: Error | null): void => {
    failure = error;
};

/**
 * Resolve a batch of strings.
 *
 * @param batch The requests
 * @returns The texts, in request order
 */
export const getStrings = (batch: StringRequest[]): Promise<string[]> => {
    batches.push(batch);
    if (failure) {
        return Promise.reject(failure);
    }
    return Promise.resolve(batch.map(({key, component}) => {
        if (component === 'mod_elang' && Object.prototype.hasOwnProperty.call(pack, key)) {
            return pack[key];
        }
        missing.push(component + '/' + key);
        return '[[' + key + ']]';
    }));
};

// Moodle exports the legacy snake_case name as well; editor.js uses it.
// A function of its own, not an alias: an alias is the same export twice.
// eslint-disable-next-line camelcase
export const get_strings = (requests: StringRequest[]): Promise<string[]> => getStrings(requests);
