<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
use report_workshopreviews\analysis;
use report_workshopreviews\dashboard;
use report_workshopreviews\exports;
use report_workshopreviews\reviews;
use report_workshopreviews\roster;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/workshop/locallib.php');

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'workshop');
require_login($course, false, $cm);
$report = new reviews($cm);
$group = optional_param('group', $report->allowallgroups ? 0 : (int)array_key_first($report->groups), PARAM_INT);
$criterion = optional_param('criterion', 0, PARAM_INT);
$target = max(1, min(30, optional_param('target', 2, PARAM_INT)));
$tab = optional_param('tab', 'overview', PARAM_ALPHA);
$metric = optional_param('metric', '', PARAM_ALPHA);
$sid = optional_param('sid', 0, PARAM_INT);
$query = trim(optional_param('q', '', PARAM_TEXT));
$signal = optional_param('signal', '', PARAM_ALPHA);
$page = max(0, optional_param('page', 0, PARAM_INT));
$download = optional_param('download', '', PARAM_ALPHA);
$params = compact('id', 'group', 'criterion', 'target', 'tab', 'metric', 'sid', 'signal');
$params['q'] = $query;
$PAGE->set_url('/report/workshopreviews/index.php', $params);
$PAGE->set_cm($cm, $course);
$PAGE->set_pagelayout('incourse');
$PAGE->activityheader->set_attrs(['hidecompletion' => true, 'description' => '']);
$PAGE->set_title(get_string('pluginname', 'report_workshopreviews'));
$PAGE->set_heading($course->fullname);
$roster = new roster($report, $group, $target);
$view = new dashboard($roster, $params);
if ($download || (!$view->setting_up() && in_array($tab, ['overview', 'reviews', 'compare']))) {
    $data = new analysis($report, $group, $criterion, $query, $signal);
}
if ($download) {
    $export = new exports($data->rows, optional_param('masked', false, PARAM_BOOL));
    $export->download($download, optional_param('layout', 'criteria', PARAM_ALPHA), $sid, $id);
    exit;
}
if ($view->setting_up()) {
    $content = '';
} else if ($tab === 'manage') {
    $management = new \report_workshopreviews\management($roster, $cm, $course, $view->url());
    $content = $management->content();
} else if ($tab === 'responses') {
    $content = \report_workshopreviews\feedback::teacher($roster);
} else if ($tab === 'compare') {
    $content = $view->compare($data, $sid);
} else if ($tab === 'simulator') {
    require_capability('mod/workshop:overridegrades', $report->context);
    $content = (new \report_workshopreviews\simulator_panel($roster))->content();
    $PAGE->requires->js('/report/workshopreviews/simulator.js');
} else if ($tab === 'overview' || $tab === 'reviews') {
    $content = $view->review_table($data, $page);
} else {
    throw new invalid_parameter_exception('Unknown report');
}
if ($tab === 'overview' && !$view->setting_up()) {
    $PAGE->requires->js('/report/workshopreviews/progress.js');
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('report_workshopreviews/dashboard', $view->header($data ?? null));
if ($content !== '') {
    echo html_writer::div($content, 'wr wr-content');
}
echo $OUTPUT->footer();
