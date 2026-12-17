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

/**
 * The binding of an approval to its decision digest (#37 AK3): the digest is
 * the SHA-256 of exactly the stored manifest. The upgrade path through a
 * rewritten approval is in v1_decommission_residual_test.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_manifest
 */
final class v1_approval_binding_test extends \advanced_testcase {
    /**
     * The decision digest binds the stored manifest only as approve() wrote
     * it: a digest that is not a string or a manifest without a canonical
     * form is unbound — a difference "approval", never an error (#37 AK3).
     *
     * @return void
     */
    public function test_an_unreadable_decision_digest_or_manifest_is_unbound(): void {
        $manifest = (object) ['activities' => 'a'];
        $digest = hash('sha256', json_encode($manifest, JSON_THROW_ON_ERROR));
        $this->assertTrue(v1_manifest::approval_bound((object) ['digest' => $digest, 'manifest' => $manifest]));

        $this->assertFalse(v1_manifest::approval_bound((object) ['digest' => 123, 'manifest' => $manifest]));
        $this->assertFalse(v1_manifest::approval_bound((object) ['digest' => null, 'manifest' => $manifest]));
        $this->assertFalse(v1_manifest::approval_bound((object) ['manifest' => $manifest]));
        $broken = (object) ['activities' => "\xB1\x31"];
        $this->assertFalse(v1_manifest::approval_bound((object) ['digest' => $digest, 'manifest' => $broken]));
        $unbound = (object) ['digest' => 123, 'manifest' => $manifest];
        $this->assertContains('approval', v1_manifest::differences($unbound, 'elang_check'));
    }
}
