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
 * Email/notification to teachers of a problematic meta link.
 *
 * @package   local_metalinks
 * @copyright 2026, Sergio Comerón <info@sergiocomeron.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_metalinks;

/**
 * Sends a Moodle message (email by default) to editing teachers who can fix the link.
 */
class teacher_notifier {
    /**
     * Notify editing teachers of the destination (and origin, if it exists).
     *
     * @param int $enrolid Meta enrol instance id.
     * @return int Number of messages sent.
     */
    public function notify(int $enrolid): int {
        global $DB, $USER;

        $instance = $DB->get_record('enrol', ['id' => $enrolid, 'enrol' => 'meta'], '*', MUST_EXIST);
        $issues = (new analyser())->issues_for_enrol($enrolid);
        if (empty($issues)) {
            return 0;
        }

        $labels = [];
        foreach ($issues as $type) {
            $labels[] = get_string('issue_' . $type, 'local_metalinks');
        }

        $dest = get_course($instance->courseid);
        $source = $DB->get_record('course', ['id' => $instance->customint1]);
        $sourcename = $source
            ? $source->shortname
            : get_string('missingcourse', 'local_metalinks', $instance->customint1);

        $info = (object) [
            'source' => $sourcename,
            'dest' => $dest->shortname,
            'issues' => implode(', ', $labels),
            'from' => fullname($USER),
        ];

        $enrolurl = new \moodle_url('/enrol/instances.php', ['id' => $dest->id]);
        $sent = 0;
        foreach ($this->recipients($instance) as $user) {
            if ((int) $user->id === (int) $USER->id) {
                continue;
            }
            $message = new \core\message\message();
            $message->component = 'local_metalinks';
            $message->name = 'teacher_warning';
            $message->userfrom = $USER;
            $message->userto = $user;
            $message->subject = get_string('teachersubject', 'local_metalinks', $info);
            $message->fullmessage = get_string('teacherfull', 'local_metalinks', $info);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = get_string('teacherfull', 'local_metalinks', $info);
            $message->smallmessage = get_string('teachersmall', 'local_metalinks', $info);
            $message->notification = 1;
            $message->contexturl = $enrolurl;
            $message->contexturlname = get_string('actionenrol', 'local_metalinks');
            $message->courseid = $dest->id;
            try {
                if (message_send($message)) {
                    $sent++;
                }
            } catch (\Throwable $exception) {
                debugging('local_metalinks: ' . $exception->getMessage(), DEBUG_DEVELOPER);
            }
        }

        return $sent;
    }

    /**
     * Editing teachers of destination and origin who can update the course.
     *
     * @param \stdClass $instance Meta enrol record.
     * @return \stdClass[] keyed by user id
     */
    public function recipients(\stdClass $instance): array {
        $users = $this->course_teachers((int) $instance->courseid);
        if (!empty($instance->customint1)) {
            $users += $this->course_teachers((int) $instance->customint1);
        }
        return $users;
    }

    /**
     * Users with moodle/course:update in a course (typically editing teachers).
     *
     * @param int $courseid Course id.
     * @return \stdClass[] keyed by user id
     */
    protected function course_teachers(int $courseid): array {
        if (!$courseid || !$this->course_exists($courseid)) {
            return [];
        }
        $context = \context_course::instance($courseid);
        $users = get_enrolled_users($context, 'moodle/course:update');
        foreach ($users as $id => $user) {
            if (!empty($user->deleted) || !empty($user->suspended)) {
                unset($users[$id]);
            }
        }
        return $users;
    }

    /**
     * Whether the course still exists.
     *
     * @param int $courseid Course id.
     * @return bool
     */
    protected function course_exists(int $courseid): bool {
        global $DB;
        return $DB->record_exists('course', ['id' => $courseid]);
    }
}
