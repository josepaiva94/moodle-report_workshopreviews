<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();

function report_workshopreviews_extend_navigation_module($navigation, $cm) {
    if ($cm->modname !== 'workshop') {
        return;
    }
    $context = context_module::instance($cm->id);
    if (\report_workshopreviews\reviews::can_view($context)) {
        $navigation->add(get_string('pluginname', 'report_workshopreviews'),
                new moodle_url('/report/workshopreviews/index.php', ['id' => $cm->id]),
                navigation_node::TYPE_SETTING, null, 'workshopreviews', new pix_icon('i/report', ''));
    }
    if (has_any_capability(['mod/workshop:submit', 'mod/workshop:peerassess'], $context)) {
        $navigation->add(get_string('feedback', 'report_workshopreviews'),
                new moodle_url('/report/workshopreviews/feedback.php', ['id' => $cm->id]),
                navigation_node::TYPE_SETTING, null, 'workshopfeedback', new pix_icon('i/feedback', ''));
    }
}
