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
     * Inspect a meta instance and notify when it is wrong.
     *
     * Teachers get a page warning without the map URL. Users who can view the
     * map also get a site notification (bell) and, on the page, a map link.
     *
     * @param int $enrolid Enrol record id.
     * @param string $enrolmethod Enrol plugin name from the event, if known.
     * @return string[] Issue types that were reported (empty when none).
     */
    public static function warn_if_needed(int $enrolid, string $enrolmethod = ''): array {
        global $DB, $USER;

        if ($enrolmethod !== '' && $enrolmethod !== 'meta') {
            return [];
        }
        if (defined('CLI_SCRIPT') && CLI_SCRIPT && (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST)) {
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
        $issueslist = implode(', ', $labels);

        $syscontext = \context_system::instance();
        $canviewmap = has_capability('local/metalinks:view', $syscontext);

        $pagemessage = get_string('createwarning', 'local_metalinks', $issueslist);
        if ($canviewmap) {
            $mapurl = new \moodle_url('/local/metalinks/index.php', ['courseid' => $instance->courseid]);
            $pagemessage .= ' ' . get_string('createwarningmap', 'local_metalinks', $mapurl->out(false));
        }
        \core\notification::add($pagemessage, \core\output\notification::NOTIFY_WARNING);

        $destname = $DB->get_field('course', 'shortname', ['id' => $instance->courseid]) ?: (string) $instance->courseid;
        $sourcename = $DB->get_field('course', 'shortname', ['id' => $instance->customint1]);
        if (!$sourcename) {
            $sourcename = get_string('missingcourse', 'local_metalinks', $instance->customint1);
        }
        $info = (object) [
            'source' => $sourcename,
            'dest' => $destname,
            'issues' => $issueslist,
            'user' => fullname($USER),
        ];
        self::notify_managers($instance, $info);

        return $issues;
    }

    /**
     * Send a persistent site notification to people who can view the map.
     *
     * @param \stdClass $instance Meta enrol record.
     * @param \stdClass $info source, dest, issues, user.
     */
    protected static function notify_managers(\stdClass $instance, \stdClass $info): void {
        $mapurl = new \moodle_url('/local/metalinks/index.php', ['courseid' => $instance->courseid]);
        $subject = get_string('notificationsubject', 'local_metalinks', $info);
        $small = get_string('notificationsmall', 'local_metalinks', $info);
        $full = get_string('notificationfull', 'local_metalinks', $info);

        foreach (self::manager_recipients() as $user) {
            $message = new \core\message\message();
            $message->component = 'local_metalinks';
            $message->name = 'metalink_warning';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $user;
            $message->subject = $subject;
            $message->fullmessage = $full;
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = $full;
            $message->smallmessage = $small;
            $message->notification = 1;
            $message->contexturl = $mapurl;
            $message->contexturlname = get_string('pluginname', 'local_metalinks');
            $message->courseid = $instance->courseid;
            try {
                message_send($message);
            } catch (\Throwable $exception) {
                debugging('local_metalinks: ' . $exception->getMessage(), DEBUG_DEVELOPER);
            }
        }
    }

    /**
     * Users who should receive the bell notification (map viewers and site admins).
     *
     * @return \stdClass[] keyed by user id
     */
    protected static function manager_recipients(): array {
        $syscontext = \context_system::instance();
        $users = get_users_by_capability($syscontext, 'local/metalinks:view', '', '', '', '', '', '', false);
        foreach (get_admins() as $admin) {
            $users[$admin->id] = $admin;
        }
        foreach ($users as $id => $user) {
            if (!empty($user->deleted) || !empty($user->suspended)) {
                unset($users[$id]);
            }
        }
        return $users;
    }
}
