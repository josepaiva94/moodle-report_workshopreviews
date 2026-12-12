<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

/** A paper is the unit of consistency. One decision per assessment, one native override per paper. */
final class moderation {
    public const TABLE = 'report_workshopreviews_mod';
    public readonly \stdClass $paper;
    public readonly array $assessments;
    public readonly array $scores;
    public readonly array $history;
    public readonly array $active;
    private readonly ?\stdClass $last;

    private function __construct(private \cm_info $cm, private \stdClass $workshop, int $sid,
            private string $grid, private ?reviews $report = null, private int $group = 0) {
        global $DB;
        $this->paper = $DB->get_record('workshop_submissions', [
            'id' => $sid, 'workshopid' => $workshop->id, 'example' => 0,
        ], 'id, authorid, grade, gradeover, gradeoverby, timemodified', MUST_EXIST);
        $this->assessments = $DB->get_records('workshop_assessments', ['submissionid' => $sid],
            'id', 'id, reviewerid, weight, grade, timemodified');
        $scores = [];
        $rows = $DB->get_records_sql('SELECT g.id, g.assessmentid, g.dimensionid, g.grade
              FROM {workshop_grades} g JOIN {workshop_assessments} a ON a.id = g.assessmentid
             WHERE a.submissionid = ? AND g.strategy = ? AND g.grade IS NOT NULL ORDER BY g.id', [$sid, $workshop->strategy]);
        foreach ($rows as $row) {
            $scores[$row->assessmentid][$row->dimensionid] = (float)$row->grade;
        }
        $this->scores = $scores;
        $history = $DB->get_records(self::TABLE, ['contextid' => $cm->context->id, 'submissionid' => $sid], 'id DESC');
        $active = [];
        foreach ($history as $entry) {
            $entry->data = json_decode($entry->payload, true, 16, JSON_THROW_ON_ERROR);
            if ($entry->active) {
                $active[$entry->assessmentid] = $entry;
            }
        }
        $this->last = reset($history) ?: null;
        $this->history = $history;
        $this->active = $active;
    }

    /** Never display a paper-wide result to a teacher who can only see a subset of its reviews. */
    public static function for_report(reviews $report, int $group, int $sid): self {
        global $DB;
        $context = $report->context;
        require_all_capabilities(['mod/workshop:view', 'mod/workshop:viewallassessments',
            'mod/workshop:viewallsubmissions', 'mod/workshop:overridegrades'], $context);
        if (!$report->validate_group($group)) {
            throw new \moodle_exception('modgroup', dashboard::COMPONENT);
        }
        $cm = get_fast_modinfo($report->workshop->course)->get_cm($context->instanceid);
        $state = new self($cm, $report->workshop, $sid, reviews::grading_signature($report->workshop), $report, $group);
        if ($group) {
            $members = array_flip($DB->get_fieldset_select('groups_members', 'userid', 'groupid = ?', [$group]));
            if (!isset($members[$state->paper->authorid])) {
                throw new \moodle_exception('modgroup', dashboard::COMPONENT);
            }
            foreach (array_merge($state->assessments, $state->history) as $row) {
                if ($row->reviewerid && !isset($members[$row->reviewerid])) {
                    throw new \moodle_exception('modgroup', dashboard::COMPONENT);
                }
            }
        }
        return $state;
    }

    private function instance(): \workshop {
        return new \workshop($this->workshop, $this->cm, get_course($this->cm->course));
    }

    /** A teacher using native Workshop takes precedence, including clearing a previous override. */
    private function owned(): bool {
        return $this->active && $this->paper->gradeover !== null
            && grade_floats_equal($this->paper->gradeover, $this->last->data['final'])
            && $this->paper->gradeoverby == $this->last->data['owner'];
    }

    public function blocked(): ?string {
        if ($this->workshop->phase != \workshop::PHASE_EVALUATION) {
            return 'modphase';
        }
        if (($this->active || $this->paper->gradeover !== null) && !$this->owned()) {
            return 'modmanual';
        }
        if ($this->workshop->grade <= 0 || $this->workshop->strategy === 'comments' || $this->original() === null ||
                (in_array($this->workshop->strategy, ['justified', 'accumulative']) && !$this->report->grade_choices())) {
            return 'modnoscores';
        }
        return null;
    }

    public function original(): ?float {
        return moderation_grade::weighted($this->assessments, []);
    }

    private function replacements(): array {
        return array_map(fn($entry) => $entry->data['grade'], $this->active);
    }

    private function signature(int $aid): string {
        $assessment = $this->assessments[$aid];
        return hash('sha256', serialize([$this->workshop->strategy, (float)$this->workshop->grade,
            (int)$assessment->reviewerid, (float)$assessment->grade, $this->scores[$aid] ?? []]));
    }

    private function expired(int $aid, \stdClass $entry): bool {
        return !isset($this->assessments[$aid]->grade) || $this->signature($aid) !== $entry->data['source'] ||
            ($entry->actionname === 'criteria' && ($entry->data['grid'] ?? null) !== $this->grid);
    }

    /** A direct link to Compare may bypass the native view event after an external edit. */
    public function needs_sync(): bool {
        if (!$this->active) {
            return false;
        }
        if (!$this->owned() || grade_floats_different($this->paper->gradeover,
                moderation_grade::weighted($this->assessments, $this->replacements()))) {
            return true;
        }
        foreach ($this->active as $aid => $entry) {
            if ($this->expired($aid, $entry)) {
                return true;
            }
        }
        return false;
    }

    public function snapshot(): string {
        return hash('sha256', serialize([$this->cm->id, $this->group, $this->paper, $this->assessments,
            $this->scores, $this->last?->id, $this->workshop->grade, $this->workshop->strategy, $this->workshop->phase,
            $this->grid]));
    }

    /** Return a server-side proposal only. No grade or history is written by a preview. */
    public function preview(int $aid, array $input): \stdClass {
        global $USER;
        if ($error = $this->blocked()) {
            throw new \moodle_exception($error, dashboard::COMPONENT);
        }
        if ($this->needs_sync()) {
            throw new \moodle_exception('modstale', dashboard::COMPONENT);
        }
        $a = $this->assessments[$aid] ?? null;
        $mode = $input['mode'] ?? '';
        if (!$a || $a->grade === null || (!$a->weight && $mode !== 'restore')) {
            throw new \moodle_exception('modinvalid', dashboard::COMPONENT);
        }
        $reason = trim($input['reason'] ?? '');
        if (!preg_match('/[^\s\p{Z}\p{Cf}]/u', $reason) || \core_text::strlen($reason) > 2000) {
            throw new \moodle_exception('modreasonerror', dashboard::COMPONENT);
        }
        $replacements = $this->replacements();
        $original = (float)$a->grade;
        $previous = $replacements[$aid] ?? $original;
        $changes = [];
        if ($mode === 'restore' && isset($this->active[$aid])) {
            $grade = $original;
            unset($replacements[$aid]);
        } else if ($mode === 'total') {
            $grade = moderation_grade::percentage($input['total'] ?? '', $this->workshop->grade);
            if (grade_floats_equal($grade, $original) || grade_floats_equal($grade, $previous)) {
                throw new \moodle_exception('modnochange', dashboard::COMPONENT);
            }
            $replacements[$aid] = $grade;
        } else if ($mode === 'criteria') {
            $values = $this->scores[$aid] ?? [];
            $menus = $this->report->grade_choices();
            $sent = $input['scores'] ?? [];
            if (!$menus || array_diff_key($sent, $menus) || array_diff_key($menus, $sent)) {
                throw new \moodle_exception('modinvalid', dashboard::COMPONENT);
            }
            foreach ($menus as $id => $menu) {
                $choice = $sent[$id];
                if (!isset($values[$id]) || !is_scalar($choice) || !isset($menu[(string)$choice])) {
                    throw new \moodle_exception('modinvalid', dashboard::COMPONENT);
                }
                if (grade_floats_different($values[$id], (float)$choice)) {
                    $changes[$id] = [$values[$id], (float)$choice];
                    $values[$id] = (float)$choice;
                }
            }
            if (!$changes || $changes == ($this->active[$aid]->data['changes'] ?? [])) {
                throw new \moodle_exception('modnochange', dashboard::COMPONENT);
            }
            $grade = moderation_grade::calculate($this->instance(), array_intersect_key($values, $menus));
            $replacements[$aid] = $grade;
        } else {
            throw new \moodle_exception('modinvalid', dashboard::COMPONENT);
        }
        $final = moderation_grade::weighted($this->assessments, $replacements);
        return (object)[
            'sid' => $this->paper->id, 'aid' => $aid, 'group' => $this->group, 'userid' => $USER->id,
            'input' => $input, 'snapshot' => $this->snapshot(), 'reason' => $reason, 'mode' => $mode,
            'remaining' => (bool)$replacements,
            'data' => compact('original', 'previous', 'grade', 'changes', 'final') + [
                'source' => $this->signature($aid), 'grid' => $this->grid, 'prior' => $this->paper->gradeover ?? $this->original(),
                'maximum' => $this->workshop->grade, 'owner' => $replacements ? $USER->id : null,
            ],
        ];
    }

    /** Re-check capabilities, group, phase, scale, scores, weights and competing decisions under the paper lock. */
    public static function apply(\cm_info $cm, \stdClass $plan): void {
        global $USER;
        self::locked($plan->sid, function() use ($cm, $plan, $USER) {
            $state = self::for_report(new reviews($cm), $plan->group, $plan->sid);
            if ($plan->userid != $USER->id || !hash_equals($plan->snapshot, $state->snapshot())) {
                throw new \moodle_exception('modstale', dashboard::COMPONENT);
            }
            $fresh = $state->preview($plan->aid, $plan->input);
            if ($fresh->data != $plan->data || $fresh->mode !== $plan->mode || $fresh->reason !== $plan->reason) {
                throw new \moodle_exception('modstale', dashboard::COMPONENT);
            }
            $state->save($fresh->mode, $fresh->data, [$plan->aid], $fresh->remaining, $fresh->reason, $plan->aid);
        });
    }

    private static function locked(int $sid, callable $work): void {
        $lock = \core\lock\lock_config::get_lock_factory(dashboard::COMPONENT)->get_lock("moderate:$sid", 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $work();
        } finally {
            $lock->release();
        }
    }

    /** Append an audit entry and atomically update only the submission override. No reviewer data is written. */
    private function save(string $mode, array $data, array $retire, bool $remaining,
            ?string $reason = null, int $aid = 0): void {
        global $DB, $USER;
        $sid = $this->paper->id;
        $transaction = $DB->start_delegated_transaction();
        try {
            if ($retire) {
                [$in, $params] = $DB->get_in_or_equal($retire);
                $DB->set_field_select(self::TABLE, 'active', 0,
                    "submissionid = ? AND active = 1 AND assessmentid $in", array_merge([$sid], $params));
            }
            $DB->insert_record(self::TABLE, [
                'contextid' => $this->cm->context->id, 'submissionid' => $sid, 'assessmentid' => $aid,
                'userid' => $aid ? $USER->id : 0, 'authorid' => $this->paper->authorid,
                'reviewerid' => $this->assessments[$aid]->reviewerid ?? 0, 'actionname' => $mode,
                'active' => (int)in_array($mode, ['total', 'criteria'], true), 'reason' => $reason,
                'payload' => json_encode($data, JSON_THROW_ON_ERROR), 'timecreated' => time(),
            ]);
            if ($mode !== 'manual') {
                // A concurrent edit from native Workshop does not use this plugin's lock.
                $where = 'id = ?';
                $params = [$sid];
                foreach (['gradeover', 'gradeoverby'] as $field) {
                    if ($this->paper->$field === null) {
                        $where .= " AND $field IS NULL";
                    } else {
                        $where .= " AND $field = ?";
                        $params[] = $this->paper->$field;
                    }
                }
                $override = $remaining ? $data['final'] : null;
                $owner = $remaining ? $data['owner'] : null;
                $DB->execute("UPDATE {workshop_submissions} SET gradeover = ?, gradeoverby = ?, timegraded = ? WHERE $where",
                    array_merge([$override, $owner, time()], $params));
                if (!$DB->record_exists('workshop_submissions', ['id' => $sid, 'gradeover' => $override, 'gradeoverby' => $owner])) {
                    throw new \moodle_exception('modstale', dashboard::COMPONENT);
                }
                if (grade_floats_different($this->paper->grade, $this->original())) {
                    $this->instance()->aggregate_submission_grades($this->paper->authorid);
                }
                if ($this->workshop->phase == \workshop::PHASE_CLOSED) {
                    // switch_phase() sends grades before dispatching its event. Only refresh this author's work.
                    $raw = $data['final'] === null ? null : grade_floatval($data['final'] * $this->workshop->grade / 100);
                    grade_update('mod/workshop', $this->cm->course, 'mod', 'workshop', $this->workshop->id, 0,
                        (object)['userid' => $this->paper->authorid, 'rawgrade' => $raw, 'dategraded' => time()]);
                }
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
    }

    /** A Workshop reset can keep submissions. Drop only the overrides still owned by this plugin. */
    public static function forget_context(int $contextid): void {
        global $DB;
        $ids = $DB->get_fieldset_select(self::TABLE, 'DISTINCT submissionid', 'contextid = ? AND active = 1', [$contextid]);
        foreach ($ids as $id) {
            $last = $DB->get_records(self::TABLE, ['contextid' => $contextid, 'submissionid' => $id], 'id DESC', 'id,payload', 0, 1);
            $data = json_decode(reset($last)->payload, true, 16, JSON_THROW_ON_ERROR);
            $DB->execute('UPDATE {workshop_submissions} SET gradeover = NULL, gradeoverby = NULL
                           WHERE id = ? AND gradeover = ? AND gradeoverby = ?', [$id, $data['final'], $data['owner']]);
        }
        $DB->delete_records(self::TABLE, ['contextid' => $contextid]);
    }

    /** Reconcile edited/reopened papers. Ordinary native recalculation keeps gradeover intact. */
    public static function sync(\cm_info $cm, int $sid = 0): void {
        global $DB, $CFG;
        $ids = $DB->get_fieldset_sql('SELECT DISTINCT m.submissionid FROM {report_workshopreviews_mod} m
            JOIN {workshop_submissions} s ON s.id = m.submissionid
            WHERE m.contextid = ? AND m.active = 1 AND s.workshopid = ?' . ($sid ? ' AND s.id = ?' : ''),
            $sid ? [$cm->context->id, $cm->instance, $sid] : [$cm->context->id, $cm->instance]);
        if (!$ids) {
            return;
        }
        require_once($CFG->dirroot . '/mod/workshop/locallib.php');
        $workshop = $DB->get_record('workshop', ['id' => $cm->instance], '*', MUST_EXIST);
        $grid = reviews::grading_signature($workshop);
        foreach ($ids as $id) {
            self::locked($id, function() use ($cm, $workshop, $id, $grid) {
                $state = new self($cm, $workshop, $id, $grid);
                if (!$state->active) {
                    return;
                }
                $replacements = $state->replacements();
                $retire = [];
                $prior = $state->last->data['final'];
                $owner = $state->last->data['owner'];
                if (!$state->owned()) {
                    $mode = 'manual';
                    $retire = array_keys($replacements);
                    $replacements = [];
                    $final = $state->paper->gradeover ?? $state->original();
                } else {
                    foreach ($state->active as $aid => $entry) {
                        if ($state->expired($aid, $entry)) {
                            $retire[] = $aid;
                            unset($replacements[$aid]);
                        }
                    }
                    $final = moderation_grade::weighted($state->assessments, $replacements);
                    if ($final === null) {
                        $retire = array_keys($state->active);
                        $replacements = [];
                    }
                    if (!$retire && grade_floats_equal($prior, $final)) {
                        return;
                    }
                    $mode = $retire ? 'expired' : 'refresh';
                }
                $state->save($mode, compact('prior', 'final', 'owner', 'retire') + ['maximum' => $workshop->grade],
                    $retire, (bool)$replacements);
            });
        }
    }
}
