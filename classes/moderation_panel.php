<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

use core\output\notification;

/** Teacher-only actions embedded in Compare. Filters never redefine the inputs to the grade. */
final class moderation_panel {
    private array $names = [];
    private moderation $state;
    private reviews $report;
    private int $maximum;
    private array $labels;
    private array $menus;

    public function __construct(private roster $roster, private \moodle_url $url) {
        $this->report = $roster->report;
        $this->maximum = (int)$this->report->workshop->grade;
        $this->labels = $this->report->criteria();
    }

    private function grade($raw, ?float $max = null): string {
        return $raw === null ? '—' : format_float($raw * ($max ?? $this->maximum) / 100, 2);
    }

    private function link(int $aid = 0): \moodle_url {
        $url = new \moodle_url($this->url);
        $url->set_anchor('wr-moderation');
        if ($aid) {
            $url->param('moderate', $aid);
        }
        return $url;
    }

    public function context(int $sid, array $columns, array $criteria): array {
        if (!has_capability('mod/workshop:overridegrades', $this->report->context)) {
            return [];
        }
        try {
            $this->state = moderation::for_report($this->report, $this->roster->group, $sid);
            if ($this->report->workshop->phase == \workshop::PHASE_EVALUATION && $this->state->needs_sync()) {
                if (data_submitted()) {
                    require_sesskey();
                    redirect($this->link(), dashboard::label('modstale'), null, notification::NOTIFY_ERROR);
                }
                $cm = get_fast_modinfo($this->report->workshop->course)->get_cm($this->report->context->instanceid);
                moderation::sync($cm, $sid);
                $this->state = moderation::for_report($this->report, $this->roster->group, $sid);
            }
        } catch (\moodle_exception $e) {
            if ($e->errorcode !== 'modgroup') {
                throw $e;
            }
            return ['notice' => $e->getMessage()];
        }
        $state = $this->state;
        $blocked = $state->blocked();
        if ($blocked === 'modphase' && !$state->history) {
            return ['notice' => dashboard::label($blocked)];
        }
        $this->menus = $this->report->grade_choices();
        $rows = [];
        $position = 0;
        foreach ($state->assessments as $id => $assessment) {
            if ($assessment->grade === null) {
                continue;
            }
            $position++;
            $self = $assessment->reviewerid == $state->paper->authorid;
            $name = $self ? dashboard::label('self') : ($this->roster->showreviewers ?
                ($columns[$id] ?? $this->roster->name($assessment->reviewerid, true)) : dashboard::label('reviewnumber', $position));
            $this->names[$id] = $name;
            if (!isset($columns[$id])) {
                continue;
            }
            $active = $state->active[$id] ?? null;
            $rows[] = [
                'name' => $name, 'weight' => dashboard::label('modweight', $assessment->weight),
                'zero' => !$assessment->weight, 'original' => $this->grade($assessment->grade),
                'current' => $this->grade($active->data['grade'] ?? $assessment->grade), 'changed' => (bool)$active,
                'action' => dashboard::label($active ? 'modchange' : 'modedit'),
                'url' => !$blocked && ($active || $assessment->weight) ? $this->link($id)->out(false) : '',
            ];
        }
        $aid = optional_param('moderate', 0, PARAM_INT);
        $result = ['maximum' => $this->maximum, 'entries' => $rows, 'original' => $this->grade($state->original()),
            'current' => $this->grade($state->paper->gradeover ?? $state->original()),
            'count' => $state->active ? dashboard::label('modcount', count($state->active)) : '',
            'notice' => $blocked ? dashboard::label($blocked) : '',
            'showlist' => !$aid || $blocked, 'back' => $this->link()->out(false)];
        if ($blocked === 'modmanual') {
            $result['native'] = (new \moodle_url('/mod/workshop/submission.php', [
                'cmid' => $this->report->context->instanceid, 'id' => $sid]))->out(false);
        }
        if ($aid && !$blocked) {
            if (!isset($columns[$aid]) || !isset($this->names[$aid])) {
                throw new \moodle_exception('modinvalid', dashboard::COMPONENT);
            }
            $result += $this->editor($aid, $criteria);
        }
        if ($state->history) {
            $result['historylabel'] = dashboard::label('modhistory', count($state->history));
            $result['history'] = $this->history();
        }
        return $result;
    }

