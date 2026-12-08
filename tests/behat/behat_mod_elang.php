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
 * Behat step definitions for mod_elang.
 *
 * Provides the steps the player scenarios need that Moodle core does not: since
 * there is no authoring UI yet, published exercise versions are created here
 * directly through the domain layer, and a gap is answered by driving the
 * player's own submit path.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_elang extends behat_base {
    /**
     * Publish a version with one cue and one gap for a named activity.
     *
     * @Given /^elang "(?P<name>[^"]*)" has version transcript "(?P<transcript>[^"]*)" gap "(?P<solution>[^"]*)"$/
     *
     * @param string $name The activity name
     * @param string $transcript The cue transcript, containing the solution text
     * @param string $solution The word that becomes the gap
     * @return void
     */
    public function elang_has_version(string $name, string $transcript, string $solution): void {
        $this->publish_elang_version($name, $transcript, $solution);
    }

    /**
     * Publish a further version for a named activity, mid-scenario.
     *
     * @When /^elang "(?P<name>[^"]*)" publishes transcript "(?P<transcript>[^"]*)" gap "(?P<solution>[^"]*)"$/
     *
     * @param string $name The activity name
     * @param string $transcript The cue transcript, containing the solution text
     * @param string $solution The word that becomes the gap
     * @return void
     */
    public function elang_publishes_version(string $name, string $transcript, string $solution): void {
        $this->publish_elang_version($name, $transcript, $solution);
    }

    /**
     * Answer a gap in the player by its accessible label and submit it the way
     * pressing Enter in the field does.
     *
     * @When /^I answer elang gap "(?P<label>[^"]*)" with "(?P<text>[^"]*)"$/
     *
     * @param string $label The gap input's accessible label, e.g. "Gap 1"
     * @param string $text The answer to type
     * @return void
     */
    public function i_answer_elang_gap(string $label, string $text): void {
        $label = addslashes($label);
        $text = addslashes($text);
        $js = <<<JS
(function() {
    var input = document.querySelector('input[aria-label="{$label}"]');
    if (!input) {
        throw new Error('elang gap not found: {$label}');
    }
    input.value = '{$text}';
    input.dispatchEvent(new Event('input', {bubbles: true}));
    input.dispatchEvent(new KeyboardEvent('keydown', {key: 'Enter', bubbles: true}));
})();
JS;
        $this->execute_script($js);
    }

    /**
     * Assert a gap input holds a given value, located by its accessible label.
     *
     * The gaps carry an aria-label rather than an associated <label>, which
     * Moodle's built-in "the field ... matches value" locator does not match,
     * so this reads the value directly by aria-label.
     *
     * @Then /^elang gap "(?P<label>[^"]*)" should contain "(?P<text>[^"]*)"$/
     *
     * @param string $label The gap input's accessible label, e.g. "Gap 1"
     * @param string $text The value the input is expected to hold
     * @return void
     */
    public function elang_gap_should_contain(string $label, string $text): void {
        $node = $this->find('css', 'input[aria-label="' . $label . '"]');
        $actual = (string) $node->getValue();
        if ($actual !== $text) {
            throw new ExpectationException(
                "The elang gap \"{$label}\" contains \"{$actual}\", expected \"{$text}\".",
                $this->getSession()
            );
        }
    }

    /**
     * Create a draft version with one cue and one gap for the named activity,
     * then publish it.
     *
     * @param string $name The activity name (elang.name)
     * @param string $transcript The cue transcript, which must contain $solution
     * @param string $solution The word within the transcript that becomes the gap
     * @return void
     */
    protected function publish_elang_version(string $name, string $transcript, string $solution): void {
        global $DB;

        $elang = $DB->get_record('elang', ['name' => $name], '*', MUST_EXIST);

        $charstart = mb_strpos($transcript, $solution, 0, 'UTF-8');
        if ($charstart === false) {
            throw new \coding_exception("Gap solution '{$solution}' is not present in transcript '{$transcript}'");
        }

        $manager = new \mod_elang\local\domain\version_manager();

        // Build on the draft that is already open rather than branching a new
        // one: create_draft() always branches from the published version and
        // ignores an open draft. A scenario that first gives the activity a
        // medium and then states a transcript would leave that medium behind
        // on an orphan draft, which get_or_create_draft() then hands back to
        // edit.php — empty and without a medium.
        $draft = $manager->get_or_create_draft((int) $elang->id);

        // A draft branched from the published version carries that version's
        // content so an author can build on it. For a test that states the whole
        // new transcript, that inherited content would linger alongside the cue
        // set below; remove it so the published version contains exactly this cue.
        $inheritedcueids = $DB->get_fieldset_select('elang_cue', 'id', 'versionid = ?', [$draft->id]);
        if (!empty($inheritedcueids)) {
            [$insql, $inparams] = $DB->get_in_or_equal($inheritedcueids);
            $inheritedgapids = $DB->get_fieldset_select('elang_gap', 'id', "cueid $insql", $inparams);
            if (!empty($inheritedgapids)) {
                [$gapinsql, $gapinparams] = $DB->get_in_or_equal($inheritedgapids);
                $DB->delete_records_select('elang_gaphint', "gapid $gapinsql", $gapinparams);
                $DB->delete_records_select('elang_gapanswer', "gapid $gapinsql", $gapinparams);
                $DB->delete_records_select('elang_gap', "id $gapinsql", $gapinparams);
            }
            $DB->delete_records('elang_cue', ['versionid' => $draft->id]);
        }

        $cue = (object) [
            'versionid' => $draft->id,
            'cuekey' => 'behat-cue-' . random_string(8),
            'sortorder' => 1,
            'starttime' => 0,
            'endtime' => 5000,
            'transcript' => $transcript,
            'transcriptformat' => FORMAT_PLAIN,
        ];
        $cue->id = $DB->insert_record('elang_cue', $cue);

        $gap = (object) [
            'cueid' => $cue->id,
            'gapkey' => 'behat-gap-' . random_string(8),
            'sortorder' => 1,
            'charstart' => $charstart,
            'charlength' => mb_strlen($solution, 'UTF-8'),
            'solution' => $solution,
            'gradingalgorithm' => \mod_elang\local\grading\answer_evaluator::ALGORITHM_EXACT,
        ];
        $gap->id = $DB->insert_record('elang_gap', $gap);

        $manager->publish((int) $draft->id);
    }

    /**
     * Give the named activity's draft version a medium, so the subtitle editor
     * opens rather than showing its "add a medium first" notice.
     *
     * A URL medium is used because it needs no stored file, and the editor only
     * asks whether the draft has a medium at all.
     *
     * @Given /^elang "(?P<name>[^"]*)" has a draft medium$/
     * @param string $name The activity name
     * @return void
     */
    public function elang_has_a_draft_medium(string $name): void {
        global $DB;

        $elang = $DB->get_record('elang', ['name' => $name], '*', MUST_EXIST);
        $draft = (new \mod_elang\local\domain\version_manager())->get_or_create_draft((int) $elang->id);

        $DB->set_field('elang_version', 'mediakind', 'url', ['id' => $draft->id]);
        $DB->set_field('elang_version', 'mediaurl', 'https://example.org/behat.mp4', ['id' => $draft->id]);
        $DB->set_field('elang_version', 'mediamime', 'video/mp4', ['id' => $draft->id]);
    }

    /**
     * Give an activity's current version a provider medium.
     *
     * @Given /^elang "(?P<name_string>(?:[^"]|\\")*)" has a youtube medium "(?P<ref_string>(?:[^"]|\\")*)"$/
     * @param string $name The activity name
     * @param string $reference The YouTube video id
     * @return void
     */
    public function elang_has_a_youtube_medium(string $name, string $reference): void {
        global $DB;

        $elang = $DB->get_record('elang', ['name' => $name], '*', MUST_EXIST);
        $versionid = (int) $elang->currentversionid;

        $DB->set_field('elang_version', 'mediakind', 'provider', ['id' => $versionid]);
        $DB->set_field('elang_version', 'mediaprovider', 'youtube', ['id' => $versionid]);
        $DB->set_field('elang_version', 'mediaproviderref', $reference, ['id' => $versionid]);
    }

    /**
     * Attach a media file to a named activity's current version, so a scenario
     * can assert the player's media pluginfile URL actually serves (the callback
     * mod_elang_pluginfile that once was missing).
     *
     * @Given /^elang "(?P<name>[^"]*)" has a media file "(?P<filename>[^"]*)"$/
     * @param string $name The activity name.
     * @param string $filename The media file name to create.
     * @return void
     */
    public function elang_has_a_media_file(string $name, string $filename): void {
        global $DB;

        $elang = $DB->get_record('elang', ['name' => $name], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('elang', $elang->id, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $versionid = (int) $elang->currentversionid;

        // The MIME type follows the extension the scenario asked for: an audio
        // medium has to be recognised as one, because that is what decides
        // whether an overlay caption can be drawn at all.
        $audio = ['mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'wav' => 'audio/wav'];
        $extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
        $mime = $audio[$extension] ?? 'video/mp4';

        $DB->set_field('elang_version', 'mediakind', 'file', ['id' => $versionid]);
        $DB->set_field('elang_version', 'mediamime', $mime, ['id' => $versionid]);

        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_elang',
            'filearea' => 'media',
            'itemid' => $versionid,
            'filepath' => '/',
            'filename' => $filename,
        ], 'behat-media-bytes');
    }

    /**
     * Record a finished attempt for a named user against a named activity's
     * published version: start the attempt, answer its single gap and finish it.
     * Lets a report scenario show real attempt data without driving the
     * JavaScript player.
     *
     * @Given /^elang "(?P<name>[^"]*)" has a finished attempt by "(?P<username>[^"]*)" answering "(?P<text>[^"]*)"$/
     *
     * @param string $name The activity name (elang.name)
     * @param string $username The username making the attempt
     * @param string $text The text to submit for the version's single gap
     * @return void
     */
    public function elang_has_a_finished_attempt(string $name, string $username, string $text): void {
        global $DB;

        $elang = $DB->get_record('elang', ['name' => $name], '*', MUST_EXIST);
        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);

        $manager = new \mod_elang\local\domain\version_manager();
        $version = $manager->get_published((int) $elang->id);
        if ($version === null) {
            throw new \coding_exception("elang '{$name}' has no published version to attempt.");
        }

        $cue = $DB->get_record('elang_cue', ['versionid' => $version->id], '*', MUST_EXIST);
        $gap = $DB->get_record('elang_gap', ['cueid' => $cue->id], '*', MUST_EXIST);

        $evaluator = new \mod_elang\local\grading\answer_evaluator(
            new \mod_elang\local\grading\script_handler_manager([])
        );
        $attempts = new \mod_elang\local\domain\attempt_manager($evaluator);

        $attempt = $attempts->start_attempt((int) $elang->id, (int) $user->id, (int) $version->id);
        $attempts->submit_response((int) $attempt->id, (int) $gap->id, $text);
        $attempts->finish_attempt((int) $attempt->id);
    }

    /**
     * Open the attempt report of a named activity with hand-written URL
     * parameters — the way someone editing the address bar would, which is the
     * point: the server must not trust what arrives there.
     *
     * Values may name objects instead of ids: "user:student2" becomes that
     * user's id, "group:G2" that group's id (by idnumber), and
     * "attempt:student2" the id of that user's latest attempt here.
     *
     * Example: I open the elang "Test elang" report with "fuser=user:student2&dataformat=csv"
     *
     * @When /^I open the elang "(?P<name>[^"]*)" report with "(?P<query>[^"]*)"$/
     *
     * @param string $name The activity name
     * @param string $query URL parameters, & separated
     * @return void
     */
    public function i_open_the_elang_report_with(string $name, string $query): void {
        global $DB;

        $elang = $DB->get_record('elang', ['name' => $name], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('elang', $elang->id, $elang->course, false, MUST_EXIST);

        $params = ['id' => $cm->id];
        parse_str($query, $given);
        foreach ($given as $key => $value) {
            if (preg_match('/^(user|group|attempt):(.+)$/', (string) $value, $m)) {
                switch ($m[1]) {
                    case 'user':
                        $value = $DB->get_field('user', 'id', ['username' => $m[2]], MUST_EXIST);
                        break;
                    case 'group':
                        $value = $DB->get_field('groups', 'id', ['idnumber' => $m[2], 'courseid' => $elang->course], MUST_EXIST);
                        break;
                    default:
                        $userid = $DB->get_field('user', 'id', ['username' => $m[2]], MUST_EXIST);
                        $where = ['elangid' => $elang->id, 'userid' => $userid];
                        $attempts = $DB->get_records('elang_attempt', $where, 'id DESC', 'id', 0, 1);
                        if (!$attempts) {
                            throw new \coding_exception("{$m[2]} has no attempt at elang '{$name}'.");
                        }
                        $value = reset($attempts)->id;
                }
            }
            $params[$key] = $value;
        }

        $url = new \moodle_url('/mod/elang/report.php', $params);
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
    }

    /**
     * Open the report with hand-written parameters and expect the server to
     * refuse with an error page that does not name the learner.
     *
     * The refusal is checked inside this step and the browser then moves on to
     * the dashboard: an error page left open would be reported by Behat's own
     * exception check as a failure of whatever step came next, although here
     * the error is the expected outcome.
     *
     * @When /^I open the elang "(?P<name>[^"]*)" report with "(?P<query>[^"]*)" and am refused without seeing "(?P<hidden>[^"]*)"$/
     *
     * @param string $name The activity name
     * @param string $query URL parameters, as for i_open_the_elang_report_with()
     * @param string $hidden Text that must not appear on the refusal page, such as a learner's name
     * @return void
     */
    public function i_open_the_elang_report_and_am_refused(string $name, string $query, string $hidden): void {
        $this->i_open_the_elang_report_with($name, $query);

        $text = $this->getSession()->getPage()->getText();
        $refused = get_string('nopermissions', 'error', get_string('report_heading', 'mod_elang'));
        if (strpos($text, $refused) === false && strpos($text, get_string('invalidrecord', 'error')) === false) {
            throw new ExpectationException("The report with \"{$query}\" was not refused.", $this->getSession());
        }
        if (stripos($text, $hidden) !== false) {
            throw new ExpectationException("The refusal page shows \"{$hidden}\".", $this->getSession());
        }

        $this->getSession()->visit($this->locate_path('/my/'));
    }

    /**
     * Check the text inside a spreadsheet the last response delivered.
     *
     * XLSX and ODS are ZIP archives: the names are in their XML parts, not in
     * the bytes on the wire, so a plain search of the response cannot see
     * them. This opens the archive and searches the parts that hold cell text
     * — xl/sharedStrings.xml and the worksheets for XLSX, content.xml for ODS.
     * A response that is not a spreadsheet fails the step rather than passing
     * an absence check by accident.
     *
     * @Then /^the elang report spreadsheet should(?P<not> not)? contain "(?P<text>[^"]*)"$/
     *
     * @param string $not " not" to assert absence
     * @param string $text The cell text to look for
     * @return void
     */
    public function the_elang_report_spreadsheet_should_contain(string $not, string $text): void {
        // The raw bytes from the HTTP client. The page content Mink offers has
        // been through an HTML parser, which a binary archive does not survive.
        $driver = $this->getSession()->getDriver();
        if (!method_exists($driver, 'getClient')) {
            throw new ExpectationException('This step needs the non-JavaScript (BrowserKit) driver.', $this->getSession());
        }
        $body = $driver->getClient()->getInternalResponse()->getContent();
        $file = make_request_directory() . '/report.zip';
        file_put_contents($file, $body);

        $zip = new \ZipArchive();
        if ($zip->open($file) !== true) {
            throw new ExpectationException('The response is not a spreadsheet (no ZIP archive).', $this->getSession());
        }
        $cells = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name === 'content.xml' || $name === 'xl/sharedStrings.xml' || strpos($name, 'xl/worksheets/') === 0) {
                $cells .= ' ' . html_entity_decode(strip_tags((string) $zip->getFromIndex($i)), ENT_QUOTES | ENT_XML1);
            }
        }
        $zip->close();
        if (trim($cells) === '') {
            throw new ExpectationException('The archive holds no spreadsheet cell text.', $this->getSession());
        }

        $found = strpos($cells, $text) !== false;
        if ($not === '' && !$found) {
            throw new ExpectationException("\"{$text}\" is not in the spreadsheet.", $this->getSession());
        }
        if ($not !== '' && $found) {
            throw new ExpectationException("\"{$text}\" is in the spreadsheet.", $this->getSession());
        }
    }

    /**
     * Check the raw body of the last response — for an export, the file as
     * downloaded, byte for byte, not a rendering of it.
     *
     * @Then /^the elang report response should(?P<not> not)? contain "(?P<text>[^"]*)"$/
     *
     * @param string $not " not" to assert absence
     * @param string $text The text to look for
     * @return void
     */
    public function the_elang_report_response_should_contain(string $not, string $text): void {
        $body = $this->getSession()->getPage()->getContent();
        $found = strpos($body, $text) !== false;
        if ($not === '' && !$found) {
            throw new ExpectationException("\"{$text}\" is not in the response.", $this->getSession());
        }
        if ($not !== '' && $found) {
            throw new ExpectationException("\"{$text}\" is in the response.", $this->getSession());
        }
    }
}
