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
 * Registration approval enrolment (BRIC-THSTI).
 *
 * A learner who submits the course registration form (course/registration.php) is enrolled through this
 * method as SUSPENDED = "Approval pending": they show on the course's Participants page but cannot open the
 * course. Teachers / administrators approve (enrolment becomes active, learner emailed "You are now enrolled")
 * or reject with a note (enrolment removed, learner emailed, they may register again) - one by one from the
 * row's icons, or in bulk from "With selected users...". No email goes to THSTI staff.
 *
 * @package   enrol_thstiapproval
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Registration approval enrolment plugin.
 */
class enrol_thstiapproval_plugin extends enrol_plugin {

    /** The course registration preference set by theme_lambda2\thsti_coursereg (cleared on rejection). */
    const REGISTRATION_PREF = 'theme_lambda2_coursereg_';

    public function get_instance_name($instance) {
        return get_string('pluginname', 'enrol_thstiapproval');
    }

    public function roles_protected() {
        return false;
    }

    public function allow_unenrol(stdClass $instance) {
        return true;
    }

    public function allow_manage(stdClass $instance) {
        return true;
    }

    public function can_delete_instance($instance) {
        return has_capability('enrol/thstiapproval:config', context_course::instance($instance->courseid));
    }

    public function can_hide_show_instance($instance) {
        return has_capability('enrol/thstiapproval:config', context_course::instance($instance->courseid));
    }

    /** Instances are created automatically on the first registration; none is added by hand. */
    public function can_add_instance($courseid) {
        return false;
    }

    public function get_newinstance_defaults() {
        return ['roleid' => (int)($this->get_config('roleid') ?: self::student_roleid())];
    }

    /** The site's student role. */
    public static function student_roleid(): int {
        global $DB;
        $roles = get_archetype_roles('student');
        return $roles ? (int)reset($roles)->id : (int)$DB->get_field('role', 'id', ['shortname' => 'student']);
    }

