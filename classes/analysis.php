<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

/** Descriptive signals, calculated against comparable peer grades before filtering. */
final class analysis {
    public const SIGNALS = ['spread', 'constant', 'duplicate', 'brief', 'extreme', 'strict', 'generous'];
    public array $rows = [];
    public array $counts = [];

    public function __construct(reviews $report, int $group, int $criterion, string $query = '', string $signal = '') {
        $scores = $byreviewer = $texts = $differences = [];
        $rows = iterator_to_array($report->details($group));
        $this->counts = array_fill_keys(self::SIGNALS, 0);
        foreach ($rows as $i => $row) {
            $rows[$i]['alerts'] = [];
            $id = $row['reviewerid'];
            $key = $row['sid'] . '-' . $row['dim'];
            $comment = trim(preg_replace('/\s+/u', ' ', \core_text::strtolower($row['written'])));
            $words = preg_match_all('/[\p{L}\p{N}]+/u', $comment);
            if ($comment !== '') {
                $texts[$id][$comment][$row['sid']][] = $i;
                if ($words < 5) {
                    $rows[$i]['alerts'][] = 'brief';
                }
            }
            if ($row['raw'] === null || $row['authorid'] == $id) {
                continue;
            }
            [$min, $max] = $report->range($row['dim']);
            if ($min >= $max) {
                continue;
            }
            $score = 100 * ($row['raw'] - $min) / ($max - $min);
            $scores[$key][$i] = $score;
            $byreviewer[$id][$row['dim']][$i] = $score;
            if (($score <= 10 || $score >= 90) && $words < 5) {
                $rows[$i]['alerts'][] = 'extreme';
            }
        }
        foreach ($texts as $comments) {
            foreach ($comments as $matches) {
                if (count($matches) > 1) {
                    foreach ($matches as $indexes) {
                        foreach ($indexes as $i) {
                            $rows[$i]['alerts'][] = 'duplicate';
                        }
                    }
                }
            }
        }
        foreach ($scores as $grouped) {
            $n = count($grouped);
            if ($n < 2) {
                continue;
            }
            $sum = array_sum($grouped);
            $spread = max($grouped) - min($grouped);
            foreach ($grouped as $i => $score) {
                if ($spread >= 30) {
                    $rows[$i]['alerts'][] = 'spread';
                }
                $differences[$rows[$i]['reviewerid']][$rows[$i]['sid']][] = $score - ($sum - $score) / ($n - 1);
            }
        }
        foreach ($byreviewer as $id => $criteria) {
            $deltas = array_map(fn($v) => array_sum($v) / count($v), $differences[$id] ?? []);
            $mean = count($deltas) >= 3 ? array_sum($deltas) / count($deltas) : 0;
            foreach ($criteria as $grades) {
                $constant = count($grades) >= 3 && min($grades) === max($grades);
                foreach ($grades as $i => $grade) {
                    if ($constant) {
                        $rows[$i]['alerts'][] = 'constant';
                    }
                    if (abs($mean) >= 15) {
                        $rows[$i]['alerts'][] = $mean > 0 ? 'generous' : 'strict';
                    }
                }
            }
        }
        $needle = \core_text::strtolower(trim($query));
        foreach ($rows as $row) {
            if ($criterion && $row['dim'] != $criterion) {
                continue;
            }
            $names = implode(' ', [$row['author'], $row['reviewer'], $row['submission']]);
            if ($needle !== '' && !str_contains(\core_text::strtolower($names), $needle)) {
                continue;
            }
            foreach ($row['alerts'] as $tag) {
                $this->counts[$tag]++;
            }
            if (!$signal || in_array($signal, $row['alerts'], true)) {
                $this->rows[] = $row;
            }
        }
    }

    public function comparison(int $sid): array {
        $columns = $criteria = $grades = $overall = [];
        foreach ($this->rows as $row) {
            if ($row['sid'] != $sid) {
                continue;
            }
            $aid = $row['aid'];
            $dim = $row['dim'];
            $self = $row['authorid'] == $row['reviewerid'];
            $columns[$aid] = $self ? get_string('self', 'report_workshopreviews') : $row['reviewer'];
            $criteria[$dim]['name'] = $row['criterion'] ?: get_string('overall', 'report_workshopreviews');
            $criteria[$dim]['highlight'] = ($criteria[$dim]['highlight'] ?? false) || in_array('spread', $row['alerts']);
            $criteria[$dim]['cells'][$aid] = [$row['score'], $dim ? $row['comment'] : $row['overall']];
            if ($dim && $row['overall'] !== '') {
                $overall[$aid] = ['', $row['overall']];
            }
            if (!$self && $row['raw'] !== null) {
                $grades[$dim][] = $row['raw'];
            }
        }
        if ($overall) {
            $criteria[0] = ['name' => dashboard::label('overall'), 'cells' => $overall, 'highlight' => false];
        }
        foreach ($criteria as $id => &$entry) {
            $values = $grades[$id] ?? [];
            $entry['mean'] = $values ? format_float(array_sum($values) / count($values), 1) : '—';
        }
        return [$columns, $criteria];
    }
}
