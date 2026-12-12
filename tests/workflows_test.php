<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

final class workflows_test extends \advanced_testcase {
    private $course;
    private $cm;
    private $workshop;
    private $students = [];
    private $papers = [];
    private $pending;
    private $review;

    protected function setUp(): void {
        global $DB, $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/workshop/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course();
        $record = $gen->create_module('workshop', ['course' => $this->course->id, 'strategy' => 'accumulative']);
        $this->cm = get_fast_modinfo($this->course)->instances['workshop'][$record->id];
        $this->workshop = new \workshop($record, $this->cm, $this->course);
        $dim = $DB->insert_record('workshopform_accumulative', ['workshopid' => $record->id, 'sort' => 1,
            'description' => 'Clarity', 'descriptionformat' => FORMAT_PLAIN, 'grade' => 10, 'weight' => 1]);
        $wg = $gen->get_plugin_generator('mod_workshop');
        for ($i = 0; $i < 5; $i++) {
            $student = $gen->create_user(['firstname' => 'Example' . $i, 'lastname' => 'Learner']);
            $gen->enrol_user($student->id, $this->course->id, 'student');
            $this->students[] = $student;
            if ($i < 4) {
                $sid = $wg->create_submission($record->id, $student->id, ['title' => 'Paper ' . $i]);
                $this->papers[] = $DB->get_record('workshop_submissions', ['id' => $sid]);
            }
        }
        foreach (array_slice($this->papers, 0, 3) as $paper) {
            foreach ([3 => 9, 4 => 5] as $idx => $score) {
                $aid = $wg->create_assessment($paper->id, $this->students[$idx]->id, ['grade' => $score * 10]);
                $DB->insert_record('workshop_grades', ['assessmentid' => $aid, 'dimensionid' => $dim,
                    'strategy' => 'accumulative', 'grade' => $score, 'peercomment' => 'Same text']);
                $this->review ??= $aid;
            }
        }
        $this->pending = $this->workshop->add_allocation($this->papers[3], $this->students[0]->id);
        $this->workshop->switch_phase(\workshop::PHASE_ASSESSMENT);
    }

    public function test_metrics_signals_filter_comparison_and_downloads(): void {
        $report = new reviews($this->cm);
        $r = new roster($report, 0, 2);
        $this->assertSame(['people' => 5, 'papers' => 4, 'assigned' => 7, 'completed' => 6, 'pending' => 1,
            'uncovered' => 1, 'short' => 1, 'finished' => 2, 'missing' => 1], $r->metrics());
        $analysis = new analysis($report, 0, 0);
        foreach (analysis::SIGNALS as $name) {
            $this->assertGreaterThan(0, $analysis->counts[$name], $name);
        }
        $this->assertCount(3, (new analysis($report, 0, 0, 'example3', 'generous'))->rows);
        [$headers, $rows] = $analysis->comparison($this->papers[0]->id);
        $this->assertCount(2, $headers);
        $this->assertTrue(reset($rows)['highlight']);
        $this->assertSame(format_float(7, 1), reset($rows)['mean']);
        $export = new exports($analysis->rows);
        foreach (['wide' => 7, 'students' => 6, 'papers' => 4, 'statistics' => 2] as $format => $count) {
            $this->assertCount($count, $export->matrix($format));
        }
        $masked = json_encode((new exports($analysis->rows, true))->matrix('wide'));
        foreach (['Learner', 'Paper 0', 'Same text'] as $value) {
            $this->assertStringNotContainsString($value, $masked);
        }
        $this->assertStringStartsWith('%PDF-', exports::pdf(array_slice($analysis->rows, 0, 2)));
    }

