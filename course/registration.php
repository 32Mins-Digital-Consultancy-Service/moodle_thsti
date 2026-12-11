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
 * BRIC-THSTI Short Course Registration Form for one course, opened from "Register for this Course"
 * on course/course_overview.php. Saves the answers (\theme_lambda2\thsti_coursereg) and then enrols the learner
 * through the course's self enrolment if it has one; otherwise THSTI enrols them.
 * Paid courses (Enrolment on payment + BillDesk) go on to course/payment.php and are enrolled
 * automatically once the payment succeeds.
 *
 * @package   core_course
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../config.php');
require_once($CFG->libdir . '/enrollib.php');

use theme_lambda2\form\course_registration;
use theme_lambda2\thsti_coursereg;
use theme_lambda2\thsti_ui;

$courseid = required_param('id', PARAM_INT);
if ($courseid == SITEID) {
    redirect(new moodle_url('/course/index.php'));
}

require_login(null, false);
if (isguestuser()) {
    redirect(new moodle_url('/login/index.php'));
}

$course = get_course($courseid);
$context = context_course::instance($course->id);
if (!core_course_category::can_view_course_info($course)) {
    throw new moodle_exception('coursehidden', '', $CFG->wwwroot . '/course/index.php');
}
$overviewurl = new moodle_url('/course/course_overview.php', ['id' => $course->id]);
if (is_enrolled($context, $USER, '', true)) {
    redirect(new moodle_url('/course/view.php', ['id' => $course->id]));
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/course/registration.php', ['id' => $course->id]));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title('Course Registration');

$form = new course_registration(null, ['course' => $course, 'email' => $USER->email]);
$form->set_data(thsti_coursereg::defaults($USER) + ['id' => $course->id]);

if ($form->is_cancelled()) {
    redirect($overviewurl);
} else if ($data = $form->get_data()) {
    thsti_coursereg::save($data, $course);
    if (thsti_coursereg::fee_instance($course)) {
        // Paid course: pay to enrol, no approval step.
        redirect(new moodle_url('/course/payment.php', ['id' => $course->id]));
    }
    if (thsti_coursereg::self_enrol($course)) {
        redirect(new moodle_url('/course/view.php', ['id' => $course->id]));
    }
    // No self enrolment: the learner joins the course as "Approval pending" for a teacher/admin to approve
    // (enrol_thstiapproval, Participants page). Nothing is emailed to staff.
    if ($approval = enrol_get_plugin('thstiapproval')) {
        $approval->request($course, (int)$USER->id);
    }
    redirect($overviewurl);
}

$assets = $CFG->wwwroot . '/theme/lambda2/assets/';
$version = '?v=' . theme_get_revision();

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html<?php echo thsti_ui::html_attributes(); ?>>
<head>
<?php echo thsti_ui::head('Course Registration'); ?>
<link rel="stylesheet" href="<?php echo $assets . 'coursereg.css' . $version; ?>">
</head>
<body>
<?php echo thsti_ui::sidebar('courses'); ?>
<main class="main">
    <?php echo thsti_ui::topbar(); ?>

    <nav class="crumbs" aria-label="Breadcrumb">
        <a href="<?php echo s(thsti_ui::dashboard_url()); ?>">Home</a><span>&rsaquo;</span>
        <a href="<?php echo s($overviewurl->out(false)); ?>"><?php echo format_string($course->fullname); ?></a><span>&rsaquo;</span>
        <span class="cur">Course Registration</span>
    </nav>

    <div class="cr-card" id="courseReg">
        <p class="cr-org">BRIC-Translational Health Science and Technology Institute</p>
        <h1 class="cr-title"><?php echo format_string($course->fullname); ?></h1>
        <p class="cr-sub">Short Course Registration Form &middot; Self-paced online course &middot;
            Fields marked <span class="req">*</span> are mandatory</p>
        <?php if (thsti_coursereg::is_registered($course->id)) : ?>
            <div class="cr-note">You have already registered for this course. You can update your details below.</div>
        <?php endif; ?>
        <ol class="ts-steps cr-hidden" id="tsSteps"></ol>
        <?php $form->display(); ?>
    </div>
</main>
<?php echo thsti_ui::script(); ?>
<script src="<?php echo $assets . 'coursereg.js' . $version; ?>"></script>
</body>
</html>
