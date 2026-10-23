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
 * BRIC-THSTI learner dashboard ("Student Dashboard - Home" design).
 *
 * Learners are sent here after login by theme_lambda2\hook_callbacks.
 * Self-contained page (own HTML/CSS/JS, no CDN dependencies) built on live Moodle data:
 * enrolments, activity/course completion, badges, certificates, logs, news forums.
 *
 * @package   core_my
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../config.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/enrollib.php');
require_once($CFG->libdir . '/badgeslib.php');

use theme_lambda2\thsti_ui;

require_login(null, false);
if (isguestuser()) {
    redirect(new moodle_url('/login/index.php'));
}

$systemcontext = context_system::instance();
$PAGE->set_context($systemcontext);
$PAGE->set_url(new moodle_url('/my/studentdashboard.php'));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title(get_string('myhome'));

$userid = (int)$USER->id;
$now = time();
$dbman = $DB->get_manager();

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/** Course card markup (links to the course overview page). $meta is optional pre-escaped HTML under the title. */
function thsti_sd_card(stdClass $course, string $meta = '', string $class = ''): string {
    $name = format_string($course->fullname, true, ['context' => context_course::instance($course->id)]);
    return '<a class="ccard ' . $class . '" href="' . s(thsti_ui::overview_url($course->id)) . '">'
         . '<span class="ccard-img"><img src="' . s(thsti_ui::course_image($course)) . '" alt="" loading="lazy"></span>'
         . '<span class="ccard-body"><span class="ccard-title">' . $name . '</span>' . $meta . '</span></a>';
}

/** Empty-state block. */
function thsti_sd_empty(string $text, string $linktext = '', string $linkurl = ''): string {
    $link = $linktext ? ' <a href="' . s($linkurl) . '">' . s($linktext) . '</a>' : '';
    return '<div class="empty">' . s($text) . $link . '</div>';
}

// ---------------------------------------------------------------------------
// Enrolled courses, progress and completion
// ---------------------------------------------------------------------------
$courses = enrol_get_users_courses($userid, true, ['enablecompletion', 'startdate', 'enddate', 'timecreated']);
unset($courses[SITEID]);

$completedat = $DB->get_records_select_menu('course_completions',
    'userid = :uid AND timecompleted IS NOT NULL', ['uid' => $userid], '', 'course, timecompleted');
$lastaccess = $DB->get_records_menu('user_lastaccess', ['userid' => $userid], 'timeaccess DESC', 'courseid, timeaccess');

$inprogress = [];
$completed = [];
$progressdata = [];   // For the Progress donut dropdown.
$sumpercent = 0;
$tracked = 0;

foreach ($courses as $course) {
    $percent = \core_completion\progress::get_course_progress_percentage($course, $userid);
    $iscomplete = isset($completedat[$course->id]) || ($percent !== null && $percent >= 100);
    if ($iscomplete) {
        $percent = 100;
    }
    $course->percent = $percent;
    $course->lastaccess = $lastaccess[$course->id] ?? 0;

    if ($percent !== null) {
        $tracked++;
        $sumpercent += $percent;
        $progressdata[] = ['name' => format_string($course->fullname), 'pct' => round($percent, 2)];
    }
    if ($iscomplete) {
        $course->completedtime = $completedat[$course->id] ?? $course->lastaccess;
        $completed[$course->id] = $course;
    } else {
        $inprogress[$course->id] = $course;
    }
}

// In progress: most recently accessed first, started courses before not-started ones.
uasort($inprogress, function($a, $b) {
    return [(int)($b->percent > 0), $b->lastaccess, $b->id] <=> [(int)($a->percent > 0), $a->lastaccess, $a->id];
});
uasort($completed, fn($a, $b) => $b->completedtime <=> $a->completedtime);

$overallpercent = $tracked ? round($sumpercent / $tracked, 2) : 0;

// Upcoming: visible courses that have not started yet; otherwise newest courses the learner is not in.
$upcoming = $DB->get_records_select('course', 'id <> :site AND visible = 1 AND startdate > :now',
    ['site' => SITEID, 'now' => $now], 'startdate ASC', '*', 0, 2);
