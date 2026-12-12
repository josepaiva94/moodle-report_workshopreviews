<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

/** A permission-checked data source shared by the report and its exports. */
final class reviews {
    private const TABLES = [
        'justified' => 'workshopform_justified',
        'accumulative' => 'workshopform_accumulative',
        'comments' => 'workshopform_comments',
        'numerrors' => 'workshopform_numerrors',
        'rubric' => 'workshopform_rubric',
    ];

    public readonly \context_module $context;
    public readonly \stdClass $workshop;
    private array $dimensions;
    private array $grademenus = [];
    private array $rubriclevels = [];
    public readonly array $groups;
    public readonly bool $allowallgroups;

    public const COLUMNS = ['submission', 'author', 'reviewer', 'criterion', 'score', 'comment', 'overall'];

    public static function can_view(\context_module $context): bool {
        return has_all_capabilities(['mod/workshop:view', 'mod/workshop:viewallassessments',
                'mod/workshop:viewallsubmissions'], $context);
    }

    public function __construct(\cm_info $cm, private readonly bool $personal = false) {
        global $DB;
        $this->context = \context_module::instance($cm->id);
        if ($personal) {
            require_capability('mod/workshop:view', $this->context);
        } else {
            require_all_capabilities(['mod/workshop:view', 'mod/workshop:viewallassessments',
                'mod/workshop:viewallsubmissions'], $this->context);
        }
        $this->workshop = $DB->get_record('workshop', ['id' => $cm->instance], '*', MUST_EXIST);
        $mode = (int)groups_get_activity_groupmode($cm);
        $this->groups = $mode ? groups_get_activity_allowed_groups($cm) : [];
        $this->allowallgroups = $mode !== SEPARATEGROUPS || has_capability('moodle/site:accessallgroups', $this->context);
        $this->load_criteria();
    }

    private function load_criteria(): void {
        global $DB;
        $table = self::TABLES[$this->workshop->strategy] ?? null;
        $this->dimensions = $table && $DB->get_manager()->table_exists($table) ? $DB->get_records($table, ['workshopid' => $this->workshop->id], 'sort, id') : [];
        if ($this->workshop->strategy === 'rubric' && $this->dimensions) {
            $levels = $DB->get_records_list('workshopform_rubric_levels', 'dimensionid', array_keys($this->dimensions));
            foreach ($levels as $level) {
                $this->rubriclevels[$level->dimensionid][(string)(float)$level->grade] =
                    content_to_text($level->definition, $level->definitionformat);
            }
        }
    }

    public function criteria(): array {
        $labels = [];
        foreach ($this->dimensions as $id => $dimension) {
            $labels[$id] = content_to_text($dimension->description, $dimension->descriptionformat);
        }
        return $labels;
    }

    public function criterion_score(int $id, ?float $grade): string {
        return $this->score($this->dimensions[$id] ?? null, $grade === null ? null : (string)$grade);
    }

    private function score(?\stdClass $dimension, ?string $grade): string {
        if ($grade === null || $this->workshop->strategy === 'comments') {
            return '';
        }
        if ($dimension && $this->workshop->strategy === 'numerrors') {
            return (string)$dimension->{'grade' . (int)$grade};
        }
        $points = (string)(float)$grade;
        if ($dimension && $this->workshop->strategy === 'justified' && !empty($dimension->settings)
                && class_exists(\workshopform_justified\criterion::class)) {
            $levels = \workshopform_justified\criterion::settings($dimension)['levels'];
            if ($levels !== '') {
                return \workshopform_justified\criterion::choices($dimension)[$points] ?? $points;
            }
        }
        if ($dimension && isset($this->rubriclevels[$dimension->id][$points])) {
            return $points . ' — ' . $this->rubriclevels[$dimension->id][$points];
        }
        if (isset($dimension->grade) && $dimension->grade < 0) {
            $this->grademenus[$dimension->grade] ??= make_grades_menu($dimension->grade);
            return $this->grademenus[$dimension->grade][(int)$grade] ?? (string)(float)$grade;
        }
        return (string)(float)$grade;
    }

    /** Labels are shared by the report and the student's own post-release feedback. */
    public static function personal(\cm_info $cm): self {
        return new self($cm, true);
    }

