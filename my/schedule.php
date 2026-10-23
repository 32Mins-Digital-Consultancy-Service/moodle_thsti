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
 * BRIC-THSTI learner "Schedule": upcoming sessions / deadlines (calendar), pending activities
 * and course dates, in the learner-dashboard style. The full Moodle calendar stays one click away.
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
$PAGE->set_url(new moodle_url('/my/schedule.php'));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title('Schedule');

$courses = thsti_ui::my_courses();
$events = thsti_ui::upcoming_events($courses, 90, 100);
$pending = thsti_ui::pending_activities($courses, 50);

// Group events by day.
$days = [];
foreach ($events as $e) {
    $days[usergetmidnight($e->timestart)][] = $e;
}
$today = usergetmidnight(time());

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="<?php echo s(current_language()); ?>">
<head>
<?php echo thsti_ui::head('Schedule'); ?>
<style>
.title-row { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; flex-wrap: wrap; margin-bottom: 18px; }
.page-title { font-size: 24px; font-weight: 800; color: var(--navy); }
.page-sub { font-size: 15px; color: var(--muted); margin-top: 4px; }
.actions { display: flex; gap: 10px; flex-wrap: wrap; }
.btn { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; font-weight: 700; padding: 9px 16px; border-radius: 6px; }
.btn.primary { background: var(--yellow); color: var(--ink); }
.btn.outline { border: 1px solid var(--navy); color: var(--navy); background: #fff; }
.btn.outline:hover { background: var(--navy); color: #fff; }
.grid { display: grid; grid-template-columns: minmax(0, 1fr) 380px; gap: 18px; align-items: start; }
.sec-title { font-size: 17px; font-weight: 700; color: var(--navy); margin-bottom: 10px; }
.day { display: grid; grid-template-columns: 74px 1fr; gap: 14px; margin-bottom: 12px; }
.date { background: #fff; border: 1px solid var(--line); border-radius: 8px; text-align: center; padding: 8px 4px; height: fit-content; }
.date.today { background: var(--navy); color: #fff; border-color: var(--navy); }
.date .dd { font-size: 24px; font-weight: 800; line-height: 1.1; }
.date .mm { font-size: 12px; font-weight: 700; text-transform: uppercase; }
.date .ww { font-size: 11.5px; opacity: .8; }
.evs { display: flex; flex-direction: column; gap: 8px; }
.ev { display: block; background: #fff; border: 1px solid var(--line); border-left: 4px solid var(--teal); border-radius: 8px; padding: 12px 14px; }
.ev:hover { border-color: var(--navy); }
.ev.course { border-left-color: var(--yellow); }
.ev.site { border-left-color: var(--navy); }
.ev .et { font-size: 15px; font-weight: 700; color: var(--ink); }
.ev .em { font-size: 13px; color: var(--muted); margin-top: 3px; }
.list { display: flex; flex-direction: column; }
.list a { display: flex; gap: 10px; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--soft); }
.list a:last-child { border-bottom: 0; }
.list img { width: 24px; height: 24px; }
.list .lt { font-size: 14.5px; font-weight: 700; color: var(--ink); }
.list .lm { font-size: 12.5px; color: var(--muted); }
.list a:hover .lt { color: var(--navy); text-decoration: underline; }
.side { display: flex; flex-direction: column; gap: 14px; }
.cdate { padding: 10px 0; border-bottom: 1px solid var(--soft); font-size: 14px; }
.cdate:last-child { border-bottom: 0; }
.cdate b { display: block; font-size: 14.5px; color: var(--ink); }
.cdate span { color: var(--muted); font-size: 13px; }
.legend { display: flex; gap: 16px; font-size: 13px; color: var(--muted); margin-bottom: 12px; flex-wrap: wrap; }
.legend i { display: inline-block; width: 10px; height: 10px; border-radius: 2px; margin-right: 6px; }
@media (max-width: 1100px) { .grid { grid-template-columns: 1fr; } }
</style>
</head>
<body>
<?php echo thsti_ui::sidebar('schedule'); ?>
<main class="main">
    <?php echo thsti_ui::topbar(); ?>

    <div class="title-row">
        <div>
            <h1 class="page-title">Schedule</h1>
            <div class="page-sub">Live sessions, deadlines and events for the next 90 days.</div>
        </div>
        <div class="actions">
            <a class="btn outline" href="<?php echo s(thsti_ui::url('/calendar/view.php', ['view' => 'month'])); ?>">Month calendar</a>
            <a class="btn outline" href="<?php echo s(thsti_ui::url('/calendar/export.php')); ?>">Export / sync calendar</a>
        </div>
    </div>

    <div class="grid">
        <div>
            <div class="sec-title">Upcoming</div>
            <div class="legend"><span><i style="background:var(--yellow)"></i>Course event / session</span><span><i style="background:var(--teal)"></i>Activity deadline</span><span><i style="background:var(--navy)"></i>Site event</span></div>
            <?php if (!$days) : ?>
                <div class="empty">Nothing is scheduled in the next 90 days. New live sessions and deadlines will appear here.</div>
            <?php endif; ?>
            <?php foreach ($days as $day => $list) : ?>
                <div class="day">
                    <div class="date<?php echo $day == $today ? ' today' : ''; ?>">
                        <div class="mm"><?php echo userdate($day, '%b'); ?></div>
                        <div class="dd"><?php echo userdate($day, '%d'); ?></div>
                        <div class="ww"><?php echo $day == $today ? 'Today' : userdate($day, '%a'); ?></div>
                    </div>
                    <div class="evs">
                        <?php foreach ($list as $e) :
                            $cls = $e->eventtype === 'site' ? 'site' : ($e->eventtype === 'course' ? 'course' : '');
                            $time = userdate($e->timestart, get_string('strftimetime', 'langconfig'));
                            if ($e->timeduration) {
                                $time .= ' &ndash; ' . userdate($e->timestart + $e->timeduration, get_string('strftimetime', 'langconfig'));
                            }
                            ?>
                            <a class="ev <?php echo $cls; ?>" href="<?php echo s($e->url); ?>">
                                <div class="et"><?php echo $e->name; ?></div>
                                <div class="em"><?php echo $time; ?><?php echo $e->coursename ? ' &middot; ' . $e->coursename : ''; ?></div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="side">
            <div class="panel">
                <h2>Pending activities</h2>
                <?php if (!$pending) : ?>
                    <p style="font-size:14px;color:var(--muted);margin-top:8px">You are all caught up.</p>
                <?php else : ?>
                    <div class="list" style="margin-top:6px">
                        <?php foreach ($pending as $pa) : ?>
                            <a href="<?php echo s($pa->url); ?>"><img src="<?php echo s($pa->iconurl); ?>" alt="">
                                <span><span class="lt" style="display:block"><?php echo $pa->name; ?></span>
                                <span class="lm"><?php echo $pa->coursename; ?><?php echo $pa->expected ? ' &middot; by ' . userdate($pa->expected, get_string('strftimedatefullshort', 'langconfig')) : ''; ?></span></span></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="panel">
                <h2>My course dates</h2>
                <?php if (!$courses) : ?>
                    <p style="font-size:14px;color:var(--muted);margin-top:8px">You are not enrolled in any course yet.</p>
                <?php endif; ?>
                <div style="margin-top:6px">
                    <?php foreach ($courses as $c) : ?>
                        <div class="cdate"><b><?php echo format_string($c->fullname); ?></b>
                            <span>Starts <?php echo $c->startdate ? userdate($c->startdate, get_string('strftimedatefullshort', 'langconfig')) : '&mdash;'; ?>
                            &middot; Ends <?php echo $c->enddate ? userdate($c->enddate, get_string('strftimedatefullshort', 'langconfig')) : 'self-paced'; ?></span></div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</main>
<?php echo thsti_ui::script(); ?>
</body>
</html>
