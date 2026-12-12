<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

/** Rehearse one intervention against the same cohort at each of the five comparison levels. No writes. */
final class simulator {
    public readonly array $choices;
    public readonly array $names;
    public readonly int $level;
    public readonly bool $configured;
    public readonly array $dimensions;
    private readonly \stdClass $w;
    private readonly \workshop_strategy $strategy;
    private readonly best_comparison $evaluator;
    private array $assessments = [];
    private array $partial = [];

    public function __construct(private roster $roster) {
        global $DB;
        $report = $roster->report;
        $context = $report->context;
        require_all_capabilities(['mod/workshop:view', 'mod/workshop:viewallassessments',
            'mod/workshop:viewallsubmissions', 'mod/workshop:overridegrades'], $context);
        if (!$report->validate_group($roster->group)) {
            throw new \moodle_exception('modgroup', dashboard::COMPONENT);
        }
        $this->w = $report->workshop;
        if ($this->w->evaluation !== 'best' ||
                !in_array($this->w->strategy, ['justified', 'accumulative', 'numerrors', 'rubric'], true)) {
            throw new \moodle_exception('simunsupported', dashboard::COMPONENT);
        }
        $cm = get_fast_modinfo($this->w->course)->get_cm($context->instanceid);
        $instance = new \workshop($this->w, $cm, get_course($cm->course));
        $this->strategy = $instance->grading_strategy_instance();
        $this->dimensions = $this->strategy->get_dimensions_info();
        if ($this->w->gradinggrade <= 0 ||
                !array_filter($this->dimensions, fn($d) => $d->max > $d->min && $d->weight > 0)) {
            throw new \moodle_exception('simnoscale', dashboard::COMPONENT);
        }
        $this->evaluator = new best_comparison($instance);
        $saved = $this->evaluator->configured();
        $this->configured = $saved !== null;
        $level = $saved ?? (int)get_config('workshopeval_best', 'comparison');
        $this->level = in_array($level, best_comparison::LEVELS, true) ? $level : 5;

        // Never reconstruct a reference review from a group-filtered subset of one submission.
        $all = $DB->get_records_sql('SELECT a.id, a.submissionid, a.reviewerid, a.grade, a.weight,
                a.gradinggrade, a.gradinggradeover
              FROM {workshop_assessments} a JOIN {workshop_submissions} s ON s.id = a.submissionid
             WHERE s.workshopid = ? AND s.example = 0 AND
               (a.grade IS NOT NULL OR a.gradinggradeover IS NOT NULL OR a.gradinggrade IS NOT NULL)
             ORDER BY s.id, a.id', [$this->w->id]);
        $hidden = [];
        foreach ($all as $a) {
            if (!isset($roster->assigned[$a->id])) {
                $hidden[$a->submissionid] = true;
            }
        }
        $names = $choices = $position = [];
        foreach ($all as $aid => $a) {
            $sid = $a->submissionid;
            if (isset($hidden[$sid]) || $a->grade === null) {
                $this->partial[$a->reviewerid] = true;
                continue;
            }
            $this->assessments[$aid] = $a;
            $position[$sid] = ($position[$sid] ?? 0) + 1;
            $name = $roster->showreviewers ? $roster->name($a->reviewerid, true) :
                dashboard::label('reviewnumber', $position[$sid]);
            if ($a->reviewerid == $roster->papers[$sid]->authorid) {
                $name .= ' · ' . dashboard::label('self');
            }
            $names[$aid] = $name;
            $choices[$aid] = $roster->papers[$sid]->title . ' · ' . $name;
        }
        $this->names = $names;
        $this->choices = $choices;
    }

    /** Start with the lowest calculated review on the first paper, or its first completed review. */
    public function first(): int {
        $id = (int)array_key_first($this->assessments);
        foreach ($this->assessments as $aid => $a) {
            if ($a->submissionid != $this->assessments[$id]->submissionid) {
                break;
            }
            if ($a->gradinggrade !== null && $a->gradinggrade < ($this->assessments[$id]->gradinggrade ?? INF)) {
                $id = $aid;
            }
        }
        return $id;
    }

    /** Use the strategy recordset, including its treatment of non-scoring dimensions and scales. */
    private function batches(array $papers): array {
        $batches = [];
        $records = $this->strategy->get_assessments_recordset();
        try {
            foreach ($records as $row) {
                if (isset($papers[$row->submissionid], $this->assessments[$row->assessmentid])) {
                    $batches[$row->submissionid][] = $row;
                }
            }
        } finally {
            $records->close();
        }
        return $batches;
    }

    public function modes(int $aid): array {
        if (!isset($this->assessments[$aid])) {
            throw new \moodle_exception('simunavailable', dashboard::COMPONENT);
        }
        $modes = ['current', 'original', 'quality', 'weight'];
        if ($this->w->grade > 0) {
            $modes[] = 'paper';
            if ($this->assessments[$aid]->weight) {
                $modes[] = 'moderate';
            }
        }
        return $modes;
    }

    private function value(string $mode, string $input): ?float {
        if ($mode === 'weight') {
            if (!array_key_exists($input, \workshop::available_assessment_weights_list())) {
                throw new \moodle_exception('simweightinvalid', dashboard::COMPONENT);
            }
            return (int)$input;
        }
        if (in_array($mode, ['quality', 'paper', 'moderate'], true)) {
            $max = $mode === 'quality' ? $this->w->gradinggrade : $this->w->grade;
            if ($mode !== 'moderate' && !preg_match('/^\d+$/D', $input)) {
                throw new \moodle_exception('siminteger', dashboard::COMPONENT, '', (int)$max);
            }
            return moderation_grade::percentage($input, $max);
        }
        return null;
    }

    /** Null grades are omitted by the native aggregate. A real zero is part of the mean. */
    private static function mean(array $values): ?float {
        $values = array_filter($values, fn($v) => $v !== null);
        return $values ? grade_floatval(array_sum($values) / count($values)) : null;
    }

    /** All numbers returned here are raw Workshop percentages, except weights and dimension scores. */
    public function run(int $aid, string $mode = 'current', string $input = ''): array {
        global $DB;
        if (!in_array($mode, $this->modes($aid), true)) {
            throw new \moodle_exception('simunavailable', dashboard::COMPONENT);
        }
        $value = $this->value($mode, trim($input));
        $selected = $this->assessments[$aid];
        $sid = $selected->submissionid;
        $uid = $selected->reviewerid;
        $state = moderation::for_report($this->roster->report, $this->roster->group, $sid);
        if ($state->needs_sync()) {
            throw new \moodle_exception('simstale', dashboard::COMPONENT);
        }
        $manual = !$state->active && $state->paper->gradeover !== null;
        if ($mode === 'moderate' && $manual) {
            throw new \moodle_exception('modmanual', dashboard::COMPONENT);
        }
        $replacements = array_map(fn($entry) => $entry->data['grade'], $state->active);
        $paperbefore = $state->paper->gradeover ?? $state->original();
        $items = $state->assessments;
        if ($mode === 'weight') {
            $items[$aid] = clone $items[$aid];
            $items[$aid]->weight = (int)$value;
        } else if ($mode === 'moderate') {
            $replacements[$aid] = $value;
        }
        $paperafter = match ($mode) {
            'paper' => $value,
            'original' => $state->original(),
            default => $manual ? $paperbefore : moderation_grade::weighted($items, $replacements),
        };

        // A change of strictness applies across the activity, even when simulating just one review.
        $partial = !$this->roster->showreviewers || isset($this->partial[$uid]);
        $papers = [$sid => $aid];
        if (!$partial) {
            foreach ($this->assessments as $id => $a) {
                if ($a->reviewerid == $uid) {
                    $papers[$a->submissionid] = $id;
                }
            }
        }
        $batches = $this->batches($papers);
        $expected = [];
        foreach ($this->assessments as $id => $a) {
            if (isset($papers[$a->submissionid])) {
                $expected[$a->submissionid][$id] = true;
            }
        }
        foreach ($papers as $paperid => $otherid) {
            if (array_diff_key($expected[$paperid], array_flip(array_column($batches[$paperid] ?? [], 'assessmentid')))) {
                throw new \moodle_exception('simgrid', dashboard::COMPONENT);
            }
        }
        $batch = $batches[$sid] ?? [];
        $baseline = $this->evaluator->explain($batch, $this->dimensions, $aid);
        $predicted = $baseline;
        if ($mode === 'weight') {
            foreach ($batch as $row) {
                if ($row->assessmentid == $aid) {
                    $row->assessmentweight = (int)$value;
                }
            }
            $predicted = $this->evaluator->explain($batch, $this->dimensions, $aid);
        }
        $related = [];
        foreach ($papers as $paperid => $otherid) {
            if ($paperid == $sid) {
                continue;
            }
            $other = $this->evaluator->explain($batches[$paperid] ?? [], $this->dimensions);
            foreach ($other as $level => $data) {
                if (!array_key_exists($otherid, $data['automatic'])) {
                    throw new \moodle_exception('simgrid', dashboard::COMPONENT);
                }
                $related[$level][$otherid] = $data['automatic'][$otherid];
            }
        }
        $levels = [];
        foreach ($predicted as $level => $data) {
            $auto = $data['automatic'];
            $before = $effective = $fixed = [];
            foreach ($auto + ($related[$level] ?? []) as $id => $grade) {
                $over = $this->assessments[$id]->gradinggradeover;
                $before[$id] = $over ?? (array_key_exists($id, $auto) ? $baseline[$level]['automatic'][$id] : $grade);
                $fixed[$id] = $mode === 'original' ? null : $over;
                if ($id == $aid && $mode === 'quality') {
                    $fixed[$id] = $value;
                }
                $effective[$id] = $fixed[$id] ?? $grade;
            }
            $included = array_intersect_key($effective, array_flip($papers));
            $levels[$level] = $data + compact('before', 'effective', 'fixed') + [
                'related' => $related[$level] ?? [],
                'beforemean' => $partial ? null : self::mean(array_intersect_key($before, array_flip($papers))),
                'mean' => $partial ? null : self::mean($included),
                'unfixedmean' => $partial ? null : self::mean([$aid => $auto[$aid]] + $included),
            ];
        }
        $saved = $partial ? false : $DB->get_field('workshop_aggregations', 'gradinggrade',
            ['workshopid' => $this->w->id, 'userid' => $uid]);
        return compact('aid', 'sid', 'levels', 'mode', 'paperbefore', 'paperafter', 'partial', 'manual') + [
            'paperraw' => $state->original(), 'paperfixed' => $state->paper->gradeover,
            'moderated' => (bool)$state->active, 'savedmean' => $saved === false ? null : $saved,
            'savedauto' => $selected->gradinggrade, 'savedfixed' => $selected->gradinggradeover,
            'given' => $selected->grade,
            'applied' => $mode === 'original' ? $selected->grade : ($replacements[$aid] ?? $selected->grade),
            'weight' => $selected->weight, 'appliedweight' => $items[$aid]->weight,
            'scores' => $state->scores, 'papers' => $papers,
        ];
    }
}
