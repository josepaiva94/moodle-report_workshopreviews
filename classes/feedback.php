<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

use html_writer as html;

final class feedback {
    public const TABLE = 'report_workshopreviews_reply';

    /** Resolve the author and released assessment server-side, including on every edit. */
    public static function save(\cm_info $cm, int $aid, int $revision, string $body, string $changes, int $rating): void {
        global $DB, $USER;
        require_capability('mod/workshop:submit', $cm->context);
        $lock = \core\lock\lock_config::get_lock_factory('report_workshopreviews')->get_lock("reply:$cm->id:$USER->id", 5);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $workshop = $DB->get_record('workshop', ['id' => $cm->instance, 'phase' => \workshop::PHASE_CLOSED], '*', MUST_EXIST);
            $paper = $DB->get_record('workshop_submissions', ['workshopid' => $workshop->id, 'example' => 0,
                'authorid' => $USER->id], '*', MUST_EXIST);
            $params = [$paper->id, $USER->id];
            $where = 'submissionid = ? AND reviewerid <> ? AND grade IS NOT NULL';
            if ($aid) {
                $where .= ' AND id = ?';
                $params[] = $aid;
            }
            if (!$DB->record_exists_select('workshop_assessments', $where, $params)) {
                throw new \moodle_exception('nopermissions', 'error', '', 'reviews');
            }
            if (trim($body) === '' || ($aid ? ($rating < 1 || $rating > 4) : trim($changes) === '')) {
                throw new \moodle_exception('incomplete', dashboard::COMPONENT);
            }
            $key = ['submissionid' => $paper->id, 'assessmentid' => $aid, 'userid' => $USER->id, 'contextid' => $cm->context->id];
            $current = $DB->get_record(self::TABLE, $key);
            if ((int)($current->revision ?? 0) !== $revision) {
                throw new \moodle_exception('savedconflict', dashboard::COMPONENT);
            }
            $row = (object)($key + ['usefulness' => $aid ? $rating : 0, 'body' => trim($body),
                'changes' => $aid ? null : trim($changes), 'timemodified' => time(), 'revision' => $revision + 1]);
            if ($current) {
                $row->id = $current->id;
                $DB->update_record(self::TABLE, $row);
            } else {
                $DB->insert_record(self::TABLE, $row);
            }
        } finally {
            $lock->release();
        }
    }

    private static function display(\stdClass $row, string $title): string {
        $label = $row->assessmentid ? dashboard::label('rating' . $row->usefulness) : dashboard::label('revision');
        $content = html::tag('h4', s($title)) . html::tag('strong', $label);
        $content .= html::div(s($row->body), 'wr-text');
        if ($row->changes) {
            $content .= html::tag('strong', dashboard::label('changes')) . html::div(s($row->changes), 'wr-text');
        }
        return html::tag('article', $content, ['class' => 'wr-block']);
    }

    public static function teacher(roster $r): string {
        global $DB;
        $output = '';
        $records = $DB->get_records(self::TABLE, ['contextid' => $r->report->context->id], 'timemodified DESC');
        foreach ($records as $row) {
            $paper = $r->papers[$row->submissionid] ?? null;
            if (!$paper || $row->userid != $paper->authorid || ($row->assessmentid && !isset($r->assigned[$row->assessmentid]))) {
                continue;
            }
            $title = $paper->title . ' · ' . $r->name($paper->authorid, false);
            if ($row->assessmentid) {
                $title .= ' → ' . $r->name($r->assigned[$row->assessmentid]->reviewerid, true);
            }
            $output .= self::display($row, $title);
        }
        return $output ?: html::div(dashboard::label('nodata'), 'wr-empty');
    }

    public static function practice(\workshop $workshop, reviews $report): string {
        global $USER, $DB;
        if (!$workshop->assessing_examples_allowed() || !has_capability('mod/workshop:peerassess', $workshop->context)) {
            return '';
        }
        $out = '';
        foreach ($workshop->get_examples_for_reviewer($USER->id) as $example) {
            if ($example->grade === null) {
                $out .= html::link($workshop->exsubmission_url($example->id), dashboard::label('startpractice') .
                    ' · ' . s($example->title), ['class' => 'wr-secondary']);
                continue;
            }
            $ref = $DB->get_record('workshop_assessments', ['submissionid' => $example->id, 'weight' => 1]);
            if (!$ref || $ref->grade === null) {
                continue;
            }
            $reference = $report->own_scores($ref->id);
            $rows = [];
            foreach ($report->own_scores($example->assessmentid) as $dim => $cell) {
                if (!isset($reference[$dim])) {
                    continue;
                }
                $other = $reference[$dim];
                $delta = $cell['raw'] === null || $other['raw'] === null ? '—' :
                    format_float($cell['raw'] - $other['raw'], 1);
                $rows[] = [$cell['label'], trim($cell['score'] . "\n" . $cell['comment']),
                    trim($other['score'] . "\n" . $other['comment']), $delta];
            }
            $out .= html::tag('h4', s($example->title)) . dashboard::table(
                exports::headings(['criterion', 'mygrade', 'reference', 'gap']), $rows);
        }
        return $out ? html::tag('h3', dashboard::label('practice')) . html::tag('p', dashboard::label('practicehelp')) . $out : '';
    }

    public static function personal(\workshop $workshop, reviews $report, \moodle_url $url): string {
        global $USER, $DB, $OUTPUT;
        $output = self::practice($workshop, $report);
        if (!$workshop->assessments_available()) {
            return $output . html::div(dashboard::label('notreleased'), 'wr-empty');
        }
        $context = $workshop->context;
        $paper = $workshop->get_submission_by_author($USER->id);
        $items = [];
        if ($paper && has_capability('mod/workshop:submit', $context)) {
            $items = $DB->get_records_select('workshop_assessments',
                'submissionid = ? AND reviewerid <> ? AND grade IS NOT NULL', [$paper->id, $USER->id], 'id');
        }
        if ($items) {
            $responses = $DB->get_records(self::TABLE, ['contextid' => $context->id,
                'userid' => $USER->id, 'submissionid' => $paper->id], '', 'assessmentid, body, usefulness, changes, revision');
            $grades = [];
            $columns = [dashboard::label('criterion')];
            $reviewforms = [];
            $self = $DB->get_record('workshop_assessments', ['submissionid' => $paper->id, 'reviewerid' => $USER->id]);
            if ($self && $self->grade !== null) {
                $items = [$self->id => $self] + $items;
            }
            $index = 0;
            foreach ($items as $aid => $item) {
                $mine = $item->reviewerid == $USER->id;
                $name = $mine ? dashboard::label('self') : dashboard::label('reviewnumber', ++$index);
                $columns[] = $name;
                $scores = $report->own_scores($aid);
                foreach ($scores as $dim => $value) {
                    $grades[$dim][0] = $value['label'];
                    $grades[$dim][$aid] = trim($value['score'] . "\n" . $value['comment']);
                }
                if (!empty($item->feedbackauthor)) {
                    $grades['overall'][0] = dashboard::label('overall');
                    $grades['overall'][$aid] = content_to_text($item->feedbackauthor, $item->feedbackauthorformat);
                }
                if (!$mine) {
                    $reply = $responses[$aid] ?? null;
                    $options = [];
                    for ($i = 1; $i <= 4; $i++) {
                        $options[$i] = dashboard::label('rating' . $i);
                    }
                    $reviewforms[] = ['name' => $name, 'aid' => $aid, 'body' => $reply->body ?? '',
                        'version' => $reply->revision ?? 0,
                        'ratings' => dashboard::options($options, $reply->usefulness ?? 0)];
                }
            }
            foreach ($grades as $dim => $values) {
                $grades[$dim] = array_replace(array_fill_keys([0, ...array_keys($items)], '—'), $values);
            }
            $output .= html::tag('h3', s($paper->title)) . html::link($workshop->submission_url($paper->id),
                dashboard::label('original')) . dashboard::table($columns, $grades);
            $output .= $OUTPUT->render_from_template('report_workshopreviews/feedback', [
                'action' => $url->out(false), 'sesskey' => sesskey(), 'reviews' => $reviewforms,
                'revision' => $responses[0]->revision ?? 0, 'text' => $responses[0]->body ?? '',
                'changes' => $responses[0]->changes ?? '',
            ]);
        } else {
            $output .= html::div(dashboard::label('noratings'), 'wr-empty');
        }
        $received = $DB->get_records_sql('SELECT r.*, s.title FROM {report_workshopreviews_reply} r
            JOIN {workshop_assessments} a ON a.id = r.assessmentid AND a.submissionid = r.submissionid
            JOIN {workshop_submissions} s ON s.id = r.submissionid AND r.userid = s.authorid
            WHERE r.contextid = ? AND a.reviewerid = ? AND s.workshopid = ? AND a.grade IS NOT NULL',
            [$context->id, $USER->id, $workshop->id]);
        if ($received) {
            $output .= html::tag('h3', dashboard::label('giventitle'));
            foreach ($received as $response) {
                $output .= self::display($response, $response->title);
            }
        }
        return $output;
    }
}
