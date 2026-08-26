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
 * Tests for academic year extraction.
 *
 * @package   local_metalinks
 * @covers    \local_metalinks\academic_year
 * @copyright 2026, Sergio Comerón <info@sergiocomeron.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(academic_year::class)]
final class academic_year_test extends \basic_testcase {
    public function test_extracts_academic_year_from_fullname(): void {
        $this->assertEquals('2025-26', academic_year::extract(['Álgebra 2025-26']));
        $this->assertEquals('2025-26', academic_year::extract(['Grado 2025/2026']));
        $this->assertEquals('2024-25', academic_year::extract(['Curso 2024/25']));
        $this->assertEquals('2025-26', academic_year::extract(['ASIG-25-26-1S']));
    }

    public function test_extracts_calendar_year_as_fallback(): void {
        $this->assertEquals('2024', academic_year::extract(['Convocatoria 2024']));
    }

    public function test_extracts_from_custom_regex(): void {
        $token = academic_year::extract(['Aula CONV26X'], 'CONV(\d{2})');
        $this->assertEquals('26', $token);
    }

    public function test_returns_null_when_nothing_matches(): void {
        $this->assertNull(academic_year::extract(['Introducción al derecho']));
        $this->assertNull(academic_year::extract(['']));
    }

    public function test_differ_ignores_unknown_and_compatible_tokens(): void {
        $this->assertFalse(academic_year::differ(null, '2025-26'));
        $this->assertFalse(academic_year::differ('2025-26', '2025-26'));
        $this->assertFalse(academic_year::differ('2025', '2025-26'));
        $this->assertTrue(academic_year::differ('2024-25', '2025-26'));
        $this->assertTrue(academic_year::differ('2024', '2025'));
    }
}
