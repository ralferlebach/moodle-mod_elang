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

namespace mod_elang\local\migration;

use mod_elang\fixtures\v1_decommission_fixture;
use mod_elang\fixtures\v1_legacy_schema;

/**
 * Lifecycle lock, review digest and provenance at their edges (#36 AK3/AK5, #37).
 *
 * Every lifecycle step runs while the lock is held and releases it even when
 * the step fails; the review digest covers the version the migration made
 * and changes with it, and is defined without options column or legacy
 * tables; classification finds V1 rows by their legacy references alone
 * when the options column is gone, and the recorded migration version is
 * never replaced or invented.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_lifecycle
 * @covers     \mod_elang\local\migration\v1_classifier
 */
final class v1_lifecycle_edges_test extends \advanced_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        require_once(__DIR__ . '/../../fixtures/v1_decommission_fixture.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
    }

    protected function tearDown(): void {
        v1_lifecycle::$onlock = null;
        v1_decommission_fixture::restore_schema();
        parent::tearDown();
    }

    /**
     * The step runs between taking and releasing the lock, and the lock is
     * released when the step throws.
     *
     * @return void
     */
    public function test_steps_run_inside_the_lock(): void {
        $events = [];
        v1_lifecycle::$onlock = function (bool $held) use (&$events): void {
            $events[] = $held ? 'taken' : 'released';
        };

        $this->assertSame(42, v1_lifecycle::with_lock(function () use (&$events): int {
            $events[] = 'step';
            return 42;
        }));
        try {
            v1_lifecycle::with_lock(function (): void {
                throw new \moodle_exception('error_v1nolegacydata', 'mod_elang');
            });
            $this->fail('the failure was swallowed');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_v1nolegacydata', $e->errorcode);
        }

        $this->assertSame(['taken', 'step', 'released', 'taken', 'released'], $events);
        $this->assertTrue(v1_lifecycle::with_lock(fn() => true, 0), 'free again for the next step');
    }

    /**
     * The digest binds the migrated version: it changes when the version's
     * content hash changes; without a recorded version, options column or
     * legacy tables it is still defined and stable.
     *
     * @return void
     */
    public function test_the_digest_binds_the_migrated_version(): void {
        global $DB;
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
        (new v1_migrator())->migrate_activity(1);
        $versionid = (int) $DB->get_field('elang', 'v1versionid', ['id' => 1]);
        $this->assertGreaterThan(0, $versionid);

        $digest = v1_lifecycle::digest(1, []);
        $this->assertSame($digest, v1_lifecycle::digest(1, []));
        $DB->set_field('elang_version', 'contenthash', str_repeat('0', 64), ['id' => $versionid]);
        $this->assertNotSame($digest, v1_lifecycle::digest(1, []));

        $DB->set_field('elang', 'v1versionid', null, ['id' => 1]);
        v1_decommission_fixture::drop_options();
        v1_legacy_schema::drop_tables();
        $bare = v1_lifecycle::digest(1, []);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $bare);
        $this->assertSame($bare, v1_lifecycle::digest(1, []));
        $this->assertNotSame($bare, v1_lifecycle::digest(1, [v1_verifier::finding('verify_missingcue', 'x')]));
    }

    /**
     * Without the options column, V1 rows are found through the legacy rows
     * that refer to them; a recorded migration version is kept, and none is
     * invented for an activity without a published version.
     *
     * @return void
     */
    public function test_classification_without_options_and_recorded_versions(): void {
        global $DB;
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
        $DB->set_field('elang', 'v1state', null, ['id' => 1]);
        v1_decommission_fixture::drop_options();

        v1_classifier::classify();
        $this->assertSame(v1_lifecycle::STATE_PENDING, v1_lifecycle::state(1));

        $course = $this->getDataGenerator()->create_course();
        $elang = $this->getDataGenerator()->create_module('elang', ['course' => $course->id]);
        v1_classifier::record_migrated_version((int) $elang->id);
        $this->assertEmpty($DB->get_field('elang', 'v1versionid', ['id' => $elang->id]), 'nothing published, nothing recorded');

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $first = $generator->create_version(['elangid' => $elang->id, 'status' => 'archived']);
        $generator->create_version(['elangid' => $elang->id, 'status' => 'published']);
        v1_classifier::record_migrated_version((int) $elang->id);
        $this->assertSame((int) $first->id, (int) $DB->get_field('elang', 'v1versionid', ['id' => $elang->id]));
        $DB->set_field('elang', 'v1versionid', 777, ['id' => $elang->id]);
        v1_classifier::record_migrated_version((int) $elang->id);
        $this->assertSame(777, (int) $DB->get_field('elang', 'v1versionid', ['id' => $elang->id]), 'a recorded version is kept');
    }

    /**
     * A site installed as V2 — no options column, no legacy table — has no
     * V1 rows: classifying gives no activity a V1 state.
     *
     * @return void
     */
    public function test_a_site_installed_as_v2_classifies_nothing(): void {
        global $DB;
        v1_legacy_schema::drop_tables();
        v1_decommission_fixture::drop_options();
        $course = $this->getDataGenerator()->create_course();
        $elang = $this->getDataGenerator()->create_module('elang', ['course' => $course->id]);

        v1_classifier::classify();
        $this->assertSame(0, $DB->count_records_select('elang', 'v1state IS NOT NULL'));
        $this->assertNull(v1_lifecycle::state((int) $elang->id));
    }
}
