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
 * Loads meta enrolments and classifies relationship problems.
 *
 * @package   local_metalinks
 * @copyright 2026, Sergio Comerón <info@sergiocomeron.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_metalinks;

/**
 * Builds the directed graph of course meta links and the issue list.
 */
class analyser {
    /** Issue: A→B and a path back to A (including A↔B). */
    public const ISSUE_CYCLE = 'cycle';
    /** Issue: origin and destination belong to different academic years. */
    public const ISSUE_CROSSYEAR = 'crossyear';
    /** Issue: more than one meta instance for the same origin→destination pair. */
    public const ISSUE_DUPLICATE = 'duplicate';
    /** Issue: origin course no longer exists. */
    public const ISSUE_BROKEN = 'broken';
    /** Issue: meta enrolment method is disabled. */
    public const ISSUE_DISABLED = 'disabled';
    /** Issue: chain of three or more courses (A→B→C). */
    public const ISSUE_LONGCHAIN = 'longchain';
    /** Issue: origin course is still visible (UDIMA convention hides it). */
    public const ISSUE_SOURCEVISIBLE = 'sourcevisible';

    /**
     * Load meta enrolments, detect issues and apply filters.
     *
     * @param array $filters Keys: categoryid, courseid, search, problemsonly, issuetype.
     * @return array Payload with nodes, edges, issues, stats and filter metadata.
     */
    public function build(array $filters = []): array {
        global $CFG;

        $extraregex = (string) get_config('local_metalinks', 'yearregex');
        $maxnodes = (int) get_config('local_metalinks', 'maxgraphnodes');
        if ($maxnodes <= 0) {
            $maxnodes = 200;
        }

        $rows = $this->load_rows();
        $categories = $this->load_categories($rows);
        $enriched = $this->enrich($rows, $categories, $extraregex);
        $this->detect_issues($enriched);

        $allissues = $this->collect_issues($enriched);
        $filtered = $this->apply_filters($enriched, $filters, $categories);

        $nodes = $this->build_nodes($filtered, $CFG->wwwroot);
        $edges = $this->build_edges($filtered, $CFG->wwwroot);
        $issues = $this->collect_issues($filtered);

        $truncated = false;
        if (count($nodes) > $maxnodes) {
            $truncated = true;
            $keepids = $this->priority_node_ids($filtered, $maxnodes);
            $nodes = array_values(array_filter($nodes, static function (array $node) use ($keepids): bool {
                return isset($keepids[$node['id']]);
            }));
            $keeplookup = $keepids;
            $edges = array_values(array_filter($edges, static function (array $edge) use ($keeplookup): bool {
                return isset($keeplookup[$edge['from']]) && isset($keeplookup[$edge['to']]);
            }));
        }

        return [
            'nodes' => array_values($nodes),
            'edges' => array_values($edges),
            'issues' => $issues,
            'links' => $this->build_link_rows($filtered, $CFG->wwwroot),
            'stats' => $this->build_stats($enriched, $allissues, $filtered, $issues),
            'truncated' => $truncated,
            'maxgraphnodes' => $maxnodes,
        ];
    }

    /**
     * Known issue type identifiers.
     *
     * @return string[]
     */
    public static function issue_types(): array {
        return [
            self::ISSUE_CYCLE,
            self::ISSUE_CROSSYEAR,
            self::ISSUE_DUPLICATE,
            self::ISSUE_BROKEN,
            self::ISSUE_DISABLED,
            self::ISSUE_LONGCHAIN,
            self::ISSUE_SOURCEVISIBLE,
        ];
    }

    /**
     * Structural problems worth warning about when a meta instance is saved.
     *
     * Visible origin is omitted: it is a convention, not a broken link, and
     * would fire on almost every new classroom before the origin is hidden.
     *
     * @return string[]
     */
    public static function issues_to_warn(): array {
        return [
            self::ISSUE_CYCLE,
            self::ISSUE_CROSSYEAR,
            self::ISSUE_DUPLICATE,
            self::ISSUE_BROKEN,
            self::ISSUE_LONGCHAIN,
        ];
    }

    /**
     * Issue types for one enrol instance after analysing the whole graph.
     *
     * @param int $enrolid Enrol record id.
     * @return string[]
     */
    public function issues_for_enrol(int $enrolid): array {
        $payload = $this->build();
        foreach ($payload['links'] as $row) {
            if ((int) $row['id'] === $enrolid) {
                return $row['issues'];
            }
        }
        return [];
    }

