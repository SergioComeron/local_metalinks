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
 * Create a demo category with representative meta-link problems.
 *
 * Usage (from the Moodle root, via the symlink):
 *   php local/metalinks/cli/seed_demo.php
 *
 * @package   local_metalinks
 * @copyright 2026, Sergio Comerón <info@sergiocomeron.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

// Invoked via the Moodle symlink (local/metalinks/cli), not the standalone repo path.
require_once(dirname($_SERVER['SCRIPT_FILENAME'], 4) . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');

[$options, $unrecognized] = cli_get_params(
    ['help' => false, 'reset' => false],
    ['h' => 'help']
);
if ($unrecognized) {
    $unrecognized = implode("\n  ", $unrecognized);
    cli_error(get_string('cliunknowoption', 'admin', $unrecognized));
}
if (!empty($options['help'])) {
    echo "Create demo meta-link scenarios under a dedicated category.\n\n";
    echo "Options:\n";
    echo "  --reset  Delete previous demo categories first.\n";
    echo "  -h       This help.\n";
    exit(0);
}

$admin = get_admin();
if ($admin) {
    \core\session\manager::set_user($admin);
}

$catname = 'Metaenlaces (demo)';
$oldname = 'Grado 2024-25 (demo meta)';

$deletecategory = static function (string $name) use ($DB): void {
    $existing = $DB->get_record('course_categories', ['name' => $name, 'parent' => 0]);
    if ($existing) {
        $coursecat = \core_course_category::get($existing->id, MUST_EXIST, true);
        $coursecat->delete_full(false);
        cli_writeln('Deleted category: ' . $name);
    }
};

if (!empty($options['reset'])) {
    $deletecategory($catname);
    $deletecategory($oldname);
}

$existing = $DB->get_record('course_categories', ['name' => $catname, 'parent' => 0]);
if ($existing) {
    cli_writeln('Demo category already exists (id=' . $existing->id . '). Re-run with --reset to rebuild.');
    cli_writeln($CFG->wwwroot . '/local/metalinks/index.php?categoryid=' . $existing->id);
    exit(0);
}

$oldcat = \core_course_category::create(['name' => $oldname, 'parent' => 0]);
$newcat = \core_course_category::create(['name' => $catname, 'parent' => 0]);

$course = static function (int $categoryid, string $shortname, string $fullname, int $visible): \stdClass {
    return create_course((object) [
        'category' => $categoryid,
        'shortname' => $shortname,
        'fullname' => $fullname,
        'visible' => $visible,
        'summary' => '',
        'summaryformat' => FORMAT_HTML,
    ]);
};

$meta = static function (\stdClass $dest, int $sourceid, int $status = ENROL_INSTANCE_ENABLED) use ($DB): void {
    $DB->insert_record('enrol', [
        'enrol' => 'meta',
        'status' => $status,
        'courseid' => $dest->id,
        'customint1' => $sourceid,
        'timecreated' => time(),
        'timemodified' => time(),
        'sortorder' => 0,
    ]);
};

$oksrc = $course($newcat->id, 'ML-OK-SRC', 'Aula matrícula sana 2025-26', 0);
$okdst = $course($newcat->id, 'ML-OK-DST', 'Aula contenidos sana 2025-26', 1);
$meta($okdst, $oksrc->id);

$cya = $course($newcat->id, 'ML-CY-A', 'Ciclo A 2025-26', 0);
$cyb = $course($newcat->id, 'ML-CY-B', 'Ciclo B 2025-26', 0);
$meta($cya, $cyb->id);
$meta($cyb, $cya->id);

$oldsrc = $course($oldcat->id, 'ML-YR-SRC', 'Origen convocatoria 2024-25', 0);
$newdst = $course($newcat->id, 'ML-YR-DST', 'Destino convocatoria 2025-26', 1);
$meta($newdst, $oldsrc->id);

$cha = $course($newcat->id, 'ML-CH-A', 'Cadena A 2025-26', 0);
$chb = $course($newcat->id, 'ML-CH-B', 'Cadena B 2025-26', 0);
$chc = $course($newcat->id, 'ML-CH-C', 'Cadena C 2025-26', 1);
$meta($chb, $cha->id);
$meta($chc, $chb->id);

$dpsrc = $course($newcat->id, 'ML-DUP-SRC', 'Duplicado origen 2025-26', 0);
$dpdst = $course($newcat->id, 'ML-DUP-DST', 'Duplicado destino 2025-26', 1);
$meta($dpdst, $dpsrc->id);
$meta($dpdst, $dpsrc->id);

$disrc = $course($newcat->id, 'ML-DIS-SRC', 'Desactivado origen 2025-26', 0);
$didst = $course($newcat->id, 'ML-DIS-DST', 'Desactivado destino 2025-26', 1);
$meta($didst, $disrc->id, ENROL_INSTANCE_DISABLED);

$visrc = $course($newcat->id, 'ML-VIS-SRC', 'Origen visible 2025-26', 1);
$vidst = $course($newcat->id, 'ML-VIS-DST', 'Destino de origen visible 2025-26', 1);
$meta($vidst, $visrc->id);

$brdst = $course($newcat->id, 'ML-BR-DST', 'Destino con origen borrado 2025-26', 1);
$meta($brdst, 999999001);

cli_writeln('Demo category created: ' . $catname . ' (id=' . $newcat->id . ')');
cli_writeln($CFG->wwwroot . '/local/metalinks/index.php?categoryid=' . $newcat->id);
