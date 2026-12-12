<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

/** The browser selects a level. All figures come from one server-side simulation. */
final class simulator_panel {
    private const PAGE = '/report/workshopreviews/index.php';
    private simulator $sim;
    private readonly reviews $report;
    private readonly int $max;
    private readonly int $papermax;
    private readonly array $params;

    public function __construct(private roster $roster) {
        $this->report = $roster->report;
        $this->max = (int)$this->report->workshop->gradinggrade;
        $this->papermax = (int)$this->report->workshop->grade;
        $this->params = ['id' => $this->report->context->instanceid, 'group' => $roster->group, 'tab' => 'simulator'];
    }

    private function url(int $aid): string {
        return (new \moodle_url(self::PAGE, ['review' => $aid] + $this->params, 'wr-simulator'))->out(false);
    }

    private function grade(?float $raw, ?int $max = null): string {
        return $raw === null ? '—' : format_float($raw * ($max ?? $this->max) / 100, 2);
    }

    public function content(): string {
        global $OUTPUT;
        if ($submitted = data_submitted()) {
            require_sesskey();
        }
        $context = $this->params + ['sesskey' => sesskey()];
        try {
            $this->sim = new simulator($this->roster);
            if (!$this->sim->choices) {
                return \html_writer::div(dashboard::label('simempty'), 'wr-empty');
            }
            $aid = optional_param('review', $this->sim->first(), PARAM_INT);
            $context['action'] = (new \moodle_url(self::PAGE))->out(false);
            $context['choices'] = dashboard::options($this->sim->choices, $aid);
            $modes = $this->sim->modes($aid);
            $mode = $submitted ? optional_param('mode', 'current', PARAM_ALPHA) : 'current';
            $input = $submitted ? optional_param('value', '', PARAM_RAW_TRIMMED) : '';
            $level = optional_param('detail', optional_param('level', $this->sim->level, PARAM_INT), PARAM_INT);
            if (!in_array($level, best_comparison::LEVELS, true)) {
                $level = $this->sim->level;
            }
            $context += ['url' => $this->url($aid), 'level' => $level, 'value' => $input,
                'max' => $this->max, 'papermax' => $this->papermax];
            foreach ($modes as $key) {
                $max = $key === 'quality' ? $this->max : $this->papermax;
                $context['modes'][] = ['key' => $key, 'label' => dashboard::label('sim' . $key),
                    'hint' => dashboard::label('simhint' . $key), 'selected' => $key === $mode,
                    'prompt' => in_array($key, ['current', 'original']) ? '' : dashboard::label('simvalue' . $key, $max)];
            }
            $result = $this->sim->run($aid, $mode, $input);
            $context['results'] = $this->results($result, $level);
        } catch (\moodle_exception $e) {
            if ($e->module !== dashboard::COMPONENT) {
                throw $e;
            }
            $context['error'] = $e->getMessage();
        }
        return $OUTPUT->render_from_template('report_workshopreviews/simulator', $context);
    }

    private function results(array $r, int $selected): array {
        $aid = $r['aid'];
        $paper = fn($v) => $this->grade($v, $this->papermax);
        $source = $r['moderated'] ? 'simmoderated' : ($r['manual'] ? 'simmanual' : 'simweighted');
        $summary = [
            'name' => $this->sim->names[$aid], 'mode' => dashboard::label('sim' . $r['mode']),
            'compare' => (new \moodle_url(self::PAGE, ['tab' => 'compare', 'sid' => $r['sid']] + $this->params,
                'wr-compare'))->out(false),
            'partial' => $r['partial'], 'haspaper' => $this->papermax > 0,
            'weight' => $r['weight'], 'appliedweight' => $r['appliedweight'], 'weightchange' => $r['weight'] != $r['appliedweight'],
            'given' => $paper($r['given']), 'applied' => $paper($r['applied']),
            'changed' => $paper($r['given']) !== $paper($r['applied']),
            'paper' => $paper($r['paperafter']), 'prior' => $paper($r['paperbefore']),
            'paperchange' => $paper($r['paperafter']) !== $paper($r['paperbefore']),
            'paperraw' => $paper($r['paperraw']), 'source' => dashboard::label($source),
            'paperoverride' => $r['paperfixed'] !== null,
            'saved' => $this->grade($r['savedmean']), 'savedauto' => $this->grade($r['savedauto']),
            'savedfixed' => $r['savedfixed'] !== null ? $this->grade($r['savedfixed']) : '',
            'appliedhint' => dashboard::label('simhint' . $r['mode']),
        ];
        foreach ($r['levels'] as $factor => $data) {
            $summary['levels'][] = $this->level($r, $factor, $data) + ['selected' => $factor === $selected];
        }
        return $summary;
    }

