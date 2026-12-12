<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
use report_workshopreviews\dashboard;
use report_workshopreviews\feedback;
use report_workshopreviews\reviews;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/workshop/locallib.php');
$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'workshop');
require_login($course, false, $cm);
if (!has_any_capability(['mod/workshop:submit', 'mod/workshop:peerassess'], $cm->context)) {
    throw new moodle_exception('nopermissions', 'error', '', 'reviews');
}
$url = new moodle_url('/report/workshopreviews/feedback.php', ['id' => $id]);
$PAGE->set_url($url);
$PAGE->set_cm($cm, $course);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(dashboard::label('feedback'));
$PAGE->set_heading($course->fullname);
$report = reviews::personal($cm);
if (data_submitted()) {
    require_sesskey();
    feedback::save($cm, required_param('aid', PARAM_INT), required_param('revision', PARAM_INT),
        required_param('body', PARAM_RAW_TRIMMED), optional_param('changes', '', PARAM_RAW_TRIMMED),
        optional_param('rating', 0, PARAM_INT));
    redirect($url, dashboard::label('saved'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$workshop = new workshop($report->workshop, $cm, $course);
$content = feedback::personal($workshop, $report, $url);
$PAGE->requires->js('/report/workshopreviews/responses.js');
echo $OUTPUT->header();
echo html_writer::div($OUTPUT->heading(dashboard::label('feedback')) . $content, 'wr wr-content');
echo $OUTPUT->footer();
