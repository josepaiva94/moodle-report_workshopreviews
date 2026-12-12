<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews\task;

use report_workshopreviews\moderation;

/** Catch API and batch changes that have no corresponding Workshop event or browser redirect. */
final class sync_moderation extends \core\task\scheduled_task {
    public function get_name(): string {
        return get_string('modsync', 'report_workshopreviews');
    }

    public function execute(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/mod/workshop/locallib.php');
        $modules = $DB->get_records_sql('SELECT DISTINCT cm.id, cm.course
            FROM {report_workshopreviews_mod} m
            JOIN {context} c ON c.id = m.contextid
            JOIN {course_modules} cm ON cm.id = c.instanceid
            JOIN {workshop} w ON w.id = cm.instance
           WHERE c.contextlevel = ? AND m.active = 1 AND cm.deletioninprogress = 0 AND w.phase <> ?
           ORDER BY cm.course, cm.id', [CONTEXT_MODULE, \workshop::PHASE_CLOSED]);
        foreach ($modules as $module) {
            moderation::sync(get_fast_modinfo($module->course)->get_cm($module->id));
        }
    }
}
