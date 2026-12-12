<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews;

final class reviews_test extends \advanced_testcase {
    /** Check existing native data, grade-only vs comment-only, and independent access restrictions. */
    public function test_report_filters_and_permissions(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $w = $gen->create_module('workshop', ['course' => $course->id, 'strategy' => 'comments', 'groupmode' => SEPARATEGROUPS]);
        $cm = get_fast_modinfo($course)->instances['workshop'][$w->id];
        $context = \context_module::instance($cm->id);
        $wg = $gen->get_plugin_generator('mod_workshop');
        $groups = [];
        $criteria = [];
        foreach (['First', 'Second'] as $index => $label) {
            $criteria[] = $DB->insert_record('workshopform_comments', ['workshopid' => $w->id,
                'sort' => $index, 'description' => $label, 'descriptionformat' => FORMAT_PLAIN]);
            $groups[] = $gen->create_group(['courseid' => $course->id]);
        }
        foreach ($groups as $group) {
            $author = $gen->create_user();
            $reviewer = $gen->create_user();
            foreach ([$author, $reviewer] as $user) {
                $gen->enrol_user($user->id, $course->id, 'student');
                $gen->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
            }
            $sid = $wg->create_submission($w->id, $author->id);
            $aid = $wg->create_assessment($sid, $reviewer->id, ['grade' => 100, 'feedbackauthor' => 'Good overall']);
            $wg->create_assessment($sid, $author->id); // Unfinished.
            foreach ($criteria as $criterion) {
                $DB->insert_record('workshop_grades', ['assessmentid' => $aid, 'strategy' => 'comments',
                    'dimensionid' => $criterion, 'grade' => 100, 'peercomment' => 'A useful example.']);
            }
        }
        $report = new reviews($cm);
        $this->assertCount(4, iterator_to_array($report->rows(0, 0)));
        $rows = iterator_to_array($report->rows($groups[0]->id, $criteria[0]));
        $this->assertCount(1, $rows);
        $this->assertSame('A useful example.', $rows[0]['comment']);
        $this->assertSame('', $rows[0]['score']);
        $this->assertSame('Good overall', $rows[0]['overall']);
        $this->assertSame('First', $rows[0]['criterion']);
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, 'teacher');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        foreach (['moodle/site:accessallgroups', 'mod/workshop:viewauthornames', 'mod/workshop:viewreviewernames'] as $cap) {
            assign_capability($cap, CAP_PROHIBIT, $roleid, $context);
        }
        $this->setUser($teacher);
        $restricted = new reviews($cm);
        $this->assertSame([], iterator_to_array($restricted->rows(0, 0)));
        $gen->create_group_member(['groupid' => $groups[0]->id, 'userid' => $teacher->id]);
        $restricted = new reviews($cm);
        $rows = iterator_to_array($restricted->rows($groups[0]->id, 0));
        $this->assertCount(2, $rows);
        $this->assertSame(get_string('anonymous', 'report_workshopreviews'), $rows[0]['author']);
        $this->assertSame($rows[0]['author'], $rows[0]['reviewer']);
        try {
            iterator_to_array($restricted->rows($groups[1]->id, 0));
            $this->fail('Unavailable group was accepted');
        } catch (\invalid_parameter_exception $e) {
            $this->assertNotEmpty($e->getMessage());
        }
        $this->setUser($reviewer);
        $this->assertFalse(reviews::can_view($context));
        $this->expectException(\required_capability_exception::class);
        new reviews($cm);
    }

    /** Rubric response labels survive export, including a zero-point selection. */
    public function test_native_rubric_level(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $w = $gen->create_module('workshop', ['course' => $course->id, 'strategy' => 'rubric']);
        $cm = get_fast_modinfo($course)->instances['workshop'][$w->id];
        $dim = $DB->insert_record('workshopform_rubric', ['workshopid' => $w->id, 'sort' => 1,
            'description' => 'Sources', 'descriptionformat' => FORMAT_PLAIN]);
        $DB->insert_record('workshopform_rubric_levels', ['dimensionid' => $dim, 'grade' => 0,
            'definition' => 'Source missing', 'definitionformat' => FORMAT_PLAIN]);
        $wg = $gen->get_plugin_generator('mod_workshop');
        $sid = $wg->create_submission($w->id, $gen->create_user()->id);
        $aid = $wg->create_assessment($sid, $gen->create_user()->id, ['grade' => 0]);
        $DB->insert_record('workshop_grades', ['assessmentid' => $aid, 'strategy' => 'rubric',
            'dimensionid' => $dim, 'grade' => 0]);
        $rows = iterator_to_array((new reviews($cm))->rows(0, $dim));
        $this->assertSame('0 — Source missing', $rows[0]['score']);
    }
}
