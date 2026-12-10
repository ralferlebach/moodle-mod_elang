<?php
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

namespace mod_elang\local\domain;

/**
 * The boundary between revision tokens a web service receives and the
 * version manager's internal API (#43).
 *
 * Every authoring change is bound to a token: the draft revision the caller
 * saw, and on the media page also the draft and the published version it
 * showed. Revisions start at 0 and only grow, ids are positive or 0 for
 * "none", so a real token is never negative. Inside the plugin -1 has a
 * meaning of its own: version_manager skips the revision check for it, which
 * only trusted internal callers that hold the sole reference to their draft
 * may ask for (the V1 migration, restore, test and load fixtures).
 *
 * A token that arrives with a web service call therefore has to be refused
 * when it is negative, before it reaches the internal API. Clamping it to 0
 * would be just as wrong: it turns a token the caller never received into a
 * valid revision. Refused here, nothing is read or written. (The media page
 * has its own strict reading, media_form::submitted_token(), and
 * version_manager::set_activity_media() refuses negative values as well.)
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class revision_token {
    /**
     * Return a token value from a request, or refuse it when it is negative.
     *
     * @param int $value The value as received
     * @param string $name The parameter or field name, for the debug information
     * @return int The same value, now known to be a real token (0 or more)
     * @throws \invalid_parameter_exception When the value is negative
     */
    public static function from_request(int $value, string $name = 'expectedrevision'): int {
        if ($value < 0) {
            throw new \invalid_parameter_exception(
                "$name must be a revision or id the server issued (0 or more), not $value"
            );
        }

        return $value;
    }
}
