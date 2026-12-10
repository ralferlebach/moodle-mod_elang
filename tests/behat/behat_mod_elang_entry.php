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

/**
 * Behat step definitions for the entry points and states the other contexts
 * do not reach: the course index page, damaged references that only a broken
 * import or a hand-edited table can leave, and version 1 legacy data in the
 * states the migration page and the command-line scripts have to show.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_elang_entry extends behat_base {
    /**
     * Open the list of all activities of this kind in a course (index.php).
     *
     * @Given /^I am on the elang index page of course "(?P<shortname>[^"]*)"$/
     * @param string $shortname The course short name
     * @return void
     */
    public function i_am_on_the_elang_index_page_of_course(string $shortname): void {
        global $DB;

        $courseid = $DB->get_field('course', 'id', ['shortname' => $shortname], MUST_EXIST);
        $this->execute('behat_general::i_visit', ['/mod/elang/index.php?id=' . $courseid]);
    }

    /**
     * Point an activity's newest attempt at a user id that has no user
     * record, as only a damaged import or a hand-edited table can leave it
     * (Moodle itself never removes a user row).
     *
     * @Given /^the newest attempt at elang "(?P<name>[^"]*)" belongs to a learner whose user record is gone$/
     * @param string $name The activity name
     * @return void
     */
    public function the_newest_attempt_belongs_to_a_learner_whose_record_is_gone(string $name): void {
        global $DB;

        $attemptid = $this->newest_attempt_id($name);
        $missing = 1000 + (int) $DB->get_field_sql('SELECT MAX(id) FROM {user}');
        $DB->set_field('elang_attempt', 'userid', $missing, ['id' => $attemptid]);
    }

    /**
     * Open the report's detail view of an activity's newest attempt.
     *
     * @When /^I open the newest attempt at elang "(?P<name>[^"]*)" in the report$/
     * @param string $name The activity name
     * @return void
     */
    public function i_open_the_newest_attempt_in_the_report(string $name): void {
        global $DB;

        $elang = $DB->get_record('elang', ['name' => $name], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('elang', $elang->id, $elang->course, false, MUST_EXIST);
        $this->execute('behat_general::i_visit', [
            '/mod/elang/report.php?id=' . $cm->id . '&attemptid=' . $this->newest_attempt_id($name),
        ]);
    }

    /**
     * Remove every version 1 legacy structure (the four tables and elang.options),
     * as on a site that never had version 1 or has retired it. The tables are
     * not in install.xml, so Behat's reset between scenarios does not remove them.
     *
     * @Given /^the elang version 1 legacy structures do not exist$/
     * @return void
     */
    public function the_elang_version_1_legacy_structures_do_not_exist(): void {
        global $CFG;

        require_once($CFG->dirroot . '/mod/elang/tests/fixtures/v1_legacy_schema.php');
        require_once($CFG->dirroot . '/mod/elang/tests/fixtures/v1_decommission_fixture.php');
        \mod_elang\fixtures\v1_legacy_schema::drop_tables();
        \mod_elang\fixtures\v1_decommission_fixture::drop_options();
    }

    /**
     * Clear the pointers of a migrated version 1 activity to the version its
     * migration wrote, as a damaged restore or a hand-edited table can leave
     * it: the review then has nothing to compare against.
     *
     * @Given /^the migrated version of elang "(?P<name>[^"]*)" is no longer referenced$/
     * @param string $name The activity name
     * @return void
     */
    public function the_migrated_version_is_no_longer_referenced(string $name): void {
        global $DB;

        $elangid = $DB->get_field('elang', 'id', ['name' => $name], MUST_EXIST);
        $DB->set_field('elang', 'v1versionid', null, ['id' => $elangid]);
        $DB->set_field('elang', 'currentversionid', 0, ['id' => $elangid]);
    }

    /**
     * Break the JSON of one version 1 subtitle of an activity, as a damaged
     * version 1 table can hold it.
     *
     * @Given /^elang "(?P<name>[^"]*)" has a version 1 subtitle that cannot be parsed$/
     * @param string $name The activity name
     * @return void
     */
    public function elang_has_a_version_1_subtitle_that_cannot_be_parsed(string $name): void {
        global $DB;

        $elangid = (int) $DB->get_field('elang', 'id', ['name' => $name], MUST_EXIST);
        $cueid = (int) $DB->get_field_sql('SELECT MIN(id) FROM {elang_cues} WHERE id_elang = ?', [$elangid]);
        if ($cueid === 0) {
            throw new \coding_exception("elang '$name' has no version 1 subtitles.");
        }
        $DB->set_field('elang_cues', 'json', '{"not a cue', ['id' => $cueid]);
    }

    /**
     * Add a version 1 legacy row that belongs to no existing activity, which
     * changes the legacy data set an approval to remove it was recorded for.
     *
     * @Given /^a version 1 legacy row of a deleted elang activity is added$/
     * @return void
     */
    public function a_version_1_legacy_row_of_a_deleted_activity_is_added(): void {
        global $DB;

        $this->add_legacy_help_row(1 + (int) $DB->get_field_sql('SELECT MAX(id) FROM {elang}'));
    }

    /**
     * Add a version 1 legacy row to an activity, which changes the source its
     * review was computed from.
     *
     * @Given /^a version 1 legacy row of elang "(?P<name>[^"]*)" is added$/
     * @param string $name The activity name
     * @return void
     */
    public function a_version_1_legacy_row_of_elang_is_added(string $name): void {
        global $DB;

        $this->add_legacy_help_row((int) $DB->get_field('elang', 'id', ['name' => $name], MUST_EXIST));
    }

    /**
     * Insert one elang_help row for the given activity id.
     *
     * @param int $elangid The activity id the row claims, existing or not
     * @return void
     */
    private function add_legacy_help_row(int $elangid): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/mod/elang/tests/fixtures/v1_legacy_schema.php');
        // The fixture inserts its rows with explicit ids, so the table's
        // sequence lags behind them: give this row an explicit id as well.
        \mod_elang\fixtures\v1_legacy_schema::insert_row('elang_help', (object) [
            'id' => 1 + (int) $DB->get_field_sql('SELECT MAX(id) FROM {elang_help}'),
            'id_elang' => $elangid,
            'cue' => 1,
            'guess' => 1,
            'info' => 'added later',
        ]);
    }

    /**
     * The id of an activity's newest attempt.
     *
     * @param string $name The activity name
     * @return int
     */
    private function newest_attempt_id(string $name): int {
        global $DB;

        $elangid = $DB->get_field('elang', 'id', ['name' => $name], MUST_EXIST);
        $attemptid = (int) $DB->get_field_sql('SELECT MAX(id) FROM {elang_attempt} WHERE elangid = ?', [$elangid]);
        if ($attemptid === 0) {
            throw new \coding_exception("elang '$name' has no attempt.");
        }
        return $attemptid;
    }
}
