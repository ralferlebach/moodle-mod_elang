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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps for the language tests of mod_elang (#46, #53).
 *
 * The assertions read the expected text from the language pack itself rather
 * than repeating it in the feature file: a scenario that hard-codes the German
 * wording tests a copy of the translation, and breaks on every native-review
 * correction. What is checked here is the property that matters — the page
 * shows the pack's text for the language it is in, and not another
 * language's.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_elang_i18n extends behat_base {
    /**
     * Make a language selectable on the test site (see language_stub).
     *
     * @Given /^the elang test language "(?P<lang>[a-z_]+)" is installed$/
     * @param string $lang The language code
     * @return void
     */
    public function the_elang_test_language_is_installed(string $lang): void {
        global $CFG;

        require_once($CFG->dirroot . '/mod/elang/tests/fixtures/language_stub.php');
        \mod_elang\fixtures\language_stub::install($lang);
    }

    /**
     * Open a page of this site in a given language, through Moodle's own
     * ?lang= switch, which sets the session language.
     *
     * @When /^I visit "(?P<url>[^"]*)" in language "(?P<lang>[a-z_]+)"$/
     * @param string $url A site-relative URL
     * @param string $lang The language code
     * @return void
     */
    public function i_visit_in_language(string $url, string $lang): void {
        $url = new moodle_url($url, ['lang' => $lang]);
        $this->execute('behat_general::i_visit', [$url->out_as_local_url(false)]);
    }

    /**
     * Check that the page shows a string of mod_elang in a given language.
     *
     * @Then /^I should see the "(?P<lang>[a-z_]+)" text of elang string "(?P<id>[a-z0-9_]+)"$/
     * @param string $lang The language code
     * @param string $id The string identifier
     * @return void
     */
    public function i_should_see_the_text_of_elang_string(string $lang, string $id): void {
        $this->assert_string_shown($lang, $id, 'body', true);
    }

    /**
     * Check that the page shows a string of mod_elang inside an element.
     *
     * @Then /^I should see the "(?P<lang>[a-z_]+)" text of elang string "(?P<id>[a-z0-9_]+)" in "(?P<css>[^"]+)"$/
     * @param string $lang The language code
     * @param string $id The string identifier
     * @param string $css A CSS selector of the element to look in
     * @return void
     */
    public function i_should_see_the_text_of_elang_string_in(string $lang, string $id, string $css): void {
        $this->assert_string_shown($lang, $id, $css, true);
    }

    /**
     * Check that the page does not show a string of mod_elang in a given language.
     *
     * @Then /^I should not see the "(?P<lang>[a-z_]+)" text of elang string "(?P<id>[a-z0-9_]+)"$/
     * @param string $lang The language code
     * @param string $id The string identifier
     * @return void
     */
    public function i_should_not_see_the_text_of_elang_string(string $lang, string $id): void {
        $this->assert_string_shown($lang, $id, 'body', false);
    }

    /**
     * Look for a string of the language pack on the page.
     *
     * A string with placeholders is matched by its literal parts, in order,
     * because the values that fill them are ids and counts the scenario does
     * not know. Parts of two characters or fewer are ignored, and at least one
     * part must remain, so a string made only of placeholders and punctuation
     * cannot pass by matching nothing.
     *
     * @param string $lang The language code
     * @param string $id The string identifier
     * @param string $css The element to look in
     * @param bool $expected Whether the text is expected
     * @return void
     */
    protected function assert_string_shown(string $lang, string $id, string $css, bool $expected): void {
        $text = get_string_manager()->get_string($id, 'mod_elang', null, $lang);
        $parts = array_values(array_filter(
            array_map('trim', preg_split('~\{\$a(?:->[a-z0-9_]+)?\}~', $text)),
            static fn($part) => core_text::strlen($part) > 2
        ));
        if ($parts === []) {
            throw new coding_exception("String '$id' has no literal part to look for.");
        }

        $container = $this->find('css', $css);
        $haystack = preg_replace('~\s+~u', ' ', $container->getText());
        $offset = 0;
        $found = true;
        foreach ($parts as $part) {
            $part = preg_replace('~\s+~u', ' ', $part);
            $position = core_text::strpos($haystack, $part, $offset);
            if ($position === false) {
                $found = false;
                break;
            }
            $offset = $position + core_text::strlen($part);
        }

        if ($found !== $expected) {
            throw new ExpectationException(
                "The \"$lang\" text of '$id' (" . implode(' … ', $parts) . ') was ' . ($found ? '' : 'not ') . "found in $css.",
                $this->getSession()
            );
        }
    }

    /**
     * Check the lang and dir attributes Moodle put on the html element.
     *
     * @Then /^the page should be in language "(?P<lang>[a-z\-]+)" with direction "(?P<dir>ltr|rtl)"$/
     * @param string $lang The expected lang attribute
     * @param string $dir The expected dir attribute
     * @return void
     */
    public function the_page_should_be_in_language(string $lang, string $dir): void {
        $html = $this->getSession()->getPage()->find('css', 'html');
        $actual = [$html->getAttribute('lang'), $html->getAttribute('dir')];
        if ($actual !== [$lang, $dir]) {
            throw new ExpectationException(
                "The page is in lang=\"{$actual[0]}\" dir=\"{$actual[1]}\", expected lang=\"$lang\" dir=\"$dir\".",
                $this->getSession()
            );
        }
    }
}
