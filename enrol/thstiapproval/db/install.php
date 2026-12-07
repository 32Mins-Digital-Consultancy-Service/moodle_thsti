<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Install: enable the method site-wide and add learners who registered before it existed as "Approval pending".
 *
 * @package   enrol_thstiapproval
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Post-install.
 */
function xmldb_enrol_thstiapproval_install() {
    global $CFG, $DB;
    require_once($CFG->dirroot . '/enrol/thstiapproval/lib.php');

    $enabled = array_filter(explode(',', (string)($CFG->enrol_plugins_enabled ?? '')));
    if (!in_array('thstiapproval', $enabled, true)) {
        $enabled[] = 'thstiapproval';
        set_config('enrol_plugins_enabled', implode(',', $enabled));
    }

    // Registrations made before this plugin: theme_lambda2's course registration preference, not yet enrolled.
    $plugin = enrol_get_plugin('thstiapproval');
    $prefix = enrol_thstiapproval_plugin::REGISTRATION_PREF;
    $prefs = $DB->get_records_select('user_preferences', $DB->sql_like('name', ':prefix'),
        ['prefix' => $DB->sql_like_escape($prefix) . '%'], '', 'id, userid, name');
    foreach ($prefs as $pref) {
        $courseid = (int)substr($pref->name, strlen($prefix));
        if (!$courseid || !($course = $DB->get_record('course', ['id' => $courseid]))
                || !$DB->record_exists('user', ['id' => $pref->userid, 'deleted' => 0])
                || is_enrolled(context_course::instance($courseid), $pref->userid)) {
            continue;
        }
        $instance = $plugin->get_or_create_instance($course);
        $plugin->enrol_user($instance, (int)$pref->userid, $instance->roleid, 0, 0, ENROL_USER_SUSPENDED);
    }
}
