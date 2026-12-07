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
 * Bulk "Approve selected" / "Reject selected" for the Participants page.
 *
 * @package   enrol_thstiapproval
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/enrol/locallib.php');
require_once($CFG->dirroot . '/enrol/bulkchange_forms.php');

/**
 * Confirmation form for bulk approve.
 */
class enrol_thstiapproval_approve_form extends enrol_bulk_enrolment_confirm_form {
}

/**
 * Confirmation form for bulk reject, with a note to the learners.
 */
class enrol_thstiapproval_reject_form extends enrol_bulk_enrolment_confirm_form {
    protected function definition() {
        $form = $this->_form;
        $form->addElement('html', $this->get_users_table($this->_customdata['users'], $this->get_status_options()));
        $form->addElement('header', 'ebecf_header', $this->_customdata['title']);
        $form->addElement('html', html_writer::tag('p', $this->_customdata['message']));
        $form->addElement('textarea', 'note', get_string('rejectnote', 'enrol_thstiapproval'), ['rows' => 4, 'cols' => 60]);
        $form->setType('note', PARAM_TEXT);
        $form->addHelpButton('note', 'rejectnote', 'enrol_thstiapproval');
        $this->add_action_buttons(true, $this->_customdata['button']);
    }
}

/**
 * Bulk approve.
 */
class enrol_thstiapproval_approve_operation extends enrol_bulk_enrolment_operation {
    public function get_identifier() {
        return 'approveselected';
    }

    public function get_title() {
        return get_string('approveselected', 'enrol_thstiapproval');
    }

    public function get_form($defaultaction = null, $defaultcustomdata = null) {
        $data = (array)$defaultcustomdata + [
            'title' => $this->get_title(),
            'message' => get_string('approveconfirm', 'enrol_thstiapproval'),
            'button' => get_string('approve', 'enrol_thstiapproval'),
        ];
        return new enrol_thstiapproval_approve_form($defaultaction, $data);
    }

    public function process(course_enrolment_manager $manager, array $users, stdClass $properties) {
        if (!has_capability('enrol/thstiapproval:manage', $manager->get_context())) {
            return false;
        }
        $count = 0;
        foreach ($users as $user) {
            foreach ($user->enrolments as $ue) {
                if ($ue->enrolmentinstance->enrol === 'thstiapproval'
                        && $ue->enrolmentplugin->approve($ue->enrolmentinstance, (int)$user->id)) {
                    $count++;
                }
            }
        }
        \core\notification::success(get_string('approved', 'enrol_thstiapproval', $count));
        return true;
    }
}

/**
 * Bulk reject (with an optional note emailed to each learner).
 */
class enrol_thstiapproval_reject_operation extends enrol_bulk_enrolment_operation {
    public function get_identifier() {
        return 'rejectselected';
    }

    public function get_title() {
        return get_string('rejectselected', 'enrol_thstiapproval');
    }

    public function get_form($defaultaction = null, $defaultcustomdata = null) {
        $data = (array)$defaultcustomdata + [
            'title' => $this->get_title(),
            'message' => get_string('rejectconfirm', 'enrol_thstiapproval'),
            'button' => get_string('reject', 'enrol_thstiapproval'),
        ];
        return new enrol_thstiapproval_reject_form($defaultaction, $data);
    }

    public function process(course_enrolment_manager $manager, array $users, stdClass $properties) {
        if (!has_capability('enrol/thstiapproval:manage', $manager->get_context())) {
            return false;
        }
        $note = (string)($properties->note ?? '');
        $count = 0;
        foreach ($users as $user) {
            foreach ($user->enrolments as $ue) {
                if ($ue->enrolmentinstance->enrol === 'thstiapproval'
                        && $ue->enrolmentplugin->reject($ue->enrolmentinstance, (int)$user->id, $note)) {
                    $count++;
                }
            }
        }
        \core\notification::success(get_string('rejected', 'enrol_thstiapproval', $count));
        return true;
    }
}
