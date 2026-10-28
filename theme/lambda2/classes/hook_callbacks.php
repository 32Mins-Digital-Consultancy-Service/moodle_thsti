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

    /** Path of the custom course overview page. */
    const COURSE_OVERVIEW = '/course/course_overview.php';

    /** Path of the faculty (teacher) dashboard. */
    const FACULTY_DASHBOARD = '/my/facultydashboard.php';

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
     * Is this user faculty (teacher / non-editing teacher in some course, not a site admin or manager)?
     *
     * @param int|null $userid defaults to the current user
     * @return bool
     */
    public static function is_faculty(?int $userid = null): bool {
        global $USER, $DB;

        $userid = $userid ?? (int)$USER->id;
        if (!$userid || isguestuser($userid) || is_siteadmin($userid)) {
            return false;
        }
        static $cache = [];
        if (!array_key_exists($userid, $cache)) {
            $roles = $DB->get_fieldset_sql("
                SELECT DISTINCT r.archetype
                  FROM {role_assignments} ra
                  JOIN {role} r ON r.id = ra.roleid
                 WHERE ra.userid = :userid", ['userid' => $userid]);
            $cache[$userid] = !in_array('manager', $roles, true)
                && (in_array('editingteacher', $roles, true) || in_array('teacher', $roles, true));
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

        $target = self::is_student() ? self::STUDENT_DASHBOARD : (self::is_faculty() ? self::FACULTY_DASHBOARD : null);
        if (!$target) {
            return;
        }

        $generic = [
            '', $CFG->wwwroot, $CFG->wwwroot . '/', $CFG->wwwroot . '/index.php',
            $CFG->wwwroot . '/my', $CFG->wwwroot . '/my/', $CFG->wwwroot . '/my/index.php',
            $CFG->wwwroot . '/my/courses.php',
        ];
        $wantsurl = isset($SESSION->wantsurl) ? (string)$SESSION->wantsurl : '';
        if (in_array($wantsurl, $generic, true)) {
            $SESSION->wantsurl = (new moodle_url($target))->out(false);
        }
    }

    /**
     * Is this Moodle's standard dashboard (/my/ or /my/index.php)?
     * Not the pagetype alone: /my/courses.php also uses pagetype "my-index".
     */
    protected static function is_dashboard_page(): bool {
        global $PAGE;
        if ($PAGE->pagetype !== 'my-index' || !$PAGE->has_set_url()) {
            return false;
        }
        $path = $PAGE->url->get_path(false);
        return (bool)preg_match('~/my/(index\.php)?$~', $path);
    }

    /**
     * Client review (Oct 2026): a learner's course view shows only the course content.
     *
     * - No Participants / Grades / Activities / Competencies tabs (the course secondary navigation is hidden).
     * - Those pages (and every gradebook / grade report page) are blocked if opened by URL.
     * - "Grades" and "Reports" are removed from the user menu.
     */
    protected static function restrict_student_view(): void {
        global $PAGE, $CFG;

        $pagetype = (string)$PAGE->pagetype;
        $blocked = in_array($pagetype, [
                'course-view-participants',          // Participants.
                'course-overview',                   // Activities (Moodle 5 activity overview).
                'admin-tool-lp-coursecompetencies',  // Competencies.
                'admin-tool-lp-user_competency_in_course',
                'user-index',
                'reportbuilder-index',
            ], true)
            || strpos($pagetype, 'grade-') === 0;    // Grader / user / overview reports, mygrades.
        if ($blocked) {
            $courseid = (int)($PAGE->course->id ?? 0);
            $target = ($courseid && $courseid != SITEID)
                ? new moodle_url('/course/view.php', ['id' => $courseid])
                : new moodle_url(self::STUDENT_DASHBOARD);
            redirect($target);
        }

        if ($PAGE->context && $PAGE->context->contextlevel == CONTEXT_COURSE && $PAGE->course->id != SITEID) {
            $PAGE->set_secondary_navigation(false);
        }

        $CFG->customusermenuitems = implode("\n", array_filter(
            preg_split('/\R/', (string)$CFG->customusermenuitems),
            fn($line) => !preg_match('~/grade/|/reportbuilder/~', $line)
        ));
    }

    /**
     * Learners opening Moodle's standard dashboard (/my/) are sent to the student dashboard.
     *
     * @param \core\hook\output\before_http_headers $hook
     */
    public static function before_http_headers(\core\hook\output\before_http_headers $hook): void {
        global $PAGE, $SESSION;

        if (during_initial_install() || !isloggedin() || isguestuser() || CLI_SCRIPT || AJAX_SCRIPT) {
            return;
        }
        // Moodle's "My courses" page is replaced by the Courses page (enrolled + available courses).
        if ($_SERVER['REQUEST_METHOD'] === 'GET' && $PAGE->has_set_url()
                && preg_match('~/my/courses\.php$~', $PAGE->url->get_path(false))) {
            redirect(new moodle_url('/my/allcourses.php'));
        }

        if (!self::is_student()) {
            if (self::is_dashboard_page() && $_SERVER['REQUEST_METHOD'] === 'GET' && self::is_faculty()) {
                redirect(new moodle_url(self::FACULTY_DASHBOARD));
            }
            return;
        }

        self::restrict_student_view();

        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            return;
        }

        if (self::is_dashboard_page()) {
            redirect(new moodle_url(self::STUDENT_DASHBOARD));
        }

        // Opening a course (or its enrolment page) for the first time in this session shows the
        // course overview page first. course/course_overview.php marks the course as seen, so the
        // "Continue Learning" / "Enrol" buttons and in-course navigation are not redirected again.
        $courseid = (int)($PAGE->course->id ?? 0);
        $iscourseentry = (strpos($PAGE->pagetype, 'course-view-') === 0
                && optional_param('section', null, PARAM_INT) === null
                && optional_param('sectionid', null, PARAM_INT) === null)
            || $PAGE->pagetype === 'enrol-index';
        if ($iscourseentry && $courseid && $courseid != SITEID && empty($SESSION->thsti_overview_seen[$courseid])) {
            redirect(new moodle_url(self::COURSE_OVERVIEW, ['id' => $courseid]));
        }
    }
}