    private function editor(int $aid, array $criteria): array {
        global $SESSION;
        $state = $this->state;
        $assessment = $state->assessments[$aid];
        $active = $state->active[$aid] ?? null;
        $key = $this->report->context->instanceid;
        $cm = get_fast_modinfo($this->report->workshop->course)->get_cm($key);
        $original = $assessment->grade;
        $current = $active->data['grade'] ?? $original;
        $menus = $this->menus;
        if (array_diff_key($menus, $state->scores[$aid] ?? [])) {
            $menus = [];
        }
        $input = ['mode' => !$assessment->weight ? 'restore' : ($active->actionname ?? ($menus ? 'criteria' : 'total')),
            'reason' => '', 'total' => $active ? $this->grade($current) : '', 'scores' => []];
        $out = ['editurl' => $this->link($aid)->out(false), 'sesskey' => sesskey(), 'snapshot' => $state->snapshot(),
            'reviewtitle' => dashboard::label('modreviewer', $this->names[$aid]), 'reviewgrade' => $this->grade($current),
            'revieworiginal' => $this->grade($original), 'canrestore' => (bool)$active,
            'canedit' => (bool)$assessment->weight, 'totalhint' => dashboard::label('modtotalhint', $this->maximum)];
        if (data_submitted()) {
            require_sesskey();
            $action = required_param('action', PARAM_ALPHA);
            if ($action === 'confirm' || $action === 'edit') {
                $saved = $SESSION->wrmoderation[$key] ?? null;
                if (!$saved || !hash_equals($saved->token, required_param('token', PARAM_ALPHANUM))
                        || $saved->aid != $aid || $saved->sid != $state->paper->id || $saved->group !== $this->roster->group
                        || !hash_equals($saved->snapshot, $state->snapshot())) {
                    redirect($this->link(), dashboard::label('modstale'), null, notification::NOTIFY_ERROR);
                }
                unset($SESSION->wrmoderation[$key]);
                if ($action === 'confirm') {
                    moderation::apply($cm, $saved);
                    redirect($this->link(), dashboard::label($saved->mode === 'restore' ? 'modrestored' : 'modsaved'),
                        null, notification::NOTIFY_SUCCESS);
                }
                $input = $saved->input;
            } else if ($action === 'preview') {
                unset($SESSION->wrmoderation[$key]);
                if (!hash_equals($state->snapshot(), required_param('snapshot', PARAM_ALPHANUM))) {
                    redirect($this->link(), dashboard::label('modstale'), null, notification::NOTIFY_ERROR);
                }
                $input = ['mode' => required_param('mode', PARAM_ALPHA), 'total' => optional_param('total', '', PARAM_RAW_TRIMMED),
                    'reason' => optional_param('reason', '', PARAM_TEXT), 'scores' => optional_param_array('scores', [], PARAM_RAW_TRIMMED)];
                try {
                    $plan = $state->preview($aid, $input);
                    $plan->token = random_string(40);
                    $SESSION->wrmoderation[$key] = $plan;
                    return $out + ['preview' => true, 'token' => $plan->token, 'reason' => $plan->reason,
                        'method' => dashboard::label('mod' . $plan->mode),
                        'proposed' => $this->grade($plan->data['grade']), 'final' => $this->grade($plan->data['final']),
                        'changes' => $this->changes($plan->data['changes'])];
                } catch (\moodle_exception $e) {
                    if ($e->module !== dashboard::COMPONENT) {
                        throw $e;
                    }
                    $out['error'] = $e->getMessage();
                }
            } else {
                throw new \invalid_parameter_exception('Unknown moderation action');
            }
        }
        $fields = [];
        foreach ($menus as $id => $menu) {
            $raw = $state->scores[$aid][$id];
            $choice = $input['scores'][$id] ?? $active->data['changes'][$id][1] ?? $raw;
            $fields[] = ['id' => $id, 'name' => $this->labels[$id],
                'comment' => $criteria[$id]['cells'][$aid][1] ?? '',
                'original' => $menu[(string)$raw] ?? $raw, 'choices' => dashboard::options($menu, $choice)];
        }
        return $out + ['editing' => true, 'reason' => $input['reason'], 'total' => $input['total'],
            'fields' => $fields, 'hasfields' => (bool)$fields, 'bycriteria' => $input['mode'] === 'criteria',
            'bytotal' => $input['mode'] === 'total', 'restoring' => $input['mode'] === 'restore'];
    }

    private function changes(array $changes): array {
        $result = [];
        foreach ($changes as $id => [$before, $after]) {
            $result[] = ['label' => $this->labels[$id] ?? dashboard::label('criterionid', $id),
                'summary' => dashboard::label('modcomparison', (object)compact('before', 'after'))];
        }
        return $result;
    }

    private function history(): array {
        global $DB;
        $items = [];
        $ids = array_unique(array_filter(array_column($this->state->history, 'userid')));
        $users = $ids ? $DB->get_records_list('user', 'id', $ids, '', 'id,' . implode(',', \core_user\fields::get_name_fields())) : [];
        foreach ($this->state->history as $entry) {
            $data = $entry->data;
            $max = $data['maximum'];
            $name = $this->names[$entry->assessmentid] ?? dashboard::label('former');
            $action = $entry->actionname === 'manual' ? 'external' : $entry->actionname;
            $items[] = ['action' => dashboard::label('mod' . $action),
                'teacher' => !$entry->userid ? dashboard::label('modauto') :
                    (isset($users[$entry->userid]) ? fullname($users[$entry->userid]) : dashboard::label('former')),
                'date' => userdate($entry->timecreated), 'reason' => $entry->reason,
                'reviewer' => $entry->assessmentid ? $name : '', 'changes' => $this->changes($data['changes'] ?? []),
                'review' => $entry->assessmentid ? $this->difference($data['previous'], $data['grade'], $max) : '',
                'paper' => $this->difference($data['prior'], $data['final'], $max), 'maximum' => (int)$max];
        }
        return $items;
    }

    private function difference($before, $after, float $max): string {
        return dashboard::label('modcomparison', (object)[
            'before' => $this->grade($before, $max), 'after' => $this->grade($after, $max),
        ]);
    }
}
