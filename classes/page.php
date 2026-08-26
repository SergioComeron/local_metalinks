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
 * Mustache context builder for the meta-link map page.
 *
 * @package   local_metalinks
 * @copyright 2026, Sergio Comerón <info@sergiocomeron.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_metalinks;

defined('MOODLE_INTERNAL') || die();

/**
 * Turns analyser payload + request filters into template data.
 */
class page {
    /**
     * Export the page context.
     *
     * @param array $payload Analyser payload.
     * @param array $filters Current GET filters.
     * @param bool $canmanage Whether the user can enable/disable instances.
     * @param \moodle_url $pageurl Map page URL.
     * @return array
     */
    public function export(array $payload, array $filters, bool $canmanage, \moodle_url $pageurl): array {
        $stats = $payload['stats'];
        $sesskey = sesskey();

        $categories = [0 => get_string('filtercategory_all', 'local_metalinks')];
        $categories += \core_course_category::make_categories_list();

        $categoryoptions = [];
        $selectedcat = (int) ($filters['categoryid'] ?? 0);
        foreach ($categories as $id => $name) {
            $categoryoptions[] = [
                'id' => $id,
                'name' => $name,
                'selected' => (int) $id === $selectedcat,
            ];
        }

        $issuetypeoptions = [[
            'value' => '',
            'label' => get_string('filterissuetype_all', 'local_metalinks'),
            'selected' => ($filters['issuetype'] ?? '') === '',
        ]];
        foreach (analyser::issue_types() as $type) {
            $issuetypeoptions[] = [
                'value' => $type,
                'label' => get_string('issue_' . $type, 'local_metalinks'),
                'selected' => ($filters['issuetype'] ?? '') === $type,
            ];
        }

        $links = [];
        foreach ($payload['links'] as $row) {
            $links[] = $this->export_link($row, $canmanage, $sesskey, $pageurl, $filters);
        }

        $kpis = [
            $this->kpi('links', $stats['links'], 'primary'),
            $this->kpi('courses', $stats['courses'], 'info'),
            $this->kpi('problems', $stats['problems'], $stats['problems'] ? 'danger' : 'success'),
            $this->kpi('cycles', $stats['bytype'][analyser::ISSUE_CYCLE] ?? 0, 'danger'),
            $this->kpi('crossyear', $stats['bytype'][analyser::ISSUE_CROSSYEAR] ?? 0, 'warning'),
            $this->kpi('longchain', $stats['bytype'][analyser::ISSUE_LONGCHAIN] ?? 0, 'info'),
        ];

        $nodecount = count($payload['nodes']);
        $truncatedmsg = '';
        if (!empty($payload['truncated'])) {
            $truncatedmsg = get_string('graphtruncated', 'local_metalinks', (object) [
                'shown' => $nodecount,
                'total' => $stats['courses'],
                'limit' => $payload['maxgraphnodes'],
            ]);
        }

        $legend = [];
        foreach (analyser::issue_types() as $type) {
            $legend[] = [
                'type' => $type,
                'label' => get_string('issue_' . $type, 'local_metalinks'),
                'help' => get_string('issue_' . $type . '_help', 'local_metalinks'),
            ];
        }

        return [
            'pageurl' => $pageurl->out(false),
            'reseturl' => (new \moodle_url('/local/metalinks/index.php'))->out(false),
            'categoryoptions' => $categoryoptions,
            'issuetypeoptions' => $issuetypeoptions,
            'search' => $filters['search'] ?? '',
            'courseid' => $filters['courseid'] ?? 0,
            'problemsonly' => !empty($filters['problemsonly']),
            'kpis' => $kpis,
            'haslinks' => !empty($payload['links']),
            'hasnodes' => $nodecount > 0,
            'truncatedmsg' => $truncatedmsg,
            'links' => $links,
            'legend' => $legend,
            'canmanage' => $canmanage,
            'graphjson' => json_encode([
                'nodes' => $payload['nodes'],
                'edges' => $payload['edges'],
                'issuelabels' => $this->issue_labels(),
                'strings' => [
                    'selected' => get_string('graphselected', 'local_metalinks'),
                    'source' => get_string('legend_source', 'local_metalinks'),
                    'dest' => get_string('legend_dest', 'local_metalinks'),
                    'hidden' => get_string('legend_hidden', 'local_metalinks'),
                    'yearunknown' => get_string('yearunknown', 'local_metalinks'),
                    'focus' => get_string('graphfocus', 'local_metalinks'),
                ],
            ], JSON_UNESCAPED_UNICODE),
        ];
    }

