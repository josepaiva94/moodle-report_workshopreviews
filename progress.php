<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
use report_workshopreviews\dashboard;
use report_workshopreviews\reviews;
use report_workshopreviews\roster;

define('AJAX_SCRIPT', true);
require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/workshop/locallib.php');

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'workshop');
$PAGE->set_url('/report/workshopreviews/progress.php', ['id' => $id]);
require_login($course, false, $cm);
$report = new reviews($cm);
$group = required_param('group', PARAM_INT);
$target = max(1, min(30, optional_param('target', 2, PARAM_INT)));
\core\session\manager::write_close();
$roster = new roster($report, $group, $target);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
echo json_encode(dashboard::progress($roster->metrics()), JSON_THROW_ON_ERROR);
