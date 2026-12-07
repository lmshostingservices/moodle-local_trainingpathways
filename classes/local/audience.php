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

namespace local_trainingpathways\local;

/**
 * Which learners and pathways a viewer may work with.
 *
 * - all:  holds local/trainingpathways:viewall. Optionally narrowed to one Client portal client, whose learners are the
 *         members of the client's cohort (as in the portal itself).
 * - team: holds local/trainingpathways:viewteam and sees their own team as recorded in AI Training Matrix: the staff
 *         whose manager they are and everyone in departments they manage. Needs Training Matrix 1.1.0 or later.
 * - none: nobody.
 *
 * Pathways never require the Client portal or the Matrix. Without them every pathway is shared and only "all" applies.
 *
 * @package    local_trainingpathways
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class audience {
    /** @var string */
    public const ALL = 'all';
    /** @var string */
    public const TEAM = 'team';
    /** @var string */
    public const NONE = 'none';

    /** Preference shared with AI Training Matrix so an admin works in one client across both plugins. */
    private const FILTERPREF = 'local_trainingmatrix_clientfilter';

    /** @var int SQL parameter counter */
    private static int $seq = 0;
    /** @var bool|null */
    private static ?bool $portal = null;
    /** @var array|null */
    private static ?array $clients = null;

    /** @var string */
    private string $mode;
    /** @var int */
    private int $viewerid;
    /** @var int */
    private int $clientid;

    /**
     * Use the factory methods.
     *
     * @param string $mode
     * @param int $viewerid
     * @param int $clientid
     */
    private function __construct(string $mode, int $viewerid, int $clientid) {
        $this->mode = $mode;
        $this->viewerid = $viewerid;
        $this->clientid = $clientid > 0 && self::client_exists($clientid) ? $clientid : 0;
    }

    /**
     * Audience of the current user, narrowed to the admin's chosen client.
     *
     * @param int|null $clientid null = remembered choice
     * @return self
     */
    public static function current(?int $clientid = null): self {
        global $USER;
        return self::for_user((int)$USER->id, $clientid ?? self::current_filter());
    }

    /**
     * Audience of any user, from their capabilities.
     *
     * @param int $userid
     * @param int $clientid
     * @return self
     */
    public static function for_user(int $userid, int $clientid = 0): self {
        $context = \context_system::instance();
        if ($userid > 0 && has_capability('local/trainingpathways:viewall', $context, $userid)) {
            return new self(self::ALL, $userid, $clientid);
        }
        if (
            $userid > 0 && self::teams_available() &&
                has_capability('local/trainingpathways:viewteam', $context, $userid)
        ) {
            return new self(self::TEAM, $userid, $clientid);
        }
        return new self(self::NONE, $userid, 0);
    }

    /**
     * Mode.
     *
     * @return string
     */
    public function mode(): string {
        return $this->mode;
    }

    /**
     * Client restriction, 0 = none.
     *
     * @return int
     */
    public function clientid(): int {
        return $this->clientid;
    }

    /**
     * Sees everyone with no narrowing?
     *
     * @return bool
     */
    public function sees_all(): bool {
        return $this->mode === self::ALL && $this->clientid === 0;
    }

    /**
     * Oversees anyone: all learners, or a team that currently has people in it.
     *
     * @return bool
     */
    public function oversees(): bool {
        if ($this->mode === self::ALL) {
            return true;
        }
        return $this->mode === self::TEAM && \local_trainingmatrix\local\scope::team($this->viewerid)->has_staff();
    }

    /**
     * SQL condition on a user id column.
     *
     * @param string $useridcolumn
     * @return array [sql, named params]
     */
    public function user_condition(string $useridcolumn): array {
        $conditions = [];
        $params = [];
        if ($this->mode === self::NONE) {
            return ['1 = 0', []];
        }
        if ($this->mode === self::TEAM) {
            [$sql, $teamparams] = \local_trainingmatrix\local\scope::team($this->viewerid)->user_condition($useridcolumn);
            $conditions[] = $sql;
            $params += $teamparams;
        }
        if ($this->clientid > 0) {
            $p = 'tpau' . (++self::$seq);
            $conditions[] = "EXISTS (SELECT 1 FROM {local_clientportal_client} {$p}c
                                       JOIN {cohort_members} {$p}cm ON {$p}cm.cohortid = {$p}c.cohortid
                                      WHERE {$p}c.id = :{$p}client AND {$p}cm.userid = {$useridcolumn})
                         AND NOT EXISTS (SELECT 1 FROM {local_clientportal_member} {$p}m
                                          WHERE {$p}m.clientid = :{$p}client2 AND {$p}m.userid = {$useridcolumn})";
            $params["{$p}client"] = $this->clientid;
            $params["{$p}client2"] = $this->clientid;
        }
        return [$conditions ? implode(' AND ', $conditions) : '1 = 1', $params];
    }

    /**
     * SQL condition on a pathway alias: shared, or the narrowed client's own.
     *
     * @param string $alias
     * @return array [sql, named params]
     */
    public function pathway_condition(string $alias): array {
        if ($this->clientid <= 0) {
            return ['1 = 1', []];
        }
        $p = 'tppc' . (++self::$seq);
        return ["({$alias}.clientid = 0 OR {$alias}.clientid = :{$p})", [$p => $this->clientid]];
    }

    /**
     * Is the user inside this audience?
     *
     * @param int $userid
     * @return bool
     */
    public function contains_user(int $userid): bool {
        global $DB;
        if ($this->sees_all()) {
            return true;
        }
        if ($this->mode === self::NONE) {
            return false;
        }
        [$sql, $params] = $this->user_condition('u.id');
        return $DB->record_exists_sql(
            "SELECT 1 FROM {user} u WHERE u.id = :tpuid AND $sql",
            ['tpuid' => $userid] + $params
        );
    }

    /**
     * May the current user see this user's pathways? Own always (with view); others through their audience.
     *
     * @param int $userid
     * @return bool
     */
    public static function can_view_user(int $userid): bool {
        global $USER;
        if ($userid === (int)$USER->id) {
            return has_capability('local/trainingpathways:view', \context_system::instance());
        }
        return self::for_user((int)$USER->id)->contains_user($userid);
    }

    /**
     * Is AI Training Matrix 1.1.0 or later (with team scopes) installed?
     *
     * @return bool
     */
    public static function teams_available(): bool {
        return class_exists('\\local_trainingmatrix\\local\\scope');
    }

    /**
     * Is the Client portal installed?
     *
     * @return bool
     */
    public static function portal_available(): bool {
        global $DB;
        if (self::$portal === null) {
            self::$portal = \core_component::get_component_directory('local_clientportal') !== null &&
                $DB->get_manager()->table_exists('local_clientportal_client');
        }
        return self::$portal;
    }

    /**
     * Clients, id => name.
     *
     * @return array
     */
    public static function clients(): array {
        global $DB;
        if (!self::portal_available()) {
            return [];
        }
        if (self::$clients === null) {
            self::$clients = $DB->get_records_menu('local_clientportal_client', null, 'name', 'id, name');
        }
        return self::$clients;
    }

    /**
     * Does the client exist?
     *
     * @param int $clientid
     * @return bool
     */
    public static function client_exists(int $clientid): bool {
        return $clientid > 0 && array_key_exists($clientid, self::clients());
    }

    /**
     * Client display name, or "Shared" for 0.
     *
     * @param int $clientid
     * @return string
     */
    public static function client_name(int $clientid): string {
        if ($clientid <= 0) {
            return get_string('client_shared', 'local_trainingpathways');
        }
        $clients = self::clients();
        return isset($clients[$clientid]) ? format_string($clients[$clientid]) :
            get_string('client_unknown', 'local_trainingpathways', $clientid);
    }

    /**
     * Options for a pathway's client: shared plus each client.
     *
     * @return array
     */
    public static function client_options(): array {
        $options = [0 => get_string('client_shared', 'local_trainingpathways')];
        foreach (self::clients() as $id => $name) {
            $options[$id] = format_string($name);
        }
        return $options;
    }

    /**
     * May a pathway owned by $clientid be given to this user? Shared pathways go to anyone; a client's own pathway
     * only to that client's learners.
     *
     * @param int $clientid pathway client
     * @param int $userid
     * @return bool
     */
    public static function pathway_fits_user(int $clientid, int $userid): bool {
        global $DB;
        if ($clientid <= 0) {
            return true;
        }
        $sql = "SELECT 1 FROM {local_clientportal_client} c
                  JOIN {cohort_members} cm ON cm.cohortid = c.cohortid AND cm.userid = :userid
                 WHERE c.id = :client
                   AND NOT EXISTS (SELECT 1 FROM {local_clientportal_member} m WHERE m.clientid = c.id AND m.userid = :userid2)";
        return self::portal_available() &&
            $DB->record_exists_sql($sql, ['userid' => $userid, 'userid2' => $userid, 'client' => $clientid]);
    }

    /**
     * The admin's chosen client (0 = all), shared with AI Training Matrix.
     *
     * @param int|null $set value to store, or null to read
     * @return int
     */
    public static function current_filter(?int $set = null): int {
        if (!self::portal_available()) {
            return 0;
        }
        if ($set !== null) {
            $set = self::client_exists($set) ? $set : 0;
            set_user_preference(self::FILTERPREF, $set);
            return $set;
        }
        $value = (int)get_user_preferences(self::FILTERPREF, 0);
        return self::client_exists($value) ? $value : 0;
    }

    /**
     * Client selector for admin pages; empty when there are no clients.
     *
     * @param \moodle_url $url page to reload
     * @return string HTML
     */
    public static function filter_selector(\moodle_url $url): string {
        global $OUTPUT;
        if (!self::clients()) {
            return '';
        }
        $options = [0 => get_string('client_all', 'local_trainingpathways')];
        foreach (self::clients() as $id => $name) {
            $options[$id] = format_string($name);
        }
        $select = new \single_select($url, 'client', $options, self::current_filter(), null, 'tp-client-filter');
        $select->set_label(get_string('client', 'local_trainingpathways'));
        return \html_writer::div($OUTPUT->render($select), 'tp-client-filter-wrap mb-3');
    }

    /**
     * Forget cached lookups.
     */
    public static function reset_cache(): void {
        self::$portal = null;
        self::$clients = null;
    }
}
