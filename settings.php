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
 * Admin settings and external page for local_metalinks.
 *
 * @package   local_metalinks
 * @copyright 2026, Sergio Comerón <info@sergiocomeron.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$ADMIN->add('courses', new admin_externalpage(
    'local_metalinks',
    get_string('pluginname', 'local_metalinks'),
    new moodle_url('/local/metalinks/index.php'),
    'local/metalinks:view'
));

if ($hassiteconfig) {
    $settings = new admin_settingpage(
        'local_metalinks_settings',
        get_string('pluginname', 'local_metalinks')
    );

    $settings->add(new admin_setting_heading(
        'local_metalinks/maplink',
        get_string('settingslink', 'local_metalinks'),
        html_writer::link(
            new moodle_url('/local/metalinks/index.php'),
            get_string('opendashboard', 'local_metalinks'),
            ['class' => 'btn btn-primary']
        )
    ));

    $settings->add(new admin_setting_configtext(
        'local_metalinks/yearregex',
        get_string('setting_yearregex', 'local_metalinks'),
        get_string('setting_yearregex_help', 'local_metalinks'),
        '',
        PARAM_RAW
    ));

    $settings->add(new admin_setting_configtext(
        'local_metalinks/maxgraphnodes',
        get_string('setting_maxgraphnodes', 'local_metalinks'),
        get_string('setting_maxgraphnodes_help', 'local_metalinks'),
        200,
        PARAM_INT
    ));

    $ADMIN->add('localplugins', $settings);
}
