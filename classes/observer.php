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

/**
 * Event observers for meta-link warnings.
 *
 * @package   local_metalinks
 * @copyright 2026, Sergio Comerón <info@sergiocomeron.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_metalinks;

/**
 * Warns when a saved course meta link has structural problems.
 */
class observer {
    /**
     * A new enrolment instance was created.
     *
     * @param \core\event\enrol_instance_created $event Event.
     */
    public static function enrol_instance_created(\core\event\enrol_instance_created $event): void {
        self::warn_if_needed((int) $event->objectid, (string) ($event->other['enrol'] ?? ''));
    }

    /**
     * An enrolment instance was updated.
     *
     * @param \core\event\enrol_instance_updated $event Event.
     */
    public static function enrol_instance_updated(\core\event\enrol_instance_updated $event): void {
        self::warn_if_needed((int) $event->objectid, (string) ($event->other['enrol'] ?? ''));
    }

    /**
     * Inspect a meta instance and queue a page notification when it is wrong.
     *
     * @param int $enrolid Enrol record id.
     * @param string $enrolmethod Enrol plugin name from the event, if known.
     * @return string[] Issue types that were reported (empty when none).
     */
    public static function warn_if_needed(int $enrolid, string $enrolmethod = ''): array {
        global $DB;

        if ($enrolmethod !== '' && $enrolmethod !== 'meta') {
            return [];
        }
        if (defined('CLI_SCRIPT') && CLI_SCRIPT && !defined('PHPUNIT_TEST')) {
            return [];
        }
        $instance = $DB->get_record('enrol', ['id' => $enrolid], '*', IGNORE_MISSING);
        if (!$instance || $instance->enrol !== 'meta') {
            return [];
        }

        try {
            $issues = (new analyser())->issues_for_enrol($enrolid);
        } catch (\Throwable $exception) {
            debugging('local_metalinks: ' . $exception->getMessage(), DEBUG_DEVELOPER);
            return [];
        }

        $issues = array_values(array_intersect($issues, analyser::issues_to_warn()));
        if (empty($issues)) {
            return [];
        }

        $labels = [];
        foreach ($issues as $type) {
            $labels[] = get_string('issue_' . $type, 'local_metalinks');
        }

        $url = new \moodle_url('/local/metalinks/index.php', ['courseid' => $instance->courseid]);
        $message = get_string('createwarning', 'local_metalinks', (object) [
            'issues' => implode(', ', $labels),
            'url' => $url->out(false),
        ]);
        \core\notification::add($message, \core\output\notification::NOTIFY_WARNING);

        return $issues;
    }
}
