<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

/** All layouts use the same permission-checked, filtered rows. */
final class exports {
    private const COMPONENT = 'report_workshopreviews';
    private array $rows;
    private array $criteria = [];

    public function __construct(array $rows, bool $masked = false) {
        $people = $papers = [];
        foreach ($rows as $row) {
            $people[$row['authorid']] = true;
            $people[$row['reviewerid']] = true;
            $papers[$row['sid']] = true;
            if ($row['dim']) {
                $this->criteria[$row['dim']] = $row['criterion'];
            }
        }
        if ($masked) {
            $users = array_keys($people);
            $ids = array_keys($papers);
            shuffle($users);
            shuffle($ids);
            $users = array_flip($users);
            $ids = array_flip($ids);
            foreach ($rows as &$item) {
                $item['showboth'] = true; // Pseudonyms may appear in both roles.
                $item['author'] = 'P' . ($users[$item['authorid']] + 1);
                $item['reviewer'] = 'P' . ($users[$item['reviewerid']] + 1);
                $item['submission'] = 'T' . ($ids[$item['sid']] + 1);
                $item['comment'] = $item['overall'] = '';
            }
            unset($item);
        }
        $this->rows = $rows;
    }

    public static function headings(array $fields): array {
        return array_map(fn($field) => get_string($field, self::COMPONENT), $fields);
    }

    /** Return a rectangular matrix, with headings as the first row. */
    public function matrix(string $layout): array {
        $records = [];
        switch ($layout) {
            case 'criteria':
                $headers = self::headings(reviews::COLUMNS);
                foreach ($this->rows as $row) {
                    $records[] = array_values(array_intersect_key($row, array_flip(reviews::COLUMNS)));
                }
                break;
            case 'wide':
                $headers = self::headings(['submission', 'author', 'reviewer', 'overall']);
                $indexes = [];
                foreach ($this->criteria as $id => $label) {
                    $indexes[$id] = count($headers);
                    $headers[] = $label . ' · ' . get_string('score', self::COMPONENT);
                    $headers[] = $label . ' · ' . get_string('comment', self::COMPONENT);
                }
                foreach ($this->rows as $row) {
                    $id = $row['aid'];
                    $records[$id] ??= array_pad([$row['submission'], $row['author'], $row['reviewer'], $row['overall']],
                        count($headers), '');
                    if ($row['dim']) {
                        $col = $indexes[$row['dim']];
                        $records[$id][$col] = $row['score'];
                        $records[$id][$col + 1] = $row['comment'];
                    }
                }
                break;
            case 'students':
            case 'papers':
                $students = $papers = [];
                foreach ($this->rows as $row) {
                    // A combined row links the two roles. Never identify it with just one name permission.
                    $hidden = get_string('anonymous', self::COMPONENT);
                    $students[$row['authorid']]['name'] = $row['showboth'] ? $row['author'] : $hidden;
                    $students[$row['reviewerid']]['name'] = $row['showboth'] ? $row['reviewer'] : $hidden;
                    $students[$row['authorid']]['received'][$row['aid']] = true;
                    $students[$row['reviewerid']]['given'][$row['aid']] = true;
                    $papers[$row['sid']]['name'] = [$row['submission'], $row['author']];
                    $papers[$row['sid']]['received'][$row['aid']] = true;
                }
                if ($layout === 'students') {
                    $headers = self::headings(['student', 'received', 'given']);
                    foreach ($students as $student) {
                        $records[] = [$student['name'], count($student['received'] ?? []), count($student['given'] ?? [])];
                    }
                } else {
                    $headers = self::headings(['submission', 'author', 'received']);
                    foreach ($papers as $paper) {
                        $records[] = [...$paper['name'], count($paper['received'])];
                    }
                }
                break;
            case 'statistics':
                $headers = self::headings(['criterion', 'completed', 'mean', 'minimum', 'maximum']);
                $counts = $values = [];
                foreach ($this->rows as $row) {
                    $counts[$row['dim']][$row['aid']] = true;
                    if ($row['raw'] !== null) {
                        $values[$row['dim']][] = $row['raw'];
                    }
                }
                foreach ($this->criteria as $dim => $label) {
                    $scores = $values[$dim] ?? [];
                    $records[] = [$label, count($counts[$dim]), $scores ? round(array_sum($scores) / count($scores), 2) : '',
                        $scores ? min($scores) : '', $scores ? max($scores) : ''];
                }
                break;
            default:
                throw new \invalid_parameter_exception('Unknown export layout');
        }
        return [$headers, ...array_values($records)];
    }

