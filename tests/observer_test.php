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

#[CoversClass(observer::class)]
/**
 * Tests for meta-link creation warnings.
 *
 * @package   local_metalinks
 * @covers    \local_metalinks\observer
 * @copyright 2026, Sergio Comerón <info@sergiocomeron.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer_test extends \advanced_testcase {
    public function test_healthy_link_does_not_warn(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $source = $this->course($category->id, 'W-OK-S', 'Origen 2025-26', 0);
        $dest = $this->course($category->id, 'W-OK-D', 'Destino 2025-26', 1);
        $enrolid = $this->add_meta($dest, $source->id);

        $reported = observer::warn_if_needed($enrolid, 'meta');
        $this->assertSame([], $reported);
        $this->assertSame([], \core\notification::fetch());
    }

    public function test_cycle_warns_on_create(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $one = $this->course($category->id, 'W-CY-A', 'Ciclo A 2025-26', 0);
        $two = $this->course($category->id, 'W-CY-B', 'Ciclo B 2025-26', 0);
        $this->add_meta($one, $two->id);
        $enrolid = $this->add_meta($two, $one->id);

        $sink = $this->redirectMessages();
        $reported = observer::warn_if_needed($enrolid, 'meta');
        $this->assertContains(analyser::ISSUE_CYCLE, $reported);

        $notifications = \core\notification::fetch();
        $this->assertNotEmpty($notifications);
        $html = $notifications[0]->get_message();
        $this->assertStringContainsString(get_string('issue_cycle', 'local_metalinks'), $html);
        $this->assertStringContainsString('/local/metalinks/index.php', $html);

        $messages = $sink->get_messages();
        $this->assertNotEmpty($messages);
        $this->assertStringContainsString('W-CY', $messages[0]->smallmessage);
    }

    public function test_teacher_page_warning_has_no_map_link(): void {
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $one = $this->course($category->id, 'W-T-A', 'Ciclo A 2025-26', 0);
        $two = $this->course($category->id, 'W-T-B', 'Ciclo B 2025-26', 1);
        $this->add_meta($one, $two->id);
        $enrolid = $this->add_meta($two, $one->id);

        $teacher = $this->getDataGenerator()->create_and_enrol($two, 'editingteacher');
        $this->setUser($teacher);

        $sink = $this->redirectMessages();
        $reported = observer::warn_if_needed($enrolid, 'meta');
        $this->assertContains(analyser::ISSUE_CYCLE, $reported);

        $html = \core\notification::fetch()[0]->get_message();
        $this->assertStringContainsString(get_string('issue_cycle', 'local_metalinks'), $html);
        $this->assertStringNotContainsString('/local/metalinks/index.php', $html);

        $this->assertNotEmpty($sink->get_messages());
    }

    public function test_crossyear_warns_on_create(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $oldcat = $this->getDataGenerator()->create_category(['name' => 'Grado 2024-25']);
        $newcat = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $source = $this->course($oldcat->id, 'W-YR-S', 'Origen 2024-25', 0);
        $dest = $this->course($newcat->id, 'W-YR-D', 'Destino 2025-26', 1);
        $enrolid = $this->add_meta($dest, $source->id);

        $reported = observer::warn_if_needed($enrolid, 'meta');
        $this->assertContains(analyser::ISSUE_CROSSYEAR, $reported);
    }

    public function test_ignores_non_meta_enrolments(): void {
        $this->resetAfterTest();
        $this->assertSame([], observer::warn_if_needed(1, 'manual'));
    }

    public function test_event_created_triggers_warning(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        \core\notification::fetch();

        $oldcat = $this->getDataGenerator()->create_category(['name' => 'Grado 2024-25']);
        $newcat = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $source = $this->course($oldcat->id, 'W-EV-S', 'Origen 2024-25', 0);
        $dest = $this->course($newcat->id, 'W-EV-D', 'Destino 2025-26', 1);
        $enrolid = $this->add_meta($dest, $source->id);
        $record = $DB->get_record('enrol', ['id' => $enrolid], '*', MUST_EXIST);

        $sink = $this->redirectMessages();
        \core\event\enrol_instance_created::create_from_record($record)->trigger();
        $sink->close();

        $notifications = \core\notification::fetch();
        $this->assertNotEmpty($notifications);
        $this->assertStringContainsString(get_string('issue_crossyear', 'local_metalinks'), $notifications[0]->get_message());
    }

    /**
     * Insert a meta enrolment instance without going through the enrol API.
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
     * Create a course in a category.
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