    /**
     * Fetch every meta enrolment with origin and destination course fields.
     *
     * @return array
     */
    protected function load_rows(): array {
        global $DB;

        $sql = "SELECT e.id, e.courseid, e.customint1 AS sourceid, e.status, e.timemodified,
                       dest.fullname AS destfullname, dest.shortname AS destshortname,
                       dest.visible AS destvisible, dest.category AS destcategory,
                       dest.idnumber AS destidnumber,
                       src.id AS srcrowid, src.fullname AS srcfullname, src.shortname AS srcshortname,
                       src.visible AS srcvisible, src.category AS srccategory, src.idnumber AS srcidnumber
                  FROM {enrol} e
                  JOIN {course} dest ON dest.id = e.courseid
             LEFT JOIN {course} src ON src.id = e.customint1
                 WHERE e.enrol = :enrol
              ORDER BY e.id";

        return $DB->get_records_sql($sql, ['enrol' => 'meta']);
    }

    /**
     * Load category records needed to resolve year tokens from the category path.
     *
     * @param array $rows Enrolment rows.
     * @return array id => category record (id, name, path).
     */
    protected function load_categories(array $rows): array {
        global $DB;

        $catids = [];
        foreach ($rows as $row) {
            if (!empty($row->destcategory)) {
                $catids[(int) $row->destcategory] = true;
            }
            if (!empty($row->srccategory)) {
                $catids[(int) $row->srccategory] = true;
            }
        }
        if (empty($catids)) {
            return [];
        }

        $direct = $DB->get_records_list('course_categories', 'id', array_keys($catids), '', 'id, name, path');
        $allids = [];
        foreach ($direct as $category) {
            foreach (explode('/', trim($category->path, '/')) as $pathid) {
                if ($pathid !== '') {
                    $allids[(int) $pathid] = true;
                }
            }
        }
        if (empty($allids)) {
            return $direct;
        }

        return $DB->get_records_list('course_categories', 'id', array_keys($allids), '', 'id, name, path');
    }

    /**
     * Attach year tokens, category labels and empty issue buckets to each row.
     *
     * @param array $rows Raw enrolment rows.
     * @param array $categories Category records.
     * @param string $extraregex Extra year regex from settings.
     * @return array
     */
    protected function enrich(array $rows, array $categories, string $extraregex): array {
        $enriched = [];
        foreach ($rows as $row) {
            $item = clone $row;
            $item->sourceid = (int) $item->sourceid;
            $item->courseid = (int) $item->courseid;
            $item->broken = empty($item->srcrowid);
            $item->srcpath = $this->category_path_text($item->srccategory ?? 0, $categories);
            $item->destpath = $this->category_path_text($item->destcategory ?? 0, $categories);
            $item->srcyear = academic_year::extract([
                $item->srcpath,
                $item->srcshortname ?? '',
                $item->srcidnumber ?? '',
                $item->srcfullname ?? '',
            ], $extraregex);
            $item->destyear = academic_year::extract([
                $item->destpath,
                $item->destshortname ?? '',
                $item->destidnumber ?? '',
                $item->destfullname ?? '',
            ], $extraregex);
            $item->issues = [];
            $item->issuepaths = [];
            $enriched[(int) $item->id] = $item;
        }
        return $enriched;
    }

    /**
     * Join category names along a category path.
     *
     * @param int $categoryid Leaf category id.
     * @param array $categories Category records.
     * @return string
     */
    protected function category_path_text(int $categoryid, array $categories): string {
        if ($categoryid <= 0 || !isset($categories[$categoryid])) {
            return '';
        }
        $names = [];
        foreach (explode('/', trim($categories[$categoryid]->path, '/')) as $pathid) {
            $pathid = (int) $pathid;
            if (isset($categories[$pathid])) {
                $names[] = $categories[$pathid]->name;
            }
        }
        return implode(' / ', $names);
    }

