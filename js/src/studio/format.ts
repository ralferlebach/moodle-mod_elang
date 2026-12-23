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
 * Filling language strings and formatting numbers for the editor (#46).
 *
 * The editor receives its strings as plain text from core/str, with Moodle's
 * placeholders still in them. Filling them here, rather than gluing a
 * translated label to a value with ': ' or ' – ' in code, leaves word order and
 * punctuation to the language pack.
 *
 * @module     mod_elang/studio/format
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Fill {$a} or {$a->name} placeholders of a language string.
 *
 * A replacement function is used, so a "$&" or "$1" in a value is inserted as
 * typed instead of being read as a replacement pattern.
 *
 * @param text The string as delivered by core/str.
 * @param values A single value for {$a}, or named values for {$a->name}.
 * @returns The filled string.
 */
export function fillString(text: string, values: string | number | Record<string, string | number>): string {
    if (typeof values !== 'object') {
        return text.replace(/\{\$a\}/g, () => String(values));
    }

    return text.replace(/\{\$a->([a-z0-9_]+)\}/g, (match: string, name: string) =>
        Object.prototype.hasOwnProperty.call(values, name) ? String(values[name]) : match
    );
}

/**
 * The page's language, as Moodle declares it on the html element.
 *
 * @returns A BCP 47 tag, or undefined for the browser's default.
 */
function pageLanguage(): string | undefined {
    const lang = typeof document !== 'undefined' ? document.documentElement.lang : '';
    return lang !== '' ? lang : undefined;
}

/**
 * A number formatted for the page's language: 1.5 in English, 1,5 in German.
 *
 * @param value The number.
 * @param fractiondigits Digits after the decimal separator.
 * @returns The formatted number.
 */
export function formatNumber(value: number, fractiondigits = 0): string {
    try {
        return new Intl.NumberFormat(pageLanguage(), {
            minimumFractionDigits: fractiondigits,
            maximumFractionDigits: fractiondigits,
        }).format(value);
    } catch {
        // An html lang attribute Intl does not accept: fall back to the default locale.
        return new Intl.NumberFormat(undefined, {
            minimumFractionDigits: fractiondigits,
            maximumFractionDigits: fractiondigits,
        }).format(value);
    }
}
