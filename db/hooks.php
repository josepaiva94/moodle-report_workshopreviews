<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();

$callbacks = [
    ['hook' => \core\hook\output\before_http_headers::class,
        'callback' => [\report_workshopreviews\observer::class, 'phase_check']],
];
