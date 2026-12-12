<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();

$observers = [
    ['eventname' => '\mod_workshop\event\course_module_viewed', 'callback' => '\report_workshopreviews\observer::reconcile'],
    ['eventname' => '\mod_workshop\event\phase_switched', 'callback' => '\report_workshopreviews\observer::reconcile'],
    ['eventname' => '\mod_workshop\event\submission_assessed', 'callback' => '\report_workshopreviews\observer::reconcile'],
    ['eventname' => '\mod_workshop\event\submission_reassessed', 'callback' => '\report_workshopreviews\observer::reconcile'],
    ['eventname' => '\core\event\course_module_deleted', 'callback' => '\report_workshopreviews\observer::module_deleted'],
    ['eventname' => '\mod_workshop\event\submission_deleted', 'callback' => '\report_workshopreviews\observer::paper_deleted'],
    ['eventname' => '\mod_workshop\event\assessments_reset', 'callback' => '\report_workshopreviews\observer::reset'],
    ['eventname' => '\core\event\course_reset_ended', 'callback' => '\report_workshopreviews\observer::course_reset'],
];
