<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

/** Build a reversible proposal. Recheck all chosen pairs under a workshop lock at confirmation. */
final class planner {
    private array $pairs = [];
    private array $load = [];
    public array $slots = [];

    public function __construct(private roster $roster, private array $excluded, private bool $mutual, array $transfer) {
        $r = $this->roster;
        if (!$r->can_manage() || !in_array($r->report->workshop->phase, [\workshop::PHASE_SUBMISSION, \workshop::PHASE_ASSESSMENT])) {
            throw new \moodle_exception('nopermissions', 'error', '', 'allocate');
        }
        $this->load = array_fill_keys(array_keys($r->reviewers), 0);
        $totals = [];
        foreach ($r->assigned as $item) {
            $this->pairs[$item->authorid][$item->reviewerid] = true;
            if (isset($this->load[$item->reviewerid])) {
                $this->load[$item->reviewerid]++;
            }
            if ($item->authorid != $item->reviewerid) {
                $totals[$item->sid] = ($totals[$item->sid] ?? 0) + 1;
            }
        }
        foreach ($transfer as $aid) {
            $item = $r->pending[$aid] ?? null;
            if (!$item || $item->authorid == $item->reviewerid) {
                throw new \moodle_exception('stale', 'report_workshopreviews');
            }
            $this->slots['t' . $aid] = ['sid' => $item->sid, 'aid' => $aid];
        }
        foreach ($r->papers as $paper) {
            for ($n = $totals[$paper->id] ?? 0; $n < $r->target; $n++) {
                $this->slots['p' . $paper->id . '_' . $n] = ['sid' => $paper->id, 'aid' => 0];
            }
        }
    }

    public function options(int $sid): array {
        $author = $this->roster->papers[$sid]->authorid;
        $options = [];
        foreach ($this->roster->reviewers as $id => $name) {
            if ($id == $author || isset($this->pairs[$author][$id]) ||
                    ($this->mutual && isset($this->pairs[$id][$author])) ||
                    in_array(min($id, $author) . '-' . max($id, $author), $this->excluded, true)) {
                continue;
            }
            $options[$id] = $name;
        }
        return $options;
    }

    /** Prefer the least-loaded eligible reviewer. Never force an ineligible match. */
    public function propose(): array {
        $plan = [];
        $used = $this->pairs;
        $load = $this->load;
        foreach ($this->slots as $key => $slot) {
            $author = $this->roster->papers[$slot['sid']]->authorid;
            $possible = array_intersect_key($load, $this->options($slot['sid']));
            asort($possible);
            $plan[$key] = 0;
            foreach ($possible as $id => $count) {
                if (!isset($used[$author][$id]) && (!$this->mutual || !isset($used[$id][$author]))) {
                    $plan[$key] = $id;
                    $used[$author][$id] = true;
                    $load[$id]++;
                    break;
                }
            }
        }
        return $plan;
    }

    public function validate(array $choices): array {
        $used = $this->pairs;
        $changes = [];
        foreach (array_filter($choices) as $key => $id) {
            $slot = $this->slots[$key] ?? null;
            if (!$slot || !isset($this->options($slot['sid'])[$id])) {
                throw new \moodle_exception('stale', 'report_workshopreviews');
            }
            $author = $this->roster->papers[$slot['sid']]->authorid;
            if (isset($used[$author][$id]) || ($this->mutual && isset($used[$id][$author]))) {
                throw new \moodle_exception('duplicatepair', 'report_workshopreviews');
            }
            $used[$author][$id] = true;
            $changes[] = $slot + ['reviewer' => $id];
        }
        return $changes;
    }

    public static function apply(\cm_info $cm, \stdClass $course, \stdClass $preview, array $choices): int {
        global $DB;
        $lock = \core\lock\lock_config::get_lock_factory('report_workshopreviews')->get_lock('plan' . $cm->instance, 5);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $report = new reviews($cm);
            if (groups_get_activity_groupmode($cm) == SEPARATEGROUPS && !$preview->group) {
                throw new \moodle_exception('selectgroup', 'report_workshopreviews');
            }
            $r = new roster($report, $preview->group, $preview->target);
            if (!hash_equals($preview->snapshot, self::snapshot($r))) {
                throw new \moodle_exception('stale', 'report_workshopreviews');
            }
            $plan = new self($r, $preview->excluded, $preview->mutual, $preview->transfer);
            $changes = $plan->validate($choices);
            $workshop = new \workshop($report->workshop, $cm, $course);
            $transaction = $DB->start_delegated_transaction();
            foreach ($changes as $change) {
                $paper = $r->papers[$change['sid']];
                $aid = $change['aid'];
                $weight = $aid ? $r->pending[$aid]->weight : 1;
                if ($workshop->add_allocation($paper, $change['reviewer'], $weight) == \workshop::ALLOCATION_EXISTS) {
                    throw new \moodle_exception('stale', 'report_workshopreviews');
                }
                if ($aid) {
                    // Only relinquish untouched assignments. A concurrent submission aborts the whole batch.
                    $DB->delete_records_select('workshop_assessments',
                        'id = ? AND submissionid = ? AND reviewerid = ? AND grade IS NULL AND timemodified = 0
                        AND gradinggrade IS NULL AND gradinggradeover IS NULL AND feedbackauthor IS NULL
                        AND feedbackreviewer IS NULL AND feedbackauthorattachment = 0
                        AND NOT EXISTS (SELECT 1 FROM {workshop_grades} WHERE assessmentid = ?)',
                        [$aid, $paper->id, $r->pending[$aid]->reviewerid, $aid]);
                    if ($DB->record_exists('workshop_assessments', ['id' => $aid])) {
                        throw new \moodle_exception('stale', 'report_workshopreviews');
                    }
                }
            }
            $transaction->allow_commit();
            return count($changes);
        } finally {
            $lock->release();
        }
    }

    public static function snapshot(roster $r): string {
        return hash('sha256', serialize([$r->report->workshop->id, $r->report->workshop->phase, $r->assigned, $r->papers,
            array_keys($r->reviewers)]));
    }

    public static function remind(roster $r, array $ids, string $message): array {
        global $USER, $DB;
        if (!$r->can_manage() || $r->report->workshop->phase != \workshop::PHASE_ASSESSMENT) {
            throw new \moodle_exception('nopermissions', 'error', '', 'allocate');
        }
        $allowed = array_intersect(array_unique($ids), array_column($r->pending, 'reviewerid'), array_keys($r->reviewers));
        $sent = $failed = 0;
        foreach ($allowed as $id) {
            $user = \core_user::get_user($id, '*', MUST_EXIST);
            $event = new \core\message\message();
            $event->component = 'report_workshopreviews';
            $event->name = 'reminder';
            $event->userfrom = $USER;
            $event->userto = $user;
            $event->courseid = $r->report->workshop->course;
            $event->subject = get_string('subject', 'report_workshopreviews', $r->report->workshop->name);
            $event->smallmessage = $message;
            $event->fullmessage = $message;
            $event->fullmessageformat = FORMAT_PLAIN;
            $event->fullmessagehtml = '';
            $event->notification = 1;
            $event->contexturl = (new \moodle_url('/mod/workshop/view.php', ['id' => $r->report->context->instanceid]))->out(false);
            $event->contexturlname = $r->report->workshop->name;
            if (message_send($event) === false) {
                $failed++;
            } else {
                $sent++;
            }
        }
        return [$sent, $failed];
    }
}
