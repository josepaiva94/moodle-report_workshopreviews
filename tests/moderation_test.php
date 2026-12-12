<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

#[\PHPUnit\Framework\Attributes\CoversClass(moderation::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(simulator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(best_comparison::class)]
final class moderation_test extends \advanced_testcase {
    private \cm_info $cm;
    private \workshop $workshop;
    private int $sid;
    private array $aids = [];
    private array $dims = [];
    private array $users = [];

    protected function setUp(): void {
        global $CFG, $DB;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/workshop/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $strategy = class_exists(\workshopform_justified\criterion::class) ? 'justified' : 'accumulative';
        $record = $gen->create_module('workshop', ['course' => $course->id, 'strategy' => $strategy,
            'groupmode' => SEPARATEGROUPS, 'grade' => 20, 'gradinggrade' => 20]);
        $this->cm = get_fast_modinfo($course)->instances['workshop'][$record->id];
        $this->workshop = new \workshop($record, $this->cm, $course);
        foreach (['Evidence', 'Clarity', 'Comment'] as $i => $label) {
            $this->dims[] = $DB->insert_record('workshopform_' . $strategy, [
                'workshopid' => $record->id, 'sort' => $i + 1, 'description' => $label, 'descriptionformat' => FORMAT_PLAIN,
                'weight' => $i === 2 ? 0 : 1, 'grade' => $i === 2 ? 0 : 20, 'requirecomment' => 0,
                'settings' => json_encode(['levels' => $i === 1 ? "0: Low\n10: Middle\n20: High" : '']),
            ]);
        }
        for ($i = 0; $i < 4; $i++) {
            $this->users[$i] = $gen->create_user();
            $gen->enrol_user($this->users[$i]->id, $course->id, 'student');
        }
        $wg = $gen->get_plugin_generator('mod_workshop');
        $this->sid = $wg->create_submission($record->id, $this->users[0]->id, ['title' => 'Library']);
        foreach ([[12, 20], [14, 20], [10, 0]] as $i => $points) {
            $aid = $wg->create_assessment($this->sid, $this->users[$i + 1]->id, ['grade' => array_sum($points) * 2.5]);
            $this->aids[] = $aid;
            foreach ($this->dims as $k => $dim) {
                $DB->insert_record('workshop_grades', ['assessmentid' => $aid, 'dimensionid' => $dim,
                    'strategy' => $strategy, 'grade' => $points[$k] ?? null, 'peercomment' => 'Original feedback']);
            }
        }
        $this->workshop->switch_phase(\workshop::PHASE_EVALUATION);
        $this->recalculate();
    }

    private function recalculate(int $comparison = 5): void {
        global $DB;
        // Each native recalculation is a new request with fresh evaluator settings.
        $this->workshop = new \workshop($DB->get_record('workshop', ['id' => $this->cm->instance]),
            $this->cm, get_course($this->cm->course));
        $this->workshop->aggregate_submission_grades();
        $this->workshop->grading_evaluation_instance()->update_grading_grades((object)['comparison' => $comparison]);
        $this->workshop->aggregate_grading_grades();
    }

    private function state(int $group = 0): moderation {
        return moderation::for_report(new reviews($this->cm), $group, $this->sid);
    }

    private function simulator(int $group = 0): simulator {
        return new simulator(new roster(new reviews($this->cm), $group, 2));
    }

    /** Compare forecasts with independent, persisted calculations in the isolated Moodle test database. */
    private function assert_native(array $result): void {
        global $DB;
        $this->assertSame([9, 7, 5, 3, 1], array_keys($result['levels']));
        foreach ($result['levels'] as $factor => $level) {
            $this->recalculate($factor);
            foreach ($level['automatic'] + $level['related'] as $id => $predicted) {
                $grade = $DB->get_field('workshop_assessments', 'gradinggrade', ['id' => $id]);
                if ($predicted === null) {
                    $this->assertNull($grade);
                } else {
                    $this->assertNotNull($grade);
                    $this->assertEqualsWithDelta($grade, $predicted, .00001);
                }
            }
            $mean = $DB->get_field('workshop_aggregations', 'gradinggrade',
                ['workshopid' => $this->workshop->id, 'userid' => $this->users[3]->id]);
            if ($level['mean'] === null) {
                $this->assertNull($mean);
            } else {
                $this->assertNotNull($mean);
                $this->assertEqualsWithDelta($mean, $level['mean'], .00001);
            }
        }
    }

