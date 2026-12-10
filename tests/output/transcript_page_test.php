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
 * The transcript export page describes exactly what was granted (#49 AK2, #39).
 *
 * A card exists only for a product the caller was allowed (worksheet and
 * solution are decided by elang_can_export_*()); the solution link always
 * carries solution=1 and the worksheet link never does, so the masked and
 * the unmasked product cannot be swapped by the page; and the audience badge
 * names the release rule actually in force, including the narrowed
 * "after the last attempt" of #39.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\output\transcript_page
 */
final class transcript_page_test extends \advanced_testcase {
    /**
     * Export a page.
     *
     * @param bool $worksheet Worksheet granted
     * @param bool $solution Solution granted
     * @param string $audience The solution audience
     * @param bool $haspublished Whether a published version exists
     * @return array
     */
    private static function export(bool $worksheet, bool $solution, string $audience, bool $haspublished): array {
        global $PAGE;
        return (new transcript_page(17, $worksheet, $solution, $audience, $haspublished))
            ->export_for_template($PAGE->get_renderer('core'));
    }

    /**
     * Both products: worksheet first, PDF as the primary link, three further
     * formats behind the menu; only the solution's links ask for the solution.
     *
     * @return void
     */
    public function test_both_cards_and_their_links(): void {
        $this->resetAfterTest();
        $data = self::export(true, true, 'always', true);

        $this->assertTrue($data['hascards']);
        $this->assertTrue($data['haspublished']);
        $this->assertSame(['worksheet', 'solution'], array_column($data['cards'], 'key'));
        [$worksheet, $solution] = $data['cards'];

        $this->assertStringContainsString('format=pdf', $worksheet['primaryurl']);
        $this->assertStringNotContainsString('solution', $worksheet['primaryurl']);
        $this->assertFalse($worksheet['hasaudience']);
        $this->assertSame(['docx', 'odt', 'txt'], array_column($worksheet['formats'], 'format'));
        foreach ($worksheet['formats'] as $format) {
            $this->assertStringNotContainsString('solution', $format['url']);
            $this->assertStringContainsString('id=17', $format['url']);
        }

        $this->assertStringContainsString('solution=1', $solution['primaryurl']);
        $this->assertTrue($solution['hasaudience']);
        foreach ($solution['formats'] as $format) {
            $this->assertStringContainsString('solution=1', $format['url']);
        }
        $this->assertSame(get_string('export_audiencealways', 'mod_elang'), $solution['audience']);
    }

    /**
     * Without any grant no card is described; without a published version
     * the page says there is nothing to export.
     *
     * @return void
     */
    public function test_no_grant_no_card(): void {
        $this->resetAfterTest();
        $data = self::export(false, false, 'never', false);

        $this->assertFalse($data['hascards']);
        $this->assertSame([], $data['cards']);
        $this->assertFalse($data['haspublished']);
        $this->assertSame(get_string('export_nocontent', 'mod_elang'), $data['nocontent']);

        $only = self::export(false, true, 'never', true);
        $this->assertSame(['solution'], array_column($only['cards'], 'key'));
    }

    /**
     * The badge names the rule in force for every audience.
     *
     * @dataProvider audience_provider
     * @param string $audience The audience passed to the page
     * @param string $stringkey The expected badge
     * @return void
     */
    public function test_the_audience_badge(string $audience, string $stringkey): void {
        $this->resetAfterTest();
        $solution = self::export(false, true, $audience, true)['cards'][0];
        $this->assertSame(get_string($stringkey, 'mod_elang'), $solution['audience']);
    }

    /**
     * Audiences and their badges.
     *
     * @return array
     */
    public static function audience_provider(): array {
        return [
            'always' => ['always', 'export_audiencealways'],
            'after a finished attempt' => ['aftersubmission', 'export_audienceaftersubmission'],
            'after the last attempt' => ['afterlastattempt', 'export_audienceafterlastattempt'],
            'never: staff only' => ['never', 'export_audiencestaff'],
        ];
    }

    /**
     * audience() narrows aftersubmission to afterlastattempt only with the
     * final release; every other setting is passed on unchanged, a missing
     * one is "never".
     *
     * @return void
     */
    public function test_audience_of_an_activity(): void {
        $this->assertSame('afterlastattempt', transcript_page::audience((object) [
            'solutionavailability' => 'aftersubmission', 'solutionrelease' => 'final',
        ]));
        $this->assertSame('aftersubmission', transcript_page::audience((object) [
            'solutionavailability' => 'aftersubmission', 'solutionrelease' => 'finished',
        ]));
        $this->assertSame('aftersubmission', transcript_page::audience((object) ['solutionavailability' => 'aftersubmission']));
        $this->assertSame('always', transcript_page::audience((object) [
            'solutionavailability' => 'always', 'solutionrelease' => 'final',
        ]));
        $this->assertSame('never', transcript_page::audience((object) []));
    }
}