$upcominglabel = 'starts';
if (!$upcoming) {
    $upcominglabel = 'new';
    $exclude = array_keys($courses);
    $exclude[] = SITEID;
    [$notin, $params] = $DB->get_in_or_equal($exclude, SQL_PARAMS_NAMED, 'ex', false);
    $upcoming = $DB->get_records_select('course', "id $notin AND visible = 1", $params, 'timecreated DESC', '*', 0, 2);
}

// ---------------------------------------------------------------------------
// Badges and certificates
// ---------------------------------------------------------------------------
$badges = [];
$badgecount = 0;
if (!empty($CFG->enablebadges)) {
    $userbadges = badges_get_user_badges($userid);
    $badgecount = count($userbadges);
    usort($userbadges, fn($a, $b) => $b->dateissued <=> $a->dateissued);
    foreach (array_slice($userbadges, 0, 4) as $b) {
        $context = (!empty($b->courseid)) ? context_course::instance($b->courseid, IGNORE_MISSING) : $systemcontext;
        if (!$context) {
            continue;
        }
        $subtitle = '';
        if (!empty($b->courseid) && isset($courses[$b->courseid])) {
            $subtitle = format_string($courses[$b->courseid]->shortname);
        }
        $badges[] = (object)[
            'name' => format_string($b->name),
            'subtitle' => $subtitle,
            'img' => moodle_url::make_pluginfile_url($context->id, 'badges', 'badgeimage', $b->id, '/', 'f3', false)->out(false),
            'url' => (new moodle_url('/badges/badge.php', ['hash' => $b->uniquehash]))->out(false),
        ];
    }
}

$certificates = 0;
foreach (['customcert_issues', 'tool_certificate_issues', 'certificate_issues'] as $table) {
    if ($dbman->table_exists($table)) {
        $certificates += $DB->count_records($table, ['userid' => $userid]);
    }
}