    /**
     * Classify every loaded link.
     *
     * @param array $items Enriched rows, keyed by enrol id (modified in place).
     */
    protected function detect_issues(array &$items): void {
        $outgoing = [];
        $paircount = [];
        foreach ($items as $item) {
            $outgoing[$item->sourceid][$item->courseid] = true;
            $pair = $item->sourceid . ':' . $item->courseid;
            $paircount[$pair] = ($paircount[$pair] ?? 0) + 1;
        }

        $cyclenodes = $this->find_cycle_nodes($outgoing);
        $chainpaths = $this->find_long_chains($outgoing);

        foreach ($items as $item) {
            if ($item->broken) {
                $item->issues[] = self::ISSUE_BROKEN;
            }
            if ((int) $item->status !== ENROL_INSTANCE_ENABLED) {
                $item->issues[] = self::ISSUE_DISABLED;
            }
            if (!$item->broken && !empty($item->srcvisible)) {
                $item->issues[] = self::ISSUE_SOURCEVISIBLE;
            }
            if (academic_year::differ($item->srcyear, $item->destyear)) {
                $item->issues[] = self::ISSUE_CROSSYEAR;
            }
            $pair = $item->sourceid . ':' . $item->courseid;
            if (($paircount[$pair] ?? 0) > 1) {
                $item->issues[] = self::ISSUE_DUPLICATE;
            }
            if (
                isset($cyclenodes[$item->sourceid]) && isset($cyclenodes[$item->courseid])
                    && $this->edge_in_cycle($item->sourceid, $item->courseid, $outgoing)
            ) {
                $item->issues[] = self::ISSUE_CYCLE;
            }
            foreach ($chainpaths as $path) {
                if ($this->edge_in_path($item->sourceid, $item->courseid, $path)) {
                    $item->issues[] = self::ISSUE_LONGCHAIN;
                    $item->issuepaths[] = $path;
                }
            }
            $item->issues = array_values(array_unique($item->issues));
        }
    }

    /**
     * Nodes that belong to at least one directed cycle.
     *
     * @param array $outgoing Map of source id => [dest id => true].
     * @return array id => true
     */
    protected function find_cycle_nodes(array $outgoing): array {
        $index = 0;
        $stack = [];
        $onstack = [];
        $indices = [];
        $lowlink = [];
        $cyclenodes = [];

        $strongconnect = function (int $node) use (
            &$strongconnect,
            &$index,
            &$stack,
            &$onstack,
            &$indices,
            &$lowlink,
            &$cyclenodes,
            $outgoing
        ): void {
            $indices[$node] = $index;
            $lowlink[$node] = $index;
            $index++;
            $stack[] = $node;
            $onstack[$node] = true;

            foreach (array_keys($outgoing[$node] ?? []) as $dest) {
                if (!array_key_exists($dest, $indices)) {
                    $strongconnect($dest);
                    $lowlink[$node] = min($lowlink[$node], $lowlink[$dest]);
                } else if (!empty($onstack[$dest])) {
                    $lowlink[$node] = min($lowlink[$node], $indices[$dest]);
                }
            }

            if ($lowlink[$node] === $indices[$node]) {
                $component = [];
                do {
                    $member = array_pop($stack);
                    unset($onstack[$member]);
                    $component[] = $member;
                } while ($member !== $node);
                if (count($component) > 1) {
                    foreach ($component as $member) {
                        $cyclenodes[$member] = true;
                    }
                } else if (isset($outgoing[$node][$node])) {
                    $cyclenodes[$node] = true;
                }
            }
        };

        $nodes = [];
        foreach ($outgoing as $src => $dests) {
            $nodes[$src] = true;
            foreach (array_keys($dests) as $dest) {
                $nodes[$dest] = true;
            }
        }
        foreach (array_keys($nodes) as $node) {
            if (!array_key_exists($node, $indices)) {
                $strongconnect($node);
            }
        }

        return $cyclenodes;
    }

    /**
     * Whether the directed edge sits on a cycle (destination can reach origin).
     *
     * @param int $from Origin course id.
     * @param int $to Destination course id.
     * @param array $outgoing Adjacency map.
     * @return bool
     */
    protected function edge_in_cycle(int $from, int $to, array $outgoing): bool {
        if ($from === $to) {
            return true;
        }
        return $this->can_reach($to, $from, $outgoing);
    }

    /**
     * Directed reachability.
     *
     * @param int $start Start course id.
     * @param int $goal Target course id.
     * @param array $outgoing Adjacency map.
     * @return bool
     */
    protected function can_reach(int $start, int $goal, array $outgoing): bool {
        $seen = [$start => true];
        $queue = [$start];
        while (!empty($queue)) {
            $node = array_shift($queue);
            if ($node === $goal) {
                return true;
            }
            foreach (array_keys($outgoing[$node] ?? []) as $next) {
                if (!isset($seen[$next])) {
                    $seen[$next] = true;
                    $queue[] = $next;
                }
            }
        }
        return false;
    }

