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

namespace mod_elang\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\writer;

/**
 * Every place the plugin stores a person, read from the schema and the code,
 * is declared, exported and erased (#47 AK3).
 *
 * The rows are not a hand-written list of what the provider happens to cover:
 * they come from db/install.xml (every field that names a user) and from the
 * plugin settings the code writes. A new personal field fails here until the
 * provider declares it and this test knows how to fill it; a new setting fails
 * until it is classified as personal or not (docs/dev/privacy-matrix.md).
 *
 * Erasure is checked by scanning every personal field of every plugin table
 * for the erased person afterwards, not only the field the row filled: no
 * orphaned personal reference may remain anywhere.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\privacy\provider
 * @covers     \mod_elang\privacy\version1_data
 */
final class personal_data_inventory_test extends \core_privacy\tests\provider_testcase {
    /** @var string Field names that hold a user id. */
    private const PERSONAL_FIELD = '~^(?:[a-z]*userid|usermodified|[a-z]*approver[a-z]*|[a-z]+by|author[a-z]*)$~';

    /**
     * Plugin settings the code writes (set_config with mod_elang) and the
     * administration settings, and whether each holds a person.
     */
    private const SETTINGS = [
        'v1decommissionapproval' => 'personal',
        'v1decommissioned' => 'none',
        'v1decommissionprogress' => 'none',
        'v1decommissionintent' => 'none',
        'v1locktimeout' => 'none',
        'allowedlanguages' => 'none',
        'providerconsent' => 'none',
    ];

    /**
     * The personal fields of the schema.
     *
     * @return array Row name => [table, field]
     */
    private static function personal_fields(): array {
        $schema = file_get_contents(dirname(__DIR__, 2) . '/db/install.xml');
        $fields = [];
        preg_match_all('~<TABLE NAME="([a-z_]+)"(.*?)</TABLE>~s', $schema, $tables, PREG_SET_ORDER);
        foreach ($tables as [, $table, $body]) {
            preg_match_all('~<FIELD NAME="([a-z_]+)"~', $body, $names);
            foreach ($names[1] as $field) {
                if (preg_match(self::PERSONAL_FIELD, $field)) {
                    $fields["$table.$field"] = [$table, $field];
                }
            }
        }

        return $fields;
    }

    /**
     * Each personal field with each way of erasing.
     *
     * @return array Row name => [table, field, erasure]
     */
    public static function personal_field_provider(): array {
        $rows = [];
        foreach (self::personal_fields() as $name => [$table, $field]) {
            foreach (['user', 'users', 'all'] as $erasure) {
                $rows["$name $erasure"] = [$table, $field, $erasure];
            }
        }

        return $rows;
    }

    /**
     * The schema still names people, so the scan cannot pass by finding nothing.
     *
     * @return void
     */
    public function test_the_schema_names_people(): void {
        $this->assertGreaterThanOrEqual(3, count(self::personal_fields()));
    }

