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
 * BRIC-THSTI faculty profiles: full bios of the course faculty (\theme_lambda2\thsti_faculty),
 * opened from "Faculty Profile" on course/course_overview.php.
 *
 * @package   core_course
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../config.php');

use theme_lambda2\thsti_faculty;
use theme_lambda2\thsti_ui;

$courseid = optional_param('id', 0, PARAM_INT);

require_login(null, false);
if (isguestuser()) {
    redirect(new moodle_url('/login/index.php'));
}

$course = null;
if ($courseid && $courseid != SITEID) {
    $course = get_course($courseid);
    if (!core_course_category::can_view_course_info($course)
            && !is_enrolled(context_course::instance($course->id), null, '', true)) {
        $course = null;
    }
}

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/course/faculty.php', $course ? ['id' => $course->id] : []));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title('Faculty Profile');

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="<?php echo s(current_language()); ?>">
<head>
<?php echo thsti_ui::head('Faculty Profile'); ?>
<style>
.crumbs { font-size: 11px; color: var(--muted); display: flex; gap: 6px; align-items: center; flex-wrap: wrap; margin-bottom: 10px; }
.crumbs a:hover { color: var(--navy); text-decoration: underline; }
.crumbs .cur { color: var(--ink); font-weight: 600; }
.page-title { font-size: 26px; font-weight: 800; color: var(--navy); }
.page-sub { font-size: 15px; color: var(--muted); margin: 4px 0 18px; }
.jump { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 18px; }
.jump a { display: flex; align-items: center; gap: 8px; background: #fff; border: 1px solid var(--line); border-radius: 999px;
    padding: 5px 14px 5px 5px; font-size: 13px; font-weight: 700; color: var(--ink); }
.jump a:hover { border-color: var(--navy); color: var(--navy); }
.jump img { width: 30px; height: 30px; border-radius: 50%; object-fit: cover; }
.fac { background: #fff; border: 1px solid var(--line); border-radius: var(--radius); padding: 26px; margin-bottom: 16px;
    display: grid; grid-template-columns: 170px minmax(0, 1fr); gap: 26px; scroll-margin-top: 20px; }
.fac:target { border-color: var(--navy); box-shadow: 0 0 0 3px rgba(16, 42, 92, .1); }
.fac-photo img { width: 170px; height: 170px; border-radius: 16px; object-fit: cover; display: block; background: var(--soft); }
.fac h2 { font-size: 22px; font-weight: 800; color: var(--navy); }
.fac .role { font-size: 14px; font-weight: 600; color: var(--muted); margin: 4px 0 14px; }
.fac p { font-size: 15px; line-height: 1.7; color: var(--body); margin-bottom: 12px; }
.fac .li { display: inline-flex; align-items: center; gap: 8px; margin-top: 4px; font-size: 14px; font-weight: 700; color: #fff;
    background: #0A66C2; border-radius: 8px; padding: 8px 14px; }
.fac .li:hover { background: #004182; }
@media (max-width: 760px) {
    .fac { grid-template-columns: 1fr; padding: 18px; gap: 14px; }
    .fac-photo img { width: 120px; height: 120px; }
}
</style>
</head>
<body>
<?php echo thsti_ui::sidebar('courses'); ?>
<main class="main">
    <?php echo thsti_ui::topbar(); ?>

    <nav class="crumbs" aria-label="Breadcrumb">
        <a href="<?php echo s(thsti_ui::dashboard_url()); ?>">Home</a><span>&rsaquo;</span>
        <?php if ($course) : ?>
            <a href="<?php echo s(thsti_ui::url('/course/course_overview.php', ['id' => $course->id])); ?>"><?php
                echo format_string($course->fullname); ?></a><span>&rsaquo;</span>
        <?php endif; ?>
        <span class="cur">Faculty Profile</span>
    </nav>
    <h1 class="page-title">Faculty Profile</h1>
    <p class="page-sub">Short Courses on Regulatory Sciences and Medical Devices</p>

    <div class="jump">
        <?php foreach (thsti_faculty::FACULTY as $slug => $fac) : ?>
            <a href="#<?php echo $slug; ?>"><img src="<?php echo s(thsti_faculty::photo_url($slug)); ?>" alt=""><?php echo s($fac['name']); ?></a>
        <?php endforeach; ?>
    </div>

    <?php foreach (thsti_faculty::FACULTY as $slug => $fac) : ?>
        <article class="fac" id="<?php echo $slug; ?>">
            <div class="fac-photo"><img src="<?php echo s(thsti_faculty::photo_url($slug)); ?>" alt="<?php echo s($fac['name']); ?>"></div>
            <div>
                <h2><?php echo s($fac['name']); ?></h2>
                <div class="role"><?php echo s($fac['role']); ?></div>
                <?php foreach ($fac['bio'] as $para) : ?>
                    <p><?php echo s($para); ?></p>
                <?php endforeach; ?>
                <a class="li" href="<?php echo s($fac['linkedin']); ?>" target="_blank" rel="noopener">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4.98 3.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5zM3 9h4v12H3zM9 9h3.8v1.7h.1c.5-1 1.8-2 3.7-2 4 0 4.7 2.6 4.7 6V21h-4v-5.6c0-1.3 0-3-1.9-3s-2.1 1.4-2.1 2.9V21H9z"/></svg>
                    LinkedIn Profile
                </a>
            </div>
        </article>
    <?php endforeach; ?>
</main>
<?php echo thsti_ui::script(); ?>
</body>
</html>
