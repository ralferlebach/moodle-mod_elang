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

namespace mod_elang\local\migration;

/**
 * The durable journal of a removal of the V1 legacy data (#37 AK4).
 *
 * DDL is not transactional on every database, so v1_decommissioner journals
 * each DROP in plugin settings, read from the database itself:
 *
 *   v1decommissionintent    written right before a DROP: the step, the
 *                           approval's digest and the step's manifest entry
 *   v1decommissionprogress  the steps done, in order; written together with
 *                           clearing the intent, in one transaction
 *   v1decommissioned        the time the removal finished; written together
 *                           with clearing approval, progress and intent
 *
 * A crash can therefore leave exactly one open intent, and only between a
 * DROP's start and its progress. resolve() decides about it on the next run;
 * see docs/dev/v1-legacy-exit.md for the crash analysis.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class v1_decommission_journal {
    /**
     * The steps done so far, in step order.
     *
     * @return string[]
     */
    public static function progress(): array {
        $done = json_decode((string) self::config(v1_decommissioner::PROGRESS_CONFIG), true);

        return is_array($done) ? array_values(array_intersect(v1_decommissioner::STEPS, $done)) : [];
    }

    /**
     * The open intent of a DROP under way. A value that is there but cannot
     * be read as an intent still counts (step ''), so it stops the run
     * instead of being overlooked.
     *
     * @return \stdClass|null With ->step, ->digest and ->structure
     */
    public static function intent(): ?object {
        $raw = (string) self::config(v1_decommissioner::INTENT_CONFIG);
        if ($raw === '') {
            return null;
        }
        $intent = json_decode($raw, true);
        $intent = is_array($intent) ? $intent : [];
        $field = fn(string $name): string => is_string($intent[$name] ?? null) ? $intent[$name] : '';

        $result = new \stdClass();
        $result->step = $field('step');
        $result->digest = $field('digest');
        $result->structure = $field('structure');

        return $result;
    }

    /**
     * Record that the DROP of a step is about to happen.
     *
     * @param \stdClass $approval The approval being carried out
     * @param string $step The step
     * @return void
     */
    public static function open(\stdClass $approval, string $step): void {
        set_config(v1_decommissioner::INTENT_CONFIG, json_encode([
            'step' => $step,
            'digest' => (string) $approval->digest,
            'structure' => (string) $approval->manifest->{$step},
        ], JSON_THROW_ON_ERROR), 'mod_elang');
    }

    /**
     * Record the steps done and close the intent, in one transaction (no DDL
     * in it), so the journal never shows a step both open and done, or
     * neither.
     *
     * @param string[] $done The steps done
     * @return void
     */
    public static function close(array $done): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        set_config(v1_decommissioner::PROGRESS_CONFIG, json_encode(array_values($done), JSON_THROW_ON_ERROR), 'mod_elang');
        unset_config(v1_decommissioner::INTENT_CONFIG, 'mod_elang');
        $transaction->allow_commit();
    }

    /**
     * Record the end of the removal and clear approval, progress and
     * intent, in one transaction: a crash leaves either the whole approved
     * run with its journal, or the recorded end.
     *
     * @return void
     */
    public static function finish(): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        set_config(v1_decommissioner::DONE_CONFIG, time(), 'mod_elang');
        unset_config(v1_decommissioner::APPROVAL_CONFIG, 'mod_elang');
        unset_config(v1_decommissioner::PROGRESS_CONFIG, 'mod_elang');
        unset_config(v1_decommissioner::INTENT_CONFIG, 'mod_elang');
        $transaction->allow_commit();
    }

    /**
     * Decide about an intent a previous run left open.
     *
     * The intent is unambiguous only if it belongs to this approval and names
     * exactly the next step of the run. Then: the step already in the
     * progress — only closing the intent was lost; its structure still there
     * — the DROP did not happen, and the run repeats it after the usual
     * check; its structure gone and everything else exactly as approved —
     * that DROP happened, and is recorded now. Anything else is not explained
     * by the intent, and nothing is dropped.
     *
     * @param \stdClass $approval The approval
     * @param \stdClass $intent The open intent
     * @param string[] $done The progress
     * @param \stdClass $result Gets ->changed and ->dropped
     * @return string[]|null The progress to go on from, null to stop
     */
    public static function resolve(\stdClass $approval, \stdClass $intent, array $done, \stdClass $result): ?array {
        $step = $intent->step;
        if (in_array($step, $done, true)) {
            self::close($done);
            return $done;
        }
        if (!self::names_next_step($approval, $intent, $done)) {
            $result->changed = ['intent'];
            return null;
        }
        if (v1_lifecycle::legacy_inventory()[$step]) {
            return $done;
        }
        $others = array_values(array_diff(v1_manifest::differences($approval), [$step]));
        if ($others !== []) {
            $result->changed = array_merge([$step], $others);
            return null;
        }
        $done[] = $step;
        self::close($done);
        $result->dropped[] = $step;

        return $done;
    }

    /**
     * Whether an intent names the next step of this approval's run, with the
     * approval's digest and the step's manifest entry.
     *
     * @param \stdClass $approval The approval
     * @param \stdClass $intent The intent
     * @param string[] $done The progress
     * @return bool
     */
    private static function names_next_step(\stdClass $approval, \stdClass $intent, array $done): bool {
        $next = array_values(array_diff(v1_decommissioner::STEPS, $done))[0] ?? null;

        return $intent->step === $next
            && hash_equals((string) $approval->digest, $intent->digest)
            && hash_equals((string) ($approval->manifest->{$next} ?? ''), $intent->structure);
    }

    /**
     * Whether a recorded removal has begun and is not finished: a DROP is
     * journalled as under way or steps are recorded as done. From then on
     * no approval, withdrawal, migration, verification or sign-off may
     * change what the rest of the run is checked against.
     *
     * @return bool
     */
    public static function in_progress(): bool {
        return self::progress() !== [] || self::intent() !== null;
    }

    /**
     * Whether this site's removal of the legacy data is proved complete: its
     * end is recorded and no legacy structure is left (#36 AK5).
     *
     * @return bool
     */
    public static function completed(): bool {
        return (bool) self::config(v1_decommissioner::DONE_CONFIG) && !v1_lifecycle::legacy_present();
    }

    /**
     * A plugin setting read from the database itself. get_config() serves a
     * per-process copy, which a change in another process does not reach.
     *
     * @param string $name The setting
     * @return string|false
     */
    public static function config(string $name) {
        global $DB;

        return $DB->get_field('config_plugins', 'value', ['plugin' => 'mod_elang', 'name' => $name]);
    }
}
