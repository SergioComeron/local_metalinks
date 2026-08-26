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

/**
 * Tests for meta-link issue detection.
 *
 * @package   local_metalinks
 * @covers    \local_metalinks\analyser
 * @copyright 2026, Sergio Comerón <info@sergiocomeron.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(analyser::class)]
final class analyser_test extends \advanced_testcase {
    public function test_build_with_no_meta_links(): void {
        $this->resetAfterTest();
        $payload = (new analyser())->build();
        $this->assertSame(0, $payload['stats']['links']);
        $this->assertSame([], $payload['nodes']);
        $this->assertSame([], $payload['edges']);
    }

    public function test_healthy_link_has_no_issues(): void {
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $source = $this->hidden_course($category->id, 'OK-SRC', 'Origen sano 2025-26');
        $dest = $this->visible_course($category->id, 'OK-DST', 'Destino sano 2025-26');
        $this->add_meta($dest, $source->id);

        $row = $this->only_link((new analyser())->build());
        $this->assertSame([], $row['issues']);
        $this->assertTrue($row['enabled']);
    }

    public function test_detects_bidirectional_cycle(): void {
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $one = $this->hidden_course($category->id, 'CY-A', 'Ciclo A 2025-26');
        $two = $this->hidden_course($category->id, 'CY-B', 'Ciclo B 2025-26');
        $this->add_meta($one, $two->id);
        $this->add_meta($two, $one->id);

        $payload = (new analyser())->build();
        $this->assertGreaterThanOrEqual(2, $payload['stats']['bytype'][analyser::ISSUE_CYCLE]);
        foreach ($payload['links'] as $row) {
            $this->assertContains(analyser::ISSUE_CYCLE, $row['issues']);
        }
    }

    public function test_detects_cross_year(): void {
        $this->resetAfterTest();
        $oldcat = $this->getDataGenerator()->create_category(['name' => 'Grado 2024-25']);
        $newcat = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $source = $this->hidden_course($oldcat->id, 'YR-SRC', 'Origen 2024-25');
        $dest = $this->visible_course($newcat->id, 'YR-DST', 'Destino 2025-26');
        $this->add_meta($dest, $source->id);

        $row = $this->only_link((new analyser())->build());
        $this->assertContains(analyser::ISSUE_CROSSYEAR, $row['issues']);
    }

    public function test_detects_duplicate_instances(): void {
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $source = $this->hidden_course($category->id, 'DUP-SRC', 'Dup origen 2025-26');
        $dest = $this->visible_course($category->id, 'DUP-DST', 'Dup destino 2025-26');
        $this->add_meta($dest, $source->id);
        $this->add_meta($dest, $source->id);

        $payload = (new analyser())->build();
        $this->assertCount(2, $payload['links']);
        foreach ($payload['links'] as $row) {
            $this->assertContains(analyser::ISSUE_DUPLICATE, $row['issues']);
        }
    }

    public function test_detects_broken_origin(): void {
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $dest = $this->visible_course($category->id, 'BR-DST', 'Roto destino 2025-26');
        $this->add_meta($dest, 999999001);

        $row = $this->only_link((new analyser())->build());
        $this->assertContains(analyser::ISSUE_BROKEN, $row['issues']);
        $this->assertTrue($row['broken']);
    }

    public function test_detects_disabled_instance(): void {
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $source = $this->hidden_course($category->id, 'DIS-SRC', 'Off origen 2025-26');
        $dest = $this->visible_course($category->id, 'DIS-DST', 'Off destino 2025-26');
        $this->add_meta($dest, $source->id, ENROL_INSTANCE_DISABLED);

        $row = $this->only_link((new analyser())->build());
        $this->assertContains(analyser::ISSUE_DISABLED, $row['issues']);
        $this->assertFalse($row['enabled']);
    }

    public function test_detects_long_chain(): void {
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $one = $this->hidden_course($category->id, 'CH-A', 'Cadena A 2025-26');
        $two = $this->hidden_course($category->id, 'CH-B', 'Cadena B 2025-26');
        $three = $this->visible_course($category->id, 'CH-C', 'Cadena C 2025-26');
        $this->add_meta($two, $one->id);
        $this->add_meta($three, $two->id);

        $payload = (new analyser())->build();
        $this->assertGreaterThanOrEqual(1, $payload['stats']['bytype'][analyser::ISSUE_LONGCHAIN]);
        $flagged = array_filter($payload['links'], static function (array $row): bool {
            return in_array(analyser::ISSUE_LONGCHAIN, $row['issues'], true);
        });
        $this->assertNotEmpty($flagged);
    }

    public function test_detects_visible_origin(): void {
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $source = $this->visible_course($category->id, 'VIS-SRC', 'Origen visible 2025-26');
        $dest = $this->visible_course($category->id, 'VIS-DST', 'Destino 2025-26');
        $this->add_meta($dest, $source->id);

        $row = $this->only_link((new analyser())->build());
        $this->assertContains(analyser::ISSUE_SOURCEVISIBLE, $row['issues']);
    }

    public function test_problemsonly_filter_hides_healthy_links(): void {
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $oksrc = $this->hidden_course($category->id, 'F-OK-S', 'Filtro ok origen 2025-26');
        $okdst = $this->visible_course($category->id, 'F-OK-D', 'Filtro ok destino 2025-26');
        $badsrc = $this->visible_course($category->id, 'F-BAD-S', 'Filtro mal origen 2025-26');
        $baddst = $this->visible_course($category->id, 'F-BAD-D', 'Filtro mal destino 2025-26');
        $this->add_meta($okdst, $oksrc->id);
        $this->add_meta($baddst, $badsrc->id);

        $all = (new analyser())->build();
        $this->assertCount(2, $all['links']);

        $problems = (new analyser())->build(['problemsonly' => true]);
        $this->assertCount(1, $problems['links']);
        $this->assertContains(analyser::ISSUE_SOURCEVISIBLE, $problems['links'][0]['issues']);
    }

    public function test_search_filter_matches_shortname(): void {
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category(['name' => 'Grado 2025-26']);
        $source = $this->hidden_course($category->id, 'SEA-SRC', 'Busca origen 2025-26');
        $dest = $this->visible_course($category->id, 'SEA-DST', 'Busca destino 2025-26');
        $other = $this->hidden_course($category->id, 'ZZZ-SRC', 'Otro origen 2025-26');
        $otherdest = $this->visible_course($category->id, 'ZZZ-DST', 'Otro destino 2025-26');
        $this->add_meta($dest, $source->id);
        $this->add_meta($otherdest, $other->id);

        $payload = (new analyser())->build(['search' => 'SEA-']);
        $this->assertCount(1, $payload['links']);
        $this->assertSame('SEA-SRC', $payload['links'][0]['sourceshortname']);
    }

    /**
     * Insert a meta enrolment instance.
     *
     * @param \stdClass $dest Destination course.
     * @param int $sourceid Origin course id (may not exist).
     * @param int $status ENROL_INSTANCE_ENABLED or DISABLED.
     * @return int Enrol id.
     */
    private function add_meta(\stdClass $dest, int $sourceid, int $status = ENROL_INSTANCE_ENABLED): int {
        global $DB;

        return $DB->insert_record('enrol', [
            'enrol' => 'meta',
            'status' => $status,
            'courseid' => $dest->id,
            'customint1' => $sourceid,
            'timecreated' => time(),
            'timemodified' => time(),
            'sortorder' => 0,
        ]);
    }

    /**
     * Hidden origin-style course.
     *
     * @param int $categoryid Category id.
     * @param string $shortname Short name.
     * @param string $fullname Full name.
     * @return \stdClass
     */
    private function hidden_course(int $categoryid, string $shortname, string $fullname): \stdClass {
        return $this->getDataGenerator()->create_course([
            'category' => $categoryid,
            'shortname' => $shortname,
            'fullname' => $fullname,
            'visible' => 0,
        ]);
    }

    /**
     * Visible destination-style course.
     *
     * @param int $categoryid Category id.
     * @param string $shortname Short name.
     * @param string $fullname Full name.
     * @return \stdClass
     */
    private function visible_course(int $categoryid, string $shortname, string $fullname): \stdClass {
        return $this->getDataGenerator()->create_course([
            'category' => $categoryid,
            'shortname' => $shortname,
            'fullname' => $fullname,
            'visible' => 1,
        ]);
    }

    /**
     * Assert the payload contains a single link and return it.
     *
     * @param array $payload Analyser payload.
     * @return array
     */
    private function only_link(array $payload): array {
        $this->assertCount(1, $payload['links']);
        return reset($payload['links']);
    }
}
