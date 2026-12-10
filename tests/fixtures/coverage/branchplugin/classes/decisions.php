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

namespace mod_elang\fixtures\coverage;

/**
 * Known decisions for tests/coverage_instrumentation_test.php (#49 AK1).
 *
 * Every method holds one kind of decision the branch instrumentation
 * (tests/coverage/branches.php) counts. The test instruments this
 * directory as if it were a plugin, calls the methods with chosen inputs
 * and compares the reported outcomes with counts worked out by hand. Line
 * numbers matter to the test: add new methods at the end.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class decisions {
    /**
     * && as a value: one decision, right operand evaluated or short-circuited.
     *
     * @param bool $a
     * @param bool $b
     * @return bool
     */
    public static function both(bool $a, bool $b): bool {
        return $a && $b;
    }

    /**
     * || inside an if: the if (true/false) and the || (evaluated/skipped).
     *
     * @param bool $a
     * @param bool $b
     * @return string
     */
    public static function either(bool $a, bool $b): string {
        if ($a || $b) {
            return 'yes';
        }
        return 'no';
    }

    /**
     * A chain: ($a && $b) || $c, two operators, each with its own outcomes.
     *
     * @param bool $a
     * @param bool $b
     * @param bool $c
     * @return bool
     */
    public static function chain(bool $a, bool $b, bool $c): bool {
        return $a && $b || $c;
    }

    /**
     * ?? : left used or right used.
     *
     * @param int|null $value
     * @return int
     */
    public static function fallback(?int $value): int {
        return $value ?? -1;
    }

    /**
     * Nested ternaries and the short ternary ?:.
     *
     * @param int $value
     * @param string $label
     * @return string
     */
    public static function sign(int $value, string $label): string {
        $name = $label ?: 'value';
        return $name . ' ' . ($value > 0 ? 'positive' : ($value < 0 ? 'negative' : 'zero'));
    }

    /**
     * match: one outcome per arm, the default arm included.
     *
     * @param int $value
     * @return string
     */
    public static function size(int $value): string {
        return match ($value) {
            1 => 'one',
            2, 3 => 'few',
            default => 'many',
        };
    }

    /**
     * Early return: the guard is an if; the return itself is no decision.
     *
     * @param int[] $values
     * @return int
     */
    public static function total(array $values): int {
        if ($values === []) {
            return 0;
        }
        $sum = 0;
        foreach ($values as $value) {
            $sum += $value;
        }
        return $sum;
    }

    /**
     * switch (cases with statements) and catch.
     *
     * @param string $kind
     * @return string
     */
    public static function handle(string $kind): string {
        try {
            switch ($kind) {
                case 'fail':
                    throw new \RuntimeException('fail');
                case 'ok':
                    return 'done';
                default:
                    return 'other';
            }
        } catch (\RuntimeException $e) {
            return 'caught';
        }
    }
}
