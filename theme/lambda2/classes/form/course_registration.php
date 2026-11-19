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

namespace theme_lambda2\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use theme_lambda2\thsti_coursereg;
use theme_lambda2\thsti_signup;

/**
 * BRIC-THSTI Short Course Registration Form (course/registration.php).
 * Custom data: course (stdClass), email (string). Sections are laid out by theme/lambda2/assets/coursereg.js.
 *
 * @package   theme_lambda2
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_registration extends \moodleform {

    /** A "required" marker for labels of groups, which Moodle does not mark itself. */
    private function req(string $label): string {
        global $OUTPUT;
        return $label . ' ' . $OUTPUT->pix_icon('req', get_string('requiredelement', 'form'), 'moodle', ['class' => 'text-danger']);
    }

    /** Radio buttons as one group named $name . 'grp'; the value arrives as $name. */
    private function radios(string $name, string $label, array $options): void {
        $mform = $this->_form;
        $radios = [];
        foreach ($options as $option) {
            $radios[] = $mform->createElement('radio', $name, '', $option, $option);
        }
        $mform->addGroup($radios, $name . 'grp', $label, ' ', false);
        $mform->setType($name, PARAM_TEXT);
    }

    /** A text field, optionally required. */
    private function text(string $name, string $label, bool $required = false, array $attributes = []): void {
        $mform = $this->_form;
        $mform->addElement('text', $name, $label, $attributes + ['maxlength' => 255]);
        $mform->setType($name, PARAM_TEXT);
        if ($required) {
            $mform->addRule($name, get_string('required'), 'required', null, 'server');
        }
    }

    public function definition() {
        $mform = $this->_form;
        $course = $this->_customdata['course'];

        $mform->addElement('hidden', 'id', $course->id);
        $mform->setType('id', PARAM_INT);

        // 1. Course details.
        $mform->addElement('static', 'courseinfo', '', thsti_coursereg::course_info_html($course));

        // 2. Personal information.
        $this->text('firstname', 'First name', true, ['maxlength' => 100]);
        $this->text('lastname', 'Last name', true, ['maxlength' => 100]);
        $this->text('thstidob', 'Date of birth', true, ['placeholder' => 'DD/MM/YYYY', 'maxlength' => 10]);
        $this->radios('thstigender', 'Gender (optional)', thsti_coursereg::GENDERS);
        $mform->addElement('static', 'email', 'Email address', s($this->_customdata['email']));
        $this->text('phone2', 'Mobile number', true, ['maxlength' => 20, 'inputmode' => 'tel']);
        $this->text('city', 'City', true, ['maxlength' => 120]);
        $this->text('thstistate', 'State', true, ['maxlength' => 100]);
        $countries = ['' => get_string('selectacountry')] + get_string_manager()->get_list_of_countries();
        $mform->addElement('select', 'country', 'Country', $countries);
        $mform->addRule('country', get_string('required'), 'required', null, 'server');
        $mform->addElement('textarea', 'address', 'Postal address', ['rows' => 3, 'maxlength' => 255]);
        $mform->setType('address', PARAM_TEXT);

        // 3. Educational & professional background.
        $this->text('thstiqualification', 'Highest qualification', true);
        $this->radios('thstibackground', $this->req('Professional background'), thsti_coursereg::BACKGROUNDS);
        $this->text('thstilicense', $this->req('Licence/registration number'), false, ['maxlength' => 100]);
        $mform->addElement('static', 'thstilicensehelp', '',
            '<small class="ts-help">Used for record purposes only. Needed for MBBS, BDS, BPharm, BUMS, BHMS, BAMS and BSc Nursing.</small>');
        $this->radios('thstioccupation', 'Occupation', thsti_coursereg::OCCUPATIONS);
        $this->text('institution', 'Affiliation');
        $this->text('thstidesignation', 'Designation');
        $this->radios('thstiprior', 'How would you grade your understanding of this subject prior to enrolment?',
            thsti_coursereg::LEVELS);
        $boxes = [];
        foreach (thsti_coursereg::REASONS as $key => $label) {
            $boxes[] = $mform->createElement('advcheckbox', $key, '', $label);
        }
        $mform->addGroup($boxes, 'thstireasons', 'Why are you taking this course? <small>Select all that apply</small>', '<br>', true);
        $mform->addElement('textarea', 'thstireasonsother', 'Please specify/add any other details', ['rows' => 3]);
        $mform->setType('thstireasonsother', PARAM_TEXT);

        // 4. How did you hear about this course?
        $this->radios('thstiheard', 'How did you hear about this course?', thsti_coursereg::SOURCES);

        // 5. Declaration & consent.
        $mform->addElement('checkbox', 'thsticonfirm', '', 'I confirm that the information provided in this form is true and complete.');
        $mform->addRule('thsticonfirm', 'Please confirm this statement.', 'required', null, 'server');
        $mform->addElement('checkbox', 'thstiagree', '', 'I have read and agree to the ' . thsti_signup::policy_link('terms') . ', '
            . thsti_signup::policy_link('refund') . ', and ' . thsti_signup::policy_link('conduct') . '.');
        $mform->addRule('thstiagree', 'Please agree to the course terms and policies.', 'required', null, 'server');
        $mform->addElement('checkbox', 'thstiprivacy', '', 'I understand that my details will be used only for enrolment, '
            . 'communication, and certification, and handled as per the ' . thsti_signup::policy_link('privacy') . '.');
        $mform->addRule('thstiprivacy', 'Please accept the privacy policy.', 'required', null, 'server');
        $mform->addElement('checkbox', 'thstiemailupdates', '', 'I agree to receive course-related emails and updates (optional).');
        $this->text('thstisignature', 'Signature (type your full name)', true, ['maxlength' => 200]);

        $this->add_action_buttons(true, 'Submit registration');
    }

    public function validation($data, $files) {
        return parent::validation($data, $files) + thsti_coursereg::validate($data);
    }
}
