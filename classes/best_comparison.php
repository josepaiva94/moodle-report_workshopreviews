<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/workshop/eval/best/lib.php');

/** Read-only counterpart of workshopeval_best::process_assessments, using the installed distance functions. */
final class best_comparison extends \workshop_best_evaluation {
    public const LEVELS = [9, 7, 5, 3, 1];

    public function configured(): ?int {
        return $this->settings ? (int)$this->settings->comparison : null;
    }

    /** Scores and distances are percentages. Only the focused assessment needs a criterion breakdown. */
    public function explain(array $rows, array $dimensions, int $focus = 0): array {
        if (!$rows || !$dimensions) {
            throw new \moodle_exception('simgrid', dashboard::COMPONENT);
        }
        $items = $this->prepare_data_from_recordset($rows);
        foreach ($items as $item) {
            if (array_diff_key($item->dimgrades, $dimensions) || array_diff_key($dimensions, $item->dimgrades)) {
                throw new \moodle_exception('simgrid', dashboard::COMPONENT);
            }
            foreach ($item->dimgrades as $id => $grade) {
                if ($grade === null && $dimensions[$id]->weight > 0 && $dimensions[$id]->min != $dimensions[$id]->max) {
                    throw new \moodle_exception('simgrid', dashboard::COMPONENT);
                }
            }
        }
        $items = $this->normalize_grades($items, $dimensions);
        $average = $this->average_assessment($items);
        if (!$average) {
            return array_fill_keys(self::LEVELS, ['automatic' => array_fill_keys(array_keys($items), null),
                'references' => [], 'nearest' => null, 'loss' => [], 'distance' => null, 'terms' => []]);
        }
        foreach ($this->weighted_variance($items) as $id => $variance) {
            $dimensions[$id] = clone $dimensions[$id];
            $dimensions[$id]->variance = $variance;
        }
        $results = [];
        foreach (self::LEVELS as $level) {
            $settings = (object)['comparison' => $level];
            $distances = [];
            foreach ($items as $aid => $item) {
                $distances[$aid] = $this->assessments_distance($item, $average, $dimensions, $settings);
            }
            // Match Moodle even on ties introduced by rounding the distance to four places.
            $references = moodle_array_keys_filter($distances, min($distances));
            $automatic = $loss = $terms = [];
            $nearest = $distance = null;
            foreach ($items as $aid => $item) {
                $minimum = $closest = null;
                foreach ($references as $ref) {
                    $d = $this->assessments_distance($item, $items[$ref], $dimensions, $settings);
                    if ($minimum === null || $d < $minimum) {
                        $minimum = $d;
                        $closest = $ref;
                    }
                    if ($minimum == 0) {
                        break;
                    }
                }
                $automatic[$aid] = grade_floatval(max(0, min(100, 100 - $minimum)));
                if ($aid == $focus) {
                    $nearest = $closest;
                    $distance = $minimum;
                    // Isolate one difference at a time, keeping the full weight denominator.
                    // The final grade above always uses the native joint distance, before display rounding.
                    foreach ($dimensions as $id => $dimension) {
                        if ($dimension->weight > 0 && $dimension->max != $dimension->min) {
                            $one = clone $items[$nearest];
                            $one->dimgrades[$id] = $item->dimgrades[$id];
                            $loss[$id] = $this->assessments_distance($one, $items[$nearest], $dimensions, $settings);
                            $terms[$id] = [
                                'gap' => abs($item->dimgrades[$id] - $items[$nearest]->dimgrades[$id]),
                                'variance' => max(.01, $dimension->variance),
                            ];
                        }
                    }
                }
            }
            $results[$level] = compact('automatic', 'references', 'nearest', 'loss', 'distance', 'terms');
        }
        return $results;
    }
}
