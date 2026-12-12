<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

use core\output\notification;

/** POST, preview, confirm. Nothing is assigned on GET. */
final class management {
    public function __construct(private roster $r, private \cm_info $cm, private \stdClass $course, private \moodle_url $url) {
    }

    private function reminder(array $recipients): void {
        global $SESSION;
        $token = required_param('token', PARAM_ALPHANUM);
        if (!isset($SESSION->wrreminder[$this->cm->id]) || !hash_equals($SESSION->wrreminder[$this->cm->id], $token)) {
            throw new \moodle_exception('stale', dashboard::COMPONENT);
        }
        $ids = array_intersect(optional_param_array('recipients', [], PARAM_INT), array_keys($recipients));
        $text = trim(required_param('message', PARAM_TEXT));
        if (!$ids || $text === '') {
            redirect($this->url, dashboard::label('confirmmessage'), null, notification::NOTIFY_ERROR);
        }
        unset($SESSION->wrreminder[$this->cm->id]);
        [$sent, $failed] = planner::remind($this->r, $ids, $text);
        redirect($this->url, dashboard::label('sent', (object)compact('sent', 'failed')), null,
            $failed ? notification::NOTIFY_WARNING : notification::NOTIFY_SUCCESS);
    }

    public function content(): string {
        global $OUTPUT, $SESSION;
        $r = $this->r;
        $id = $this->cm->id;
        if (!$r->can_manage()) {
            throw new \moodle_exception('nopermissions', 'error', '', 'allocate');
        }
        if (!$r->group && groups_get_activity_groupmode($this->cm) == SEPARATEGROUPS) {
            return $OUTPUT->notification(dashboard::label('selectgroup'), notification::NOTIFY_INFO);
        }
        $phase = $r->report->workshop->phase;
        if (!in_array($phase, [\workshop::PHASE_SUBMISSION, \workshop::PHASE_ASSESSMENT])) {
            return $OUTPUT->notification(dashboard::label('wrongphase'), notification::NOTIFY_INFO);
        }
        $pending = $recipients = [];
        foreach ($r->pending as $item) {
            if ($item->authorid != $item->reviewerid) {
                $pending[] = ['aid' => $item->aid, 'title' => $item->title, 'name' => $r->name($item->reviewerid, true)];
            }
            if (isset($r->reviewers[$item->reviewerid])) {
                $recipients[$item->reviewerid] = ['id' => $item->reviewerid, 'name' => $r->reviewers[$item->reviewerid]];
            }
        }
        $preview = false;
        $excluded = [];
        $slots = [];
        $unmatched = false;
        $mutual = false;
        $token = '';
        if (data_submitted()) {
            require_sesskey();
            $action = required_param('action', PARAM_ALPHA);
            if ($action === 'remind') {
                $this->reminder($recipients);
            }
            if ($action === 'apply') {
                $plan = $SESSION->wrplan[$id] ?? null;
                if (!$plan || !hash_equals($plan->token, required_param('token', PARAM_ALPHANUM)) || $r->group !== $plan->group) {
                    throw new \moodle_exception('stale', dashboard::COMPONENT);
                }
                $count = planner::apply($this->cm, $this->course, $plan, optional_param_array('choice', [], PARAM_INT));
                unset($SESSION->wrplan[$id]);
                redirect($this->url, dashboard::label('applied', $count), null, notification::NOTIFY_SUCCESS);
            }
            $mutual = optional_param('mutual', false, PARAM_BOOL);
            $transfer = array_unique(optional_param_array('transfer', [], PARAM_INT));
            $pairs = optional_param_array('pairs', [], PARAM_ALPHANUMEXT);
            $a = optional_param('personone', 0, PARAM_INT);
            $b = optional_param('persontwo', 0, PARAM_INT);
            if ($a && $b && $a !== $b) {
                $pairs[] = min($a, $b) . '-' . max($a, $b);
            }
            foreach (array_unique($pairs) as $pair) {
                if (preg_match('/^(\d+)-(\d+)$/', $pair, $ids) && isset($r->people[$ids[1]], $r->people[$ids[2]])) {
                    $excluded[$pair] = ['key' => $pair, 'text' => $r->people[$ids[1]] . ' / ' . $r->people[$ids[2]]];
                }
            }
            foreach ($pending as $n => $item) {
                $pending[$n]['checked'] = in_array($item['aid'], $transfer);
            }
            if ($action === 'preview') {
                $preview = true;
                $plan = new planner($r, array_keys($excluded), $mutual, $transfer);
                $choices = $plan->propose();
                foreach ($plan->slots as $key => $slot) {
                    $previous = $slot['aid'] ? $r->name($r->pending[$slot['aid']]->reviewerid, true) : dashboard::label('new');
                    $options = $plan->options($slot['sid']);
                    $slots[] = ['key' => $key, 'title' => $r->papers[$slot['sid']]->title, 'previous' => $previous,
                        'options' => dashboard::options([0 => dashboard::label('skip')] + $options, $choices[$key]),
                        'blocked' => !$options];
                    $unmatched = $unmatched || !$choices[$key];
                }
                $token = random_string(32);
                $SESSION->wrplan[$id] = (object)['token' => $token, 'group' => $r->group, 'target' => $r->target,
                    'transfer' => $transfer, 'excluded' => array_keys($excluded), 'mutual' => $mutual,
                    'snapshot' => planner::snapshot($r)];
            }
        }
        $SESSION->wrreminder[$id] = random_string(32);
        return $OUTPUT->render_from_template('report_workshopreviews/manage', [
            'url' => $this->url->out(false), 'sesskey' => sesskey(), 'preview' => $preview, 'token' => $token,
            'slots' => $slots, 'haschanges' => (bool)$slots, 'unmatched' => $unmatched,
            'pending' => $pending, 'haspending' => (bool)$pending, 'members' => dashboard::options($r->people, 0),
            'mutual' => $mutual, 'excluded' => array_values($excluded),
            'remind' => $recipients && $phase == \workshop::PHASE_ASSESSMENT, 'recipients' => array_values($recipients),
            'remindtoken' => $SESSION->wrreminder[$id],
        ]);
    }
}
