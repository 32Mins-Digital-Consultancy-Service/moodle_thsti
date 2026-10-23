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
 * BRIC-THSTI learner "Help": general and technical / platform support.
 * Subject (academic) questions belong in the Discussion Forum (my/forum.php).
 *
 * @package   core_my
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../config.php');

use theme_lambda2\thsti_ui;

require_login(null, false);
if (isguestuser()) {
    redirect(new moodle_url('/login/index.php'));
}

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/my/help.php'));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title('Help');

$supportemail = 'training.cdsa@thsti.res.in';
$faqs = [
    'Getting started' => [
        ['How do I start a course?', 'Open <b>Dashboard</b> &rarr; <b>Courses in Progress</b> (or <b>Courses</b> in the menu) and click the course. Use <b>Continue</b> on the dashboard to jump straight to your next pending activity.'],
        ['How do I move between lessons?', 'At the bottom of every lesson use <b>Previous</b> and <b>Next</b> to go to the adjacent lesson, or <b>Back to course</b> to return to the course page. The left-hand course index also lists every lesson.'],
        ['Where can I see my progress?', 'Your dashboard shows the overall percentage and per-course progress. Inside a course, each lesson shows <b>Done</b> or <b>To do</b>.'],
    ],
    'Videos' => [
        ['The video does not play or keeps buffering.', 'Refresh the page, check your internet connection and use an up-to-date Chrome, Edge, Firefox or Safari. On slow connections choose a lower quality from the video&rsquo;s settings (gear) icon when available.'],
        ['How do I turn on subtitles?', 'Click the <b>CC</b> / subtitles icon in the video player controls and choose the language, when subtitles are available for that video.'],
        ['My lesson is not marked as Done after watching.', 'Watch the video to the end (and answer any in-video questions). The status updates when you return to the course page. If it still shows To do, contact support below.'],
    ],
    'Account &amp; certificates' => [
        ['I forgot my password.', 'Use <b>Forgot Password?</b> on the login page. A reset link is sent to your registered email address.'],
        ['How do I update my name or email?', 'Open the user menu (your picture, top right) &rarr; <b>Profile</b> &rarr; <b>Edit profile</b>.'],
        ['When do I get my certificate?', 'Certificates are issued automatically when you complete all required activities of a course. They appear on your dashboard under <b>Certificates Earned</b>.'],
    ],
];

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="<?php echo s(current_language()); ?>">
<head>
<?php echo thsti_ui::head('Help'); ?>
<style>
.page-title { font-size: 24px; font-weight: 800; color: var(--navy); }
.page-sub { font-size: 15px; color: var(--muted); margin: 4px 0 18px; max-width: 760px; }
.grid { display: grid; grid-template-columns: minmax(0, 1fr) 340px; gap: 18px; align-items: start; }
.group { font-size: 16px; font-weight: 800; color: var(--navy); margin: 18px 0 8px; }
.group:first-child { margin-top: 0; }
details { background: #fff; border: 1px solid var(--line); border-radius: 8px; margin-bottom: 8px; }
details[open] { border-color: var(--navy); }
summary { list-style: none; cursor: pointer; padding: 14px 16px; font-size: 15px; font-weight: 700; color: var(--ink); display: flex; justify-content: space-between; gap: 10px; }
summary::-webkit-details-marker { display: none; }
summary::after { content: '+'; font-size: 20px; line-height: 1; color: var(--navy); }
details[open] summary::after { content: '\2212'; }
details .ans { padding: 0 16px 16px; font-size: 14.5px; color: var(--body); line-height: 1.65; }
.contact h2 { margin-bottom: 8px; }
.contact p { font-size: 14px; color: var(--body); line-height: 1.6; }
.contact .row { display: flex; gap: 10px; align-items: center; margin-top: 12px; font-size: 14.5px; font-weight: 700; }
.contact .row a { color: var(--navy); text-decoration: underline; word-break: break-all; }
.btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-size: 14px; font-weight: 700; padding: 10px 16px; border-radius: 6px; margin-top: 14px; width: 100%; }
.btn.primary { background: var(--yellow); color: var(--ink); }
.btn.outline { border: 1px solid var(--navy); color: var(--navy); background: #fff; }
.side { display: flex; flex-direction: column; gap: 14px; }
.panel.note { border-left: 4px solid var(--navy); }
@media (max-width: 1000px) { .grid { grid-template-columns: 1fr; } }
</style>
</head>
<body>
<?php echo thsti_ui::sidebar('help'); ?>
<main class="main">
    <?php echo thsti_ui::topbar(); ?>

    <h1 class="page-title">Help &amp; Support</h1>
    <p class="page-sub">Answers to general and technical questions about using the BRIC-THSTI learning platform.</p>

    <div class="grid">
        <div>
            <?php foreach ($faqs as $group => $items) : ?>
                <div class="group"><?php echo $group; ?></div>
                <?php foreach ($items as [$q, $a]) : ?>
                    <details><summary><?php echo $q; ?></summary><div class="ans"><?php echo $a; ?></div></details>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </div>
        <div class="side">
            <div class="panel contact">
                <h2>Contact support</h2>
                <p>Still stuck? Write to the support team with your name, course and a short description (a screenshot helps).</p>
                <div class="row">&#9993; <a href="mailto:<?php echo s($supportemail); ?>?subject=<?php echo rawurlencode('LMS support request'); ?>"><?php echo s($supportemail); ?></a></div>
                <div class="row">&#9742; +91 129 2876 123</div>
                <div class="row">&#9742; +91 129 2876 137</div>
                <a class="btn primary" href="mailto:<?php echo s($supportemail); ?>?subject=<?php echo rawurlencode('LMS support request'); ?>">Email support</a>
            </div>
            <div class="panel note">
                <h2>Question about the course content?</h2>
                <p style="font-size:14px;color:var(--body);margin-top:6px;line-height:1.6">Academic and subject questions are answered by our subject matter experts in the Discussion Forum.</p>
                <a class="btn outline" href="<?php echo s(thsti_ui::url('/my/forum.php')); ?>">Go to Discussion Forum</a>
            </div>
        </div>
    </div>
</main>
<?php echo thsti_ui::script(); ?>
</body>
</html>
