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
 * Course meta-link map.
 *
 * @package   local_metalinks
 * @copyright 2026, Sergio Comerón <info@sergiocomeron.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(dirname($_SERVER['SCRIPT_FILENAME'], 3) . '/config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_metalinks');

$context = context_system::instance();
require_capability('local/metalinks:view', $context);
$canmanage = has_capability('local/metalinks:manage', $context);

$action = optional_param('action', '', PARAM_ALPHA);
$instanceid = optional_param('instanceid', 0, PARAM_INT);
$filters = [
    'categoryid' => optional_param('categoryid', 0, PARAM_INT),
    'courseid' => optional_param('courseid', 0, PARAM_INT),
    'search' => optional_param('search', '', PARAM_RAW_TRIMMED),
    'problemsonly' => optional_param('problemsonly', 0, PARAM_BOOL),
    'issuetype' => optional_param('issuetype', '', PARAM_ALPHANUMEXT),
];

$pageurl = new moodle_url('/local/metalinks/index.php', array_filter($filters, static function ($value): bool {
    return $value !== '' && $value !== 0 && $value !== '0' && $value !== false;
}));

if ($action && $instanceid) {
    require_capability('local/metalinks:manage', $context);
    require_sesskey();
    $instance = $DB->get_record('enrol', ['id' => $instanceid, 'enrol' => 'meta'], '*', MUST_EXIST);
    $plugin = enrol_get_plugin('meta');
    if ($action === 'disable') {
        $plugin->update_status($instance, ENROL_INSTANCE_DISABLED);
        redirect($pageurl, get_string('disabledok', 'local_metalinks'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($action === 'enable') {
        $plugin->update_status($instance, ENROL_INSTANCE_ENABLED);
        redirect($pageurl, get_string('enabledok', 'local_metalinks'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($action === 'notify') {
        $sent = (new \local_metalinks\teacher_notifier())->notify($instanceid);
        if ($sent) {
            redirect(
                $pageurl,
                get_string('notifyok', 'local_metalinks', $sent),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
        }
        redirect(
            $pageurl,
            get_string('notifynone', 'local_metalinks'),
            null,
            \core\output\notification::NOTIFY_WARNING
        );
    }
}

$PAGE->set_url($pageurl);
$PAGE->set_title(get_string('pageheading', 'local_metalinks'));
$PAGE->set_heading(get_string('pageheading', 'local_metalinks'));

$payload = (new \local_metalinks\analyser())->build($filters);
$contextdata = (new \local_metalinks\page())->export($payload, $filters, $canmanage, $pageurl);

$PAGE->requires->js_call_amd('local_metalinks/graph', 'init', []);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_metalinks/index', $contextdata);
echo $OUTPUT->footer();