    /**
     * One table row for mustache.
     *
     * @param array $row Link row from the analyser.
     * @param bool $canmanage Manage capability.
     * @param string $sesskey Session key.
     * @param \moodle_url $pageurl Current URL (keeps filters on redirect).
     * @param array $filters Current filters.
     * @return array
     */
    protected function export_link(
        array $row,
        bool $canmanage,
        string $sesskey,
        \moodle_url $pageurl,
        array $filters
    ): array {
        $badges = [];
        foreach ($row['issues'] as $type) {
            $badges[] = [
                'type' => $type,
                'label' => get_string('issue_' . $type, 'local_metalinks'),
                'title' => get_string('issue_' . $type . '_help', 'local_metalinks'),
            ];
        }

        $actionurl = new \moodle_url('/local/metalinks/index.php', array_filter([
            'categoryid' => $filters['categoryid'] ?? 0,
            'courseid' => $filters['courseid'] ?? 0,
            'search' => $filters['search'] ?? '',
            'problemsonly' => !empty($filters['problemsonly']) ? 1 : 0,
            'issuetype' => $filters['issuetype'] ?? '',
            'instanceid' => $row['id'],
            'sesskey' => $sesskey,
        ], static function ($value): bool {
            return $value !== '' && $value !== 0 && $value !== '0';
        }));

        $disableurl = new \moodle_url($actionurl, ['action' => 'disable']);
        $enableurl = new \moodle_url($actionurl, ['action' => 'enable']);

        $sourceyear = $row['sourceyear'] ?: get_string('yearunknown', 'local_metalinks');
        $destyear = $row['destyear'] ?: get_string('yearunknown', 'local_metalinks');

        return [
            'id' => $row['id'],
            'sourceid' => $row['sourceid'],
            'destid' => $row['destid'],
            'sourceshortname' => $row['sourceshortname'],
            'sourcefullname' => $row['sourcefullname'],
            'sourceurl' => $row['sourceurl'],
            'sourceyear' => $sourceyear,
            'destshortname' => $row['destshortname'],
            'destfullname' => $row['destfullname'],
            'desturl' => $row['desturl'],
            'destyear' => $destyear,
            'yearlabel' => $sourceyear . ' → ' . $destyear,
            'enabled' => $row['enabled'],
            'statuslabel' => $row['enabled']
                ? get_string('statusenabled', 'local_metalinks')
                : get_string('statusdisabled', 'local_metalinks'),
            'badges' => $badges,
            'hasissues' => !empty($badges),
            'enrolurl' => $row['enrolurl'],
            'canmanage' => $canmanage,
            'disableurl' => $disableurl->out(false),
            'enableurl' => $enableurl->out(false),
            'broken' => $row['broken'],
        ];
    }

    /**
     * Translated labels for every issue type.
     *
     * @return array type => label
     */
    protected function issue_labels(): array {
        $labels = [];
        foreach (analyser::issue_types() as $type) {
            $labels[$type] = get_string('issue_' . $type, 'local_metalinks');
        }
        return $labels;
    }

    /**
     * KPI card payload.
     *
     * @param string $key Language suffix after kpi_.
     * @param int $value Counter.
     * @param string $tone Bootstrap tone.
     * @return array
     */
    protected function kpi(string $key, int $value, string $tone): array {
        return [
            'key' => $key,
            'label' => get_string('kpi_' . $key, 'local_metalinks'),
            'value' => $value,
            'tone' => $tone,
            'hasvalue' => $value > 0,
        ];
    }
}
