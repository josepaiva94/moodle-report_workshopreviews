<?php
// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();

function xmldb_report_workshopreviews_upgrade($oldversion) {
    global $DB;
    if ($oldversion < 2026121200) {
        $manager = $DB->get_manager();
        if (!$manager->table_exists('report_workshopreviews_reply')) {
            $manager->install_from_xmldb_file(__DIR__ . '/install.xml');
        }
        upgrade_plugin_savepoint(true, 2026121200, 'report', 'workshopreviews');
    }
    if ($oldversion < 2026121201) {
        $manager = $DB->get_manager();
        if (!$manager->table_exists('report_workshopreviews_mod')) {
            $manager->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'report_workshopreviews_mod');
        }
        upgrade_plugin_savepoint(true, 2026121201, 'report', 'workshopreviews');
    }
    return true;
}
