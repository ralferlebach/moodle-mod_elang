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
 * An activity with a published version of three gaps, for attempt tests.
 *
 * Gap 1 "chat" has hints at level 1 (penalty 0.1) and 2 (0.3); gap 2
 * "chien" has one hint (0.2) and the accepted variant "loup"; gap 3
 * "oiseau" has none. Loaded with require_once() by the attempt tests.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attempt_activity {
    /** @var \stdClass The elang record */
    public $elang;
    /** @var \stdClass The published version */
    public $version;
    /** @var \stdClass[] The three gaps */
    public $gaps = [];
    /** @var \stdClass[] Hints by "gap number:level" */
    public $hints = [];

    /**
     * Build the activity.
     *
     * @param \testing_data_generator $generator The data generator
     * @param int $courseid The course
     * @param mixed[] $settings Further activity settings
     */
    public function __construct(\testing_data_generator $generator, int $courseid, array $settings = []) {
        $elang = $generator->get_plugin_generator('mod_elang');
        $this->elang = $elang->create_instance(['course' => $courseid, 'language' => 'fr'] + $settings);
        $this->version = $elang->create_version(['elangid' => $this->elang->id, 'status' => 'published']);
        $cue = $elang->create_cue(['versionid' => $this->version->id]);
        foreach (['chat', 'chien', 'oiseau'] as $n => $solution) {
            $this->gaps[$n + 1] = $elang->create_gap(['cueid' => $cue->id, 'solution' => $solution]);
        }
        foreach (['1:1' => 0.1, '1:2' => 0.3, '2:1' => 0.2] as $key => $penalty) {
            [$gap, $level] = explode(':', $key);
            $this->hints[$key] = $elang->create_gaphint(['gapid' => $this->gaps[$gap]->id, 'level' => (int) $level,
                'hinttext' => "hint $key", 'penalty' => $penalty]);
        }
        $elang->create_gapanswer(['gapid' => $this->gaps[2]->id, 'answer' => 'loup', 'isregex' => 0]);
    }

    /**
     * The id of a gap.
     *
     * @param int $number 1 to 3
     * @return int
     */
    public function gap(int $number): int {
        return (int) $this->gaps[$number]->id;
    }

    /**
     * Publish another version of this activity with one gap.
     *
     * @param \testing_data_generator $generator The data generator
     * @return \stdClass The version
     */
    public function another_version(\testing_data_generator $generator): \stdClass {
        $elang = $generator->get_plugin_generator('mod_elang');
        $version = $elang->create_version(['elangid' => $this->elang->id, 'status' => 'published']);
        $elang->create_gap(['cueid' => $elang->create_cue(['versionid' => $version->id])->id, 'solution' => 'mer']);
        return $version;
    }
}