    public function test_simulator_breakdown_five_levels_and_no_writes(): void {
        global $DB;
        $tables = ['workshop_assessments', 'workshop_submissions', 'workshop_grades', 'workshop_aggregations',
            'workshopeval_best_settings', moderation::TABLE, 'grade_grades'];
        $before = array_map(fn($table) => $DB->get_records($table), $tables);
        $sim = $this->simulator();
        $aid = $this->aids[2];
        $this->assertSame(5, $sim->level);
        $this->assertTrue($sim->configured);
        $this->assertSame($aid, $sim->first());
        $result = $sim->run($aid);
        $fair = $result['levels'][5];
        $this->assertEquals([$this->aids[0]], $fair['references']);
        $this->assertEquals($this->aids[0], $fair['nearest']);
        $this->assertEquals([$this->dims[0] => 1.5, $this->dims[1] => 45], $fair['loss']);
        $this->assertEquals(46.5, $fair['distance']);
        $this->assertEquals(53.5, $fair['mean']);
        $this->assertEquals(0, $result['levels'][1]['automatic'][$aid]);
        $this->assertGreaterThan(100, $result['levels'][1]['distance']);
        $this->assertEquals(53.5, $result['savedmean']);
        foreach (['moderate' => '15,0', 'paper' => '16'] as $mode => $value) {
            $preview = $sim->run($aid, $mode, $value);
            $this->assertEquals(80, $preview['paperafter']);
            $this->assertEqualsWithDelta(63.33333, $preview['paperbefore'], .00001);
            $this->assertEquals($result['levels'], $preview['levels']);
        }
        $quality = $sim->run($aid, 'quality', '14');
        $this->assertEquals($result['paperafter'], $quality['paperafter']);
        foreach ($quality['levels'] as $level) {
            $this->assertEquals(70, $level['mean']);
            $this->assertEquals($level['automatic'][$aid], $level['unfixedmean']);
        }
        $sim->run($aid, 'weight', '0');
        $sim->run($aid, 'original');
        $this->assertEquals($before, array_map(fn($table) => $DB->get_records($table), $tables));
        $this->assert_native($result);
        $this->assertSame(1, $this->simulator()->level);
    }

    public function test_simulator_multiple_reviews_manual_zeroes_and_own_assessment(): void {
        global $DB;
        $uid = $this->users[3]->id;
        $wg = $this->getDataGenerator()->get_plugin_generator('mod_workshop');
        $sid = $wg->create_submission($this->workshop->id, $uid, ['title' => 'Own work']);
        $own = $wg->create_assessment($sid, $uid, ['grade' => 80]);
        foreach ($this->dims as $k => $dim) {
            $DB->insert_record('workshop_grades', ['assessmentid' => $own, 'dimensionid' => $dim,
                'strategy' => $this->workshop->strategy, 'grade' => [12, 20, null][$k]]);
        }
        $aid = $this->aids[2];
        $DB->set_field('workshop_assessments', 'gradinggradeover', 0, ['id' => $aid]);
        moderation::apply($this->cm, $this->plan('criteria'));
        $sim = $this->simulator();
        $current = $sim->run($aid);
        $this->assertEquals(80, $current['paperafter']);
        $this->assertTrue($current['moderated']);
        $this->assertEquals(50, $current['levels'][5]['mean']);
        $this->assertEquals(76.75, $current['levels'][5]['unfixedmean']);
        $this->assertEquals(85, $sim->run($aid, 'quality', '14')['levels'][5]['mean']);
        $original = $sim->run($aid, 'original');
        $this->assertEqualsWithDelta(63.33333, $original['paperafter'], .00001);
        $this->assertEquals(76.75, $original['levels'][5]['mean']);
        $this->assert_native($current);
        $DB->set_field('workshop_submissions', 'gradeover', 0, ['id' => $this->sid]);
        $this->rejects('simstale', fn() => $sim->run($aid));
        $this->assertCount(1, $this->state()->active);
        moderation::sync($this->cm, $this->sid);
        $manual = $this->simulator()->run($aid, 'weight', '0');
        $this->assertTrue($manual['manual']);
        $this->assertEquals(0, $manual['paperafter']);
        $this->rejects('modmanual', fn() => $this->simulator()->run($aid, 'moderate', '15'));
    }

