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
use MoodleQuickForm;

/**
 * BRIC-THSTI "THSTI Learning Management System User Registration Form" on /login/signup.php
 * (email-based self-registration): first and last name, email, mobile, country of residence,
 * password and confirmation, Terms of Use / Privacy Notice.
 *
 * Adds the fields Moodle's signup form lacks (via the extend_signup_form callbacks in lib.php); the layout
 * is in templates/core/signup_form_layout.mustache. The longer course registration form is separate:
 * see \theme_lambda2\thsti_coursereg.
 *
 * @package   theme_lambda2
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class thsti_signup {

    /** Policy documents (theme/lambda2/policies/<key>.html). */
    const POLICIES = [
        'terms' => 'Course Terms',
        'refund' => 'Refund and Cancellation Policy',
        'conduct' => 'Code of Conduct',
        'privacy' => 'Privacy Policy',
    ];

    /** Profile field recording acceptance of the Terms of Use (created by cli/setup_registration_fields.php). */
    const PROFILE_FIELDS = [
        'thstiterms' => 'Accepted Terms of Use and Privacy Notice',
    ];

    /** Link to one of the policy documents (opens in a new tab so the form is not lost). */
    public static function policy_link(string $doc, ?string $text = null): string {
        return html_writer::link(new moodle_url('/theme/lambda2/policy.php', ['doc' => $doc]), $text ?? self::POLICIES[$doc],
            ['target' => '_blank', 'rel' => 'noopener']);
    }

    /** Adds mobile number, password confirmation and the Terms of Use agreement to the signup form. */
    public static function extend_form(MoodleQuickForm $mform): void {
        // Moodle's signup form asks for the country but does not require it.
        if ($mform->elementExists('country')) {
            $mform->addRule('country', 'Please select your country of residence.', 'required', null, 'server');
        }

        $mform->addElement('text', 'phone2', 'Mobile number', ['maxlength' => 20, 'inputmode' => 'tel',
            'autocomplete' => 'tel']);
        $mform->setType('phone2', PARAM_TEXT);
        $mform->addRule('phone2', 'Please enter your mobile number.', 'required', null, 'server');

        $mform->addElement('password', 'password2', 'Confirm password', ['maxlength' => MAX_PASSWORD_CHARACTERS,
            'autocomplete' => 'new-password']);
        $mform->setType('password2', PARAM_RAW);
        $mform->addRule('password2', 'Please confirm your password.', 'required', null, 'server');

        // THSTI has not sent a separate Terms of Use yet; the course terms stand in for it.
        $mform->addElement('checkbox', 'thstiterms', '', 'I have read and agree to the '
            . self::policy_link('terms', 'Terms of Use') . ' and acknowledge the ' . self::policy_link('privacy', 'Privacy Notice'));
        $mform->addRule('thstiterms', 'Please agree to the Terms of Use and Privacy Notice.', 'required', null, 'server');
    }

    /** Server-side checks for the extra fields. */
    public static function validate(array $data): array {
        $errors = [];
        if (trim($data['phone2'] ?? '') !== '' && !preg_match('~^\+?[0-9][0-9 \-]{6,18}$~', trim($data['phone2']))) {
            $errors['phone2'] = 'Please enter a valid mobile number.';
        }
        if (($data['password2'] ?? '') !== '' && ($data['password2'] ?? '') !== ($data['password'] ?? '')) {
            $errors['password2'] = 'The passwords do not match.';
        }
        if (empty($data['country'])) {
            $errors['country'] = 'Please select your country of residence.';
        }
        return $errors;
    }

    /** Stores the extra answers on the new account before it is created. */
    public static function prepare_user(\stdClass $user): void {
        $user->phone2 = trim($user->phone2 ?? '');
        $user->profile_field_thstiterms = 'Accepted on ' . userdate(time(), '%d/%m/%Y %H:%M', 99, false);
        unset($user->password2);
    }
}