    /**
     * Maximal simple paths of length >= 2 (three or more courses).
     *
     * @param array $outgoing Adjacency map.
     * @return array[] Each path is a list of course ids.
     */
    protected function find_long_chains(array $outgoing): array {
        $paths = [];
        $nodes = [];
        foreach ($outgoing as $src => $dests) {
            $nodes[$src] = true;
            foreach (array_keys($dests) as $dest) {
                $nodes[$dest] = true;
            }
        }

        foreach (array_keys($nodes) as $start) {
            $this->walk_chains($start, [$start], $outgoing, $paths);
        }

        // Keep maximal paths only (drop A→B→C if A→B→C→D exists).
        $maximal = [];
        foreach ($paths as $path) {
            $key = implode('>', $path);
            $contained = false;
            foreach ($paths as $other) {
                if ($other === $path) {
                    continue;
                }
                $otherkey = implode('>', $other);
                if (str_contains($otherkey, $key)) {
                    $contained = true;
                    break;
                }
            }
            if (!$contained) {
                $maximal[$key] = $path;
            }
        }
        return array_values($maximal);
    }

    /**
     * Depth-first expansion of simple outgoing paths.
     *
     * @param int $current Current course id.
     * @param array $path Course ids from the start.
     * @param array $outgoing Adjacency map.
     * @param array $paths Collected paths of length >= 2 (output).
     */
    protected function walk_chains(int $current, array $path, array $outgoing, array &$paths): void {
        if (count($path) >= 8) {
            if (count($path) >= 3) {
                $paths[] = $path;
            }
            return;
        }
        $extended = false;
        foreach (array_keys($outgoing[$current] ?? []) as $next) {
            if (in_array($next, $path, true)) {
                continue; // Cycle: handled separately.
            }
            $extended = true;
            $this->walk_chains($next, array_merge($path, [$next]), $outgoing, $paths);
        }
        if (!$extended && count($path) >= 3) {
            $paths[] = $path;
        }
    }

    /**
     * Whether a directed edge sits on a path.
     *
     * @param int $from Origin.
     * @param int $to Destination.
     * @param array $path Course ids.
     * @return bool
     */
    protected function edge_in_path(int $from, int $to, array $path): bool {
        $count = count($path);
        for ($i = 0; $i < $count - 1; $i++) {
            if ((int) $path[$i] === $from && (int) $path[$i + 1] === $to) {
                return true;
            }
        }
        return false;
    }

    /**
     * Apply UI filters to the enriched link set.
     *
     * @param array $items Enriched rows.
     * @param array $filters Request filters.
     * @param array $categories Category records.
     * @return array
     */
    protected function apply_filters(array $items, array $filters, array $categories): array {
        $categoryid = (int) ($filters['categoryid'] ?? 0);
        $courseid = (int) ($filters['courseid'] ?? 0);
        $search = trim((string) ($filters['search'] ?? ''));
        $problemsonly = !empty($filters['problemsonly']);
        $issuetype = (string) ($filters['issuetype'] ?? '');
        $neighborhood = [];

        if ($courseid > 0) {
            $neighborhood = $this->neighborhood($items, $courseid, 2);
        }

        $descendantcats = [];
        if ($categoryid > 0) {
            $descendantcats = $this->descendant_category_ids($categoryid, $categories);
        }

        $filtered = [];
        foreach ($items as $id => $item) {
            if ($courseid > 0 && empty($neighborhood[$item->sourceid]) && empty($neighborhood[$item->courseid])) {
                continue;
            }
            if ($categoryid > 0) {
                $srcok = !empty($item->srccategory) && isset($descendantcats[(int) $item->srccategory]);
                $destok = !empty($item->destcategory) && isset($descendantcats[(int) $item->destcategory]);
                if (!$srcok && !$destok) {
                    continue;
                }
            }
            if ($search !== '' && !$this->row_matches_search($item, $search)) {
                continue;
            }
            if ($issuetype !== '' && !in_array($issuetype, $item->issues, true)) {
                continue;
            }
            if ($problemsonly && empty($item->issues)) {
                continue;
            }
            $filtered[$id] = $item;
        }

        return $filtered;
    }

    /**
     * Category id plus every descendant found in the already-loaded set.
     *
     * @param int $categoryid Root category.
     * @param array $categories Category records.
     * @return array id => true
     */
    protected function descendant_category_ids(int $categoryid, array $categories): array {
        $ids = [$categoryid => true];
        $needle = '/' . $categoryid . '/';
        foreach ($categories as $category) {
            $path = '/' . trim($category->path, '/') . '/';
            if (str_contains($path, $needle) || (int) $category->id === $categoryid) {
                $ids[(int) $category->id] = true;
            }
        }
        return $ids;
    }

