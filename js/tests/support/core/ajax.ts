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
 * Test double for core/ajax.
 *
 * Every request is recorded with its method name and arguments, and answered
 * by one handler per web service function that the test installs. A request
 * for a function the test did not expect fails loudly instead of resolving
 * with nothing, so an unexpected server call cannot pass unnoticed.
 *
 * @module     mod_elang/tests/support/core/ajax
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** One request as the AMD module sent it. */
export interface AjaxRequest {
    methodname: string;
    args: Record<string, unknown>;
}

/** Answers one web service function: a value, a promise, or a throw. */
export type AjaxHandler = (args: Record<string, unknown>) => unknown;

/** Every request in the order it was made. */
export const requests: AjaxRequest[] = [];

const handlers = new Map<string, AjaxHandler>();

/**
 * Install the answer for a web service function.
 *
 * @param methodname The external function name
 * @param handler Its answer
 */
export const respond = (methodname: string, handler: AjaxHandler): void => {
    handlers.set(methodname, handler);
};

/**
 * The requests made to one function.
 *
 * @param methodname The external function name
 * @returns Their arguments, in order
 */
export const argsOf = (methodname: string): Record<string, unknown>[] =>
    requests.filter((request) => request.methodname === methodname).map((request) => request.args);

/**
 * Moodle's core/ajax call(): one promise per request, in request order.
 *
 * @param batch The requests
 * @returns One promise per request
 */
export const call = (batch: AjaxRequest[]): Promise<unknown>[] => batch.map((request) => {
    requests.push(request);
    const handler = handlers.get(request.methodname);
    if (!handler) {
        return Promise.reject(new Error('Unexpected web service call: ' + request.methodname));
    }
    try {
        return Promise.resolve(handler(request.args));
    } catch (error) {
        return Promise.reject(error);
    }
});

export default {call};
