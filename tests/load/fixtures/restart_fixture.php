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

namespace mod_elang\load;

use mod_elang\local\domain\version_manager;
use mod_elang\local\grading\answer_evaluator;

/**
 * Shared set-up of the restart tests (#52): a graded activity with one
 * published gap, a learner, PHP's error log redirected to a file, and the
 * checks that no secret reached a log.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait restart_fixture {
    /** @var string A learner answer that must never reach a log. */
    protected static $secretanswer = 'Qv7-learner-private-answer';

    /** @var string The gap's solution; must never reach a log either. */
    protected static $solution = 'Kw3secretsolution';

    /** @var string Text the injected database trigger refuses. */
    protected static $poison = 'Zx9-injected-db-failure';

    /** @var \stdClass */
    protected $course;

    /** @var \stdClass */
    protected $student;

    /** @var \stdClass */
    protected $elang;

    /** @var version_manager */
    protected $versions;

    /** @var \stdClass The published version, with ->gap */
    protected $published;

    /** @var string|null PHP's error log during the test. */
    protected $errorlog = null;

    /** @var string|false The error log setting before the test. */
    protected $previouserrorlog = false;

    /**
     * Build the activity and redirect PHP's error log.
     *
     * @return void
     */
    protected function set_up_activity(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/elang/lib.php');
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $this->elang = $generator->create_instance([
            'course' => $this->course->id,
            'language' => 'fr',
            'grade' => 100,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionfinishattempt' => 1,
        ]);
        $this->versions = new version_manager();
        $draft = $this->versions->create_draft($this->elang->id);
        $cue = $generator->create_cue(['versionid' => $draft->id, 'transcript' => 'Le mot ' . self::$solution . ' ici']);
        $gap = $generator->create_gap([
            'cueid' => $cue->id,
            'solution' => self::$solution,
            'charstart' => 7,
            'charlength' => strlen(self::$solution),
            'gradingalgorithm' => answer_evaluator::ALGORITHM_EXACT,
        ]);
        $this->published = $this->versions->publish($draft->id);
        $this->published->gap = $gap;

        // Everything PHP would log goes to a file the test reads.
        $this->errorlog = make_request_directory() . '/php-error.log';
        $this->previouserrorlog = ini_get('error_log');
        ini_set('error_log', $this->errorlog);
    }

    /**
     * Put PHP's error log back.
     *
     * @return void
     */
    protected function tear_down_activity(): void {
        ini_set('error_log', (string) $this->previouserrorlog);
    }

    /**
     * Assert that no secret reached PHP's error log or the given text.
     *
     * @param string $text Further output to check
     * @return void
     */
    protected function assert_no_secret(string $text = ''): void {
        $logged = $text . (is_readable((string) $this->errorlog) ? (string) file_get_contents($this->errorlog) : '');
        foreach ([self::$secretanswer, self::$solution, self::$poison] as $secret) {
            $this->assertStringNotContainsString($secret, $logged);
        }
    }
}
