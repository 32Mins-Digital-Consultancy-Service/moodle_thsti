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

use html_writer;
use moodle_url;
use stdClass;

/**
 * BRIC-THSTI "Short Course Registration Form" for one course (course/registration.php),
 * filled in by a logged-in learner before enrolment. The form itself is \theme_lambda2\form\course_registration.
 *
 * Core user fields hold what they can (names, phone2 = mobile, city, country, address, institution = affiliation);
 * everything else goes to the "Course registration" profile fields (cli/setup_registration_fields.php).
 * A user preference records that the learner registered for the course.
 * Fee & payment (section 6 of the form) is not part of this yet.
 *
 * @package   theme_lambda2
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class thsti_coursereg {

    /** Access period shown in Course details. */
    const ACCESS_DAYS = 90;

    /** Backgrounds that need a licence/registration number. */
    const LICENSED = ['MBBS', 'BDS', 'BPharm', 'BUMS', 'BHMS', 'BAMS', 'BSc Nursing'];

    const GENDERS = ['Female', 'Male', 'Other'];
    const BACKGROUNDS = ['MBBS', 'BDS', 'BPharm', 'BUMS', 'BHMS', 'BAMS', 'BSc Nursing', 'Other / Non-medical'];
    const OCCUPATIONS = ['Student', 'Employed', 'Self-employed', 'Other'];
    const LEVELS = ['None', 'Beginner', 'Intermediate', 'Advanced'];
    const REASONS = [
        'career' => 'Career advancement',
        'skills' => 'Learn new skills/upgrade my knowledge',
        'professional' => 'Professional requirement (e.g., CME credits, licensing)',
        'academic' => 'Academic or research interest',
        'employer' => 'Organisation/employer requirement',
        'personal' => 'Personal interest',
        'other' => 'Other (please specify below)',
    ];
    const SOURCES = ['Website', 'Social media', 'Friend/colleague', 'Email', 'Search engine', 'Other'];

    /**
     * Custom profile fields (shortname => name), all in the "Course registration" category.
     * Created by cli/setup_registration_fields.php.
     */
    const PROFILE_FIELDS = [
        'thsticourse' => 'Registered course',
        'thstiregdate' => 'Registration date',
        'thstidob' => 'Date of birth',
        'thstigender' => 'Gender',
        'thstistate' => 'State',
        'thstiqualification' => 'Highest qualification',
        'thstibackground' => 'Professional background',
        'thstilicense' => 'Licence/registration number',
        'thstioccupation' => 'Occupation',
        'thstidesignation' => 'Designation',
        'thstiprior' => 'Prior understanding of the subject',
        'thstireasons' => 'Why are you taking this course?',
        'thstireasonsother' => 'Other details',
        'thstiheard' => 'How did you hear about this course?',
        'thstiemailupdates' => 'Agrees to course-related emails and updates',
        'thstideclaration' => 'Declaration & consent',
        'thstisignature' => 'Signature',
    ];

    /** Name of the user preference that marks a registration for a course. */
    public static function pref(int $courseid): string {
        return 'theme_lambda2_coursereg_' . $courseid;
    }

    /** Whether the user has filled in the registration form for this course. */
    public static function is_registered(int $courseid, ?int $userid = null): bool {
        return (bool)get_user_preferences(self::pref($courseid), false, $userid);
    }

    /** Course code shown on the form: ID number, else short name. */
    public static function course_code(stdClass $course): string {
        return $course->idnumber !== '' ? $course->idnumber : $course->shortname;
    }

    /** Course details block (section 1). */
    public static function course_info_html(stdClass $course): string {
        $item = fn(string $label, string $value, string $note = '') => html_writer::div(
            html_writer::span($label) . html_writer::tag('b', $value) . ($note !== '' ? html_writer::tag('small', $note) : ''),
            'ts-info-item');
        return html_writer::div(
            $item('Course name', format_string($course->fullname))
            . $item('Course code', s(self::course_code($course)))
            . $item('Start date', userdate(time(), '%d/%m/%Y', 99, false), 'Your enrolment date')
            . $item('Access duration', self::ACCESS_DAYS . ' days', 'from the enrolment date'),
            'ts-info');
    }

    /** Parses DD/MM/YYYY or YYYY-MM-DD; returns DD/MM/YYYY or null. */
    public static function parse_date(string $value): ?string {
        $value = trim($value);
        if (preg_match('~^(\d{4})-(\d{1,2})-(\d{1,2})$~', $value, $m)) {
            [$y, $mo, $d] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        } else if (preg_match('~^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$~', $value, $m)) {
            [$d, $mo, $y] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        } else {
            return null;
        }
        if (!checkdate($mo, $d, $y) || $y < 1920 || mktime(0, 0, 0, $mo, $d, $y) > time()) {
            return null;
        }
        return sprintf('%02d/%02d/%04d', $d, $mo, $y);
    }

    /** Form defaults from the learner's account and any earlier registration. */
    public static function defaults(stdClass $user): array {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $profile = (array)profile_user_record($user->id, false);
        $data = [
            'firstname' => $user->firstname,
            'lastname' => $user->lastname,
            'phone2' => $user->phone2,
            'city' => $user->city,
            'country' => $user->country,
            'address' => $user->address,
            'institution' => $user->institution,
        ];
        foreach (['thstistate', 'thstiqualification', 'thstilicense', 'thstidesignation', 'thstigender', 'thstibackground',
                'thstioccupation', 'thstiprior'] as $name) {
            $data[$name] = $profile[$name] ?? '';
        }
        if (!empty($profile['thstidob']) && preg_match('~^(\d{2})/(\d{2})/(\d{4})$~', $profile['thstidob'], $m)) {
            $data['thstidob'] = "$m[3]-$m[2]-$m[1]";
        }
        return $data;
    }

    /** Server-side checks beyond the form's required rules. */
    public static function validate(array $data): array {
        $errors = [];
        if (trim($data['thstidob'] ?? '') !== '' && self::parse_date($data['thstidob']) === null) {
            $errors['thstidob'] = 'Please enter a valid date of birth (DD/MM/YYYY).';
        }
        if (trim($data['phone2'] ?? '') !== '' && !preg_match('~^\+?[0-9][0-9 \-]{6,18}$~', trim($data['phone2']))) {
            $errors['phone2'] = 'Please enter a valid mobile number.';
        }
        if (empty($data['country'])) {
            $errors['country'] = 'Please select your country.';
        }
        $background = $data['thstibackground'] ?? '';
        if (!in_array($background, self::BACKGROUNDS, true)) {
            $errors['thstibackgroundgrp'] = 'Please select your professional background.';
        } else if (in_array($background, self::LICENSED, true) && trim($data['thstilicense'] ?? '') === '') {
            $errors['thstilicense'] = 'Please enter your licence/registration number.';
        }
        foreach (['thstigender' => self::GENDERS, 'thstioccupation' => self::OCCUPATIONS, 'thstiprior' => self::LEVELS,
                'thstiheard' => self::SOURCES] as $name => $allowed) {
            if (($data[$name] ?? '') !== '' && !in_array($data[$name], $allowed, true)) {
                $errors[$name . 'grp'] = 'Please choose one of the options.';
            }
        }
        return $errors;
    }

    /** Saves a submitted registration for $course on the current user's account. */
    public static function save(stdClass $data, stdClass $course): void {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/user/lib.php');
        require_once($CFG->dirroot . '/user/profile/lib.php');

        $now = time();
        $background = $data->thstibackground ?? '';
        $reasons = [];
        foreach ((array)($data->thstireasons ?? []) as $key => $on) {
            if ($on && isset(self::REASONS[$key])) {
                $reasons[] = $key === 'other' ? 'Other' : self::REASONS[$key];
            }
        }

        $user = (object)[
            'id' => $USER->id,
            'firstname' => trim($data->firstname),
            'lastname' => trim($data->lastname),
            'phone2' => trim($data->phone2),
            'city' => trim($data->city),
            'country' => $data->country,
            'address' => trim($data->address ?? ''),
            'institution' => trim($data->institution ?? ''),
        ];
        user_update_user($user, false, true);

        $values = [
            'thsticourse' => format_string($course->fullname) . ' (' . self::course_code($course) . ')',
            'thstiregdate' => userdate($now, '%d/%m/%Y', 99, false),
            'thstidob' => self::parse_date($data->thstidob ?? '') ?? '',
            'thstigender' => $data->thstigender ?? '',
            'thstistate' => trim($data->thstistate ?? ''),
            'thstiqualification' => trim($data->thstiqualification ?? ''),
            'thstibackground' => $background,
            'thstilicense' => in_array($background, self::LICENSED, true) ? trim($data->thstilicense ?? '') : '',
            'thstioccupation' => $data->thstioccupation ?? '',
            'thstidesignation' => trim($data->thstidesignation ?? ''),
            'thstiprior' => $data->thstiprior ?? '',
            'thstireasons' => implode('; ', $reasons),
            'thstireasonsother' => trim($data->thstireasonsother ?? ''),
            'thstiheard' => $data->thstiheard ?? '',
            'thstiemailupdates' => !empty($data->thstiemailupdates) ? 'Yes' : 'No',
            'thstideclaration' => 'Confirmed information; agreed to Course Terms, Refund and Cancellation Policy, '
                . 'Code of Conduct and Privacy Policy on ' . userdate($now, '%d/%m/%Y %H:%M', 99, false),
            'thstisignature' => trim($data->thstisignature ?? ''),
        ];
        $profile = (object)['id' => $USER->id];
        foreach ($values as $shortname => $value) {
            $profile->{'profile_field_' . $shortname} = $value;
        }
        profile_save_data($profile);

        // Keep the session's copy of the name and contact details current.
        foreach ((array)$user as $field => $value) {
            $USER->$field = $value;
        }
        set_user_preference(self::pref((int)$course->id), $now);
    }

    /**
     * The course's "Enrolment on payment" instance, if it is open now, has a fee and a payment
     * account with at least one enabled gateway (e.g. BillDesk). Such courses are paid courses:
     * the learner is enrolled automatically once the payment succeeds, with no approval step.
     *
     * @param stdClass $course
     * @return stdClass|null enrol_fee instance
     */
    public static function fee_instance(stdClass $course): ?stdClass {
        $now = time();
        foreach (enrol_get_instances($course->id, true) as $instance) {
            if ($instance->enrol !== 'fee' || (float)$instance->cost <= 0 || empty($instance->customint1)) {
                continue;
            }
            if ((!empty($instance->enrolstartdate) && $instance->enrolstartdate > $now)
                    || (!empty($instance->enrolenddate) && $instance->enrolenddate < $now)) {
                continue;
            }
            if (\core_payment\helper::get_available_gateways('enrol_fee', 'fee', (int)$instance->id)) {
                return $instance;
            }
        }
        return null;
    }

    /**
     * The course fee as text, e.g. "₹1,500.00".
     *
     * @param stdClass $instance enrol_fee instance.
     * @return string
     */
    public static function fee_text(stdClass $instance): string {
        return \core_payment\helper::get_cost_as_string((float)$instance->cost, $instance->currency);
    }

    /**
     * Enrols the current user through the course's self enrolment (no key), if it has one.
     *
     * @param stdClass $course
     * @return bool True when enrolled.
     */
    public static function self_enrol(stdClass $course): bool {
        foreach (enrol_get_instances($course->id, true) as $instance) {
            if ($instance->enrol !== 'self' || !empty($instance->password)) {
                continue;
            }
            $plugin = enrol_get_plugin('self');
            if ($plugin && $plugin->can_self_enrol($instance, true) === true) {
                $plugin->enrol_self($instance);
                return true;
            }
        }
        return false;
    }
}
