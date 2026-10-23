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

namespace theme_lambda2\task;

use core\message\message;
use moodle_url;
use theme_lambda2\hook_callbacks;
use theme_lambda2\thsti_ui;

/**
 * BRIC-THSTI: remind learners about pending activities in courses they have not finished.
 *
 * Runs daily. A learner gets a reminder for a course when the course is not complete and they
 * have not opened it for INACTIVE_DAYS (or never opened it, REMIND_NEW_DAYS after enrolling).
 * At most one reminder per course every REPEAT_DAYS. Delivered in-app and by email
 * (message provider theme_lambda2/learnerreminder; learners can change it in their preferences).
 * Course completion itself is announced by Moodle's core "Course completed" notification.
 *
 * @package   theme_lambda2
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class learner_reminders extends \core\task\scheduled_task {

    /** Days without opening the course before a reminder is sent. */
    const INACTIVE_DAYS = 7;

    /** Days after enrolment before a "you have not started" reminder. */
    const REMIND_NEW_DAYS = 2;

    /** Minimum days between two reminders for the same course. */
    const REPEAT_DAYS = 7;

    public function get_name(): string {
        return get_string('task_learnerreminders', 'theme_lambda2');
    }

    public function execute(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');
        require_once($CFG->libdir . '/enrollib.php');

        $now = time();
        $sent = 0;
        $courses = $DB->get_records_select('course', 'id <> :site AND visible = 1 AND enablecompletion = 1',
            ['site' => SITEID]);

        foreach ($courses as $course) {
            if (!empty($course->enddate) && $course->enddate < $now) {
                continue;
            }
            $context = \context_course::instance($course->id);
            $users = get_enrolled_users($context, '', 0, 'u.*', null, 0, 0, true);
            $completion = new \completion_info($course);

            foreach ($users as $user) {
                if ($user->suspended || !hook_callbacks::is_student((int)$user->id)) {
                    continue;
                }
                if ($completion->is_course_complete($user->id)) {
                    continue;
                }
                $pref = 'theme_lambda2_remind_c' . $course->id;
                $lastsent = (int)get_user_preferences($pref, 0, $user->id);
                if ($lastsent > $now - self::REPEAT_DAYS * DAYSECS) {
                    continue;
                }

                $lastaccess = (int)$DB->get_field('user_lastaccess', 'timeaccess',
                    ['userid' => $user->id, 'courseid' => $course->id]);
                if ($lastaccess) {
                    if ($lastaccess > $now - self::INACTIVE_DAYS * DAYSECS) {
                        continue;
                    }
                } else {
                    $enrolled = (int)$DB->get_field_sql("
                        SELECT MIN(ue.timecreated) FROM {user_enrolments} ue
                          JOIN {enrol} e ON e.id = ue.enrolid
                         WHERE e.courseid = :cid AND ue.userid = :uid", ['cid' => $course->id, 'uid' => $user->id]);
                    if ($enrolled > $now - self::REMIND_NEW_DAYS * DAYSECS) {
                        continue;
                    }
                }

                if ($this->send_reminder($user, $course, (bool)$lastaccess)) {
                    set_user_preference($pref, $now, $user->id);
                    $sent++;
                }
            }
        }
        mtrace("Learner reminders sent: $sent");
    }

    /**
     * Send one reminder.
     *
     * @param \stdClass $user
     * @param \stdClass $course
     * @param bool $started has the learner opened the course before
     * @return bool
     */
    protected function send_reminder(\stdClass $user, \stdClass $course, bool $started): bool {
        global $CFG;
        // Pending activities are computed as the learner (visibility / availability per user).
        \core\cron::setup_user($user);
        $pending = thsti_ui::pending_activities([$course->id => $course], 5);
        $percent = \core_completion\progress::get_course_progress_percentage($course, $user->id);
        \core\cron::setup_user();
        if (!$pending) {
            return false;
        }

        $coursename = format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]);
        $url = (new moodle_url('/course/course_overview.php', ['id' => $course->id]))->out(false);
        $first = $pending[0];
        $progress = $percent === null ? '' : ' You have completed ' . round($percent) . '% of the course.';
        $intro = $started
            ? "We have not seen you in \"$coursename\" for a while.$progress"
            : "You are enrolled in \"$coursename\" but have not started yet.";

        $listtext = '';
        $listhtml = '';
        foreach ($pending as $p) {
            $listtext .= "\n - " . html_to_text($p->name, 0, false);
            $listhtml .= '<li><a href="' . s($p->url) . '">' . $p->name . '</a></li>';
        }

        $message = new message();
        $message->component = 'theme_lambda2';
        $message->name = 'learnerreminder';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->notification = 1;
        $message->courseid = $course->id;
        $message->subject = ($started ? 'Continue your course: ' : 'Start your course: ') . $coursename;
        $message->fullmessage = "Dear " . fullname($user) . ",\n\n$intro\n\nPending activities:$listtext\n\n"
            . "Continue here: {$first->url}\n\nBRIC-THSTI Learning Management System";
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '<p>Dear ' . s(fullname($user)) . ',</p><p>' . s($intro) . '</p>'
            . '<p><strong>Pending activities:</strong></p><ul>' . $listhtml . '</ul>'
            . '<p><a href="' . s($first->url) . '" style="background:#FFC72C;color:#111827;padding:10px 18px;border-radius:6px;'
            . 'font-weight:700;text-decoration:none;display:inline-block">Continue learning</a></p>'
            . '<p style="color:#4B5563">BRIC-THSTI Learning Management System</p>';
        $message->smallmessage = ($started ? 'Continue ' : 'Start ') . $coursename . ': next up "'
            . html_to_text($first->name, 0, false) . '"';
        $message->contexturl = $url;
        $message->contexturlname = $coursename;

        return (bool)message_send($message);
    }
}