    private function comment(\stdClass $grade, bool $labels = true): string {
        $text = $grade->peercommentformat == FORMAT_HTML
            ? content_to_text($grade->peercomment, FORMAT_HTML) : (string)$grade->peercomment;
        $dim = $this->dimensions[$grade->dimensionid] ?? null;
        if ($this->workshop->strategy === 'justified' && !empty($dim->settings)
                && class_exists(\workshopform_justified\criterion::class)) {
            return \workshopform_justified\criterion::present($dim, $text, $labels);
        }
        return $text;
    }

    public function own_scores(int $assessmentid): array {
        global $DB, $USER;
        $assessment = $DB->get_record_sql('SELECT a.id, a.reviewerid, s.authorid, s.example, a.weight
              FROM {workshop_assessments} a JOIN {workshop_submissions} s ON s.id = a.submissionid
             WHERE a.id = ? AND s.workshopid = ? AND a.grade IS NOT NULL', [$assessmentid, $this->workshop->id], MUST_EXIST);
        if ($assessment->example) {
            $allowed = $assessment->reviewerid == $USER->id || ($assessment->weight == 1 &&
                $DB->record_exists_sql('SELECT 1 FROM {workshop_assessments} a JOIN {workshop_assessments} b
                      ON a.submissionid = b.submissionid WHERE b.id = ? AND a.reviewerid = ? AND a.weight = 0 AND a.grade IS NOT NULL',
                    [$assessmentid, $USER->id]));
        } else {
            $allowed = $this->workshop->phase == \workshop::PHASE_CLOSED && $assessment->authorid == $USER->id;
        }
        if (!$allowed) {
            throw new \moodle_exception('nopermissions', 'error', '', 'reviews');
        }
        $labels = $this->criteria();
        $result = [];
        $grades = $DB->get_records('workshop_grades', ['assessmentid' => $assessmentid, 'strategy' => $this->workshop->strategy]);
        foreach ($grades as $g) {
            $result[$g->dimensionid] = [
                'label' => $labels[$g->dimensionid] ?? '',
                'score' => $this->score($this->dimensions[$g->dimensionid] ?? null, $g->grade),
                'raw' => $this->workshop->strategy === 'comments' ? null : $g->grade,
                'comment' => $this->comment($g),
            ];
        }
        return $result;
    }

    public function range(int $id): ?array {
        $dim = $this->dimensions[$id] ?? null;
        if (!$dim || $this->workshop->strategy === 'comments') {
            return null;
        }
        if (isset($this->rubriclevels[$id])) {
            $scores = array_keys($this->rubriclevels[$id]);
            return [min($scores), max($scores)];
        }
        if ($this->workshop->strategy === 'numerrors') {
            return [0, 1];
        }
        if (empty($dim->grade)) {
            return null;
        }
        return $dim->grade < 0 ? [1, count($this->grademenus[$dim->grade] ?? make_grades_menu($dim->grade))] : [0, $dim->grade];
    }

    /** Use the same discrete values and descriptors as the reviewer's form. */
    public function grade_choices(): array {
        $options = [];
        foreach ($this->dimensions as $id => $dim) {
            if (!$this->range($id) || (isset($dim->weight) && !$dim->weight)) {
                continue;
            }
            $choices = match ($this->workshop->strategy) {
                'justified' => class_exists(\workshopform_justified\criterion::class)
                    ? \workshopform_justified\criterion::choices($dim) : make_grades_menu($dim->grade),
                'accumulative' => make_grades_menu($dim->grade),
                'numerrors' => [$dim->grade0 ?: get_string('no'), $dim->grade1 ?: get_string('yes')],
                'rubric' => array_map(fn($grade) => $this->score($dim, (string)$grade),
                    array_combine(array_keys($this->rubriclevels[$id]), array_keys($this->rubriclevels[$id]))),
                default => [],
            };
            if (count($choices) > 1) {
                ksort($choices, SORT_NUMERIC);
                $options[$id] = $choices;
            }
        }
        return $options;
    }

    /** Independent of the viewer's language. Also used by background synchronisation. */
    public static function grading_signature(\stdClass $workshop): string {
        global $DB;
        $table = self::TABLES[$workshop->strategy] ?? null;
        if (!$table || !$DB->get_manager()->table_exists($table)) {
            return '';
        }
        $dimensions = $DB->get_records($table, ['workshopid' => $workshop->id], 'id');
        $rules = [];
        if ($workshop->strategy === 'rubric' && $dimensions) {
            $rules = $DB->get_records_list('workshopform_rubric_levels', 'dimensionid', array_keys($dimensions), 'id');
        } else if ($workshop->strategy === 'numerrors') {
            $rules = $DB->get_records('workshopform_numerrors_map', ['workshopid' => $workshop->id], 'id');
        } else {
            $scales = array_filter(array_column($dimensions, 'grade'), fn($grade) => $grade < 0);
            if ($scales) {
                $rules = $DB->get_records_list('scale', 'id', array_map('abs', $scales), 'id', 'id, scale');
            }
        }
        return hash('sha256', serialize([$dimensions, $rules]));
    }

    public function validate_group(int $group): bool {
        if ($group && !isset($this->groups[$group])) {
            throw new \invalid_parameter_exception('Group unavailable');
        }
        return $group || $this->allowallgroups;
    }

    /** Each row is one completed assessment criterion. Include overall-only assessments. */
    public function rows(int $group, int $criterion, int $offset = 0, int $limit = 0): \Generator {
        foreach ($this->details($group, $criterion, $offset, $limit) as $record) {
            yield array_intersect_key($record, array_flip(self::COLUMNS));
        }
    }

    public function details(int $group, int $criterion = 0, int $offset = 0, int $limit = 0): \Generator {
        global $DB;
        if ($this->personal || !$this->validate_group($group)) {
            return;
        }
        if ($criterion && !isset($this->dimensions[$criterion])) {
            throw new \invalid_parameter_exception('Criterion unavailable');
        }
        if (!$group && !$this->allowallgroups) {
            return;
        }
        [$author, $authorparams] = \core_user\fields::get_sql_fullname('au');
        [$reviewer, $reviewerparams] = \core_user\fields::get_sql_fullname('ru');
        $params = $authorparams + $reviewerparams + ['workshop' => $this->workshop->id, 'strategy' => $this->workshop->strategy];
        $sql = "SELECT s.title, s.id AS sid, s.authorid, a.id AS aid, a.reviewerid, $author AS author, $reviewer AS reviewer,
                       a.feedbackauthor, a.feedbackauthorformat, g.dimensionid, g.grade, g.peercomment, g.peercommentformat
                  FROM {workshop_submissions} s
                  JOIN {workshop_assessments} a ON a.submissionid = s.id
                  JOIN {user} au ON au.id = s.authorid
                  JOIN {user} ru ON ru.id = a.reviewerid
             LEFT JOIN {workshop_grades} g ON g.assessmentid = a.id AND g.strategy = :strategy
                 WHERE s.workshopid = :workshop AND s.example = 0 AND a.grade IS NOT NULL";
        if ($group) {
            $sql .= " AND EXISTS (SELECT 1 FROM {groups_members} am WHERE am.userid = au.id AND am.groupid = :ag)
                      AND EXISTS (SELECT 1 FROM {groups_members} rm WHERE rm.userid = ru.id AND rm.groupid = :rg)";
            $params += ['ag' => $group, 'rg' => $group];
        }
        if ($criterion) {
            $sql .= ' AND g.dimensionid = :criterion';
            $params['criterion'] = $criterion;
        }
        $sql .= ' ORDER BY s.id, a.id, g.id';
        $showauthor = has_capability('mod/workshop:viewauthornames', $this->context);
        $showreviewer = has_capability('mod/workshop:viewreviewernames', $this->context);
        $hidden = get_string('anonymous', 'report_workshopreviews');
        $labels = $this->criteria();
        $records = $DB->get_recordset_sql($sql, $params, $offset, $limit);
        try {
            foreach ($records as $record) {
                $id = $record->dimensionid;
                $label = $id ? ($labels[$id] ?? get_string('criterionid', 'report_workshopreviews', $id)) : '';
                yield [
                    'sid' => $record->sid, 'aid' => $record->aid, 'dim' => (int)$id,
                    'authorid' => $record->authorid, 'reviewerid' => $record->reviewerid,
                    'raw' => $record->grade === null || !$this->range((int)$id) ? null : (float)$record->grade,
                    'submission' => $record->title,
                    'author' => $showauthor ? $record->author : $hidden,
                    'reviewer' => $showreviewer ? $record->reviewer : $hidden,
                    'showboth' => $showreviewer && $showauthor,
                    'criterion' => $label,
                    'score' => $this->score($this->dimensions[$id] ?? null, $record->grade),
                    'comment' => $this->comment($record),
                    'written' => $this->comment($record, false),
                    'overall' => content_to_text((string)$record->feedbackauthor, $record->feedbackauthorformat),
                ];
            }
        } finally {
            $records->close();
        }
    }

}