    private function level(array $r, int $factor, array $data): array {
        $aid = $r['aid'];
        $nearest = $data['nearest'];
        $auto = $data['automatic'][$aid];
        $mean = $this->grade($data['mean']);
        $before = $this->grade($data['beforemean']);
        $level = [
            'factor' => $factor, 'label' => ucfirst(get_string('comparisonlevel' . $factor, 'workshopeval_best')),
            'setting' => $factor === $this->sim->level ? dashboard::label($this->sim->configured ? 'simsaved' : 'simdefault') : '',
            'auto' => $this->grade($auto), 'hasauto' => $auto !== null, 'bar' => round($auto ?? 0, 3),
            'effective' => $this->grade($data['effective'][$aid]), 'fixed' => $data['fixed'][$aid] !== null,
            'mean' => $mean, 'previous' => $before !== $mean ? $before : '',
            'unfixed' => $this->grade($data['unfixedmean']), 'total' => $this->grade(min(100, $data['distance'])),
            'rawtotal' => $this->grade($data['distance']),
            'limited' => $data['distance'] > 100, 'nearest' => $this->sim->names[$nearest] ?? '',
            'references' => implode(', ', array_map(fn($id) => $this->sim->names[$id], $data['references'])),
            'tied' => count($data['references']) > 1, 'weightsum' => array_sum(array_column($this->sim->dimensions, 'weight')),
        ];
        foreach ($this->report->criteria() as $id => $title) {
            if (!isset($data['loss'][$id])) {
                continue;
            }
            $dim = $this->sim->dimensions[$id];
            $level['criteria'][] = [
                'title' => $title, 'weightlabel' => dashboard::label('modweight', $dim->weight),
                'score' => $this->report->criterion_score($id, $r['scores'][$aid][$id] ?? null),
                'ref' => $this->report->criterion_score($id, $r['scores'][$nearest][$id] ?? null),
                'loss' => $this->grade($data['loss'][$id]), 'above' => $data['loss'][$id] > 100,
                'gap' => format_float($data['terms'][$id]['gap'], 2),
                'variance' => format_float($data['terms'][$id]['variance'], 2), 'weight' => $dim->weight,
            ];
        }
        foreach ($data['automatic'] as $id => $value) {
            $prior = $this->grade($data['before'][$id]);
            $after = $this->grade($data['effective'][$id]);
            $level['peers'][] = ['reviewer' => $this->sim->names[$id], 'automatic' => $this->grade($value),
                'reference' => in_array($id, $data['references']), 'before' => $prior, 'after' => $after,
                'manual' => $data['fixed'][$id] !== null];
        }
        $total = 0;
        $count = 0;
        foreach ($r['papers'] as $sid => $id) {
            $value = $data['effective'][$id];
            if ($value !== null) {
                $count++;
                $total += $value;
            }
            $level['parts'][] = [
                'title' => $this->roster->papers[$sid]->title, 'link' => $id == $aid ? '' : $this->url($id),
                'value' => $this->grade($value), 'manual' => $data['fixed'][$id] !== null,
            ];
        }
        $level['sum'] = $this->grade($total);
        $level['hasmean'] = $count > 0;
        $level['counted'] = $count;
        return $level;
    }
}
