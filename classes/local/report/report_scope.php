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

namespace mod_elang\local\report;

/**
 * Whose attempts a report request may show.
 *
 * The report used to take a group id, with 0 meaning "everyone". Moodle uses
 * the same 0 to say the opposite: in separate-groups mode,
 * groups_get_activity_group() returns 0 when the caller belongs to no group
 * they may see. The two meanings met in one integer, so a teacher outside every
 * group was shown every group's attempts — the one case separate groups exist
 * to prevent.
 *
 * Three states, named, with no default anywhere a report is asked for:
 *
 *  - NONE   the caller may see nobody's attempts
 *  - ALL    no group restriction applies
 *  - GROUPS only attempts by members of the listed groups
 *
 * A scope is decided once per request, on the server, from the course module
 * and the caller's capabilities — never taken from a URL parameter or a form
 * field directly. Every report query, the person filter, the export and the
 * detail and delete paths read the same value, so they cannot disagree about
 * whose data is in view.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report_scope {
    /** @var string The caller may see nobody's attempts. */
    private const NONE = 'none';

    /** @var string No group restriction applies. */
    private const ALL = 'all';

    /** @var string Only members of the listed groups. */
    private const GROUPS = 'groups';

    /** @var string One of the constants above. */
    private string $kind;

    /** @var int[] Group ids, only for GROUPS; never empty there. */
    private array $groupids;

    /**
     * Use the named constructors; a scope is never built from loose values.
     *
     * @param string $kind One of the class constants
     * @param int[] $groupids Group ids for GROUPS
     */
    private function __construct(string $kind, array $groupids = []) {
        $this->kind = $kind;
        $this->groupids = $groupids;
    }

    /**
     * A scope that shows nothing.
     *
     * @return self
     */
    public static function none(): self {
        return new self(self::NONE);
    }

    /**
     * A scope with no group restriction.
     *
     * @return self
     */
    public static function all(): self {
        return new self(self::ALL);
    }

    /**
     * A scope limited to the given groups.
     *
     * An empty list is not "no restriction" — it is no groups at all, and comes
     * back as none(). The ambiguity this class removes would otherwise return
     * through the back door.
     *
     * @param int[] $groupids Group ids
     * @return self
     */
    public static function groups(array $groupids): self {
        $ids = array_values(array_unique(array_filter(array_map('intval', $groupids), static fn($id) => $id > 0)));
        sort($ids);

        return $ids === [] ? self::none() : new self(self::GROUPS, $ids);
    }

    /**
     * Decide the scope for the person viewing a report on this activity.
     *
     * Follows core's group semantics rather than re-deriving them:
     *
     *  - no group mode: everyone;
     *  - visible groups, or the caller may access all groups: the selected
     *    group, or everyone when "All participants" is selected;
     *  - separate groups without access to all groups: the selected group if
     *    it is one the caller may see, otherwise none.
     *
     * The selected group is re-checked against the allowed groups here rather
     * than trusted from groups_get_activity_group(), so a group id pushed in
     * through the URL or the session cannot widen what is shown.
     *
     * @param \stdClass|\cm_info $cm The course module
     * @param \context_module $context Its context
     * @param int|null $selected The group chosen in the group menu, or null to
     *      read it the way core does
     * @return self
     */
    public static function for_activity($cm, \context_module $context, ?int $selected = null): self {
        $groupmode = (int) groups_get_activity_groupmode($cm);
        if ($groupmode === NOGROUPS) {
            return self::all();
        }

        if ($selected === null) {
            $selected = (int) groups_get_activity_group($cm, true);
        }

        // Core already answers "which groups may this person pick here": every
        // group of the activity's grouping in visible-groups mode or with
        // accessallgroups, otherwise only the person's own. A group from
        // another grouping or another course is never in this list.
        $allowed = groups_get_activity_allowed_groups($cm);
        if ($selected > 0) {
            return array_key_exists($selected, $allowed) ? self::groups([$selected]) : self::none();
        }

        // The "All participants" choice is real only where core offers it.
        $seeall = $groupmode === VISIBLEGROUPS || has_capability('moodle/site:accessallgroups', $context);

        return $seeall ? self::all() : self::none();
    }

    /**
     * Whose attempts this person may reach at all on this activity — the
     * authorisation, as opposed to the selection for_activity() makes.
     *
     * for_activity() answers "which group is chosen in the menu right now";
     * this answers "which groups could they ever choose". The detail and
     * delete pages need the second: an attempt opened by its id has to belong
     * to someone the person may see, whichever group the menu happens to show,
     * so switching between one's own groups stays possible and a group one is
     * not allowed into stays closed. Every selection for_activity() can
     * return lies inside this scope.
     *
     *  - no group mode, visible groups, or access to all groups: everyone;
     *  - separate groups without access to all groups: the groups core allows
     *    this person in this activity's grouping, or nobody without any.
     *
     * @param \stdClass|\cm_info $cm The course module
     * @param \context_module $context Its context
     * @return self
     */
    public static function authorised_for_activity($cm, \context_module $context): self {
        $groupmode = (int) groups_get_activity_groupmode($cm);
        if ($groupmode !== SEPARATEGROUPS || has_capability('moodle/site:accessallgroups', $context)) {
            return self::all();
        }

        return self::groups(array_keys(groups_get_activity_allowed_groups($cm)));
    }

    /**
     * Whether this scope shows nobody.
     *
     * @return bool
     */
    public function is_none(): bool {
        return $this->kind === self::NONE;
    }

    /**
     * Whether this scope applies no group restriction.
     *
     * @return bool
     */
    public function is_all(): bool {
        return $this->kind === self::ALL;
    }

    /**
     * The groups this scope is limited to; empty unless it is a group scope.
     *
     * @return int[]
     */
    public function group_ids(): array {
        return $this->groupids;
    }

    /**
     * A short, stable description for logs and test messages.
     *
     * @return string
     */
    public function __toString(): string {
        return $this->kind === self::GROUPS ? 'groups:' . implode(',', $this->groupids) : $this->kind;
    }
}