    public function test_simulator_zero_weight_ties_and_no_reference(): void {
        global $DB;
        $aid = $this->aids[2];
        $result = $this->simulator()->run($aid, 'weight', '0');
        $this->assertEquals(82.5, $result['paperafter']);
        $this->assertEqualsCanonicalizing(array_slice($this->aids, 0, 2), $result['levels'][5]['references']);
        $this->assertEquals(0, $result['levels'][5]['mean']);
        $DB->set_field('workshop_assessments', 'weight', 0, ['id' => $aid]);
        $this->assert_native($result);
        $DB->set_field('workshop_assessments', 'weight', 0, ['submissionid' => $this->sid]);
        $result = $this->simulator()->run($aid);
        $this->assertNull($result['paperafter']);
        $this->assertNull($result['levels'][5]['mean']);
        $this->assertEmpty($result['levels'][5]['references']);
        $this->assert_native($result);
        $this->assertEquals(70, $this->simulator()->run($aid, 'quality', '14')['levels'][5]['mean']);
    }

    public function test_simulator_incomplete_scope_unavailable_reviews_and_bad_input(): void {
        global $DB;
        $aid = $this->aids[2];
        $gen = $this->getDataGenerator();
        $group = $gen->create_group(['courseid' => $this->cm->course]);
        foreach (array_slice($this->users, 0, 3) as $u) {
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $u->id]);
        }
        $this->assertEmpty($this->simulator($group->id)->choices);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $this->users[3]->id]);
        $outside = $gen->create_user();
        $gen->enrol_user($outside->id, $this->cm->course, 'student');
        $wg = $gen->get_plugin_generator('mod_workshop');
        $other = $wg->create_submission($this->workshop->id, $outside->id);
        $foreign = $wg->create_assessment($other, $this->users[3]->id, ['grade' => 70]);
        $sim = $this->simulator($group->id);
        $this->assertArrayNotHasKey($foreign, $sim->choices);
        $this->rejects('simunavailable', fn() => $sim->run($foreign));
        $partial = $sim->run($aid);
        $this->assertTrue($partial['partial']);
        $this->assertNull($partial['savedmean']);
        $this->assertNull($partial['levels'][5]['mean']);
        $this->assertEquals(53.5, $partial['levels'][5]['automatic'][$aid]);
        $this->rejects('simgrid', fn() => $this->simulator()->run($aid));
        $this->rejects('simweightinvalid', fn() => $sim->run($aid, 'weight', '17'));
        $this->rejects('siminteger', fn() => $sim->run($aid, 'quality', '14.2'));
        $this->rejects('modrange', fn() => $sim->run($aid, 'paper', '21'));
        $this->rejects('simunavailable', fn() => $sim->run($aid, 'save'));
        $DB->set_field('workshop', 'gradinggrade', 0, ['id' => $this->workshop->id]);
        $this->rejects('simnoscale', fn() => $this->simulator());
    }

    private function plan(string $mode = 'total', string $total = '15', int $index = 2): \stdClass {
        return $this->state()->preview($this->aids[$index], [
            'mode' => $mode, 'total' => $total, 'reason' => 'The text is clear',
            'scores' => [$this->dims[0] => '10', $this->dims[1] => '20'],
        ]);
    }

    private function rejects(string $code, callable $work): void {
        try {
            $work();
            $this->fail('Should have rejected ' . $code);
        } catch (\moodle_exception $e) {
            $this->assertSame($code, $e->errorcode, $e->getMessage());
        }
    }

    public function test_anonymous_simulation_hides_cross_paper_links_and_totals(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $this->cm->course, 'editingteacher');
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('mod/workshop:viewreviewernames', CAP_PROHIBIT, $role, $this->cm->context);
        $this->setUser($teacher);
        $sim = $this->simulator();
        $this->assertSame(dashboard::label('reviewnumber', 3), $sim->names[$this->aids[2]]);
        $result = $sim->run($this->aids[2], 'quality', '14');
        $this->assertTrue($result['partial']);
        $this->assertNull($result['savedmean']);
        $this->assertNull($result['levels'][5]['mean']);
        $this->assertEquals(70, $result['levels'][5]['effective'][$this->aids[2]]);
    }

    public function test_simulator_ignores_pending_allocations_and_rejects_unscored_forms(): void {
        global $DB;
        $this->workshop->add_allocation($this->state()->paper, $this->users[0]->id);
        $sim = $this->simulator();
        $this->assertCount(3, $sim->choices);
        $this->assertEquals(53.5, $sim->run($this->aids[2])['levels'][5]['mean']);
        $DB->set_field('workshop', 'strategy', 'comments', ['id' => $this->cm->instance]);
        $this->rejects('simunsupported', fn() => $this->simulator());
    }

    public function test_preview_confirm_recalculate_close_and_gradebook(): void {
        global $DB;
        $grades = $DB->get_records('workshop_grades');
        $assessments = $DB->get_records('workshop_assessments');
        $reviewers = $DB->get_records('workshop_aggregations');
        $plan = $this->plan('criteria');
        $this->assertEqualsWithDelta(63.33333, $plan->data['prior'], .00001);
        $this->assertEquals(80, $plan->data['final']);
        $this->assertEquals(75, $plan->data['grade']);
        $this->assertNull($this->state()->paper->gradeover);
        $this->assertCount(0, $this->state()->history);
        moderation::apply($this->cm, $plan);
        $this->recalculate();
        $this->assertEquals(80, $this->state()->paper->gradeover);
        $this->assertEqualsWithDelta(63.33333, $this->state()->paper->grade, .00001);
        $this->assertEquals($grades, $DB->get_records('workshop_grades'));
        $this->assertEquals($assessments, $DB->get_records('workshop_assessments'));
        $this->assertEquals($reviewers, $DB->get_records('workshop_aggregations'));
        $this->assertCount(1, $this->state()->history);
        $this->workshop->switch_phase(\workshop::PHASE_CLOSED);
        $items = grade_get_grades($this->cm->course, 'mod', 'workshop', $this->cm->instance, $this->users[0]->id);
        $this->assertEquals(16, $items->items[0]->grades[$this->users[0]->id]->grade);
        $this->rejects('modphase', fn() => $this->plan());
    }

    public function test_multiple_decisions_weights_zeroes_undo_and_concurrent_changes(): void {
        global $DB;
        $pending = $this->plan();
        $DB->set_field('workshop_assessments', 'weight', 2, ['id' => $this->aids[0]]);
        $this->rejects('modstale', fn() => moderation::apply($this->cm, $pending));
        $plan = $this->plan('total', '15,5');
        moderation::apply($this->cm, $plan);
        $this->assertEquals(80.625, $this->state()->paper->gradeover);
        $this->rejects('modstale', fn() => moderation::apply($this->cm, $plan));
        moderation::apply($this->cm, $this->plan('total', '0', 0));
        $this->assertEquals(40.625, $this->state()->paper->gradeover);
        moderation::apply($this->cm, $this->plan('restore', '', 0));
        $this->assertEquals(80.625, $this->state()->paper->gradeover);
        moderation::apply($this->cm, $this->plan('restore'));
        $this->assertNull($this->state()->paper->gradeover);
        $this->assertNull($this->state()->paper->gradeoverby);
        $this->assertCount(4, $this->state()->history);
        $this->assertEmpty($this->state()->active);
    }

    public function test_weight_changes_reassessment_and_manual_override_precedence(): void {
        global $DB;
        moderation::apply($this->cm, $this->plan());
        $DB->set_field('workshop_assessments', 'weight', 0, ['id' => $this->aids[1]]);
        $this->recalculate();
        $this->workshop->set_module_viewed();
        $this->assertEquals(77.5, $this->state()->paper->gradeover);
        $DB->set_field('workshop_assessments', 'grade', 40, ['id' => $this->aids[2]]);
        moderation::sync($this->cm, $this->sid);
        $this->assertNull($this->state()->paper->gradeover);
        $this->assertEmpty($this->state()->active);
        moderation::apply($this->cm, $this->plan());
        $DB->set_field('workshop_submissions', 'gradeover', 0, ['id' => $this->sid]);
        moderation::sync($this->cm);
        $this->assertEquals(0, $this->state()->paper->gradeover);
        $this->assertEmpty($this->state()->active);
        $this->rejects('modmanual', fn() => $this->plan());
        moderation::forget_context($this->cm->context->id);
        $this->assertEquals(0, $this->state()->paper->gradeover);
    }

    public function test_validation_groups_permissions_and_privacy(): void {
        global $DB;
        foreach (['-1', '22', '1e2', '1/3', '2,5.2', ''] as $value) {
            $this->rejects('modrange', fn() => $this->plan('total', $value));
        }
        $input = $this->plan('criteria')->input;
        $this->rejects('modreasonerror', fn() => $this->state()->preview($this->aids[2], ['reason' => " \n"] + $input));
        $input['scores'][$this->dims[1]] = $this->workshop->strategy === 'justified' ? '18' : '21';
        $this->rejects('modinvalid', fn() => $this->state()->preview($this->aids[2], $input));
        $this->rejects('modinvalid', fn() => $this->state()->preview(999999, $input));
        $this->rejects('modnochange', fn() => $this->plan('total', '5'));
        $this->workshop->switch_phase(\workshop::PHASE_ASSESSMENT);
        $this->rejects('modphase', fn() => $this->plan());
        $this->workshop->switch_phase(\workshop::PHASE_EVALUATION);
        $gen = $this->getDataGenerator();
        $group = $gen->create_group(['courseid' => $this->cm->course]);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $this->users[0]->id]);
        $this->rejects('modgroup', fn() => $this->state($group->id));
        $plan = $this->plan();
        $this->setUser($this->users[1]);
        $this->rejects('nopermissions', fn() => moderation::apply($this->cm, $plan));
        $this->setAdminUser();
        moderation::apply($this->cm, $plan);
        foreach ([$this->users[0], $this->users[3], get_admin()] as $user) {
            $list = privacy\provider::get_contexts_for_userid($user->id);
            $this->assertContains((int)$this->cm->context->id, array_map('intval', $list->get_contextids()));
        }
        moderation::forget_context($this->cm->context->id);
        $this->assertNull($this->state()->paper->gradeover);
        $this->assertEquals(0, $DB->count_records(moderation::TABLE));
    }

    public function test_background_sync_and_last_minute_change_before_close(): void {
        global $DB;
        moderation::apply($this->cm, $this->plan());
        $DB->set_field('workshop_assessments', 'weight', 0, ['id' => $this->aids[1]]);
        $task = new task\sync_moderation();
        $task->execute();
        $task->execute();
        $this->assertCount(2, $this->state()->history);
        $this->assertEquals(77.5, $this->state()->paper->gradeover);
        $DB->set_field('workshop_assessments', 'weight', 0, ['id' => $this->aids[0]]);
        $this->workshop->switch_phase(\workshop::PHASE_CLOSED);
        $items = grade_get_grades($this->cm->course, 'mod', 'workshop', $this->cm->instance, $this->users[0]->id);
        $this->assertEquals(15, $items->items[0]->grades[$this->users[0]->id]->grade);
        $this->assertEquals(75, $this->state()->paper->gradeover);
    }

    public function test_viewing_permissions_do_not_grant_moderation(): void {
        global $DB;
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $this->cm->course, 'editingteacher');
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('mod/workshop:overridegrades', CAP_PROHIBIT, $role, $this->cm->context);
        $this->setUser($teacher);
        $this->assertTrue(reviews::can_view($this->cm->context));
        $this->rejects('nopermissions', fn() => $this->state());
        $this->rejects('nopermissions', fn() => $this->simulator());
        $this->assertEquals(0, $DB->count_records(moderation::TABLE));
    }

    public function test_criterion_weight_change_invalidates_only_criterion_decisions(): void {
        global $DB;
        $table = 'workshopform_' . $this->workshop->strategy;
        $old = $this->plan('criteria');
        $DB->set_field($table, 'weight', 2, ['id' => $this->dims[0]]);
        $this->rejects('modstale', fn() => moderation::apply($this->cm, $old));
        $fresh = $this->plan('criteria');
        $this->assertEqualsWithDelta(66.66667, $fresh->data['grade'], .00001);
        moderation::apply($this->cm, $fresh);
        moderation::apply($this->cm, $this->plan('total', '10', 0));
        $this->assertFalse($this->state()->needs_sync());
        $DB->set_field($table, 'weight', 1, ['id' => $this->dims[0]]);
        $this->assertTrue($this->state()->needs_sync());
        $this->rejects('modstale', fn() => $this->plan('total', '6', 1));
        moderation::sync($this->cm);
        $this->assertSame([$this->aids[0]], array_keys($this->state()->active));
        $this->assertEqualsWithDelta(53.33333, $this->state()->paper->gradeover, .00001);
    }

    public function test_zero_grade_is_real_and_pending_or_zero_weight_reviews_do_not_count(): void {
        global $DB;
        $this->workshop->add_allocation($this->state()->paper, $this->users[0]->id);
        foreach (array_slice($this->aids, 0, 2) as $id) {
            $DB->set_field('workshop_assessments', 'weight', 0, ['id' => $id]);
        }
        $this->rejects('modinvalid', fn() => $this->plan('total', '2', 0));
        $this->assertEquals(25, $this->state()->original());
        moderation::apply($this->cm, $this->plan('total', '0'));
        $this->assertNotNull($this->state()->paper->gradeover);
        $this->assertEquals(0, $this->state()->paper->gradeover);
        $this->recalculate();
        $this->assertEquals(0, $this->state()->paper->gradeover);
        moderation::apply($this->cm, $this->plan('restore'));
        $this->assertNull($this->state()->paper->gradeover);
        $this->assertEquals(25, $this->state()->paper->grade);
    }

    public function test_paper_scope_replay_and_privacy_erasure(): void {
        global $DB;
        $wg = $this->getDataGenerator()->get_plugin_generator('mod_workshop');
        $another = $wg->create_submission($this->workshop->id, $this->users[1]->id, ['title' => 'Another paper']);
        $foreign = $wg->create_assessment($another, $this->users[0]->id, ['grade' => 80]);
        $plan = $this->plan();
        $this->rejects('modinvalid', fn() => $this->state()->preview($foreign, $plan->input));
        $changed = clone $plan;
        $changed->input['total'] = '12.5';
        $this->rejects('modstale', fn() => moderation::apply($this->cm, $changed));
        moderation::apply($this->cm, $plan);
        $this->assertNull($DB->get_field('workshop_submissions', 'gradeover', ['id' => $another]));
        $users = new \core_privacy\local\request\userlist($this->cm->context, dashboard::COMPONENT);
        privacy\provider::get_users_in_context($users);
        $this->assertEqualsCanonicalizing([get_admin()->id, $this->users[0]->id, $this->users[3]->id], $users->get_userids());
        $scope = new \core_privacy\local\request\approved_contextlist($this->users[3], dashboard::COMPONENT,
            [$this->cm->context->id]);
        privacy\provider::delete_data_for_user($scope);
        $this->assertCount(0, $this->state()->history);
        $this->assertEquals(80, $this->state()->paper->gradeover);
        $this->assertSame('modmanual', $this->state()->blocked());
    }

    public function test_native_calculators_use_their_own_scales_and_weights(): void {
        global $DB;
        $course = get_course($this->cm->course);
        $gen = $this->getDataGenerator();
        foreach (['rubric', 'numerrors', 'accumulative'] as $strategy) {
            $record = $gen->create_module('workshop', ['course' => $course->id, 'strategy' => $strategy,
                'grade' => 20, 'gradinggrade' => 10]);
            $cm = get_fast_modinfo($course)->instances['workshop'][$record->id];
            $workshop = new \workshop($record, $cm, $course);
            $common = ['workshopid' => $record->id, 'sort' => 1, 'description' => 'Sources', 'descriptionformat' => FORMAT_PLAIN];
            if ($strategy === 'rubric') {
                $id = $DB->insert_record('workshopform_rubric', $common);
                foreach ([1, 2.5, 6] as $value) {
                    $DB->insert_record('workshopform_rubric_levels', ['dimensionid' => $id, 'grade' => $value,
                        'definition' => 'Level ' . $value, 'definitionformat' => FORMAT_PLAIN]);
                }
                $values = [$id => 2.5];
                $expected = 30;
            } else if ($strategy === 'numerrors') {
                $id = $DB->insert_record('workshopform_numerrors', $common + ['weight' => 2, 'descriptiontrust' => 0]);
                $DB->insert_record('workshopform_numerrors_map', ['workshopid' => $record->id, 'nonegative' => 2, 'grade' => 45]);
                $values = [$id => 0];
                $expected = 45;
            } else {
                $scale = $gen->create_scale(['scale' => 'Low,Mid,High']);
                $id = $DB->insert_record('workshopform_accumulative', $common + ['weight' => 3, 'grade' => -$scale->id]);
                $id2 = $DB->insert_record('workshopform_accumulative', ['sort' => 2, 'weight' => 1, 'grade' => 10] + $common);
                $values = [$id => 2, $id2 => 10];
                $expected = 62.5;
            }
            $menus = (new reviews($cm))->grade_choices();
            $this->assertArrayHasKey((string)$values[$id], $menus[$id]);
            $this->assertEquals($expected, moderation_grade::calculate($workshop, $values));

            // Compare a non-unanimous set on each native scale, before the first saved evaluation.
            $wg = $gen->get_plugin_generator('mod_workshop');
            $sid = $wg->create_submission($record->id, $this->users[0]->id, ['title' => 'Scaled work']);
            foreach ([1, 2, 3] as $i) {
                $scores = $values;
                if ($i < 3) {
                    $scores[$id] = ['rubric' => 6, 'numerrors' => 1, 'accumulative' => 3][$strategy];
                }
                $aid = $wg->create_assessment($sid, $this->users[$i]->id,
                    ['grade' => moderation_grade::calculate($workshop, $scores)]);
                foreach ($scores as $dim => $value) {
                    $DB->insert_record('workshop_grades', ['assessmentid' => $aid, 'dimensionid' => $dim,
                        'strategy' => $strategy, 'grade' => $value]);
                }
            }
            $sim = new simulator(new roster(new reviews($cm), 0, 2));
            $this->assertFalse($sim->configured);
            $forecast = $sim->run($aid);
            $this->assertNull($forecast['savedmean']);
            $this->assertEquals(70, $sim->run($aid, 'quality', '7')['levels'][5]['mean']);
            $this->rejects('modrange', fn() => $sim->run($aid, 'quality', '11'));
            $workshop->grading_evaluation_instance()->update_grading_grades((object)['comparison' => 5]);
            $this->assertEqualsWithDelta($DB->get_field('workshop_assessments', 'gradinggrade', ['id' => $aid]),
                $forecast['levels'][5]['automatic'][$aid], .00001);
            $this->assertGreaterThan(0, $forecast['levels'][5]['loss'][$id]);
        }
    }
}