    /**
     * Put the person into exactly one personal field of a fresh activity.
     *
     * @param string $table The table
     * @param string $field The field
     * @param int $userid The person
     * @return \context_module The activity's context
     */
    private function fill(string $table, string $field, int $userid): \context_module {
        global $DB;

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $gen->enrol_user($userid, $course->id, 'student');
        /** @var \mod_elang_generator $generator */
        $generator = $gen->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id]);
        $author = $gen->create_user();
        $versions = new \mod_elang\local\domain\version_manager();
        $draft = $versions->create_draft((int) $elang->id, (int) $author->id);
        $cue = $generator->create_cue(['versionid' => $draft->id]);
        $gap = $generator->create_gap(['cueid' => $cue->id, 'solution' => 'chat']);
        $versions->publish((int) $draft->id, (int) $author->id);

        switch ("$table.$field") {
            case 'elang_attempt.userid':
                $attempts = \mod_elang\local\domain\attempt_manager::create();
                $attempt = $attempts->start_attempt((int) $elang->id, $userid, (int) $draft->id);
                $attempts->submit_response((int) $attempt->id, (int) $gap->id, 'chat');
                $attempts->finish_attempt((int) $attempt->id);
                break;
            case 'elang_version.usermodified':
                $DB->set_field('elang_version', 'usermodified', $userid, ['id' => $draft->id]);
                break;
            case 'elang.migrationapproveduserid':
                $DB->update_record('elang', (object) [
                    'id' => $elang->id, 'migrationapproveduserid' => $userid, 'migrationapprovedtime' => time(),
                ]);
                break;
            default:
                $this->fail("$table.$field names a person: teach this test to fill it and the provider to cover it");
        }

        return \context_module::instance((int) $elang->cmid);
    }

    /**
     * Where the person is still named in any personal field of any plugin table.
     *
     * @param int $userid The person
     * @return string[] table.field of every remaining reference
     */
    private function references(int $userid): array {
        global $DB;

        $found = [];
        foreach (self::personal_fields() as $name => [$table, $field]) {
            if ($DB->record_exists($table, [$field => $userid])) {
                $found[] = $name;
            }
        }

        return $found;
    }

    /**
     * Every personal field is declared in get_metadata(), found for the
     * person, exported, and erased by each erasure path, leaving no reference
     * in any personal field and leaving another person's data alone.
     *
     * @dataProvider personal_field_provider
     * @param string $table The table
     * @param string $field The field
     * @param string $erasure user, users or all
     * @return void
     */
    public function test_personal_field(string $table, string $field, string $erasure): void {
        $this->resetAfterTest();

        $declared = [];
        foreach (provider::get_metadata(new collection('mod_elang'))->get_collection() as $item) {
            if ($item instanceof \core_privacy\local\metadata\types\database_table) {
                $declared[$item->get_name()] = array_keys($item->get_privacy_fields());
            }
        }
        $this->assertArrayHasKey($table, $declared, "$table is not described in get_metadata()");
        $this->assertContains($field, $declared[$table], "$table.$field is not described in get_metadata()");

        $person = $this->getDataGenerator()->create_user();
        $bystander = $this->getDataGenerator()->create_user();
        $context = $this->fill($table, $field, (int) $person->id);
        $this->fill($table, $field, (int) $bystander->id);
        $this->assertContains("$table.$field", $this->references((int) $person->id));

        $contexts = provider::get_contexts_for_userid((int) $person->id)->get_contextids();
        $this->assertContains((int) $context->id, array_map('intval', $contexts));
        $this->export_context_data_for_user((int) $person->id, $context, 'mod_elang');
        $this->assertTrue(writer::with_context($context)->has_any_data(), "$table.$field is not exported");

        if ($erasure === 'user') {
            provider::delete_data_for_user(new approved_contextlist($person, 'mod_elang', [$context->id]));
        } else if ($erasure === 'users') {
            provider::delete_data_for_users(new approved_userlist($context, 'mod_elang', [(int) $person->id]));
        } else {
            provider::delete_data_for_all_users_in_context($context);
        }

        $this->assertSame([], $this->references((int) $person->id), "$erasure left a reference to the person");
        $this->assertContains("$table.$field", $this->references((int) $bystander->id), 'another activity lost its data');
    }

    /**
     * Every plugin setting the code writes or offers is classified, and the
     * only personal one is declared in get_metadata() (its export and erasure:
     * provider_test::test_the_decommission_approval_is_covered_in_the_system_context).
     *
     * @return void
     */
    public function test_every_plugin_setting_is_classified(): void {
        global $CFG;

        $root = $CFG->dirroot . '/mod/elang';
        $names = [];
        $sources = array_map('file_get_contents', $this->production_files($root));
        // Setting names behind a class constant: every constant with a plain name as its value.
        preg_match_all("~const ([A-Z_]+) = '([a-z0-9_]+)';~", implode("\n", $sources), $consts);
        $constants = array_combine($consts[1], $consts[2]);
        foreach ($sources as $source) {
            preg_match_all("~(?:set_config|get_config)\(\s*'mod_elang',\s*'([a-z0-9_]+)'~", $source, $direct);
            preg_match_all("~set_config\(\s*'([a-z0-9_]+)',[^;]*'mod_elang'\)~", $source, $written);
            preg_match_all("~admin_setting_[a-z]+\(\s*'mod_elang/([a-z0-9_]+)'~", $source, $admin);
            preg_match_all("~(?:set|get|unset)_config\(\s*(?:'mod_elang',\s*)?[a-z_0-9\\\\]+::([A-Z_]+)\b~", $source, $named);
            $names = array_merge($names, $direct[1], $written[1], $admin[1]);
            foreach ($named[1] as $constant) {
                $this->assertArrayHasKey($constant, $constants, "the setting name $constant is not a plain constant");
                $names[] = $constants[$constant];
            }
        }
        $names = array_unique($names);
        sort($names);
        $this->assertContains('v1decommissionapproval', $names);
        foreach ($names as $name) {
            $this->assertArrayHasKey(
                $name,
                self::SETTINGS,
                "mod_elang/$name is written or offered by the code: classify it here and in docs/dev/privacy-matrix.md"
            );
        }

        $tables = [];
        foreach (provider::get_metadata(new collection('mod_elang'))->get_collection() as $item) {
            $tables[] = $item->get_name();
        }
        $this->assertContains('config_plugins', $tables);
        $this->assertSame(['v1decommissionapproval'], array_keys(array_filter(self::SETTINGS, fn($c) => $c === 'personal')));
    }

    /**
     * A reconciliation queued for a learner whose data is then erased writes
     * nothing back for them when it runs: no attempt, no grade.
     *
     * @return void
     */
    public function test_a_queued_reconcile_after_erasure_restores_nothing(): void {
        global $DB;
        $this->resetAfterTest();

        $person = $this->getDataGenerator()->create_user();
        $context = $this->fill('elang_attempt', 'userid', (int) $person->id);
        $elangid = (int) get_coursemodule_from_id('elang', $context->instanceid)->instance;
        \mod_elang\task\reconcile_learner_task::queue($elangid, (int) $person->id);

        provider::delete_data_for_user(new approved_contextlist($person, 'mod_elang', [$context->id]));
        $this->runAdhocTasks(\mod_elang\task\reconcile_learner_task::class);

        $this->assertSame([], $this->references((int) $person->id));
        $graded = $DB->record_exists_sql(
            "SELECT 1
               FROM {grade_grades} gg
               JOIN {grade_items} gi ON gi.id = gg.itemid
              WHERE gi.itemmodule = 'elang' AND gi.iteminstance = :elangid AND gg.userid = :userid
                AND gg.rawgrade IS NOT NULL",
            ['elangid' => $elangid, 'userid' => $person->id]
        );
        $this->assertFalse($graded, 'the retry graded an erased learner again');
    }

    /**
     * The plugin's production PHP files (not tests, not tools).
     *
     * @param string $root The plugin root
     * @return string[]
     */
    private function production_files(string $root): array {
        $files = glob($root . '/*.php');
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/classes'));
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return array_merge($files, glob($root . '/db/*.php'), glob($root . '/cli/*.php'));
    }
}
