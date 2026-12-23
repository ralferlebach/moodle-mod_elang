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
 * Load an AMD source module of the plugin with fresh Moodle core doubles.
 *
 * amd/src is written as ES modules; Moodle's grunt turns them into AMD
 * define() calls for the browser. Jest takes the source as it is, and the
 * moduleNameMapper in package.json points its core/* imports at the doubles
 * in support/core and mod_elang/* at amd/src. The player keeps
 * module-level state (the attempt id, the cached strings, the in-flight
 * submits), so each test loads its own copy: module and doubles come from one
 * isolated registry and share nothing with the previous test.
 *
 * @module     mod_elang/tests/support/amd
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import type * as AjaxDouble from './core/ajax';
import type * as StrDouble from './core/str';
import type * as NotificationDouble from './core/notification';

/** The doubles a loaded module talks to. */
export interface MoodleDoubles {
    ajax: typeof AjaxDouble;
    str: typeof StrDouble;
    log: {debug: jest.Mock; error: jest.Mock; info: jest.Mock; warn: jest.Mock};
    notification: typeof NotificationDouble;
}

/**
 * The AMD modules the tests load, each by a literal path.
 *
 * Literal, so that Jest's dependency graph (and with it Stryker's
 * findRelatedTests) knows which tests exercise which module; a computed path
 * would hide every test from it.
 */
/* eslint-disable @typescript-eslint/no-var-requires */
const MODULES: Record<string, () => unknown> = {
    editor: () => require('../../../amd/src/editor'),
    player: () => require('../../../amd/src/player'),
};
/* eslint-enable @typescript-eslint/no-var-requires */

/**
 * Load one AMD source module together with its doubles.
 *
 * @param name The module name below amd/src: editor or player
 * @returns The module's exports and the doubles it was wired to
 */
export const loadAmd = <T>(name: 'editor' | 'player'): {module: T} & MoodleDoubles => {
    let loaded: ({module: T} & MoodleDoubles) | null = null;
    jest.isolateModules(() => {
        /* eslint-disable @typescript-eslint/no-var-requires */
        loaded = {
            ajax: require('./core/ajax'),
            str: require('./core/str'),
            log: require('./core/log').default,
            notification: require('./core/notification'),
            module: MODULES[name]() as T,
        };
        /* eslint-enable @typescript-eslint/no-var-requires */
    });
    if (loaded === null) {
        throw new Error('AMD module ' + name + ' did not load');
    }
    return loaded;
};

/**
 * Let every queued promise callback run.
 *
 * The AMD modules chain several awaits per user action; a handful of
 * macrotask turns lets all of them settle without the test knowing how many
 * there are.
 */
export const settle = async(): Promise<void> => {
    for (let i = 0; i < 5; i++) {
        await new Promise((resolve) => setTimeout(resolve, 0));
    }
};
