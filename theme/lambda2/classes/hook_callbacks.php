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

namespace theme_lambda2;

use moodle_url;

/**
 * BRIC-THSTI: send learners (student role) to the custom dashboard /my/studentdashboard.php.
 *
 * A "learner" is any logged-in, non-guest user who is not a site admin and holds no
 * manager / course creator / teacher role anywhere. Admins and teachers keep Moodle's
 * standard dashboard.
 *
 * @package   theme_lambda2
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {

    /** Path of the custom learner dashboard. */
    const STUDENT_DASHBOARD = '/my/studentdashboard.php';

    /**
     * Is this user a learner (should use the student dashboard)?
     *
     * @param int|null $userid defaults to the current user
     * @return bool
     */
    public static function is_student(?int $userid = null): bool {
        global $USER, $DB;

        $userid = $userid ?? (int)$USER->id;
        if (!$userid || isguestuser($userid) || is_siteadmin($userid)) {
            return false;
        }

        static $cache = [];
        if (!array_key_exists($userid, $cache)) {
            $staffroles = $DB->count_records_sql("
                SELECT COUNT(ra.id)
                  FROM {role_assignments} ra
                  JOIN {role} r ON r.id = ra.roleid
                 WHERE ra.userid = :userid
                   AND r.archetype IN ('manager', 'coursecreator', 'editingteacher', 'teacher')",
                ['userid' => $userid]);
            $cache[$userid] = ($staffroles == 0);
        }
        return $cache[$userid];
    }

    /**
     * After login: learners land on the student dashboard instead of the site home / Moodle dashboard.
     * A deep link they were heading to (e.g. a course page) is kept.
     *
     * @param \core_user\hook\after_login_completed $hook
     */
    public static function after_login_completed(\core_user\hook\after_login_completed $hook): void {
        global $CFG, $SESSION;

        if (!self::is_student()) {
            return;
        }

        $generic = [
            '', $CFG->wwwroot, $CFG->wwwroot . '/', $CFG->wwwroot . '/index.php',
            $CFG->wwwroot . '/my', $CFG->wwwroot . '/my/', $CFG->wwwroot . '/my/index.php',
            $CFG->wwwroot . '/my/courses.php',
        ];
        $wantsurl = isset($SESSION->wantsurl) ? (string)$SESSION->wantsurl : '';
        if (in_array($wantsurl, $generic, true)) {
            $SESSION->wantsurl = (new moodle_url(self::STUDENT_DASHBOARD))->out(false);
        }
    }

    /**
     * Learners opening Moodle's standard dashboard (/my/) are sent to the student dashboard.
     *
     * @param \core\hook\output\before_http_headers $hook
     */
    public static function before_http_headers(\core\hook\output\before_http_headers $hook): void {
        global $PAGE;

        if (during_initial_install() || !isloggedin() || CLI_SCRIPT || AJAX_SCRIPT) {
            return;
        }
        if ($PAGE->pagetype !== 'my-index') {
            return;
        }
        if (self::is_student()) {
            redirect(new moodle_url(self::STUDENT_DASHBOARD));
        }
    }
}