    /** This course's Registration approval instance, created (enabled) if missing. */
    public function get_or_create_instance(stdClass $course): stdClass {
        global $DB;
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'thstiapproval'], '*', IGNORE_MULTIPLE);
        if (!$instance) {
            $id = $this->add_instance($course, $this->get_newinstance_defaults());
            $instance = $DB->get_record('enrol', ['id' => $id], '*', MUST_EXIST);
        } else if ($instance->status != ENROL_INSTANCE_ENABLED) {
            $this->update_status($instance, ENROL_INSTANCE_ENABLED);
            $instance->status = ENROL_INSTANCE_ENABLED;
        }
        return $instance;
    }

    /**
     * Put $userid on the course as "Approval pending" (suspended enrolment). Nothing is emailed.
     *
     * @return bool false if the plugin is disabled site-wide
     */
    public function request(stdClass $course, int $userid): bool {
        if (!enrol_is_enabled('thstiapproval')) {
            return false;
        }
        $instance = $this->get_or_create_instance($course);
        $this->enrol_user($instance, $userid, $instance->roleid, 0, 0, ENROL_USER_SUSPENDED);
        return true;
    }

    /** Whether $userid has a pending (suspended) registration in this course. */
    public static function is_pending(int $courseid, int $userid): bool {
        global $DB;
        return $DB->record_exists_sql("
            SELECT 1
              FROM {user_enrolments} ue
              JOIN {enrol} e ON e.id = ue.enrolid
             WHERE e.enrol = 'thstiapproval' AND e.courseid = :courseid AND ue.userid = :userid AND ue.status = :suspended",
            ['courseid' => $courseid, 'userid' => $userid, 'suspended' => ENROL_USER_SUSPENDED]);
    }

    /** Approve: the enrolment becomes active and the learner is emailed. */
    public function approve(stdClass $instance, int $userid): bool {
        global $DB;
        $ue = $DB->get_record('user_enrolments', ['enrolid' => $instance->id, 'userid' => $userid]);
        if (!$ue || $ue->status != ENROL_USER_SUSPENDED) {
            return false;
        }
        $this->update_user_enrol($instance, $userid, ENROL_USER_ACTIVE);
        $course = get_course($instance->courseid);
        $user = core_user::get_user($userid);
        $a = (object)[
            'firstname' => $user->firstname,
            'course' => format_string($course->fullname, true, ['context' => context_course::instance($course->id)]),
            'url' => (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
        ];
        email_to_user($user, core_user::get_noreply_user(),
            get_string('approvedsubject', 'enrol_thstiapproval', $a->course),
            get_string('approvedbody', 'enrol_thstiapproval', $a),
            get_string('approvedbodyhtml', 'enrol_thstiapproval', $a));
        return true;
    }

    /** Reject: the enrolment is removed, the registration cleared (they may register again), learner emailed. */
    public function reject(stdClass $instance, int $userid, string $note = ''): bool {
        global $DB;
        $ue = $DB->get_record('user_enrolments', ['enrolid' => $instance->id, 'userid' => $userid]);
        if (!$ue || $ue->status != ENROL_USER_SUSPENDED) {
            return false;
        }
        $this->unenrol_user($instance, $userid);
        unset_user_preference(self::REGISTRATION_PREF . $instance->courseid, $userid);
        $course = get_course($instance->courseid);
        $user = core_user::get_user($userid);
        $note = trim($note);
        $a = (object)[
            'firstname' => $user->firstname,
            'course' => format_string($course->fullname, true, ['context' => context_course::instance($course->id)]),
            'url' => (new moodle_url('/course/course_overview.php', ['id' => $course->id]))->out(false),
            'note' => $note !== '' ? "\n" . get_string('rejectednotelabel', 'enrol_thstiapproval') . "\n" . $note . "\n" : '',
            'notehtml' => $note !== '' ? '<p><strong>' . get_string('rejectednotelabel', 'enrol_thstiapproval') . '</strong><br>'
                . nl2br(s($note)) . '</p>' : '',
        ];
        email_to_user($user, core_user::get_noreply_user(),
            get_string('rejectedsubject', 'enrol_thstiapproval', $a->course),
            get_string('rejectedbody', 'enrol_thstiapproval', $a),
            get_string('rejectedbodyhtml', 'enrol_thstiapproval', $a));
        return true;
    }

    /**
     * Row actions on the Participants page: Approve / Reject for a pending registration, plus Moodle's own.
     */
    public function get_user_enrolment_actions(course_enrolment_manager $manager, $ue) {
        $actions = parent::get_user_enrolment_actions($manager, $ue);
        $context = $manager->get_context();
        if ($ue->status == ENROL_USER_SUSPENDED && has_capability('enrol/thstiapproval:manage', $context)) {
            $return = $manager->get_moodlepage()->url;
            $params = ['ue' => $ue->id, 'sesskey' => sesskey(), 'returnurl' => $return->out_as_local_url(false)];
            $approve = get_string('approve', 'enrol_thstiapproval');
            $reject = get_string('reject', 'enrol_thstiapproval');
            array_unshift($actions,
                new user_enrolment_action(new pix_icon('i/checked', $approve), $approve,
                    new moodle_url('/enrol/thstiapproval/action.php', $params + ['action' => 'approve']),
                    ['class' => 'thsti-approve']),
                new user_enrolment_action(new pix_icon('i/invalid', $reject), $reject,
                    new moodle_url('/enrol/thstiapproval/action.php', $params + ['action' => 'reject']),
                    ['class' => 'thsti-reject']));
        }
        return $actions;
    }

    /** "With selected users..." on the Participants page: approve / reject in bulk. */
    public function get_bulk_operations(course_enrolment_manager $manager) {
        global $CFG;
        require_once($CFG->dirroot . '/enrol/thstiapproval/locallib.php');
        $ops = [];
        if (has_capability('enrol/thstiapproval:manage', $manager->get_context())) {
            $ops['approveselected'] = new enrol_thstiapproval_approve_operation($manager, $this);
            $ops['rejectselected'] = new enrol_thstiapproval_reject_operation($manager, $this);
        }
        return $ops;
    }
}
