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

namespace mod_elang\fixtures;

/**
 * The common start of the decommission guard and format-1 tests: a real
 * activity of V1 origin with content and a learner, migrated, verified and
 * signed off, with the schema restored after each test.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait v1_migrated_activity_setup {
    /** @var \stdClass */
    private $elang;

    /**
     * Load the V1 fixtures.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/v1_legacy_schema.php');
        require_once(__DIR__ . '/v1_decommission_fixture.php');
        parent::setUpBeforeClass();
    }

    /**
     * A real activity of V1 origin with content and a learner, migrated,
     * verified and signed off.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Real transactions, locks and DDL; the reset must not depend on
        // rolling back an enclosing transaction.
        $this->preventResetByRollback();
        $this->setAdminUser();
        [, , $this->elang] = v1_decommission_fixture::migrated_activity_with_learner($this->getDataGenerator());
    }

    /**
     * Restore the schema the tests changed.
     *
     * @return void
     */
    protected function tearDown(): void {
        \mod_elang\local\migration\v1_lifecycle::$onlock = null;
        v1_decommission_fixture::restore_schema();
        parent::tearDown();
    }

    /**
     * Record steps as done, as a removal under way has them.
     *
     * @param string[] $steps The steps
     * @return void
     */
    private function progress(array $steps): void {
        set_config(\mod_elang\local\migration\v1_decommissioner::PROGRESS_CONFIG, json_encode($steps), 'mod_elang');
    }
}
