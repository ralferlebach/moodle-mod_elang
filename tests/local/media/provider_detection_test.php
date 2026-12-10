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

namespace mod_elang\local\media;

/**
 * Only a usable provider link is recognised (#43, #49 AK2).
 *
 * Text that merely names a provider, or a provider link without a video id,
 * is not a provider medium: it is then judged as an ordinary URL.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\media\provider_registry
 */
final class provider_detection_test extends \basic_testcase {
    /**
     * Mentions without an id are not detected; links with one are.
     *
     * @return void
     */
    public function test_mentions_without_id(): void {
        $this->assertNull(provider_registry::detect('youtube'));
        $this->assertNull(provider_registry::detect('https://vimeo.com/'));
        $this->assertNull(provider_registry::detect('https://youtu.be/'));
        $this->assertSame(
            ['provider' => 'youtube', 'reference' => 'dQw4w9WgXcQ'],
            provider_registry::detect('https://youtu.be/dQw4w9WgXcQ')
        );
    }
}
