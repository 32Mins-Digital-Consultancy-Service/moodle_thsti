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

use core_course_category;
use html_writer;
use moodle_url;
use MoodleQuickForm;

/**
 * BRIC-THSTI "Short Course Registration Form" on /login/signup.php (email-based self-registration).
 *
 * Adds the form's extra sections to Moodle's signup form (via the extend_signup_form callbacks in lib.php)
 * and saves the answers. Core user fields hold what they can (phone2 = mobile, address = postal address,
 * institution = affiliation); everything else goes to custom profile fields created by
 * cli/setup_registration_fields.php. The step-by-step layout is done in templates/core/signup_form_layout.mustache.
 * Fee & payment (section 6 of the form) is not part of this yet.
 *
 * @package   theme_lambda2
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class thsti_signup {

    /** Access period shown in Course details. */
    const ACCESS_DAYS = 90;

    /** Policy documents (theme/lambda2/policies/<key>.html). */
    const POLICIES = [
        'terms' => 'Course Terms',
        'refund' => 'Refund and Cancellation Policy',
        'conduct' => 'Code of Conduct',
        'privacy' => 'Privacy Policy',
    ];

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

    /** Courses a learner can register for: id => [name, code]. */
    public static function courses(): array {
        $list = [];
        foreach (core_course_category::top()->get_courses(['recursive' => true, 'sort' => ['sortorder' => 1]]) as $c) {
            $list[$c->id] = [
                'name' => format_string($c->fullname),
                'code' => $c->idnumber !== '' ? $c->idnumber : $c->shortname,
            ];
        }
        return $list;
    }

    /** Link to one of the policy documents (opens in a new tab so the form is not lost). */
    public static function policy_link(string $doc): string {
        return html_writer::link(new moodle_url('/theme/lambda2/policy.php', ['doc' => $doc]), self::POLICIES[$doc],
            ['target' => '_blank', 'rel' => 'noopener']);
    }

    /** A "required" marker for labels of groups, which Moodle does not mark itself. */
    private static function req(string $label): string {
        global $OUTPUT;
        return $label . ' ' . $OUTPUT->pix_icon('req', get_string('requiredelement', 'form'), 'moodle',
            ['class' => 'text-danger']);
    }

    /** Radio buttons as one group named $name . 'grp'; the value arrives as $name. */
    private static function radios(MoodleQuickForm $mform, string $name, string $label, array $options): void {
        $radios = [];
        foreach ($options as $option) {
            $radios[] = $mform->createElement('radio', $name, '', $option, $option);
        }
        $mform->addGroup($radios, $name . 'grp', $label, ' ', false);
        $mform->setType($name, PARAM_TEXT);
    }

    /** Adds the registration form's fields to the signup form. */
    public static function extend_form(MoodleQuickForm $mform): void {
        // 1. Course details.
        $courses = self::courses();
        $options = ['' => 'Select a course'];
        $info = [];
        foreach ($courses as $id => $c) {
            $options[$id] = $c['name'];
            $info[$id] = $c['code'];
        }
        $mform->addElement('select', 'thsticourseid', 'Course name', $options);
        $mform->setType('thsticourseid', PARAM_INT);
        $mform->addRule('thsticourseid', 'Please select a course.', 'required', null, 'server');
        $preset = optional_param('course', 0, PARAM_INT);
        if (isset($courses[$preset])) {
            $mform->setDefault('thsticourseid', $preset);
        } else if (count($courses) === 1) {
            $mform->setDefault('thsticourseid', array_key_first($courses));
        }
        $mform->addElement('static', 'thsticourseinfo', '', html_writer::div(
            html_writer::div(html_writer::span('Course code') . html_writer::tag('b', '–', ['data-thsti-code' => 1]), 'ts-info-item')
            . html_writer::div(html_writer::span('Start date') . html_writer::tag('b', userdate(time(), '%d/%m/%Y', 99, false))
                . html_writer::tag('small', 'Your enrolment date'), 'ts-info-item')
            . html_writer::div(html_writer::span('Access duration') . html_writer::tag('b', self::ACCESS_DAYS . ' days')
                . html_writer::tag('small', 'from the enrolment date'), 'ts-info-item'),
            'ts-info', ['data-thsti-codes' => json_encode($info)]));

        // 2. Personal information (core: names, email, city, country, password).
        $mform->addElement('text', 'thstidob', 'Date of birth', ['placeholder' => 'DD/MM/YYYY', 'maxlength' => 10]);
        $mform->setType('thstidob', PARAM_TEXT);
        $mform->addRule('thstidob', 'Please enter your date of birth.', 'required', null, 'server');
        self::radios($mform, 'thstigender', 'Gender (optional)', self::GENDERS);
        $mform->addElement('text', 'phone2', 'Mobile number', ['maxlength' => 20, 'inputmode' => 'tel',
            'placeholder' => '+91 98765 43210']);
        $mform->setType('phone2', PARAM_TEXT);
        $mform->addRule('phone2', 'Please enter your mobile number.', 'required', null, 'server');
        $mform->addElement('text', 'thstistate', 'State', ['maxlength' => 100]);
        $mform->setType('thstistate', PARAM_TEXT);
        $mform->addRule('thstistate', 'Please enter your state.', 'required', null, 'server');
        $mform->addElement('textarea', 'address', 'Postal address', ['rows' => 3, 'maxlength' => 255]);
        $mform->setType('address', PARAM_TEXT);

        // 3. Educational & professional background.
        $mform->addElement('text', 'thstiqualification', 'Highest qualification', ['maxlength' => 255]);
        $mform->setType('thstiqualification', PARAM_TEXT);
        $mform->addRule('thstiqualification', 'Please enter your highest qualification.', 'required', null, 'server');
        self::radios($mform, 'thstibackground', self::req('Professional background'), self::BACKGROUNDS);
        $mform->addElement('text', 'thstilicense', self::req('Licence/registration number'), ['maxlength' => 100]);
        $mform->setType('thstilicense', PARAM_TEXT);
        $mform->addElement('static', 'thstilicensehelp', '',
            '<small class="ts-help">Used for record purposes only. Needed for MBBS, BDS, BPharm, BUMS, BHMS, BAMS and BSc Nursing.</small>');
        self::radios($mform, 'thstioccupation', 'Occupation', self::OCCUPATIONS);
        $mform->addElement('text', 'institution', 'Affiliation', ['maxlength' => 255]);
        $mform->setType('institution', PARAM_TEXT);
        $mform->addElement('text', 'thstidesignation', 'Designation', ['maxlength' => 255]);
        $mform->setType('thstidesignation', PARAM_TEXT);
        self::radios($mform, 'thstiprior', 'How would you grade your understanding of this subject prior to enrolment?',
            self::LEVELS);
        $boxes = [];
        foreach (self::REASONS as $key => $label) {
            $boxes[] = $mform->createElement('advcheckbox', $key, '', $label);
        }
        $mform->addGroup($boxes, 'thstireasons', 'Why are you taking this course? <small>Select all that apply</small>',
            '<br>', true);
        $mform->addElement('textarea', 'thstireasonsother', 'Please specify/add any other details', ['rows' => 3]);
        $mform->setType('thstireasonsother', PARAM_TEXT);

        // 4. How did you hear about this course?
        self::radios($mform, 'thstiheard', 'How did you hear about this course?', self::SOURCES);

        // 5. Declaration & consent.
        $mform->addElement('checkbox', 'thsticonfirm', '',
            'I confirm that the information provided in this form is true and complete.');
        $mform->addRule('thsticonfirm', 'Please confirm this statement.', 'required', null, 'server');
        $mform->addElement('checkbox', 'thstiagree', '', 'I have read and agree to the ' . self::policy_link('terms') . ', '
            . self::policy_link('refund') . ', and ' . self::policy_link('conduct') . '.');
        $mform->addRule('thstiagree', 'Please agree to the course terms and policies.', 'required', null, 'server');
        $mform->addElement('checkbox', 'thstiprivacy', '', 'I understand that my details will be used only for enrolment, '
            . 'communication, and certification, and handled as per the ' . self::policy_link('privacy') . '.');
        $mform->addRule('thstiprivacy', 'Please accept the privacy policy.', 'required', null, 'server');
        $mform->addElement('checkbox', 'thstiemailupdates', '',
            'I agree to receive course-related emails and updates (optional).');
        $mform->addElement('text', 'thstisignature', 'Signature (type your full name)', ['maxlength' => 200]);
        $mform->setType('thstisignature', PARAM_TEXT);
        $mform->addRule('thstisignature', 'Please type your full name as your signature.', 'required', null, 'server');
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

    /** Server-side checks for the extra fields. */
    public static function validate(array $data): array {
        $errors = [];
        if (!empty($data['thsticourseid']) && !isset(self::courses()[(int)$data['thsticourseid']])) {
            $errors['thsticourseid'] = 'Please select a course.';
        }
        if (trim($data['thstidob'] ?? '') !== '' && self::parse_date($data['thstidob']) === null) {
            $errors['thstidob'] = 'Please enter a valid date of birth (DD/MM/YYYY).';
        }
        if (trim($data['phone2'] ?? '') !== '' && !preg_match('~^\+?[0-9][0-9 \-]{6,18}$~', trim($data['phone2']))) {
            $errors['phone2'] = 'Please enter a valid mobile number.';
        }
        if (trim($data['city'] ?? '') === '') {
            $errors['city'] = 'Please enter your city.';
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

    /** Copies the extra answers into profile fields before the account is created. */
    public static function prepare_user(\stdClass $user): void {
        $courses = self::courses();
        $course = $courses[(int)($user->thsticourseid ?? 0)] ?? null;
        $background = $user->thstibackground ?? '';
        $reasons = [];
        foreach ((array)($user->thstireasons ?? []) as $key => $on) {
            if ($on && isset(self::REASONS[$key])) {
                $reasons[] = $key === 'other' ? 'Other' : self::REASONS[$key];
            }
        }
        $values = [
            'thsticourse' => $course ? $course['name'] . ' (' . $course['code'] . ')' : '',
            'thstiregdate' => userdate(time(), '%d/%m/%Y', 99, false),
            'thstidob' => self::parse_date($user->thstidob ?? '') ?? '',
            'thstigender' => $user->thstigender ?? '',
            'thstistate' => trim($user->thstistate ?? ''),
            'thstiqualification' => trim($user->thstiqualification ?? ''),
            'thstibackground' => $background,
            'thstilicense' => in_array($background, self::LICENSED, true) ? trim($user->thstilicense ?? '') : '',
            'thstioccupation' => $user->thstioccupation ?? '',
            'thstidesignation' => trim($user->thstidesignation ?? ''),
            'thstiprior' => $user->thstiprior ?? '',
            'thstireasons' => implode('; ', $reasons),
            'thstireasonsother' => trim($user->thstireasonsother ?? ''),
            'thstiheard' => $user->thstiheard ?? '',
            'thstiemailupdates' => !empty($user->thstiemailupdates) ? 'Yes' : 'No',
            'thstideclaration' => 'Confirmed information; agreed to Course Terms, Refund and Cancellation Policy, '
                . 'Code of Conduct and Privacy Policy on ' . userdate(time(), '%d/%m/%Y %H:%M', 99, false),
            'thstisignature' => trim($user->thstisignature ?? ''),
        ];
        foreach ($values as $shortname => $value) {
            $user->{'profile_field_' . $shortname} = $value;
        }
        $user->phone2 = trim($user->phone2 ?? '');
        $user->address = trim($user->address ?? '');
        $user->institution = trim($user->institution ?? '');
    }
}