    public function download(string $format, string $layout, int $sid, int $cmid): void {
        global $CFG;
        $name = 'workshop-reviews-' . $cmid;
        $formats = \core\plugininfo\dataformat::get_enabled_plugins();
        if (in_array($format, ['csv', 'excel']) && in_array($format, $formats)) {
            $data = $this->matrix($layout);
            $headers = array_shift($data);
            \core\dataformat::download_data($name, $format, $headers, $data);
            exit;
        }
        if ($format === 'workbook' && in_array('excel', $formats)) {
            require_once($CFG->libdir . '/excellib.class.php');
            $book = new \MoodleExcelWorkbook($name);
            $head = $book->add_format(['bold' => 1, 'color' => 'white', 'bg_color' => '#164269']);
            $body = $book->add_format(['text_wrap' => 1, 'valign' => 'top']);
            foreach (['papers', 'wide', 'criteria', 'students', 'statistics'] as $type) {
                $sheet = $book->add_worksheet(get_string($type, self::COMPONENT));
                foreach ($this->matrix($type) as $i => $line) {
                    foreach ($line as $j => $cell) {
                        if (!$i) {
                            $sheet->set_column($j, $j, min(55, max(22, \core_text::strlen($cell) + 4)));
                        }
                        if (is_float($cell) || is_int($cell)) {
                            $sheet->write_number($i, $j, $cell, $body);
                        } else {
                            $sheet->write_string($i, $j, (string)$cell, $i ? $body : $head);
                        }
                    }
                }
            }
            $book->close();
            exit;
        }
        $papers = [];
        foreach ($this->rows as $row) {
            $papers[$row['sid']][] = $row;
        }
        if ($format === 'pdf' && isset($papers[$sid])) {
            send_file(self::pdf($papers[$sid]), $name . '.pdf', 0, 0, true, true, 'application/pdf');
        } else if ($format === 'zip' && $papers) {
            $dir = make_request_directory();
            $archive = new \ZipArchive();
            if ($archive->open($dir . '/reports.zip', \ZipArchive::CREATE) !== true) {
                throw new \moodle_exception('cannotopenzip');
            }
            $i = 0;
            foreach ($papers as $rows) {
                $file = 'workshop-' . ++$i . '.pdf';
                $path = $dir . '/' . $file;
                if (!file_put_contents($path, self::pdf($rows)) || !$archive->addFile($path, $file)) {
                    throw new \moodle_exception('cannotwritefile');
                }
            }
            if (!$archive->close()) {
                throw new \moodle_exception('cannotwritefile');
            }
            send_file($dir . '/reports.zip', $name . '.zip', 0, 0, false, true, 'application/zip');
        } else {
            throw new \invalid_parameter_exception('Unavailable export');
        }
    }

    public static function pdf(array $rows): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $pdf = new \pdf();
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(18, 19, 18);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->AddPage();
        $pdf->SetFont('freesans', 'B', 16);
        $pdf->SetTextColor(22, 66, 105);
        $pdf->MultiCell(0, 9, $rows[0]['submission']);
        $pdf->SetFont('freesans', '', 11);
        $pdf->MultiCell(0, 7, $rows[0]['author']);
        $last = null;
        foreach ($rows as $row) {
            if ($last !== $row['aid']) {
                $last = $row['aid'];
                $pdf->Ln(5);
                $pdf->SetTextColor(0, 99, 95);
                $pdf->SetFont('freesans', 'B', 12);
                $pdf->MultiCell(0, 8, get_string('reviewer', self::COMPONENT) . ' · ' . $row['reviewer']);
                $pdf->SetTextColor(34, 49, 64);
                $pdf->SetFont('freesans', '', 10);
                if ($row['overall'] !== '') {
                    $pdf->MultiCell(0, 6, $row['overall']);
                }
            }
            $pdf->Ln(2);
            $pdf->SetFont('freesans', 'B', 10);
            $pdf->MultiCell(0, 6, trim($row['criterion'] . '   ' . $row['score']));
            $pdf->SetFont('freesans', '', 10);
            $pdf->MultiCell(0, 6, $row['comment']);
        }
        return $pdf->Output('workshop.pdf', 'S');
    }
}