// ---------------------------------------------------------------------------
// Time spent on courses (gaps < 30 min between consecutive course events, last 12 months)
// ---------------------------------------------------------------------------
$hours = 0;
if ($dbman->table_exists('logstore_standard_log')) {
    $stamps = $DB->get_fieldset_sql("
        SELECT timecreated
          FROM {logstore_standard_log}
         WHERE userid = :uid AND courseid > :site AND timecreated > :since
      ORDER BY timecreated ASC", ['uid' => $userid, 'site' => SITEID, 'since' => $now - 365 * DAYSECS], 0, 50000);
    $seconds = 0;
    for ($i = 1, $n = count($stamps); $i < $n; $i++) {
        $gap = $stamps[$i] - $stamps[$i - 1];
        if ($gap > 0 && $gap < 1800) {
            $seconds += $gap;
        }
    }
    $hours = (int)round($seconds / HOURSECS);
}

// ---------------------------------------------------------------------------
// Learning points: 10 per completed activity, 50 per completed course, 25 per badge
// ---------------------------------------------------------------------------
$events = [];
foreach ($DB->get_fieldset_select('course_modules_completion', 'timemodified',
        'userid = :uid AND completionstate IN (1, 2)', ['uid' => $userid]) as $t) {
    $events[] = [(int)$t, 10];
}
foreach ($completedat as $t) {
    $events[] = [(int)$t, 50];
}
if (!empty($CFG->enablebadges)) {
    foreach ($DB->get_fieldset_select('badge_issued', 'dateissued', 'userid = :uid', ['uid' => $userid]) as $t) {
        $events[] = [(int)$t, 25];
    }
}
$totalpoints = array_sum(array_column($events, 1));

$today = usergetmidnight($now);
$days = 6;
$thisweek = array_fill(0, $days, 0);
$lastweek = array_fill(0, $days, 0);
$labels = [];
for ($i = 0; $i < $days; $i++) {
    $labels[] = userdate($today - ($days - 1 - $i) * DAYSECS, '%d');
}
$week = 0;
$prevweek = 0;
foreach ($events as [$t, $pts]) {
    $dayindex = (int)floor(($t - ($today - ($days - 1) * DAYSECS)) / DAYSECS);
    if ($dayindex >= 0 && $dayindex < $days) {
        $thisweek[$dayindex] += $pts;
    }
    $previndex = $dayindex + 7;
    if ($previndex >= 0 && $previndex < $days) {
        $lastweek[$previndex] += $pts;
    }
    if ($t >= $today - 6 * DAYSECS) {
        $week += $pts;
    } else if ($t >= $today - 13 * DAYSECS) {
        $prevweek += $pts;
    }
}
$delta = $prevweek ? round(($week - $prevweek) / $prevweek * 100, 1) : ($week ? 100 : 0);
$rangefrom = $today - ($days - 1) * DAYSECS;
$rangelabel = userdate($rangefrom, '%d') . '–' . userdate($today, '%d %B %Y');

// ---------------------------------------------------------------------------
// Announcements (site news + news forums of enrolled courses) and notifications
// ---------------------------------------------------------------------------
$newscourses = array_merge([SITEID], array_keys($courses));
[$insql, $inparams] = $DB->get_in_or_equal($newscourses, SQL_PARAMS_NAMED, 'nc');
$announcements = $DB->get_records_sql("
    SELECT p.id, p.subject, p.message, p.messageformat, d.timemodified, f.course
      FROM {forum_posts} p
      JOIN {forum_discussions} d ON d.id = p.discussion AND d.firstpost = p.id
      JOIN {forum} f ON f.id = d.forum
     WHERE f.type = 'news' AND f.course $insql
  ORDER BY d.timemodified DESC", $inparams, 0, 3);


// ---------------------------------------------------------------------------
// Up next (pending activities), upcoming schedule, recent subject discussions
// ---------------------------------------------------------------------------
$pending = thsti_ui::pending_activities($inprogress, 4);
$schedule = thsti_ui::upcoming_events($courses, 30, 3);
$recentdiscussions = thsti_ui::recent_discussions(thsti_ui::discussion_forums($courses), 3);

// ---------------------------------------------------------------------------
// Template data
// ---------------------------------------------------------------------------

$u = fn(string $path, array $params = []) => s((new moodle_url($path, $params))->out(false));

// Donut geometry (r = 72, circumference used by the JS too).
$ringr = 72;
$ringc = 2 * M_PI * $ringr;

// Line chart geometry.
$chartw = 300;
$charth = 110;
$maxpts = max(10, max($thisweek), max($lastweek));
$points = function(array $series) use ($chartw, $charth, $maxpts, $days) {
    $out = [];
    foreach ($series as $i => $v) {
        $x = round($i * $chartw / ($days - 1), 1);
        $y = round($charth - 6 - ($v / $maxpts) * ($charth - 16), 1);
        $out[] = "$x,$y";
    }
    return implode(' ', $out);
};

$fmtpct = function(float $p): string {
    $whole = floor($p);
    $dec = str_pad((string)round(($p - $whole) * 100), 2, '0', STR_PAD_LEFT);
    return (int)$whole . '<small>.' . substr($dec, 0, 2) . '</small>';
};

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="<?php echo s(current_language()); ?>">
<head>
<?php echo thsti_ui::head('Dashboard'); ?>
<style>
/* Layout */
.grid { display: grid; grid-template-columns: minmax(0, 1fr) 380px; gap: 18px; align-items: start; }
.col { display: flex; flex-direction: column; gap: 0; }
.right { gap: 14px; }
.section { padding: 4px 0 16px; border-bottom: 1px solid #D1D5DB; margin-bottom: 14px; }
.section:last-child { border-bottom: 0; }
.sec-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
.sec-head h2 { font-size: 17px; font-weight: 700; color: var(--navy); }
.see-all { font-size: 13px; font-weight: 700; color: var(--navy); }
.see-all:hover { text-decoration: underline; }

/* Course cards */
.cards { display: grid; gap: 10px; }
.cards.two { grid-template-columns: repeat(2, 1fr); }
.cards.three { grid-template-columns: repeat(3, 1fr); }
.ccard { display: flex; flex-direction: column; background: #fff; border-radius: 8px; overflow: hidden; border: 1px solid var(--line);
    transition: transform .2s, box-shadow .2s; }
.ccard:hover { transform: translateY(-3px); box-shadow: 0 10px 24px rgba(16,42,92,.12); }
.ccard-img { display: block; aspect-ratio: 16 / 7; background: linear-gradient(135deg, var(--navy), #1B3A73); overflow: hidden; }
.cards.two .ccard-img { aspect-ratio: 16 / 8.4; }
.ccard-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
.ccard-body { padding: 12px 10px 10px; display: flex; flex-direction: column; gap: 8px; flex: 1; }
.ccard-title { font-size: 15px; font-weight: 600; color: var(--ink); line-height: 1.35; display: -webkit-box;
    -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.cards.two .ccard-title { font-size: 15px; min-height: 2.7em; }
.ccard-meta { font-size: 12.5px; color: var(--muted); font-weight: 600; }

/* Badges */
.badges { display: grid; grid-template-columns: repeat(5, 1fr); gap: 6px; }
.badge { background: #fff; border: 1px solid var(--line); border-radius: 6px; padding: 12px 6px 10px; text-align: center;
    display: flex; flex-direction: column; align-items: center; gap: 4px; }
.badge-img { width: 74px; height: 74px; border-radius: 50%; display: flex; align-items: center; justify-content: center;
    background: radial-gradient(circle at 35% 30%, #fff, #E5E7EB 70%); box-shadow: inset 0 0 0 4px #F3F4F6, 0 2px 6px rgba(0,0,0,.12); overflow: hidden; }
.badge-img img { width: 100%; height: 100%; object-fit: cover; }
.badge .bn { font-size: 13px; font-weight: 600; margin-top: 6px; line-height: 1.2; }
.badge .bs { font-size: 11px; color: var(--muted); }
.badge.lock .badge-img { background: #fff; box-shadow: inset 0 0 0 3px #111827, inset 0 0 0 7px #fff, inset 0 0 0 8px #9CA3AF, 0 2px 6px rgba(0,0,0,.12); }

/* Quick insights */
.insights { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-top: 14px; }
.ins { border-radius: 6px; color: #fff; text-align: center; padding: 14px 6px 12px; display: flex; flex-direction: column; align-items: center; gap: 5px; }
.ins .ic { width: 38px; height: 38px; border-radius: 50%; background: rgba(255,255,255,.22); display: flex; align-items: center; justify-content: center; }
.ins .v { font-size: 22px; font-weight: 800; line-height: 1.1; }
.ins .l { font-size: 12px; line-height: 1.25; }
.ins.c1 { background: #0F2652; } .ins.c2 { background: #B5651D; } .ins.c3 { background: #16A34A; } .ins.c4 { background: #0B6FB8; }

/* Progress donut */
.prog-head { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
.prog-head select { border: 1px solid var(--line); background: var(--soft); border-radius: 6px; padding: 7px 8px; font: inherit;
    font-size: 13px; color: var(--muted); max-width: 180px; }
.donut { position: relative; width: 230px; height: 230px; margin: 22px auto 8px; }
.donut svg { width: 100%; height: 100%; transform: rotate(-90deg); }
.donut-txt { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; }
.donut-txt .p { font-size: 36px; font-weight: 800; color: #16A34A; }
.donut-txt .p small { font-size: 18px; }
.donut-txt .c { font-size: 13px; color: var(--muted); line-height: 1.3; margin-top: 2px; }

/* Points chart */
.pts-head { display: flex; justify-content: space-between; align-items: center; }
.btn-yellow { background: var(--yellow); color: var(--ink); font-weight: 700; font-size: 13px; padding: 9px 14px; border-radius: 6px;
    display: inline-flex; align-items: center; gap: 6px; }
.btn-yellow:hover { background: #F2B807; }
.pts-row { display: flex; align-items: baseline; gap: 10px; margin: 16px 0 10px; flex-wrap: wrap; }
.pts-row .big { font-size: 22px; font-weight: 800; }
.pts-row .delta { font-size: 12px; color: #16A34A; font-weight: 600; }
.pts-row .delta.down { color: #DC2626; }
.pts-row .range { margin-left: auto; font-size: 12px; color: var(--body); }
.chart svg { width: 100%; height: auto; display: block; }
.chart .lbls { display: flex; justify-content: space-between; font-size: 12px; color: var(--muted); margin-top: 4px; }
.legend { display: flex; gap: 18px; font-size: 12px; color: var(--muted); margin-top: 12px; }
.legend i { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-right: 5px; }

/* Announcements */
.ann-asof { font-size: 12px; color: var(--muted); margin: 2px 0 12px; }
.ann { padding: 6px 0 10px; }
.ann .d { font-size: 15px; font-weight: 700; }
.ann .t { display: block; font-size: 13.5px; color: var(--muted); line-height: 1.55; margin-top: 3px; }
.ann a.t:hover { color: var(--navy); }

/* Up next */
.next-list { display: flex; flex-direction: column; gap: 8px; }
.next-item { display: flex; align-items: center; gap: 14px; background: #fff; border: 1px solid var(--line); border-radius: 8px; padding: 12px 14px; }
.next-item:hover { border-color: var(--navy); box-shadow: 0 6px 16px rgba(16,42,92,.08); }
.next-item img { width: 28px; height: 28px; flex: 0 0 28px; }
.next-item .nt { flex: 1; min-width: 0; }
.next-item .nn { font-size: 15px; font-weight: 700; color: var(--ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.next-item .nc { font-size: 13px; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.next-item .go { background: var(--navy); color: #fff; font-size: 13px; font-weight: 700; padding: 8px 14px; border-radius: 6px; white-space: nowrap; }
.next-item.first { border-left: 4px solid var(--yellow); }

/* Small lists in side panels */
.mini { display: flex; flex-direction: column; margin-top: 10px; }
.mini a, .mini div.it { display: block; padding: 10px 0; border-bottom: 1px solid var(--soft); }
.mini a:last-child, .mini div.it:last-child { border-bottom: 0; }
.mini .mt { font-size: 14.5px; font-weight: 700; color: var(--ink); line-height: 1.35; }
.mini .ms { font-size: 12.5px; color: var(--muted); margin-top: 2px; }
.mini a:hover .mt { color: var(--navy); text-decoration: underline; }
.panel-head { display: flex; justify-content: space-between; align-items: center; }
.panel-head .see-all { font-size: 13px; }
.mini-empty { font-size: 14px; color: var(--muted); margin-top: 10px; }

@media (max-width: 1200px) {
    .grid { grid-template-columns: 1fr; }
    .right { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
}
@media (max-width: 860px) {
    .cards.three { grid-template-columns: repeat(2, 1fr); }
    .badges { grid-template-columns: repeat(3, 1fr); }
    .right { grid-template-columns: 1fr; }
}
@media (max-width: 520px) {
    .cards.two, .cards.three { grid-template-columns: 1fr; }
    .badges { grid-template-columns: repeat(2, 1fr); }
}
</style>
</head>
<body>

<?php echo thsti_ui::sidebar('dashboard'); ?>

<main class="main">
    <?php echo thsti_ui::topbar(); ?>

    <div class="grid">
        <!-- LEFT -->
        <div class="col">
            <?php if ($pending) : ?>
            <section class="section">
                <div class="sec-head"><h2>Up Next: Pending Activities</h2><a class="see-all" href="<?php echo $u('/my/schedule.php'); ?>">See All</a></div>
                <div class="next-list">
                    <?php foreach ($pending as $i => $pa) : ?>
                        <a class="next-item<?php echo $i === 0 ? ' first' : ''; ?>" href="<?php echo s($pa->url); ?>">
                            <img src="<?php echo s($pa->iconurl); ?>" alt="">
                            <span class="nt"><span class="nn" style="display:block"><?php echo $pa->name; ?></span>
                                <span class="nc" style="display:block"><?php echo $pa->coursename; ?><?php echo $pa->expected ? ' &middot; complete by ' . userdate($pa->expected, get_string('strftimedatefullshort', 'langconfig')) : ''; ?></span></span>
                            <span class="go"><?php echo $i === 0 ? 'Continue' : 'Open'; ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <section class="section">
                <div class="sec-head"><h2>Courses in Progress</h2><a class="see-all" href="<?php echo $u('/my/courses.php'); ?>">See All</a></div>
                <div class="cards two">
                    <?php if (!$inprogress) {
                        echo thsti_sd_empty('No courses in progress.', 'Browse courses', (new moodle_url('/course/index.php'))->out(false));
                    }
                    foreach (array_slice($inprogress, 0, 2) as $c) {
                        $meta = '';
                        if ($c->percent !== null) {
                            $p = round($c->percent);
                            $meta = '<span class="bar"><span data-w="' . $p . '"></span></span><span class="ccard-meta">' . $p . '% completed</span>';
                        } else {
                            $meta = '<span class="ccard-meta">Enrolled</span>';
                        }
                        echo thsti_sd_card($c, $meta);
                    } ?>
                </div>
            </section>

            <section class="section">
                <div class="sec-head"><h2>Badges</h2><a class="see-all" href="<?php echo $u('/badges/mybadges.php'); ?>">See All</a></div>
                <div class="badges">
                    <?php foreach ($badges as $b) : ?>
                        <a class="badge" href="<?php echo s($b->url); ?>">
                            <span class="badge-img"><img src="<?php echo s($b->img); ?>" alt=""></span>
                            <span class="bn"><?php echo $b->name; ?></span>
                            <span class="bs"><?php echo $b->subtitle; ?></span>
                        </a>
                    <?php endforeach; ?>
                    <div class="badge lock">
                        <span class="badge-img"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#111827" stroke-width="2"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg></span>
                        <span class="bn">Unlock more</span>
                        <span class="bs"><?php echo $badges ? 'by completing courses' : 'Complete courses to earn badges'; ?></span>
                    </div>
                </div>
            </section>

            <section class="section">
                <div class="sec-head"><h2>Completed Courses</h2><a class="see-all" href="<?php echo $u('/my/courses.php'); ?>">See All</a></div>
                <div class="cards three">
                    <?php if (!$completed) {
                        echo thsti_sd_empty('You have not completed any course yet.');
                    }
                    foreach (array_slice($completed, 0, 3) as $c) {
                        echo thsti_sd_card($c);
                    } ?>
                </div>
            </section>


            <section class="section">
                <div class="sec-head"><h2>Upcoming Courses</h2><a class="see-all" href="<?php echo $u('/course/index.php'); ?>">See All</a></div>
                <div class="cards two">
                    <?php if (!$upcoming) {
                        echo thsti_sd_empty('No upcoming courses right now.');
                    }
                    foreach ($upcoming as $c) {
                        $meta = $upcominglabel === 'starts'
                            ? '<span class="ccard-meta">Starts ' . userdate($c->startdate, get_string('strftimedatefullshort', 'langconfig')) . '</span>'
                            : '<span class="ccard-meta">New course</span>';
                        echo thsti_sd_card($c, $meta);
                    } ?>
                </div>
            </section>
        </div>

        <!-- RIGHT -->
        <div class="col right">
            <div class="panel">
                <h2>Quick Insights</h2>
                <div class="insights">
                    <div class="ins c1"><span class="ic"><svg width="19" height="19" viewBox="0 0 24 24" fill="#fff"><path d="M6 2h12v2l-5 8 5 8v2H6v-2l5-8-5-8V2z"/></svg></span><span class="v"><?php echo $hours; ?></span><span class="l">Hours Spent<br>on Courses</span></div>
                    <div class="ins c2"><span class="ic"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg></span><span class="v"><?php echo str_pad((string)count($inprogress), 2, '0', STR_PAD_LEFT); ?></span><span class="l">Courses<br>in Progress</span></div>
                    <div class="ins c3"><span class="ic"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3"><polyline points="5 12 10 17 19 7"/></svg></span><span class="v"><?php echo str_pad((string)count($completed), 2, '0', STR_PAD_LEFT); ?></span><span class="l">Courses<br>Completed</span></div>
                    <div class="ins c4"><span class="ic"><svg width="19" height="19" viewBox="0 0 24 24" fill="#fff"><path d="M12 2l2.9 6.9 7.1.6-5.4 4.7 1.6 7.3L12 17.8 5.8 21.5l1.6-7.3L2 9.5l7.1-.6L12 2z"/></svg></span><span class="v"><?php echo str_pad((string)$certificates, 2, '0', STR_PAD_LEFT); ?></span><span class="l">Certificates<br>Earned</span></div>
                </div>
            </div>

            <div class="panel">
                <div class="prog-head">
                    <h2>Progress</h2>
                    <select id="progressSelect" aria-label="Choose course">
                        <option value="-1">All Enrolled Courses</option>
                        <?php foreach ($progressdata as $i => $pd) : ?>
                            <option value="<?php echo $i; ?>"><?php echo s($pd['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="donut">
                    <svg viewBox="0 0 170 170" aria-hidden="true">
                        <defs><linearGradient id="dg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#7AC943"/><stop offset="1" stop-color="#2E7D9A"/></linearGradient></defs>
                        <circle cx="85" cy="85" r="<?php echo $ringr; ?>" fill="none" stroke="#EEF0F3" stroke-width="14"/>
                        <circle id="donutArc" cx="85" cy="85" r="<?php echo $ringr; ?>" fill="none" stroke="url(#dg)" stroke-width="14" stroke-linecap="round"
                            stroke-dasharray="0 <?php echo round($ringc, 2); ?>" style="transition: stroke-dasharray .8s ease"/>
                    </svg>
                    <div class="donut-txt">
                        <div class="p" id="donutPct"><?php echo $fmtpct($overallpercent); ?> %</div>
                        <div class="c" id="donutCap">of all enrolled<br>courses completed</div>
                    </div>
                </div>
            </div>

            <div class="panel">
                <div class="pts-head">
                    <h2>Learning Pts Earned</h2>
                    <a class="btn-yellow" href="<?php echo $u('/my/courses.php'); ?>">My Courses <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg></a>
                </div>
                <div class="pts-row">
                    <span class="big"><?php echo number_format($totalpoints); ?> pts</span>
                    <span class="delta<?php echo $delta < 0 ? ' down' : ''; ?>"><?php echo $delta < 0 ? '&darr;' : '&uarr;'; ?> <?php echo abs($delta); ?>% <span style="color:var(--muted);font-weight:500">vs last week</span></span>
                    <span class="range">From <?php echo s($rangelabel); ?></span>
                </div>
                <div class="chart">
                    <svg viewBox="0 0 <?php echo $chartw; ?> <?php echo $charth; ?>" preserveAspectRatio="none" style="height:150px" aria-label="Points per day, last 6 days compared with last week">
                        <?php for ($g = 1; $g <= 3; $g++) : $gy = round($g * $charth / 4); ?>
                            <line x1="0" y1="<?php echo $gy; ?>" x2="<?php echo $chartw; ?>" y2="<?php echo $gy; ?>" stroke="#E5E7EB" stroke-dasharray="3 3"/>
                        <?php endfor; ?>
                        <line x1="0" y1="<?php echo $charth - 1; ?>" x2="<?php echo $chartw; ?>" y2="<?php echo $charth - 1; ?>" stroke="#D1D5DB"/>
                        <polyline points="<?php echo $points($lastweek); ?>" fill="none" stroke="#3E7FA0" stroke-width="2.5" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
                        <polyline points="<?php echo $points($thisweek); ?>" fill="none" stroke="#7AC943" stroke-width="2.5" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
                    </svg>
                    <div class="lbls"><?php foreach ($labels as $l) { echo '<span>' . s($l) . '</span>'; } ?></div>
                </div>
                <div class="legend"><span><i style="background:#7AC943"></i>Last 6 days</span><span><i style="background:#3E7FA0"></i>Last Week</span></div>
            </div>

            <div class="panel">
                <h2>Latest Announcements</h2>
                <div class="ann-asof">As of <?php echo userdate($now, get_string('strftimedate', 'langconfig')); ?></div>
                <?php if (!$announcements) : ?>
                    <div class="ann"><div class="t">No announcements yet.</div></div>
                <?php endif; ?>
                <?php foreach ($announcements as $a) :
                    $ctx = context_course::instance($a->course);
                    $text = shorten_text(html_to_text(format_text($a->message, $a->messageformat, ['context' => $ctx]), 0, false), 110);
                    $discussionurl = $u('/mod/forum/discuss.php', ['d' => $DB->get_field('forum_posts', 'discussion', ['id' => $a->id])]);
                    ?>
                    <div class="ann">
                        <div class="d"><?php echo userdate($a->timemodified, '%d %b, %Y'); ?></div>
                        <a class="t" href="<?php echo $discussionurl; ?>"><strong><?php echo format_string($a->subject); ?></strong> &mdash; <?php echo s($text); ?></a>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="panel">
                <div class="panel-head"><h2>Upcoming Schedule</h2><a class="see-all" href="<?php echo $u('/my/schedule.php'); ?>">See All</a></div>
                <?php if (!$schedule) : ?>
                    <div class="mini-empty">Nothing scheduled in the next 30 days.</div>
                <?php else : ?>
                    <div class="mini">
                        <?php foreach ($schedule as $ev) : ?>
                            <a href="<?php echo s($ev->url); ?>"><div class="mt"><?php echo $ev->name; ?></div>
                                <div class="ms"><?php echo userdate($ev->timestart, get_string('strftimedaydatetime', 'langconfig')); ?><?php echo $ev->coursename ? ' &middot; ' . $ev->coursename : ''; ?></div></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="panel">
                <div class="panel-head"><h2>Recent Discussions</h2><a class="see-all" href="<?php echo $u('/my/forum.php'); ?>">Open Forum</a></div>
                <?php if (!$recentdiscussions) : ?>
                    <div class="mini-empty">No discussions yet. <a href="<?php echo $u('/my/forum.php'); ?>" style="color:var(--navy);font-weight:700;text-decoration:underline">Ask the first question</a></div>
                <?php else : ?>
                    <div class="mini">
                        <?php foreach ($recentdiscussions as $d) : ?>
                            <a href="<?php echo s($d->url); ?>"><div class="mt"><?php echo $d->subject; ?></div>
                                <div class="ms"><?php echo s($d->author); ?> &middot; <?php echo $d->replies; ?> repl<?php echo $d->replies == 1 ? 'y' : 'ies'; ?> &middot; <?php echo userdate($d->timemodified, '%d %b'); ?></div></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>

<script>
(function() {
    // Donut.
    var C = <?php echo json_encode(round($ringc, 3)); ?>;
    var overall = <?php echo json_encode($overallpercent); ?>;
    var perCourse = <?php echo json_encode($progressdata); ?>;
    var arc = document.getElementById('donutArc');
    var pct = document.getElementById('donutPct');
    var cap = document.getElementById('donutCap');
    function fmt(p) {
        var whole = Math.floor(p), dec = Math.round((p - whole) * 100);
        if (dec === 100) { whole++; dec = 0; }
        return whole + '<small>.' + String(dec).padStart(2, '0') + '</small> %';
    }
    function setDonut(p, caption) {
        arc.setAttribute('stroke-dasharray', (C * Math.min(p, 100) / 100).toFixed(2) + ' ' + C);
        arc.style.opacity = p > 0 ? 1 : 0;
        pct.innerHTML = fmt(p);
        cap.innerHTML = caption;
    }
    requestAnimationFrame(function() { setDonut(overall, 'of all enrolled<br>courses completed'); });
    document.getElementById('progressSelect').addEventListener('change', function() {
        var i = parseInt(this.value, 10);
        if (i < 0) { setDonut(overall, 'of all enrolled<br>courses completed'); }
        else { setDonut(perCourse[i].pct, 'of this course<br>completed'); }
    });

})();
</script>
<?php echo thsti_ui::script(); ?>
</body>
</html>
