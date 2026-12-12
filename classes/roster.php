<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

/** Group-scoped snapshot of participants, submissions and allocations (never one count per grade). */
final class roster {
    public array $people = [];
    public array $papers = [];
    public array $assigned = [];
    public array $pending = [];
    public array $reviewers = [];
    public array $authors = [];
    public array $finished = [];
    public array $uncovered = [];
    public array $short = [];
    public array $missing = [];
    public array $received = [];
    public array $given = [];
    public readonly bool $showauthors;
    public readonly bool $showreviewers;

    public function __construct(public readonly reviews $report, public readonly int $group, public readonly int $target) {
        global $DB;
        $context = $report->context;
        require_all_capabilities(['mod/workshop:viewallassessments', 'mod/workshop:viewallsubmissions'], $context);
        $this->showauthors = has_capability('mod/workshop:viewauthornames', $context);
        $this->showreviewers = has_capability('mod/workshop:viewreviewernames', $context);
        if (!$report->validate_group($group)) {
            return;
        }
        $cm = get_fast_modinfo($report->workshop->course)->get_cm($context->instanceid);
        $workshop = new \workshop($report->workshop, $cm, get_course($cm->course));
        foreach (['authors' => 'get_potential_authors', 'reviewers' => 'get_potential_reviewers'] as $list => $method) {
            $users = $workshop->$method(false, $group);
            foreach ($users as $user) {
                $this->{$list}[$user->id] = fullname($user);
            }
        }
        $this->people = $this->authors + $this->reviewers;
        $members = $group ? $DB->get_fieldset_select('groups_members', 'userid', 'groupid = ?', [$group]) : [];
        $members = array_flip($members);
        $params = ['workshop' => $report->workshop->id];
        $sql = 'SELECT s.id AS sid, s.authorid, s.title, s.grade AS finalgrade, s.gradeover, a.id AS aid, a.reviewerid, a.grade, a.weight
                  FROM {workshop_submissions} s
             LEFT JOIN {workshop_assessments} a ON a.submissionid = s.id
                 WHERE s.workshopid = :workshop AND s.example = 0 ORDER BY s.id, a.id';
        $records = $DB->get_recordset_sql($sql, $params);
        $submitted = [];
        $outstanding = [];
        try {
            foreach ($records as $item) {
                if ($group && !isset($members[$item->authorid])) {
                    continue;
                }
                $this->papers[$item->sid] = (object)['id' => $item->sid, 'authorid' => $item->authorid, 'title' => $item->title,
                    'graded' => $item->finalgrade !== null || $item->gradeover !== null];
                $submitted[$item->authorid] = true;
                if (!$item->aid || ($group && !isset($members[$item->reviewerid]))) {
                    continue;
                }
                $this->assigned[$item->aid] = $item;
                $this->given[$item->reviewerid][] = $item;
                if ($item->grade === null) {
                    $this->pending[$item->aid] = $item;
                    $outstanding[$item->reviewerid] = true;
                } else if ($item->reviewerid != $item->authorid) {
                    $this->received[$item->sid][] = $item;
                }
            }
        } finally {
            $records->close();
        }
        $this->missing = array_diff_key($this->authors, $submitted);
        $this->finished = array_diff_key(array_intersect_key($this->reviewers, $this->given), $outstanding);
        foreach ($this->papers as $id => $paper) {
            $count = count($this->received[$id] ?? []);
            if (!$count) {
                $this->uncovered[$id] = $paper;
            }
            if ($count < $target) {
                $this->short[$id] = $paper;
            }
        }
    }

    public function metrics(): array {
        return [
            'people' => count($this->people), 'papers' => count($this->papers),
            'assigned' => count($this->assigned), 'completed' => count($this->assigned) - count($this->pending),
            'pending' => count($this->pending), 'uncovered' => count($this->uncovered),
            'short' => count($this->short), 'finished' => count($this->finished), 'missing' => count($this->missing),
        ];
    }

    public function can_manage(): bool {
        return $this->showauthors && $this->showreviewers && has_capability('mod/workshop:allocate', $this->report->context)
            && $this->report->validate_group($this->group);
    }

    public function name(int $id, bool $reviewer): string {
        if ($reviewer ? $this->showreviewers : $this->showauthors) {
            return $this->people[$id] ?? get_string('former', 'report_workshopreviews');
        }
        return get_string('anonymous', 'report_workshopreviews');
    }

    /** Rows for the selected progress indicator. */
    public function listing(string $metric): array {
        $items = [];
        if (in_array($metric, ['people', 'missing', 'finished'])) {
            foreach ($this->$metric as $id => $name) {
                $reviewer = $metric === 'finished';
                $visible = $reviewer ? $this->showreviewers : $this->showauthors;
                if ($metric === 'people') {
                    $visible = $this->showauthors && $this->showreviewers;
                }
                $items[] = [$visible ? $name : get_string('anonymous', 'report_workshopreviews'),
                    $this->showreviewers ? count($this->given[$id] ?? []) : '—'];
            }
        } else if (in_array($metric, ['assigned', 'pending', 'completed'])) {
            foreach ($this->assigned as $item) {
                if (($metric === 'completed' && $item->grade === null) || ($metric === 'pending' && $item->grade !== null)) {
                    continue;
                }
                $items[] = [$item->title, $this->name($item->reviewerid, true),
                    get_string($item->grade === null ? 'pending' : 'completed', 'report_workshopreviews')];
            }
        } else if (in_array($metric, ['papers', 'short', 'uncovered'])) {
            foreach ($this->$metric as $item) {
                $items[] = [$item->title, $this->name($item->authorid, false), count($this->received[$item->id] ?? [])];
            }
        }
        return $items;
    }
}
