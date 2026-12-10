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
 * The editor's real English strings, read from lang/en/elang.php, as a
 * translator for component tests.
 *
 * Rendering with the shipped strings instead of echoing keys lets a test
 * assert what an author actually reads, including filled placeholders, and
 * makes a key a component asks for but the language pack lacks fail the test
 * instead of showing up as a raw key in the browser.
 *
 * @module     mod_elang/tests/helpers/strings
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {readFileSync} from 'fs';
import {join} from 'path';
import {Translator} from '../../src/types';

let cache: Map<string, string> | null = null;

/**
 * Every editor_* string of the English language pack.
 *
 * @returns The strings by key, without the editor_ prefix stripped.
 */
function englishStrings(): Map<string, string> {
    if (cache === null) {
        const source = readFileSync(join(__dirname, '..', '..', '..', 'lang', 'en', 'elang.php'), 'utf8');
        cache = new Map();
        const pattern = /^\$string\['(editor_[a-z0-9_]+)'\] = '((?:[^'\\]|\\.)*)';$/gm;
        let match: RegExpExecArray | null;
        while ((match = pattern.exec(source)) !== null) {
            cache.set(match[1], match[2].replace(/\\(['\\])/g, '$1'));
        }
    }
    return cache;
}

/**
 * A translator over the English pack that records every key it was asked for
 * and throws on a key the pack does not define.
 *
 * @returns The translator and the keys it served.
 */
export function englishTranslator(): {t: Translator; asked: Set<string>} {
    const strings = englishStrings();
    const asked = new Set<string>();
    const t: Translator = (key) => {
        const value = strings.get(key);
        if (value === undefined) {
            throw new Error('Language string missing from lang/en/elang.php: ' + key);
        }
        asked.add(key);
        return value;
    };
    return {t, asked};
}

/**
 * The English text of one key, for expectations.
 *
 * @param key The string key.
 * @returns The string.
 */
export function en(key: string): string {
    const value = englishStrings().get(key);
    if (value === undefined) {
        throw new Error('Language string missing from lang/en/elang.php: ' + key);
    }
    return value;
}
