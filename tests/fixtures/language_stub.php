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
 * Makes a language selectable on a test site without downloading its pack.
 *
 * Moodle offers a language once $CFG->dataroot/lang/<code>/langconfig.php
 * names it. The browser tests of #46/#53 need the plugin's own German, Arabic,
 * Persian, Japanese and Chinese strings on screen, with the page direction
 * and lang attribute Moodle derives from that file — not Moodle core's
 * translation, which would need a network download from download.moodle.org
 * and would make the run depend on a live service. So only the langconfig is
 * written: core strings stay English (the parent language), the plugin's
 * strings come from mod/elang/lang/<code>/elang.php exactly as on a real site,
 * and the direction is the real one.
 *
 * A pack that is already installed is left untouched: on a site with the real
 * language pack the tests run against that.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class language_stub {
    /** @var array<string, array{0: string, 1: string, 2: string}> code => [name, direction, list separator] */
    public const LANGUAGES = [
        'de' => ['Deutsch', 'ltr', ';'],
        'ar' => ['عربي', 'rtl', '،'],
        'fa' => ['فارسی', 'rtl', '،'],
        'ja' => ['日本語', 'ltr', '、'],
        'zh_cn' => ['简体中文', 'ltr', '、'],
    ];

    /**
     * Make one of LANGUAGES available on this site.
     *
     * @param string $lang The language code
     * @return bool True if a stub was written, false if the language was already installed
     */
    public static function install(string $lang): bool {
        global $CFG;

        if (!isset(self::LANGUAGES[$lang])) {
            throw new \coding_exception("No language stub for '$lang'.");
        }
        $dir = $CFG->dataroot . '/lang/' . $lang;
        if (is_readable($dir . '/langconfig.php')) {
            return false;
        }
        [$name, $direction, $listsep] = self::LANGUAGES[$lang];
        check_dir_exists($dir);
        $values = [
            'thislanguage' => $name,
            'thisdirection' => $direction,
            'parentlanguage' => '',
            'listsep' => $listsep,
        ];
        $php = "<?php\n// Test stub written by mod_elang\\fixtures\\language_stub.\n";
        foreach ($values as $key => $value) {
            $php .= '$string[' . var_export($key, true) . '] = ' . var_export($value, true) . ";\n";
        }
        file_put_contents($dir . '/langconfig.php', $php);
        get_string_manager()->reset_caches(true);

        return true;
    }
}
