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
 * Academic year extraction from course and category names.
 *
 * @package   local_metalinks
 * @copyright 2026, Sergio Comerón <info@sergiocomeron.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_metalinks;

/**
 * Normalises academic-year tokens so two courses can be compared.
 */
class academic_year {
    /**
     * Extract a comparable year token from free-text fragments.
     *
     * Prefers academic years (2025-26, 2025/2026, 25-26) over a lone calendar year.
     * Returns null when nothing reliable is found.
     *
     * @param string[] $texts Fragments such as category path, shortname, fullname, idnumber.
     * @param string $extraregex Optional extra regex with a capturing group for the year.
     * @return string|null Normalised token such as "2025-26" or "2025".
     */
    public static function extract(array $texts, string $extraregex = ''): ?string {
        $joined = trim(implode(' ', array_filter($texts, static function ($text): bool {
            return $text !== null && $text !== '';
        })));
        if ($joined === '') {
            return null;
        }

        // 2025-2026, 2025/2026, 2025-26, 2025/26, 2025–26.
        if (preg_match('/(20\d{2})\s*[-–\/]\s*(?:20)?(\d{2})(?!\d)/', $joined, $match)) {
            return $match[1] . '-' . $match[2];
        }

        // 25-26 / 25/26 where the second year is the next one (avoids random 12-15 codes).
        if (preg_match('/(?<!\d)(\d{2})\s*[-–\/]\s*(\d{2})(?!\d)/', $joined, $match)) {
            $start = (int) $match[1];
            $end = (int) $match[2];
            $next = ($start + 1) % 100;
            if ($start >= 20 && $start <= 49 && $end === $next) {
                return '20' . $match[1] . '-' . $match[2];
            }
        }

        if ($extraregex !== '') {
            $result = @preg_match('/' . $extraregex . '/u', $joined, $match);
            if ($result === 1 && !empty($match[1])) {
                return self::normalise_token($match[1]);
            }
        }

        // Lone calendar year, last resort.
        if (preg_match('/(?<!\d)(20\d{2})(?!\d)/', $joined, $match)) {
            return $match[1];
        }

        return null;
    }

    /**
     * Whether two extracted years refer to different convocatorias.
     *
     * Unknown values never flag. A calendar year such as "2025" is compatible
     * with an academic year that starts that year ("2025-26").
     *
     * @param string|null $left First token.
     * @param string|null $right Second token.
     * @return bool
     */
    public static function differ(?string $left, ?string $right): bool {
        if ($left === null || $right === null || $left === '' || $right === '') {
            return false;
        }
        if ($left === $right) {
            return false;
        }
        // Calendar year 2025 is compatible with academic year 2025-26.
        if (str_starts_with($right, $left) || str_starts_with($left, $right)) {
            return false;
        }
        return true;
    }

    /**
     * Normalise a custom-regex capture into the same token space.
     *
     * @param string $raw Captured value.
     * @return string
     */
    private static function normalise_token(string $raw): string {
        $raw = trim($raw);
        if (preg_match('/(20\d{2})\s*[-–\/]\s*(?:20)?(\d{2})/', $raw, $match)) {
            return $match[1] . '-' . $match[2];
        }
        if (preg_match('/(20\d{2})/', $raw, $match)) {
            return $match[1];
        }
        return $raw;
    }
}