    /**
     * Courses within N undirected hops of a starting course.
     *
     * @param array $items Enriched rows.
     * @param int $courseid Start course.
     * @param int $hops Hop limit.
     * @return array id => true
     */
    protected function neighborhood(array $items, int $courseid, int $hops): array {
        $undirected = [];
        foreach ($items as $item) {
            $undirected[$item->sourceid][$item->courseid] = true;
            $undirected[$item->courseid][$item->sourceid] = true;
        }
        $seen = [$courseid => true];
        $frontier = [$courseid];
        for ($i = 0; $i < $hops; $i++) {
            $next = [];
            foreach ($frontier as $node) {
                foreach (array_keys($undirected[$node] ?? []) as $neighbour) {
                    if (!isset($seen[$neighbour])) {
                        $seen[$neighbour] = true;
                        $next[] = $neighbour;
                    }
                }
            }
            $frontier = $next;
        }
        return $seen;
    }

    /**
     * Case-insensitive search against names, shortnames and years.
     *
     * @param \stdClass $item Enriched row.
     * @param string $search Needle.
     * @return bool
     */
    protected function row_matches_search(\stdClass $item, string $search): bool {
        $haystack = implode(' ', [
            $item->srcshortname ?? '',
            $item->srcfullname ?? '',
            $item->destshortname ?? '',
            $item->destfullname ?? '',
            $item->srcyear ?? '',
            $item->destyear ?? '',
            $item->srcpath ?? '',
            $item->destpath ?? '',
            (string) $item->sourceid,
            (string) $item->courseid,
        ]);
        return \core_text::strpos(\core_text::strtolower($haystack), \core_text::strtolower($search)) !== false;
    }

    /**
     * Graph nodes for the filtered set.
     *
     * @param array $items Filtered rows.
     * @param string $wwwroot Site wwwroot.
     * @return array
     */
    protected function build_nodes(array $items, string $wwwroot): array {
        $nodes = [];
        foreach ($items as $item) {
            $this->ensure_node($nodes, $item, true, $wwwroot);
            $this->ensure_node($nodes, $item, false, $wwwroot);
        }
        return array_values($nodes);
    }

    /**
     * Add origin or destination node if missing, merging issues and role.
     *
     * @param array $nodes Node map (output).
     * @param \stdClass $item Enriched row.
     * @param bool $issource Whether to add the origin.
     * @param string $wwwroot Site wwwroot.
     */
    protected function ensure_node(array &$nodes, \stdClass $item, bool $issource, string $wwwroot): void {
        $id = $issource ? $item->sourceid : $item->courseid;
        $role = $issource ? 'source' : 'dest';
        if (!isset($nodes[$id])) {
            $missing = $issource && $item->broken;
            $nodes[$id] = [
                'id' => $id,
                'label' => $issource
                    ? ($item->srcshortname ?: get_string('missingcourse', 'local_metalinks', $id))
                    : ($item->destshortname ?: (string) $id),
                'fullname' => $issource
                    ? ($item->srcfullname ?: get_string('missingcourse', 'local_metalinks', $id))
                    : ($item->destfullname ?: (string) $id),
                'visible' => $issource ? (int) ($item->srcvisible ?? 0) : (int) ($item->destvisible ?? 0),
                'year' => $issource ? $item->srcyear : $item->destyear,
                'category' => $issource ? $item->srcpath : $item->destpath,
                'missing' => $missing,
                'issues' => [],
                'roles' => [],
                'url' => $missing ? '' : $wwwroot . '/course/view.php?id=' . $id,
            ];
        }
        $nodes[$id]['roles'][$role] = true;
        foreach ($item->issues as $issue) {
            if ($issue === self::ISSUE_SOURCEVISIBLE && !$issource) {
                continue;
            }
            if ($issue === self::ISSUE_BROKEN && !$issource) {
                continue;
            }
            $nodes[$id]['issues'][] = $issue;
        }
        $nodes[$id]['issues'] = array_values(array_unique($nodes[$id]['issues']));
        $nodes[$id]['role'] = count($nodes[$id]['roles']) > 1 ? 'both' : $role;
    }

