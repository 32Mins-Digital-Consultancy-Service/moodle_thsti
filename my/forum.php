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
 * BRIC-THSTI "Academic Support": entry point to the Ticketing and Monitoring System
 * (local_coursetickets), which works per course.
 *
 * One course with tickets → straight to that course's tickets.
 * Several → a course list with each course's ticket counts.
 * Add ?list=1 to always show the list.
 *
 * @package   core_my
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../config.php');

use theme_lambda2\hook_callbacks;
use theme_lambda2\thsti_ui;

require_login(null, false);
if (isguestuser()) {
    redirect(new moodle_url('/login/index.php'));
}

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/my/forum.php'));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title('Academic Support');

$pluginready = class_exists('\local_coursetickets\manager');
$showlist = optional_param('list', 0, PARAM_BOOL);

// Courses where this user can use the ticketing system.
$items = [];
if ($pluginready) {
    $manager = '\local_coursetickets\manager';
    foreach (thsti_ui::my_courses() as $course) {
        if (!$manager::course_allowed((int)$course->id)) {
            continue;
        }
        $context = context_course::instance($course->id);
        $canconfigure = has_capability('local/coursetickets:configure', $context);
        if (!$canconfigure && (!has_capability('local/coursetickets:view', $context)
                || !$manager::has_access((int)$course->id, $context))) {
            continue;
        }
        $cfg = $manager::get_course_config((int)$course->id);
        if (empty($cfg->enabled) && !$canconfigure) {
            continue;
        }
        $items[] = (object)[
            'course' => $course,
            'enabled' => !empty($cfg->enabled),
            'staff' => $manager::is_staff($context),
            'cancreate' => has_capability('local/coursetickets:create', $context),
            'counts' => $manager::get_status_counts((int)$course->id, $context),
            'url' => (new moodle_url('/local/coursetickets/index.php', ['id' => $course->id]))->out(false),
            'addurl' => (new moodle_url('/local/coursetickets/add.php', ['id' => $course->id]))->out(false),
        ];
    }
}

// A single course: go straight to its tickets.
if (count($items) === 1 && !$showlist) {
    redirect($items[0]->url);
}

$sidebar = hook_callbacks::is_faculty() ? thsti_ui::faculty_sidebar_items() : null;

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="<?php echo s(current_language()); ?>">
<head>
<?php echo thsti_ui::head('Academic Support'); ?>
<style>
.page-title { font-size: 26px; font-weight: 800; color: var(--navy); }
.page-sub { font-size: 15px; color: var(--muted); margin: 4px 0 20px; max-width: 760px; }
.list { display: grid; grid-template-columns: repeat(2, 1fr); gap: 18px; }
.tcard { background: #fff; border-radius: 16px; overflow: hidden; display: flex; box-shadow: 0 1px 3px rgba(16,24,40,.06), 0 1px 2px rgba(16,24,40,.04); }
.tcard .img { width: 170px; flex: 0 0 170px; background: linear-gradient(135deg, var(--navy), #1B3A73); }
.tcard .img img { width: 100%; height: 100%; object-fit: cover; display: block; }
.tcard .body { padding: 18px; display: flex; flex-direction: column; gap: 12px; flex: 1; min-width: 0; }
.tcard .nm { font-size: 16px; font-weight: 700; color: var(--ink); line-height: 1.4; }
.stats { display: flex; gap: 8px; flex-wrap: wrap; }
.st { background: var(--soft); border-radius: 10px; padding: 8px 12px; min-width: 84px; }
.st b { display: block; font-size: 18px; color: var(--navy); line-height: 1.1; }
.st span { font-size: 12px; color: var(--muted); font-weight: 600; }
.st.alert { background: #FEF3C7; }
.st.alert b { color: #92400E; }
.acts { display: flex; gap: 8px; flex-wrap: wrap; margin-top: auto; }
.btn { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; font-weight: 700; padding: 9px 14px; border-radius: 8px; }
.btn.primary { background: var(--yellow); color: var(--ink); }
.btn.primary:hover { background: #F2B807; }
.btn.outline { border: 1px solid var(--navy); color: var(--navy); background: #fff; }
.btn.outline:hover { background: var(--navy); color: #fff; }
.tag { align-self: flex-start; font-size: 12px; font-weight: 700; padding: 3px 9px; border-radius: 6px; background: #F1F4F7; color: #4B5563; }
@media (max-width: 1200px) { .list { grid-template-columns: 1fr; } }
@media (max-width: 600px) { .tcard { flex-direction: column; } .tcard .img { width: 100%; height: 140px; flex: none; } }
</style>
</head>
<body>
<?php echo thsti_ui::sidebar('forum', $sidebar); ?>
<main class="main">
    <?php echo thsti_ui::topbar(); ?>

    <h1 class="page-title">Academic Support</h1>
    <p class="page-sub">Raise a query about your course and track its status until our subject matter experts resolve it.</p>

    <?php if (!$pluginready) : ?>
        <div class="empty">Academic Support is not available yet. Please try again later.</div>
    <?php elseif (!$items) : ?>
        <div class="empty">Academic Support is not enabled for your courses yet.</div>
    <?php else : ?>
        <div class="list">
            <?php foreach ($items as $it) : $c = $it->counts; ?>
                <div class="tcard">
                    <div class="img"><img src="<?php echo s(thsti_ui::course_image($it->course)); ?>" alt="" loading="lazy"></div>
                    <div class="body">
                        <div class="nm"><?php echo format_string($it->course->fullname); ?></div>
                        <?php if (!$it->enabled) : ?><span class="tag">Not enabled for learners yet</span><?php endif; ?>
                        <div class="stats">
                            <div class="st<?php echo $c['pending'] ? ' alert' : ''; ?>"><b><?php echo $c['pending']; ?></b><span><?php echo $it->staff ? 'Awaiting reply' : 'Open'; ?></span></div>
                            <div class="st"><b><?php echo $c['replied']; ?></b><span>Replied</span></div>
                            <div class="st"><b><?php echo $c['resolved']; ?></b><span>Resolved</span></div>
                        </div>
                        <div class="acts">
                            <a class="btn outline" href="<?php echo s($it->url); ?>"><?php echo $it->staff ? 'Manage queries' : 'View my queries'; ?></a>
                            <?php if ($it->cancreate && !$it->staff && $it->enabled) : ?>
                                <a class="btn primary" href="<?php echo s($it->addurl); ?>">+ Raise a query</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<?php echo thsti_ui::script(); ?>
</body>
</html>
