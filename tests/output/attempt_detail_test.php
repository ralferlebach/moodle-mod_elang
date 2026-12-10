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

namespace mod_elang\output;

/**
 * The teacher's view of one attempt (#49 AK2; #47 AK4: learner text is untrusted).
 *
 * Gaps are grouped under their cue, every result state gets its icon and
 * accessible label (an unknown state falls back to "no answer", never to an
 * empty cell), an unfinished attempt shows no finish time, and a learner's
 * response — free text typed by the learner — reaches the page only escaped.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\output\attempt_detail
 */
final class attempt_detail_test extends \advanced_testcase {
    /**
     * A gap row as attempt_report::detail() returns it.
     *
     * @param string $transcript
     * @param string $state
     * @param string $response
     * @param int $hintlevel
     * @return array
     */
    private static function gap(string $transcript, string $state, string $response, int $hintlevel = 0): array {
        return ['transcript' => $transcript, 'resultstate' => $state, 'solution' => 'chat', 'responsetext' => $response,
            'tries' => 2, 'hintlevel' => $hintlevel, 'score' => 0.5];
    }

    /**
     * Grouping, icons, open cues, figures and the unfinished attempt.
     *
     * @return void
     */
    public function test_export_groups_and_labels(): void {
        global $PAGE;
        $this->resetAfterTest();
        $attempt = ['totalgaps' => 4, 'answeredgaps' => 3, 'correctgaps' => 2, 'exactgaps' => 1, 'hintedgaps' => 1,
            'state' => 'inprogress', 'score' => 0.5, 'timestart' => 1700000000, 'timefinish' => 0];
        $gaps = [
            self::gap('Le chat dort.', 'exact', 'chat'),
            self::gap('Le chat dort.', 'wordrecognized', 'Chat', 1),
            self::gap('Il pleut.', 'incorrect', 'pluie'),
            self::gap('Il neige.', '', ''),
            self::gap('Il neige.', 'weird-state', ''),
        ];
        $data = (new attempt_detail($attempt, $gaps, 'Ada Lovelace', 42))->export_for_template($PAGE->get_renderer('core'));

        $this->assertSame('Ada Lovelace', $data['fullname']);
        $this->assertSame('—', $data['finished'], 'an unfinished attempt has no finish time');
        $this->assertSame('badge-warning bg-warning text-dark', $data['stateclass']);
        $this->assertSame('3 / 4', $data['figures'][0]['value']);
        $this->assertSame(['2', '1', '1'], array_column(array_slice($data['figures'], 1), 'value'));
        $this->assertCount(3, $data['cues'], 'consecutive gaps of one cue are grouped');
        $this->assertCount(2, $data['cues'][0]['gaps']);
        $this->assertFalse($data['cues'][0]['hasopen'], 'all gaps of the first cue matched');
        $this->assertTrue($data['cues'][1]['hasopen'], 'an incorrect gap leaves the cue open');
        $this->assertTrue($data['cues'][2]['hasopen'], 'an unanswered gap leaves the cue open');
        $this->assertSame('fa-check', $data['cues'][0]['gaps'][0]['icon']);
        $this->assertSame('fa-exclamation-triangle', $data['cues'][0]['gaps'][1]['icon']);
        $this->assertTrue($data['cues'][0]['gaps'][1]['usedhint']);
        $this->assertSame('fa-times', $data['cues'][1]['gaps'][0]['icon']);
        $this->assertSame('fa-minus', $data['cues'][2]['gaps'][0]['icon']);
        $this->assertSame('fa-minus', $data['cues'][2]['gaps'][1]['icon'], 'an unknown state reads as no answer');
        $this->assertSame(get_string('report_result_empty', 'mod_elang'), $data['cues'][2]['gaps'][1]['resultlabel']);
        $this->assertFalse($data['cues'][2]['gaps'][0]['hasresponse']);
        $this->assertTrue($data['hascues']);
        $this->assertStringContainsString('/mod/elang/report.php?id=42', $data['backurl']);
    }

    /**
     * A finished attempt shows its finish time; one without gaps says so; an unknown state gets the neutral badge.
     *
     * @return void
     */
    public function test_finished_empty_and_unknown_state(): void {
        global $PAGE;
        $this->resetAfterTest();
        $attempt = ['totalgaps' => 0, 'answeredgaps' => 0, 'correctgaps' => 0, 'exactgaps' => 0, 'hintedgaps' => 0,
            'state' => 'finished', 'score' => 0, 'timestart' => 1700000000, 'timefinish' => 1700000600];
        $data = (new attempt_detail($attempt, [], 'B', 1))->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame(userdate(1700000600), $data['finished']);
        $this->assertSame('badge-success bg-success', $data['stateclass']);
        $this->assertFalse($data['hascues']);
        $this->assertSame([], $data['cues']);

        $attempt['state'] = 'abandoned';
        $data = (new attempt_detail($attempt, [], 'B', 1))->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame('badge-secondary bg-secondary', $data['stateclass']);
    }

    /**
     * Learner text and names reach the rendered page escaped.
     *
     * @return void
     */
    public function test_learner_text_is_escaped_when_rendered(): void {
        global $OUTPUT, $PAGE;
        $this->resetAfterTest();
        $attempt = ['totalgaps' => 1, 'answeredgaps' => 1, 'correctgaps' => 0, 'exactgaps' => 0, 'hintedgaps' => 0,
            'state' => 'finished', 'score' => 0, 'timestart' => 1, 'timefinish' => 2];
        $gaps = [self::gap('<b>cue</b>', 'incorrect', '<img src=x onerror=alert(1)>')];
        $detail = new attempt_detail($attempt, $gaps, '<script>alert(2)</script>', 1);
        $context = $detail->export_for_template($PAGE->get_renderer('core'));
        $html = $OUTPUT->render_from_template('mod_elang/attempt_detail', $context);

        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('<script>alert(2)', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
    }
}
