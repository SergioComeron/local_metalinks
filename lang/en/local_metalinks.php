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
 * English language strings for local_metalinks.
 *
 * @package   local_metalinks
 * @copyright 2026, Sergio Comerón <info@sergiocomeron.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['actiondisable'] = 'Disable';
$string['actionenable'] = 'Enable';
$string['actionenrol'] = 'Enrolment methods';
$string['actionnotify'] = 'Notify teachers';
$string['colactions'] = 'Actions';
$string['coldest'] = 'Destination';
$string['colissues'] = 'Issues';
$string['colsource'] = 'Origin';
$string['colstatus'] = 'Status';
$string['colyear'] = 'Year';
$string['confirmdisable'] = 'Disable this meta link? Students will no longer be synchronised from the origin course.';
$string['confirmenable'] = 'Enable this meta link? Students from the origin course will be synchronised into the destination.';
$string['confirmnotify'] = 'Send a message (email) to the editing teachers of the courses in this meta link?';
$string['createwarning'] = 'This meta link has problems: {$a}.';
$string['createwarningmap'] = '<a href="{$a}">Review it on the map</a>.';
$string['disabledok'] = 'Meta link disabled.';
$string['enabledok'] = 'Meta link enabled.';
$string['filterapply'] = 'Apply';
$string['filtercategory'] = 'Category';
$string['filtercategory_all'] = 'All categories';
$string['filtercourse'] = 'Course id';
$string['filterheading'] = 'Filters';
$string['filterissuetype'] = 'Issue type';
$string['filterissuetype_all'] = 'All types';
$string['filterproblems'] = 'Problems only';
$string['filterreset'] = 'Reset';
$string['filtersearch'] = 'Search';
$string['filtersearch_placeholder'] = 'Name, short name or year';
$string['graphempty'] = 'No meta links match the current filters.';
$string['graphfocus'] = 'Show neighbourhood';
$string['graphheading'] = 'Relationships';
$string['graphhelp'] = 'Arrows show where enrolments flow: origin → destination. Drag to pan, scroll to zoom.';
$string['graphselected'] = 'Selected course';
$string['graphtruncated'] = 'The graph shows the {$a->shown} highest-priority courses out of {$a->total} (limit {$a->limit}). Narrow the filters to see the rest.';
$string['issue_broken'] = 'Broken';
$string['issue_broken_help'] = 'The origin course no longer exists.';
$string['issue_crossyear'] = 'Other year';
$string['issue_crossyear_help'] = 'Origin and destination belong to different academic years.';
$string['issue_cycle'] = 'Cycle';
$string['issue_cycle_help'] = 'The origin and destination feed each other (A→B and B→A, or a longer loop).';
$string['issue_disabled'] = 'Disabled';
$string['issue_disabled_help'] = 'The meta enrolment method is disabled.';
$string['issue_duplicate'] = 'Duplicate';
$string['issue_duplicate_help'] = 'More than one meta enrolment exists for the same origin → destination pair.';
$string['issue_longchain'] = 'Chain';
$string['issue_longchain_help'] = 'Enrolments hop through three or more courses (A→B→C).';
$string['issue_sourcevisible'] = 'Visible origin';
$string['issue_sourcevisible_help'] = 'The origin course is still visible. In the usual classroom pattern the origin is hidden.';
$string['kpi_courses'] = 'Courses';
$string['kpi_crossyear'] = 'Other year';
$string['kpi_cycles'] = 'Cycles';
$string['kpi_links'] = 'Meta links';
$string['kpi_longchain'] = 'Chains';
$string['kpi_problems'] = 'With issues';
$string['legend_dest'] = 'Destination (students arrive here)';
$string['legend_hidden'] = 'Hidden course';
$string['legend_ok'] = 'No issue';
$string['legend_source'] = 'Origin (students leave this course)';
$string['legendheading'] = 'Legend';
$string['messageprovider:metalink_warning'] = 'Problematic course meta links';
$string['messageprovider:teacher_warning'] = 'Meta-link warnings for teachers';
$string['metalinks:manage'] = 'Enable or disable course meta-link enrolments from the map';
$string['metalinks:view'] = 'View the course meta-link map';
$string['missingcourse'] = 'Missing course #{$a}';
$string['nometalinks'] = 'There are no course meta links on this site.';
$string['notificationfull'] = '{$a->user} saved a course meta link from {$a->source} to {$a->dest} with these problems: {$a->issues}.';
$string['notificationsmall'] = '{$a->source} → {$a->dest}: {$a->issues}';
$string['notificationsubject'] = 'Problematic meta link in {$a->dest}';
$string['notifynone'] = 'No teachers were found to notify.';
$string['notifyok'] = 'Message sent to {$a} teacher(s).';
$string['opendashboard'] = 'Open map';
$string['pageheading'] = 'Course meta-link map';
$string['pluginname'] = 'Course meta links';
$string['pluginname_desc'] = 'Map and inspect course meta-link enrolments across the site.';
$string['privacy:metadata'] = 'The Course meta links plugin does not store personal data. Site notifications are stored by the Moodle message system.';
$string['setting_maxgraphnodes'] = 'Maximum courses in the graph';
$string['setting_maxgraphnodes_help'] = 'When more courses would be drawn, the graph keeps issue-related courses first and the table still lists every filtered link.';
$string['setting_yearregex'] = 'Extra year regular expression';
$string['setting_yearregex_help'] = 'Optional regex with one capturing group, used when the built-in year patterns do not match. Applied to the category path, short name, id number and full name.';
$string['settingslink'] = 'Open meta-link map';
$string['statusdisabled'] = 'Disabled';
$string['statusenabled'] = 'Enabled';
$string['tableheading'] = 'Meta-link instances';
$string['teacherfull'] = 'The meta link from {$a->source} to {$a->dest} has these problems: {$a->issues}. Please review the enrolment methods of the destination course. This notice was sent by {$a->from}.';
$string['teachersmall'] = '{$a->source} → {$a->dest}: {$a->issues}';
$string['teachersubject'] = 'Please review the meta link to {$a->dest}';
$string['yearunknown'] = '—';
