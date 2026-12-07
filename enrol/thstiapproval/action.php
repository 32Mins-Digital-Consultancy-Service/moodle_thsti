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
 * Approve or reject one pending registration (icons on the Participants page).
 * Approve happens at once; reject asks for an optional note first.
 *
 * @package   enrol_thstiapproval
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/formslib.php');

$ueid = required_param('ue', PARAM_INT);
$action = required_param('action', PARAM_ALPHA);
$returnurl = optional_param('returnurl', '', PARAM_LOCALURL);

$ue = $DB->get_record('user_enrolments', ['id' => $ueid], '*', MUST_EXIST);
$instance = $DB->get_record('enrol', ['id' => $ue->enrolid, 'enrol' => 'thstiapproval'], '*', MUST_EXIST);
$course = get_course($instance->courseid);
$context = context_course::instance($course->id);

require_login($course);
require_capability('enrol/thstiapproval:manage', $context);
require_sesskey();

$return = $returnurl !== '' ? new moodle_url($returnurl) : new moodle_url('/user/index.php', ['id' => $course->id]);
$plugin = enrol_get_plugin('thstiapproval');
$user = core_user::get_user($ue->userid, '*', MUST_EXIST);

if ($ue->status != ENROL_USER_SUSPENDED) {
    redirect($return, get_string('notpending', 'enrol_thstiapproval'), null, \core\output\notification::NOTIFY_WARNING);
}

if ($action === 'approve') {
    $plugin->approve($instance, (int)$user->id);
    redirect($return, get_string('approved', 'enrol_thstiapproval', 1), null, \core\output\notification::NOTIFY_SUCCESS);
}
if ($action !== 'reject') {
    throw new moodle_exception('invalidaction');
}

/**
 * Reject one registration, with an optional note to the learner.
 */
class enrol_thstiapproval_reject_one_form extends moodleform {
    protected function definition() {
        $form = $this->_form;
        foreach (['ue', 'action', 'returnurl'] as $name) {
            $form->addElement('hidden', $name);
            $form->setType($name, $name === 'ue' ? PARAM_INT : ($name === 'action' ? PARAM_ALPHA : PARAM_LOCALURL));
        }
        $form->addElement('html', html_writer::tag('p', get_string('rejectone', 'enrol_thstiapproval', $this->_customdata)));
        $form->addElement('textarea', 'note', get_string('rejectnote', 'enrol_thstiapproval'), ['rows' => 4, 'cols' => 60]);
        $form->setType('note', PARAM_TEXT);
        $form->addHelpButton('note', 'rejectnote', 'enrol_thstiapproval');
        $this->add_action_buttons(true, get_string('reject', 'enrol_thstiapproval'));
    }
}

$PAGE->set_url(new moodle_url('/enrol/thstiapproval/action.php',
    ['ue' => $ueid, 'action' => 'reject', 'returnurl' => $returnurl, 'sesskey' => sesskey()]));
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('reject', 'enrol_thstiapproval'));
$PAGE->set_heading(format_string($course->fullname));

$form = new enrol_thstiapproval_reject_one_form($PAGE->url, [
    'user' => fullname($user),
    'course' => format_string($course->fullname, true, ['context' => $context]),
]);
$form->set_data(['ue' => $ueid, 'action' => 'reject', 'returnurl' => $returnurl]);

if ($form->is_cancelled()) {
    redirect($return);
} else if ($data = $form->get_data()) {
    $plugin->reject($instance, (int)$user->id, (string)$data->note);
    redirect($return, get_string('rejected', 'enrol_thstiapproval', 1), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('reject', 'enrol_thstiapproval') . ': ' . fullname($user));
$form->display();
echo $OUTPUT->footer();
