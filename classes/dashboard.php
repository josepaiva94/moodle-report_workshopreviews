<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

use html_writer as html;

final class dashboard {
    public const COMPONENT = 'report_workshopreviews';
    private const PAGE_SIZE = 50;

    public function __construct(private roster $roster, private array $params) {
    }

    public static function label(string $key, $data = null): string {
        return get_string($key, self::COMPONENT, $data);
    }

    public function url(array $changes = []): \moodle_url {
        return new \moodle_url('/report/workshopreviews/index.php', $changes + $this->params);
    }

    public static function options(array $map, $selected): array {
        $items = [];
        foreach ($map as $value => $text) {
            $items[] = ['value' => $value, 'text' => $text, 'selected' => (string)$value === (string)$selected];
        }
        return $items;
    }

    /** Shared progress summary for the initial page and background refresh. */
    public static function progress(array $counts): array {
        $complete = self::label('complete', (object)['done' => $counts['completed'], 'total' => $counts['assigned']]);
        $percent = $counts['assigned'] ? round(100 * $counts['completed'] / $counts['assigned']) : 0;
        return compact('counts', 'complete', 'percent');
    }

    /** Focus the empty setup phase on the decisions teachers can make before collecting work. */
    public function setting_up(): bool {
        return !$this->roster->papers && $this->params['tab'] === 'overview'
            && $this->roster->report->workshop->phase == \workshop::PHASE_SETUP;
    }

    private function setup(): array {
        $report = $this->roster->report;
        $w = $report->workshop;
        $context = $report->context;
        $id = $context->instanceid;
        $items = [];
        foreach (['instructauthors' => 'forauthors', 'instructreviewers' => 'forreviewers'] as $field => $label) {
            $text = trim(content_to_text((string)$w->$field, $w->{$field . 'format'}));
            $items[] = ['label' => self::label($label), 'text' => $text ?: self::label('missingtext')];
        }
        foreach (['submissionend' => 'authorend', 'assessmentend' => 'reviewend'] as $field => $label) {
            $items[] = ['label' => self::label($label), 'text' => $w->$field ? userdate($w->$field) : self::label('manualend')];
        }
        $grid = array_values($report->criteria());
        $output = ['instructions' => $items, 'grid' => $grid, 'hasgrid' => (bool)$grid,
            'strategy' => get_string('pluginname', 'workshopform_' . $w->strategy)];
        if (has_capability('moodle/course:manageactivities', $context)) {
            $output['settingslink'] = (new \moodle_url('/course/modedit.php', ['update' => $id, 'return' => 1]))->out(false);
        }
        if (has_capability('mod/workshop:editdimensions', $context)) {
            $output['editgrid'] = (new \moodle_url('/mod/workshop/editform.php', ['cmid' => $id]))->out(false);
            if ($grid) {
                $output['trygrid'] = (new \moodle_url('/mod/workshop/editformpreview.php', ['cmid' => $id]))->out(false);
            }
            if ($w->strategy === 'justified' && class_exists(\workshopform_justified\library::class)
                    && \workshopform_justified\library::can_append($w->id)) {
                $output['library'] = (new \moodle_url('/mod/workshop/form/justified/library.php', ['id' => $id]))->out(false);
            }
        }
        return $output;
    }

    private function phase_link(): string {
        $phase = $this->roster->report->workshop->phase;
        if ($phase < \workshop::PHASE_CLOSED && has_capability('mod/workshop:switchphase', $this->roster->report->context)) {
            return (new \moodle_url('/mod/workshop/switchphase.php', [
                'cmid' => $this->params['id'], 'phase' => $phase + 10]))->out(false);
        }
        return '';
    }

    private function metrics(): array {
        $counts = $this->roster->metrics();
        $items = [];
        foreach (['people', 'assigned', 'uncovered', 'papers', 'completed', 'short', 'missing', 'pending', 'finished'] as $name) {
            $selected = $this->params['metric'] === $name;
            $items[] = ['key' => $name, 'label' => self::label($name), 'value' => $counts[$name], 'selected' => $selected,
                'attention' => $counts[$name] && in_array($name, ['pending', 'missing', 'short', 'uncovered']),
                'link' => $this->url(['metric' => $selected ? '' : $name])->out(false) . '#wr-summary'];
        }
        $metric = $this->params['metric'];
        $details = '';
        if (isset($counts[$metric])) {
            $headings = match ($metric) {
                'people', 'missing', 'finished' => ['student', 'assigned'],
                'assigned', 'pending', 'completed' => ['submission', 'reviewer', 'status'],
                default => ['submission', 'author', 'received'],
            };
            $details = html::tag('h3', self::label($metric)) .
                self::table(exports::headings($headings), $this->roster->listing($metric));
        }
        $manage = $metric === 'pending' && $counts['pending'] && $this->roster->can_manage() &&
            $this->roster->report->workshop->phase == \workshop::PHASE_ASSESSMENT;
        return self::progress($counts) + ['metrics' => $items,
            'details' => $details, 'nextphase' => $this->phase_link(),
            'managepending' => $manage ? $this->url(['tab' => 'manage', 'metric' => ''])->out(false) : '',
            'poll' => (new \moodle_url('/report/workshopreviews/progress.php', ['id' => $this->params['id'],
                'group' => $this->roster->group, 'target' => $this->roster->target]))->out(false),
            'refresh' => $this->url()->out(false)];
    }

