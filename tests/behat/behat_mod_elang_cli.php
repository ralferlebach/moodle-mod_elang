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
 * Behat step definitions that run the plugin's command-line scripts (cli/).
 *
 * Each script runs as its own PHP process, exactly as an administrator starts
 * it, against the acceptance test site: Moodle's BEHAT_CLI environment
 * variable points a CLI script at the Behat site instead of the real one
 * (behat_is_test_site()). Exit status and output are kept for the assertion
 * steps; what the script recorded is checked with the ordinary steps that read
 * the database (behat_mod_elang_v1).
 *
 * In a coverage run (ELANG_COVERAGE_DIR set in Behat's environment, see
 * docs/dev/coverage.md) the child process is started with
 * tests/coverage/prepend.php and ELANG_COVERAGE_CLI=1 through
 * tests/coverage/cli_launcher.php, so the lines and branches the script runs
 * are measured like those of a page request.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_elang_cli extends behat_base {
    /** @var array|null Exit status and output of the last script run. */
    private $lastrun = null;

    /**
     * Run a command-line script of the plugin with the given options.
     *
     * @When /^I run the elang command line script "(?P<script>[a-z0-9_]+\.php)" with "(?P<options>[^"]*)"$/
     * @param string $script The script below mod/elang/cli/
     * @param string $options Space-separated options, e.g. "--execute --blocksize=5"
     * @return void
     */
    public function i_run_the_elang_cli_script(string $script, string $options): void {
        $this->run_script($script, $options, null);
    }

    /**
     * Run a command-line script and type an answer at its prompt.
     *
     * @When /^I run the elang command line script "([a-z0-9_]+\.php)" with "([^"]*)" answering "([^"]*)"$/
     * @param string $script The script below mod/elang/cli/
     * @param string $options Space-separated options
     * @param string $answer What is typed at the confirmation prompt
     * @return void
     */
    public function i_run_the_elang_cli_script_answering(string $script, string $options, string $answer): void {
        $this->run_script($script, $options, $answer);
    }

    /**
     * Check the exit status of the last script run.
     *
     * @Then /^the elang command line script should exit with status (?P<status>\d+)$/
     * @param int $status The expected exit status
     * @return void
     */
    public function the_elang_cli_script_should_exit_with(int $status): void {
        $run = $this->last_run();
        if ($run['status'] !== $status) {
            throw new ExpectationException(
                "The script exited with {$run['status']}, expected {$status}. Output:\n{$run['output']}",
                $this->getSession()
            );
        }
    }

    /**
     * Check the output (standard output and error together) of the last script run.
     *
     * @Then /^the elang command line output should(?P<not> not)? contain "(?P<text>[^"]*)"$/
     * @param string $not " not" to assert absence
     * @param string $text The text to look for
     * @return void
     */
    public function the_elang_cli_output_should_contain(string $not, string $text): void {
        $run = $this->last_run();
        $found = strpos($run['output'], $text) !== false;
        if ($not === '' && !$found) {
            throw new ExpectationException("\"{$text}\" is not in the output:\n{$run['output']}", $this->getSession());
        }
        if ($not !== '' && $found) {
            throw new ExpectationException("\"{$text}\" is in the output:\n{$run['output']}", $this->getSession());
        }
    }

    /**
     * Start the script and wait for it.
     *
     * @param string $script The script below mod/elang/cli/
     * @param string $options Space-separated options
     * @param string|null $answer Typed at the prompt, or nothing
     * @return void
     */
    private function run_script(string $script, string $options, ?string $answer): void {
        global $CFG;

        $path = $CFG->dirroot . '/mod/elang/cli/' . $script;
        if (!is_file($path)) {
            throw new \coding_exception("No such script: cli/$script");
        }
        $command = [PHP_BINARY];
        $env = getenv();
        // Run against the acceptance test site, never the real one.
        $env['BEHAT_CLI'] = '1';
        if (getenv('ELANG_COVERAGE_DIR')) {
            // Coverage run: measured like a page request, and started through
            // the launcher so that its branches are measured too
            // (tests/coverage/cli_launcher.php explains why). CI names the
            // recorder in php.ini; a local run may not.
            $prepend = ini_get('auto_prepend_file') ?: $CFG->dirroot . '/mod/elang/tests/coverage/prepend.php';
            $env['ELANG_COVERAGE_CLI'] = '1';
            array_push(
                $command,
                '-d',
                'auto_prepend_file=' . $prepend,
                '-d',
                'pcov.enabled=1',
                '-d',
                'pcov.directory=' . $CFG->dirroot . '/mod/elang',
                dirname($prepend) . '/cli_launcher.php'
            );
        }
        $command[] = $path;
        foreach (preg_split('/\s+/', trim($options), -1, PREG_SPLIT_NO_EMPTY) as $option) {
            $command[] = $option;
        }

        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $CFG->dirroot, $env);
        if (!is_resource($process)) {
            throw new \coding_exception("Could not start cli/$script");
        }
        if ($answer !== null) {
            fwrite($pipes[0], $answer . "\n");
        }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->lastrun = ['status' => proc_close($process), 'output' => $output];
    }

    /**
     * The last run, or a failure when there was none.
     *
     * @return array With 'status' and 'output'
     */
    private function last_run(): array {
        if ($this->lastrun === null) {
            throw new ExpectationException('No command line script was run.', $this->getSession());
        }
        return $this->lastrun;
    }
}
