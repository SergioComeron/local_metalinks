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

namespace local_metalinks;

use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

#[CoversClass(teacher_notifier::class)]
/**
 * Tests for notifying teachers of a bad meta link.
 *
 * @package   local_metalinks
 * @covers    \local_metalinks\teacher_notifier
 * @copyright 2026, Sergio Comerón <info@sergiocomeron.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class teacher_notifier_test extends \advanced_testcase {
    public function test_recipients_are_editing_teachers_of_both_courses(): void {
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $source = $this->course($category->id, 'TN-S', 'Origen 2025-26', 0);
        $dest = $this->course($category->id, 'TN-D', 'Destino 2025-26', 1);
        $sourceteacher = $this->getDataGenerator()->create_and_enrol($source, 'editingteacher');
        $destteacher = $this->getDataGenerator()->create_and_enrol($dest, 'editingteacher');
        $this->getDataGenerator()->create_and_enrol($dest, 'student');
        $enrolid = $this->add_meta($dest, $source->id);

        global $DB;
        $instance = $DB->get_record('enrol', ['id' => $enrolid], '*', MUST_EXIST);
        $recipients = (new teacher_notifier())->recipients($instance);

        $this->assertArrayHasKey($sourceteacher->id, $recipients);
        $this->assertArrayHasKey($destteacher->id, $recipients);
        $this->assertCount(2, $recipients);
    }

    public function test_notify_sends_to_teachers_and_skips_current_user(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category(['name' => 'Grado 2024-25']);
        $other = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $source = $this->course($category->id, 'TN2-S', 'Origen 2024-25', 0);
        $dest = $this->course($other->id, 'TN2-D', 'Destino 2025-26', 1);
        $teacher = $this->getDataGenerator()->create_and_enrol($dest, 'editingteacher');
        $enrolid = $this->add_meta($dest, $source->id);

        $sink = $this->redirectMessages();
        $sent = (new teacher_notifier())->notify($enrolid);
        $messages = $sink->get_messages();

        $this->assertSame(1, $sent);
        $this->assertCount(1, $messages);
        $this->assertEquals($teacher->id, $messages[0]->useridto);
        $this->assertStringContainsString('TN2-S', $messages[0]->smallmessage);
        $this->assertStringContainsString(get_string('issue_crossyear', 'local_metalinks'), $messages[0]->smallmessage);
    }

    public function test_notify_does_nothing_without_issues(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $source = $this->course($category->id, 'TN3-S', 'Origen 2025-26', 0);
        $dest = $this->course($category->id, 'TN3-D', 'Destino 2025-26', 1);
        $this->getDataGenerator()->create_and_enrol($dest, 'editingteacher');
        $enrolid = $this->add_meta($dest, $source->id);

        $sink = $this->redirectMessages();
        $this->assertSame(0, (new teacher_notifier())->notify($enrolid));
        $this->assertSame([], $sink->get_messages());
    }

    /**
     * Insert a meta enrolment instance.
     *
     * @param \stdClass $dest Destination course.
     * @param int $sourceid Origin course id.
     * @return int Enrol id.
     */
    private function add_meta(\stdClass $dest, int $sourceid): int {
        global $DB;

        return $DB->insert_record('enrol', [
            'enrol' => 'meta',
            'status' => ENROL_INSTANCE_ENABLED,
            'courseid' => $dest->id,
            'customint1' => $sourceid,
            'timecreated' => time(),
            'timemodified' => time(),
            'sortorder' => 0,
        ]);
    }

    /**
     * Create a course.
     *
     * @param int $categoryid Category id.
     * @param string $shortname Short name.
     * @param string $fullname Full name.
     * @param int $visible Visibility.
     * @return \stdClass
     */
    private function course(int $categoryid, string $shortname, string $fullname, int $visible): \stdClass {
        return $this->getDataGenerator()->create_course([
            'category' => $categoryid,
            'shortname' => $shortname,
            'fullname' => $fullname,
            'visible' => $visible,
        ]);
    }
}