    public function header(?analysis $data): array {
        $report = $this->roster->report;
        $tab = $this->params['tab'];
        $groups = $report->allowallgroups ? [0 => self::label('allgroups')] : [];
        foreach ($report->groups as $g) {
            $groups[$g->id] = $g->name;
        }
        $tabs = [];
        $reset = ['q' => '', 'signal' => '', 'sid' => 0, 'metric' => '', 'criterion' => 0];
        foreach (['overview', 'reviews', 'compare', 'simulator', 'manage', 'responses'] as $name) {
            if ($name === 'simulator' && !has_capability('mod/workshop:overridegrades', $report->context)) {
                continue;
            }
            if ($name === 'manage' && !$this->roster->can_manage()) {
                continue;
            }
            $tabs[] = ['label' => self::label($name), 'active' => $name === $tab,
                'link' => $this->url(['tab' => $name] + $reset)->out(false)];
        }
        $signals = ['' => self::label('all')];
        foreach ($data->counts ?? [] as $key => $count) {
            $signals[$key] = self::label($key) . ' (' . $count . ')';
        }
        $output = [
            'id' => $this->params['id'], 'tab' => $tab, 'tabs' => $tabs, 'target' => $this->params['target'],
            'action' => $this->url()->out_omit_querystring(), 'query' => $this->params['q'],
            'groupselect' => (bool)$report->groups, 'groups' => self::options($groups, $this->roster->group),
            'criteria' => self::options([0 => self::label('allcriteria')] + $report->criteria(), $this->params['criterion']),
            'signals' => self::options($signals, $this->params['signal']),
            'filters' => isset($data), 'reset' => $this->url($reset)->out(false),
            'showtarget' => in_array($tab, ['overview', 'manage']),
            'showform' => !$this->setting_up() && (!in_array($tab, ['responses', 'simulator']) || $report->groups),
            'directfilters' => $data && $tab !== 'overview',
            'activefilters' => (bool)($this->params['q'] || $this->params['signal'] || $this->params['criterion']),
            'overview' => $tab === 'overview' && !$this->setting_up() ? $this->metrics() : false,
            'setup' => $this->setting_up() ? $this->setup() + ['nextphase' => $this->phase_link()] : false,
        ];
        if ($data && $data->rows) {
            $output['export'] = $this->export_options($data);
        }
        return $output;
    }

    private function export_options(analysis $data): array {
        $formats = [];
        $enabled = \core\plugininfo\dataformat::get_enabled_plugins();
        foreach (['csv', 'excel'] as $format) {
            if (in_array($format, $enabled)) {
                $formats[$format] = get_string('dataformat', 'dataformat_' . $format);
            }
        }
        if (in_array('excel', $enabled)) {
            $formats['workbook'] = self::label('workbook');
        }
        $formats['pdf'] = self::label('pdf');
        $formats['zip'] = self::label('zip');
        $layouts = [];
        foreach (['criteria', 'wide', 'students'] as $key) {
            $layouts[$key] = self::label($key);
        }
        $papers = [];
        foreach ($data->rows as $item) {
            $papers[$item['sid']] = $item['submission'];
        }
        $params = $this->params;
        unset($params['sid']);
        $hidden = [];
        foreach ($params as $key => $value) {
            $hidden[] = ['name' => $key, 'value' => $value];
        }
        return [
            'params' => $hidden, 'layouts' => self::options($layouts, 'criteria'),
            'formats' => self::options($formats, 'excel'), 'papers' => self::options($papers, $this->params['sid']),
            'csv' => isset($formats['csv']) ? $this->url(['download' => 'csv'])->out(false) : '',
            'excel' => isset($formats['excel']) ? $this->url(['download' => 'excel'])->out(false) : '',
        ];
    }

