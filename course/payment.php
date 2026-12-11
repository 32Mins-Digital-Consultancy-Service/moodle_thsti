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
 * BRIC-THSTI course payment step: shown after the registration form for paid courses
 * ("Enrolment on payment" with BillDesk). The learner is enrolled automatically by
 * enrol_fee once BillDesk confirms the payment.
 *
 * @package   core_course
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../config.php');
require_once($CFG->libdir . '/enrollib.php');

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
if (!thsti_coursereg::is_registered($course->id)) {
    redirect(new moodle_url('/course/registration.php', ['id' => $course->id]));
}
$instance = thsti_coursereg::fee_instance($course);
if (!$instance) {
    // Not a paid course (or payments are not open): back to the overview.
    redirect($overviewurl);
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/course/payment.php', ['id' => $course->id]));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title('Course Payment');

$gateways = \core_payment\helper::get_available_gateways('enrol_fee', 'fee', (int)$instance->id);
$feetext = thsti_coursereg::fee_text($instance);
$coursename = format_string($course->fullname, true, ['context' => $context]);
$description = get_string('purchasedescription', 'enrol_fee', $coursename);

if (in_array('billdesk', $gateways, true)) {
    $payurl = new moodle_url('/payment/gateway/billdesk/pay.php', [
        'component' => 'enrol_fee',
        'paymentarea' => 'fee',
        'itemid' => $instance->id,
        'description' => $description,
        'sesskey' => sesskey(),
    ]);
} else {
    // Another gateway is configured: use Moodle's standard payment screen.
    $payurl = new moodle_url('/enrol/index.php', ['id' => $course->id]);
}

// A BillDesk payment still being confirmed by the bank (or held for review): warn before paying again.
$inprogress = false;
$dbman = $DB->get_manager();
if ($dbman->table_exists('paygw_billdesk')) {
    $inprogress = $DB->record_exists_select('paygw_billdesk',
        "component = 'enrol_fee' AND paymentarea = 'fee' AND itemid = :itemid AND userid = :userid
            AND status IN ('pending', 'review')",
        ['itemid' => $instance->id, 'userid' => $USER->id]);
}

$assets = $CFG->wwwroot . '/theme/lambda2/assets/';
$version = '?v=' . theme_get_revision();

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html<?php echo thsti_ui::html_attributes(); ?>>
<head>
<?php echo thsti_ui::head('Course Payment'); ?>
<link rel="stylesheet" href="<?php echo $assets . 'coursereg.css' . $version; ?>">
<style>
    .pay-table { width: 100%; border-collapse: collapse; margin: 18px 0 8px; font-size: 15px; }
    .pay-table th, .pay-table td { padding: 12px 0; border-bottom: 1px solid #E6EAF2; text-align: left; vertical-align: top; }
    .pay-table th { width: 38%; color: #5B6478; font-weight: 600; }
    .pay-table tr.total th, .pay-table tr.total td { font-size: 18px; font-weight: 800; color: var(--navy, #0B2A5B); border-bottom: 0; }
    .pay-info { color: #5B6478; font-size: 14px; line-height: 1.6; margin: 14px 0 0; }
    .pay-actions { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-top: 26px;
        padding-top: 20px; border-top: 1px solid #E6EAF2; flex-wrap: wrap; }
    .pay-btn { display: inline-flex; align-items: center; gap: 8px; background: #F9BF3B; color: #0B2A5B; font-weight: 800;
        border-radius: 8px; padding: 13px 26px; text-decoration: none; font-size: 16px; }
    .pay-btn:hover { background: #f2b21c; color: #0B2A5B; text-decoration: none; }
    .pay-back { display: inline-block; border: 1.5px solid #0B2A5B; color: #0B2A5B; border-radius: 8px; padding: 11px 24px;
        font-weight: 700; text-decoration: none; }
    .pay-secure { display: flex; align-items: center; gap: 8px; color: #2E7D4F; font-size: 13px; font-weight: 600; margin-top: 14px; }
</style>
</head>
<body>
<?php echo thsti_ui::sidebar('courses'); ?>
<main class="main">
    <?php echo thsti_ui::topbar(); ?>

    <nav class="crumbs" aria-label="Breadcrumb">
        <a href="<?php echo s(thsti_ui::dashboard_url()); ?>">Home</a><span>&rsaquo;</span>
        <a href="<?php echo s($overviewurl->out(false)); ?>"><?php echo $coursename; ?></a><span>&rsaquo;</span>
        <span class="cur">Course Payment</span>
    </nav>

    <div class="cr-card">
        <p class="cr-org">BRIC-Translational Health Science and Technology Institute</p>
        <h1 class="cr-title"><?php echo $coursename; ?></h1>
        <p class="cr-sub">Step 2 of 2 &middot; Course fee payment</p>
        <?php if ($inprogress) : ?>
            <div class="cr-note" style="background:#FFF4DB;color:#7A5300">A payment you made for this course is still being
                confirmed by the bank. You will be enrolled automatically once it is confirmed &mdash; please check again in
                a few minutes before paying again.</div>
        <?php else : ?>
            <div class="cr-note">Your registration has been saved. Pay the course fee to complete your enrolment.</div>
        <?php endif; ?>

        <table class="pay-table">
            <tr><th>Course</th><td><?php echo $coursename; ?></td></tr>
            <tr><th>Learner</th><td><?php echo s(fullname($USER)); ?><br><span style="color:#5B6478"><?php echo s($USER->email); ?></span></td></tr>
            <tr class="total"><th>Amount payable</th><td><?php echo s($feetext); ?></td></tr>
        </table>

        <p class="pay-info">You will pay securely through BillDesk (UPI, debit/credit card or net banking).
            Once the payment succeeds you are enrolled automatically and can start learning right away.
            Please do not close the window or press Back while the payment is in progress.</p>
        <div class="pay-secure">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
            Secure payment powered by BillDesk
        </div>

        <div class="pay-actions">
            <a class="pay-back" href="<?php echo s($overviewurl->out(false)); ?>">Back</a>
            <a class="pay-btn" href="<?php echo s($payurl->out(false)); ?>">Pay <?php echo s($feetext); ?> now</a>
        </div>
    </div>
</main>
<?php echo thsti_ui::script(); ?>
</body>
</html>