    /**
     * Graph edges for the filtered set.
     *
     * @param array $items Filtered rows.
     * @param string $wwwroot Site wwwroot.
     * @return array
     */
    protected function build_edges(array $items, string $wwwroot): array {
        $edges = [];
        foreach ($items as $item) {
            $edges[] = [
                'id' => (int) $item->id,
                'from' => $item->sourceid,
                'to' => $item->courseid,
                'status' => (int) $item->status,
                'issues' => $item->issues,
                'enrolurl' => $wwwroot . '/enrol/instances.php?id=' . $item->courseid,
            ];
        }
        return $edges;
    }

    /**
     * Table rows for the filtered set.
     *
     * @param array $items Filtered rows.
     * @param string $wwwroot Site wwwroot.
     * @return array
     */
    protected function build_link_rows(array $items, string $wwwroot): array {
        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                'id' => (int) $item->id,
                'sourceid' => $item->sourceid,
                'destid' => $item->courseid,
                'sourceshortname' => $item->srcshortname ?: get_string('missingcourse', 'local_metalinks', $item->sourceid),
                'sourcefullname' => $item->srcfullname ?: '',
                'sourceurl' => $item->broken ? '' : $wwwroot . '/course/view.php?id=' . $item->sourceid,
                'sourceyear' => $item->srcyear,
                'sourcevisible' => !empty($item->srcvisible),
                'destshortname' => $item->destshortname,
                'destfullname' => $item->destfullname,
                'desturl' => $wwwroot . '/course/view.php?id=' . $item->courseid,
                'destyear' => $item->destyear,
                'status' => (int) $item->status,
                'enabled' => (int) $item->status === ENROL_INSTANCE_ENABLED,
                'issues' => $item->issues,
                'enrolurl' => $wwwroot . '/enrol/instances.php?id=' . $item->courseid,
                'broken' => $item->broken,
            ];
        }
        return $rows;
    }

    /**
     * Flatten issues for lists and counters.
     *
     * @param array $items Rows.
     * @return array
     */
    protected function collect_issues(array $items): array {
        $issues = [];
        foreach ($items as $item) {
            foreach ($item->issues as $type) {
                $issues[] = [
                    'enrolid' => (int) $item->id,
                    'type' => $type,
                    'sourceid' => $item->sourceid,
                    'destid' => $item->courseid,
                    'sourceshortname' => $item->srcshortname ?: get_string('missingcourse', 'local_metalinks', $item->sourceid),
                    'destshortname' => $item->destshortname,
                    'path' => !empty($item->issuepaths) ? implode(' → ', reset($item->issuepaths)) : '',
                ];
            }
        }
        return $issues;
    }

    /**
     * KPI counters for the unfiltered site and the current filter.
     *
     * @param array $all All enriched rows.
     * @param array $allissues Flattened issues (all).
     * @param array $filtered Filtered rows.
     * @param array $filteredissues Flattened issues (filtered).
     * @return array
     */
    protected function build_stats(array $all, array $allissues, array $filtered, array $filteredissues): array {
        $counttypes = static function (array $issues): array {
            $counts = [];
            foreach (analyser::issue_types() as $type) {
                $counts[$type] = 0;
            }
            $seen = [];
            foreach ($issues as $issue) {
                $key = $issue['enrolid'] . ':' . $issue['type'];
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $counts[$issue['type']]++;
            }
            return $counts;
        };

        $courses = [];
        foreach ($filtered as $item) {
            $courses[$item->sourceid] = true;
            $courses[$item->courseid] = true;
        }

        return [
            'links' => count($filtered),
            'linksall' => count($all),
            'courses' => count($courses),
            'problems' => count(array_filter($filtered, static function ($item): bool {
                return !empty($item->issues);
            })),
            'bytype' => $counttypes($filteredissues),
            'bytypeall' => $counttypes($allissues),
        ];
    }

    /**
     * Prefer nodes that participate in issues when the graph must be truncated.
     *
     * @param array $items Filtered rows.
     * @param int $maxnodes Maximum nodes to keep.
     * @return array id => true
     */
    protected function priority_node_ids(array $items, int $maxnodes): array {
        $priority = [];
        $rest = [];
        foreach ($items as $item) {
            $bucket = !empty($item->issues) ? 'priority' : 'rest';
            if ($bucket === 'priority') {
                $priority[$item->sourceid] = true;
                $priority[$item->courseid] = true;
            } else {
                $rest[$item->sourceid] = true;
                $rest[$item->courseid] = true;
            }
        }
        $keep = [];
        foreach (array_keys($priority + $rest) as $id) {
            $keep[$id] = true;
            if (count($keep) >= $maxnodes) {
                break;
            }
        }
        return $keep;
    }
}