    public function test_one_hidden_role_and_overall_comparison(): void {
        global $DB;
        $DB->set_field('workshop_assessments', 'feedbackauthor', 'Please expand the second paragraph.', ['id' => $this->review]);
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $this->course->id, 'editingteacher');
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('mod/workshop:viewreviewernames', CAP_PROHIBIT, $role, $this->cm->context);
        $this->setUser($teacher);
        $report = new reviews($this->cm);
        $analysis = new analysis($report, 0, 0);
        $this->assertStringContainsString('Example0', $analysis->rows[0]['author']);
        $this->assertSame(dashboard::label('anonymous'), $analysis->rows[0]['reviewer']);
        $this->assertFalse((new roster($report, 0, 2))->can_manage());
        $this->assertStringNotContainsString('Learner', json_encode((new exports($analysis->rows))->matrix('students')));
        [, $criteria] = $analysis->comparison($this->papers[0]->id);
        $this->assertSame('Please expand the second paragraph.', $criteria[0]['cells'][$this->review][1]);
    }

    public function test_preview_exclusions_transfer_and_replay(): void {
        global $DB;
        $r = new roster(new reviews($this->cm), 0, 2);
        $a = $this->students[1]->id;
        $b = $this->students[3]->id;
        $excluded = ["$a-$b"];
        $plan = new planner($r, $excluded, false, [$this->pending]);
        $this->assertArrayNotHasKey($a, $plan->options($this->papers[3]->id));
        $nonreciprocal = new planner($r, [], true, []);
        $this->assertArrayNotHasKey($a, $nonreciprocal->options($this->papers[3]->id));
        $preview = (object)['group' => 0, 'target' => 2, 'excluded' => $excluded,
            'mutual' => false, 'transfer' => [$this->pending], 'snapshot' => planner::snapshot($r)];
        $choices = $plan->propose();
        $this->assertCount(2, array_filter($choices));
        $this->assertTrue($DB->record_exists('workshop_assessments', ['id' => $this->pending]));
        $this->assertSame(2, planner::apply($this->cm, $this->course, $preview, $choices));
        $this->assertFalse($DB->record_exists('workshop_assessments', ['id' => $this->pending]));
        $this->assertCount(6, $DB->get_records('workshop_grades'));
        $this->expectException(\moodle_exception::class);
        planner::apply($this->cm, $this->course, $preview, $choices);
    }

    public function test_notifications_only_reach_pending_reviewer(): void {
        $sink = $this->redirectMessages();
        $r = new roster(new reviews($this->cm), 0, 2);
        $this->assertSame([1, 0], planner::remind($r, array_column($this->students, 'id'), 'Finish your review.'));
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $messages);
        $this->assertEquals($this->students[0]->id, $messages[0]->useridto);
    }

    public function test_release_ownership_versioning_and_privacy(): void {
        global $DB;
        $this->setUser($this->students[0]);
        try {
            feedback::save($this->cm, $this->review, 0, 'Reply', '', 3);
            $this->fail('Pre-release reply accepted.');
        } catch (\dml_missing_record_exception $e) {
            $this->assertEquals(0, $DB->count_records(feedback::TABLE));
        }
        $this->setAdminUser();
        $this->workshop->switch_phase(\workshop::PHASE_CLOSED);
        $this->setUser($this->students[1]);
        try {
            feedback::save($this->cm, $this->review, 0, 'Wrong author', '', 3);
            $this->fail('Another author could reply.');
        } catch (\moodle_exception $e) {
            $this->assertEquals('nopermissions', $e->errorcode);
        }
        $this->setUser($this->students[0]);
        feedback::save($this->cm, $this->review, 0, 'Reply', '', 3);
        feedback::save($this->cm, $this->review, 1, 'Updated reply', '', 4);
        feedback::save($this->cm, 0, 0, 'Draft two', 'Added sources', 0);
        $this->assertSame(2, $DB->count_records(feedback::TABLE));
        $this->assertEquals(4, $DB->get_field(feedback::TABLE, 'usefulness', ['assessmentid' => $this->review]));
        $this->assertNotEquals('Draft two', $DB->get_field('workshop_submissions', 'content', ['id' => $this->papers[0]->id]));
        try {
            feedback::save($this->cm, $this->review, 1, 'Stale', '', 1);
            $this->fail('Overwrote a newer reply');
        } catch (\moodle_exception $e) {
            $this->assertEquals('savedconflict', $e->errorcode);
        }
        $list = privacy\provider::get_contexts_for_userid($this->students[0]->id);
        $this->assertSame([(int)$this->cm->context->id], array_map('intval', $list->get_contextids()));
        privacy\provider::delete_data_for_all_users_in_context($this->cm->context);
        $this->assertEquals(0, $DB->count_records(feedback::TABLE));
    }
}
