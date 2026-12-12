<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
namespace report_workshopreviews\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use report_workshopreviews\feedback;
use report_workshopreviews\moderation;

final class provider implements \core_privacy\local\metadata\provider, \core_privacy\local\request\plugin\provider,
        \core_privacy\local\request\core_userlist_provider {
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(feedback::TABLE,
            array_fill_keys(['userid', 'contextid', 'submissionid', 'assessmentid', 'usefulness',
                'body', 'changes', 'timemodified', 'revision'], 'privacy:metadata'), 'privacy:metadata');
        $collection->link_subsystem('core_message', 'privacy:reminder');
        $collection->add_database_table(moderation::TABLE, array_fill_keys(['userid', 'contextid', 'submissionid',
            'assessmentid', 'authorid', 'reviewerid', 'actionname', 'reason', 'payload', 'active', 'timecreated'],
            'privacy:moderation'), 'privacy:moderation');
        return $collection;
    }

    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql('SELECT contextid FROM {report_workshopreviews_reply} WHERE userid = ?', [$userid]);
        $list->add_from_sql('SELECT DISTINCT contextid FROM {report_workshopreviews_mod}
            WHERE userid = ? OR authorid = ? OR reviewerid = ?', [$userid, $userid, $userid]);
        return $list;
    }

    public static function get_users_in_context(userlist $userlist) {
        $userlist->add_from_sql('userid', 'SELECT userid FROM {report_workshopreviews_reply} WHERE contextid = ?',
            [$userlist->get_context()->id]);
        foreach (['userid', 'authorid', 'reviewerid'] as $role) {
            $userlist->add_from_sql($role, "SELECT DISTINCT $role FROM {report_workshopreviews_mod}
                WHERE contextid = ? AND $role > 0", [$userlist->get_context()->id]);
        }
    }

    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            $rows = $DB->get_records(feedback::TABLE, ['contextid' => $context->id, 'userid' => $contextlist->get_user()->id]);
            $uid = $contextlist->get_user()->id;
            $decisions = [];
            $records = $DB->get_records_select(moderation::TABLE,
                'contextid = ? AND (userid = ? OR authorid = ? OR reviewerid = ?)', [$context->id, $uid, $uid, $uid], 'id');
            foreach ($records as $record) {
                $data = json_decode($record->payload, true, 16, JSON_THROW_ON_ERROR);
                unset($data['owner'], $data['source'], $data['grid'], $data['retire']);
                $decision = ['action' => $record->actionname, 'time' => $record->timecreated,
                    'active' => $record->active, 'maximum' => $data['maximum']];
                if ($record->userid == $uid) {
                    $decision += ['reason' => $record->reason] + $data;
                }
                if ($record->reviewerid == $uid) {
                    $decision += array_intersect_key($data, array_flip(['original', 'previous', 'grade', 'changes']));
                }
                if ($record->authorid == $uid) {
                    $decision += ['prior' => $data['prior'], 'final' => $data['final']];
                }
                $decisions[] = $decision;
            }
            if ($rows || $decisions) {
                writer::with_context($context)->export_data([get_string('pluginname', 'report_workshopreviews')],
                    (object)['responses' => array_values($rows), 'moderation' => $decisions]);
            }
        }
    }

    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        $DB->delete_records(feedback::TABLE, ['contextid' => $context->id]);
        $DB->delete_records(moderation::TABLE, ['contextid' => $context->id]);
    }

    /** Erasure must not regrade a student. Leave the existing official result to mod_workshop. */
    private static function erase_user(int $contextid, int $uid): void {
        global $DB;
        $DB->delete_records(feedback::TABLE, ['contextid' => $contextid, 'userid' => $uid]);
        $where = 'contextid = ? AND (authorid = ? OR reviewerid = ? OR userid = ?)';
        $params = [$contextid, $uid, $uid, $uid];
        $papers = $DB->get_fieldset_select(moderation::TABLE, 'DISTINCT submissionid', $where, $params);
        foreach ($papers as $sid) {
            $DB->set_field(moderation::TABLE, 'active', 0, ['contextid' => $contextid, 'submissionid' => $sid]);
            $DB->delete_records(moderation::TABLE, ['contextid' => $contextid, 'submissionid' => $sid, 'userid' => 0]);
        }
        $DB->delete_records_select(moderation::TABLE, $where, $params);
    }

    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            self::erase_user($context->id, $contextlist->get_user()->id);
        }
    }

    public static function delete_data_for_users(approved_userlist $userlist) {
        foreach ($userlist->get_userids() as $userid) {
            self::erase_user($userlist->get_context()->id, $userid);
        }
    }
}
