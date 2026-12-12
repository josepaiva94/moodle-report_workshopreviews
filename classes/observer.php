<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

final class observer {
    /** Native aggregation and weight forms redirect to view.php, without a dedicated weight-changed event. */
    public static function reconcile(\core\event\base $event): void {
        global $DB;
        if ($event instanceof \mod_workshop\event\course_module_viewed &&
                !has_capability('mod/workshop:overridegrades', $event->get_context())) {
            return;
        }
        if ($DB->record_exists(moderation::TABLE, ['contextid' => $event->contextid, 'active' => 1])) {
            $cm = get_fast_modinfo($event->courseid)->get_cm($event->contextinstanceid);
            moderation::sync($cm, $event->other['submissionid'] ?? 0);
        }
    }

    public static function phase_check(\core\hook\output\before_http_headers $hook): void {
        global $PAGE, $SCRIPT;
        if ($SCRIPT !== '/mod/workshop/switchphase.php' || !$PAGE->cm || !reviews::can_view($PAGE->context)) {
            return;
        }
        $cm = get_fast_modinfo($PAGE->course)->get_cm($PAGE->cm->id);
        $report = new reviews($cm);
        $phase = optional_param('phase', 0, PARAM_INT);
        if ($phase <= $report->workshop->phase || $phase < \workshop::PHASE_ASSESSMENT) {
            return;
        }
        $groups = $report->allowallgroups ? [0] : array_keys($report->groups);
        foreach ($groups as $group) {
            $r = new roster($report, $group, 1);
            $name = $group ? s($report->groups[$group]->name) . ' · ' : '';
            if ($phase == \workshop::PHASE_ASSESSMENT) {
                $assigned = array_filter($r->assigned, fn($item) => $item->authorid != $item->reviewerid);
                $missing = array_diff(array_keys($r->papers), array_column($assigned, 'sid'));
                if ($missing) {
                    \core\notification::warning($name . dashboard::label('phasewarning', count($missing)));
                }
            } else if ($r->missing || $r->pending || $r->uncovered) {
                \core\notification::warning($name . dashboard::label('warning', (object)$r->metrics()));
            }
            if ($phase == \workshop::PHASE_CLOSED) {
                $ungraded = array_filter($r->papers, fn($paper) => !$paper->graded);
                if ($ungraded) {
                    \core\notification::warning($name . dashboard::label('closingwarning', count($ungraded)));
                }
            }
        }
    }

    public static function module_deleted(\core\event\course_module_deleted $event): void {
        global $DB;
        if ($event->other['modulename'] === 'workshop') {
            $DB->delete_records(feedback::TABLE, ['contextid' => $event->contextid]);
            $DB->delete_records(moderation::TABLE, ['contextid' => $event->contextid]);
        }
    }

    public static function paper_deleted(\mod_workshop\event\submission_deleted $event): void {
        global $DB;
        $DB->delete_records(feedback::TABLE, ['submissionid' => $event->objectid]);
        $DB->delete_records(moderation::TABLE, ['submissionid' => $event->objectid]);
    }

    public static function reset(\mod_workshop\event\assessments_reset $event): void {
        global $DB;
        $DB->delete_records(feedback::TABLE, ['contextid' => $event->contextid]);
        moderation::forget_context($event->contextid);
    }

    public static function course_reset(\core\event\course_reset_ended $event): void {
        global $DB;
        $options = (array)$event->other['reset_options'];
        if (!empty($options['reset_workshop_submissions']) || !empty($options['reset_workshop_assessments'])) {
            $contexts = $DB->get_fieldset_sql('SELECT DISTINCT m.contextid FROM {report_workshopreviews_mod} m
                JOIN {context} c ON c.id = m.contextid JOIN {course_modules} cm ON cm.id = c.instanceid
                WHERE c.contextlevel = ? AND cm.course = ?', [CONTEXT_MODULE, $event->courseid]);
            foreach ($contexts as $contextid) {
                moderation::forget_context($contextid);
            }
            $DB->delete_records_select(feedback::TABLE, 'contextid IN (SELECT c.id FROM {context} c
                JOIN {course_modules} cm ON cm.id = c.instanceid WHERE c.contextlevel = ? AND cm.course = ?)',
                [CONTEXT_MODULE, $event->courseid]);
        }
    }
}
