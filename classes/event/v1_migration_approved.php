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

namespace mod_elang\event;

/**
 * A V1 migration was signed off against a reviewed digest (#36).
 *
 * The log entry is the audit record of who approved what: it outlives the
 * approver field, which the privacy API anonymises.
 *
 * @property-read array<string, mixed> $other {
 *      - string digest: the digest the sign-off referred to
 *      - int discrepancies: findings accepted as an exception
 * }
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class v1_migration_approved extends \core\event\base {
    /**
     * Init method.
     *
     * @return void
     */
    protected function init() {
        $this->data['objecttable'] = 'elang';
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_v1migrationapproved', 'mod_elang');
    }

    /**
     * Non-localised description, as core events have.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' approved the version 1 migration of the elang activity with id "
            . "'$this->objectid' against the digest '{$this->other['digest']}'.";
    }

    /**
     * The admin migration page.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/elang/admin_migrate_v1.php');
    }

    /**
     * Validate the data the event needs.
     *
     * @return void
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['digest'], $this->other['discrepancies'])) {
            throw new \coding_exception('The digest and discrepancies must be set in other.');
        }
    }

    /**
     * The object table maps on restore like the activity itself.
     *
     * @return array<string, string>
     */
    public static function get_objectid_mapping() {
        return ['db' => 'elang', 'restore' => 'elang'];
    }

    /**
     * Nothing in other needs mapping.
     *
     * @return array<string, mixed>|false False: nothing in other is an id to map (the core convention)
     */
    public static function get_other_mapping() {
        return false;
    }
}
