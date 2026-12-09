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

use Behat\Mink\Exception\ExpectationException;

/**
 * Behat step definitions for the version 1 lifecycle of mod_elang.
 *
 * Bringing an activity into a version 1 state, checking that state, the
 * approval to remove the legacy data and the queued migration tasks
 * (#36, #37, #40). The raw-request steps they are combined with live in
 * behat_mod_elang.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_elang_v1 extends behat_base {
    /**
     * Turn an activity into a version 1 activity in the given lifecycle state:
     * the V1 legacy tables are created afresh (Behat does not reset tables
     * outside install.xml), filled with the sample activity's rows, and the
     * migration, verification and sign-off run as far as asked.
     *
     * @Given /^elang "(?P<name>[^"]*)" is a version 1 activity in state "(?P<state>pending|migrated|verified|approved)"$/
     * @param string $name The activity name
     * @param string $state The lifecycle state to reach
     * @return void
     */
    public function elang_is_a_version_1_activity_in_state(string $name, string $state): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/mod/elang/tests/fixtures/v1_legacy_schema.php');
        $elang = $DB->get_record('elang', ['name' => $name], '*', MUST_EXIST);
        $admin = get_admin();
        \mod_elang\fixtures\v1_legacy_schema::create_tables();
        \mod_elang\fixtures\v1_legacy_schema::insert_sample_activity((int) $elang->id, (int) $elang->course, (int) $admin->id);
        if ($state === 'pending') {
            return;
        }
        (new \mod_elang\local\migration\v1_migrator())->migrate_activity((int) $elang->id);
        if ($state === 'migrated') {
            return;
        }
        $signoff = \mod_elang\local\migration\v1_signoff::class;
        $review = $signoff::record_verification((int) $elang->id);
        if ($state === 'approved') {
            $signoff::approve((int) $elang->id, (int) $admin->id, $review->digest, count($review->discrepancies));
        }
    }

    /**
     * Check an activity's version 1 lifecycle state.
     *
     * @Then /^elang "(?P<name>[^"]*)" should be in version 1 state "(?P<state>[^"]*)"$/
     * @param string $name The activity name
     * @param string $state The expected state
     * @return void
     */
    public function elang_should_be_in_version_1_state(string $name, string $state): void {
        global $DB;

        $actual = (string) $DB->get_field('elang', 'v1state', ['name' => $name], MUST_EXIST);
        if ($actual !== $state) {
            throw new ExpectationException("elang \"$name\" is in state \"$actual\", expected \"$state\".", $this->getSession());
        }
    }

    /**
     * Check whether removing the version 1 legacy data is approved, and that
     * approving it removed nothing (the upgrade does that, #37).
     *
     * @Then /^removing the version 1 legacy data should (?P<not>not )?be approved$/
     * @param string $not "not " or empty
     * @return void
     */
    public function removing_version_1_legacy_data_should_be_approved(string $not = ''): void {
        global $DB;

        // Read the table, not get_config(): this process keeps its own static
        // copy of the plugin configuration, which the web request that just
        // recorded the approval cannot purge.
        $approved = $DB->record_exists('config_plugins', [
            'plugin' => 'mod_elang',
            'name' => \mod_elang\local\migration\v1_decommissioner::APPROVAL_CONFIG,
        ]);
        if ($approved === ($not !== '')) {
            throw new ExpectationException('The removal is ' . ($approved ? '' : 'not ') . 'approved.', $this->getSession());
        }
        $left = array_keys(array_filter(\mod_elang\local\migration\v1_lifecycle::legacy_inventory()));
        if ($left !== ['elang_cues', 'elang_users', 'elang_help', 'elang_check', 'elang.options']) {
            throw new ExpectationException(
                'Legacy structures were removed outside the upgrade: ' . implode(', ', $left),
                $this->getSession()
            );
        }
    }

    /**
     * Open the site administration page of the version 1 migration.
     *
     * @Given /^I am on the elang version 1 migration page$/
     * @return void
     */
    public function i_am_on_the_elang_version_1_migration_page(): void {
        $this->execute('behat_general::i_visit', ['/mod/elang/admin_migrate_v1.php']);
    }

    /**
     * Check how many V1 migration tasks are queued.
     *
     * @Then /^(?P<count>\d+) elang version 1 migration tasks? should be queued$/
     * @param int $count The expected number
     * @return void
     */
    public function v1_migration_tasks_should_be_queued(int $count): void {
        $actual = count(\core\task\manager::get_adhoc_tasks(\mod_elang\task\migrate_v1_activities_task::class));
        if ($actual !== $count) {
            throw new ExpectationException("$actual migration tasks are queued, expected $count.", $this->getSession());
        }
    }
}
