<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

/** Work exclusively with copies. Never submit the student's assessment to save_assessment(). */
final class moderation_grade {
    /** Use the installed strategy's own protected calculator, including scales, levels and error mappings. */
    public static function calculate(\workshop $workshop, array $scores): float {
        $workshop->grading_strategy_instance();
        $calculator = match ($workshop->strategy) {
            'justified' => new class($workshop) extends \workshop_justified_strategy {
                public function compute($grades) {
                    return $this->calculate_peer_grade($grades);
                }
            },
            'accumulative' => new class($workshop) extends \workshop_accumulative_strategy {
                public function compute($grades) {
                    return $this->calculate_peer_grade($grades);
                }
            },
            'rubric' => new class($workshop) extends \workshop_rubric_strategy {
                public function compute($grades) {
                    return $this->calculate_peer_grade($grades);
                }
            },
            'numerrors' => new class($workshop) extends \workshop_numerrors_strategy {
                public function compute($grades) {
                    return $this->calculate_peer_grade($grades);
                }
            },
            default => throw new \moodle_exception('modinvalid', dashboard::COMPONENT),
        };
        $grades = [];
        foreach ($scores as $id => $score) {
            $grades[$id] = (object)['dimensionid' => $id, 'grade' => $score];
        }
        $grade = $calculator->compute($grades);
        if ($grade === null || $grade < 0 || $grade > 100) {
            throw new \moodle_exception('modinvalid', dashboard::COMPONENT);
        }
        return $grade;
    }

    /** The input is on the activity's actual scale. Raw percentages stay internal. */
    public static function percentage(string $input, float $maximum): float {
        $number = str_replace(',', '.', trim($input));
        if ($maximum <= 0 || !preg_match('/^\d+(?:\.\d{1,5})?$/D', $number) || (float)$number > $maximum) {
            throw new \moodle_exception('modrange', dashboard::COMPONENT, '', $maximum);
        }
        return grade_floatval(100 * (float)$number / $maximum);
    }

    /** Match Workshop aggregation, including self-assessments and teacher assessments. */
    public static function weighted(array $assessments, array $replacements): ?float {
        $sum = $weight = 0;
        foreach ($assessments as $aid => $a) {
            if ($a->grade === null || !$a->weight) {
                continue;
            }
            $sum += $a->weight * ($replacements[$aid] ?? $a->grade);
            $weight += $a->weight;
        }
        return $weight ? grade_floatval($sum / $weight) : null;
    }
}