    /** Plain data only. Accessible horizontal overflow preserves the column relationships. */
    public static function table(array $headers, array $rows): string {
        if (!$rows) {
            return html::div(self::label('empty'), 'wr-empty');
        }
        $table = new \html_table();
        $table->attributes['class'] = 'wr-grid';
        $table->head = array_map('s', $headers);
        foreach ($rows as $row) {
            $table->data[] = array_map(fn($cell) => nl2br(s((string)$cell)), $row);
        }
        return html::div(html::table($table), 'wr-scroll', ['tabindex' => 0, 'role' => 'region',
            'aria-label' => implode(' · ', array_slice($headers, 0, 3))]);
    }

    public function review_table(analysis $data, int $page): string {
        global $OUTPUT;
        $count = count($data->rows);
        $page = min($page, max(0, (int)ceil($count / self::PAGE_SIZE) - 1));
        $records = array_slice($data->rows, $page * self::PAGE_SIZE, self::PAGE_SIZE);
        $html = html::tag('h3', self::label('reviews') . html::span(self::label('rows') . ' · ' . $count, 'wr-count'));
        if (!$records) {
            return $html . html::div(self::label('nocontent') . ' ' .
                html::link($this->url(['q' => '', 'signal' => '', 'criterion' => 0]), self::label('reset')), 'wr-empty');
        }
        $headings = exports::headings(reviews::COLUMNS);
        $rows = [];
        foreach ($records as $record) {
            $cells = [];
            $signals = array_map(fn($tag) => self::label($tag), $record['alerts']);
            foreach (reviews::COLUMNS as $i => $key) {
                $cells[] = ['label' => $headings[$i], 'value' => $record[$key], 'signal' => $key === 'criterion' ? implode(' · ', $signals) : '',
                    'link' => $i === 0 ? $this->url(['tab' => 'compare', 'sid' => $record['sid'],
                        'signal' => '', 'q' => '', 'metric' => ''])->out(false) . '#wr-compare' : ''];
            }
            $rows[] = ['cells' => $cells, 'signals' => implode(' · ', $signals)];
        }
        $html .= $OUTPUT->render_from_template('report_workshopreviews/rows', ['headers' => $headings, 'rows' => $rows]);
        $html .= $OUTPUT->paging_bar($count, $page, self::PAGE_SIZE, $this->url());
        return $html;
    }

    public function compare(analysis $data, int $sid): string {
        global $OUTPUT;
        $papers = [];
        foreach ($data->rows as $row) {
            $papers[$row['sid']] = $row['submission'] . ' · ' . $row['author'];
        }
        if (!$papers) {
            return html::div(self::label('nocontent'), 'wr-empty');
        }
        if (!isset($papers[$sid])) {
            $sid = array_key_first($papers);
        }
        $links = [];
        foreach ($papers as $id => $title) {
            $links[] = ['active' => $id == $sid, 'label' => $title, 'url' => $this->url(['sid' => $id])->out(false) . '#wr-compare'];
        }
        [$columns, $criteria] = $data->comparison($sid);
        $panel = new moderation_panel($this->roster, $this->url(['sid' => $sid]));
        $moderation = $panel->context($sid, $columns, $criteria);
        $headers = [];
        $report = $this->roster->report;
        $explain = $report->workshop->gradinggrade > 0 && $report->workshop->evaluation === 'best'
            && $report->workshop->strategy !== 'comments' && has_capability('mod/workshop:overridegrades', $report->context);
        foreach ($columns as $aid => $name) {
            $link = $explain && isset($this->roster->assigned[$aid]->grade) ? $this->url([
                'tab' => 'simulator', 'review' => $aid, 'q' => '', 'sid' => 0, 'signal' => '', 'criterion' => 0,
            ])->out(false) . '#wr-simulator' : '';
            $headers[] = ['name' => $name, 'explain' => $link];
        }
        $rows = [];
        foreach ($criteria as $entry) {
            $cells = [];
            foreach ($columns as $aid => $name) {
                [$score, $comment] = $entry['cells'][$aid] ?? ['', ''];
                $cells[] = ['score' => $score === '' ? '—' : $score, 'comment' => $comment];
            }
            $entry['cells'] = $cells;
            $rows[] = $entry;
        }
        return $OUTPUT->render_from_template('report_workshopreviews/compare', [
            'papers' => $links, 'title' => $papers[$sid], 'headers' => $headers, 'rows' => $rows,
            'moderation' => $moderation ?: false,
        ]);
    }
}
