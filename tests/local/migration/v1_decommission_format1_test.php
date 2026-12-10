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

/**
 * Carrying a format-1 approval (2026120804) over to the manifest format of
 * 2026120805 (#37 AK3): an approval without an activities entry, and the
 * decision taken again under the lifecycle lock when another process
 * finished the removal or carried the approval over while this one waited.
 *
 * Split from v1_decommission_guards_test (same fixture and set-up).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_decommissioner
 * @covers     \mod_elang\local\migration\v1_decommission_journal
 * @covers     \mod_elang\local\migration\v1_manifest
 */
final class v1_decommission_format1_test extends \advanced_testcase {
    /** @var \stdClass */
    private $elang;

    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        require_once(__DIR__ . '/../../fixtures/v1_decommission_fixture.php');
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

    protected function tearDown(): void {
        v1_lifecycle::$onlock = null;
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
        set_config(v1_decommissioner::PROGRESS_CONFIG, json_encode($steps), 'mod_elang');
    }

    /**
     * Store an approval as it is.
     *
     * @param \stdClass $approval The approval
     * @return void
     */
    private function store(\stdClass $approval): void {
        set_config(v1_decommissioner::APPROVAL_CONFIG, json_encode($approval), 'mod_elang');
    }

    /**
     * An approval of the current format without an activities entry does not
     * match the activities.
     *
     * @return void
     */
    public function test_an_approval_without_its_activities_entry_differs(): void {
        $approval = v1_decommissioner::approve(2);
        $this->assertSame([], v1_manifest::differences($approval));

        unset($approval->manifest->activities);
        $this->assertSame(['activities'], v1_manifest::differences($approval));
    }

    /**
     * Turn the recorded approval into a format-1 approval (2026120804) of a
     * removal under way.
     *
     * @return \stdClass The stored approval
     */
    private function format1_approval_under_way(): \stdClass {
        v1_decommissioner::approve(2);
        $this->progress(['elang_check']);
        $approval = v1_decommissioner::approval();
        unset($approval->format);
        $approval->manifest->activities = v1_manifest::activities_digest_format1();
        $this->store($approval);

        return $approval;
    }

    /**
     * A format-1 approval without an activities entry matches no activities
     * and is not carried over.
     *
     * @return void
     */
    public function test_a_format1_approval_without_activities_is_not_carried_over(): void {
        $approval = $this->format1_approval_under_way();
        unset($approval->manifest->activities);
        $this->store($approval);

        $this->assertFalse(v1_decommissioner::adopt_format1_approval());
        $this->assertEquals($approval, v1_decommissioner::approval(), 'left as it was');
    }

    /**
     * What another process may have done while this one waited for the
     * lifecycle lock before carrying a format-1 approval over.
     *
     * @return array
     */
    public static function changes_while_waiting(): array {
        return [
            'the removal finished' => ['finished'],
            'the approval was carried over already' => ['adopted'],
        ];
    }

    /**
     * The decision to carry a format-1 approval over is taken again under the
     * lock: if another process finished the removal or carried the approval
     * over while this one waited, nothing is written.
     *
     * @dataProvider changes_while_waiting
     * @param string $change What happened while waiting
     * @return void
     */
    public function test_carrying_a_format1_approval_over_is_decided_again_under_the_lock(string $change): void {
        $this->format1_approval_under_way();
        $adopted = null;
        v1_lifecycle::$onlock = function (bool $held) use ($change, &$adopted): void {
            if (!$held || $adopted !== null) {
                return;
            }
            if ($change === 'finished') {
                v1_decommission_journal::finish();
                $adopted = false;
                return;
            }
            $approval = v1_decommissioner::approval();
            $approval->format = v1_manifest::FORMAT;
            $approval->manifest->activities = v1_manifest::activities_digest();
            $this->store($approval);
            $adopted = $approval;
        };

        $this->assertFalse(v1_decommissioner::adopt_format1_approval());
        if ($change === 'finished') {
            $this->assertNull(v1_decommissioner::approval());
        } else {
            $this->assertEquals($adopted, v1_decommissioner::approval(), 'not written a second time');
        }
    }
}
