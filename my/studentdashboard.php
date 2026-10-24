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
 * enrolments, activity/course completion, certificates, logs, calendar, forums.
 *
 * @package   core_my
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../config.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/enrollib.php');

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
// Certificates
// ---------------------------------------------------------------------------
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
// Upcoming schedule and recent subject discussions
// ---------------------------------------------------------------------------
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
$calendarurl = $u('/calendar/view.php', ['view' => 'month']);
?>
<!DOCTYPE html>
<html lang="<?php echo s(current_language()); ?>">
<head>
<?php echo thsti_ui::head('Dashboard'); ?>
<style>
/* Structure (cards on a light page, KPI row, main column + 372px side column). */
.card { background: #fff; border-radius: 16px; padding: 22px; box-shadow: 0 1px 3px rgba(16,24,40,.06), 0 1px 2px rgba(16,24,40,.04); }
.card-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 18px; }
.card-title { font-size: 17px; font-weight: 700; color: var(--navy); }
.link { font-size: 13px; font-weight: 700; color: var(--navy); }
.link:hover { text-decoration: underline; }
.subtle { font-size: 13px; color: var(--muted); }

.kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 20px; }
.kpi { border-radius: 16px; padding: 18px; display: flex; align-items: center; gap: 14px; color: #fff; }
.kpi .ic { width: 48px; height: 48px; flex: 0 0 48px; border-radius: 12px; background: rgba(255,255,255,.2); display: flex; align-items: center; justify-content: center; }
.kpi .val { font-size: 27px; font-weight: 800; line-height: 1.05; }
.kpi .lbl { font-size: 13px; opacity: .95; line-height: 1.35; margin-top: 3px; }
.kpi.c1 { background: #0F2652; } .kpi.c2 { background: #B5651D; } .kpi.c3 { background: #16A34A; } .kpi.c4 { background: #0B6FB8; }

.grid { display: grid; grid-template-columns: minmax(0, 1fr) 372px; gap: 20px; align-items: start; }
.col { display: flex; flex-direction: column; gap: 20px; }

/* Course cards */
.courses { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; }
.ccard { border: 1px solid var(--line); border-radius: 14px; overflow: hidden; background: #fff; display: flex; flex-direction: column;
    transition: transform .22s cubic-bezier(.4,0,.2,1), box-shadow .22s, border-color .22s; }
.ccard:hover { transform: translateY(-4px); box-shadow: 0 12px 28px rgba(16,24,40,.12); border-color: transparent; }
.ccard-img { display: block; height: 140px; background: linear-gradient(135deg, var(--navy), #1B3A73); overflow: hidden; }
.ccard-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
.ccard-body { padding: 14px; display: flex; flex-direction: column; gap: 9px; flex: 1; }
.ccard-title { font-size: 15px; font-weight: 700; color: var(--ink); line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2;
    -webkit-box-orient: vertical; overflow: hidden; min-height: 42px; }
.ccard-meta { font-size: 12.5px; color: var(--muted); font-weight: 600; }
.ccard .bar { margin-top: auto; height: 7px; }
.tag { align-self: flex-start; font-size: 11px; font-weight: 700; letter-spacing: .4px; text-transform: uppercase; padding: 4px 9px; border-radius: 6px; }
.tag.new { background: #E3F2FD; color: #1565C0; }
.tag.open { background: #E8F5E9; color: #2E7D32; }
.tag.muted { background: #F1F4F7; color: #4B5563; }

/* Progress donut */
.prog-select { border: 1px solid var(--line); background: var(--soft); border-radius: 8px; padding: 7px 8px; font: inherit; font-size: 13px; color: var(--body); max-width: 190px; }
.donut { position: relative; width: 200px; height: 200px; margin: 4px auto 6px; }
.donut svg { width: 100%; height: 100%; transform: rotate(-90deg); }
.donut-txt { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; }
.donut-txt .p { font-size: 34px; font-weight: 800; color: #16A34A; letter-spacing: -.4px; }
.donut-txt .p small { font-size: 17px; }
.donut-txt .c { font-size: 13px; color: var(--muted); line-height: 1.3; margin-top: 2px; }

/* Learning points */
.big { font-size: 30px; font-weight: 800; letter-spacing: -.5px; }
.delta { display: inline-flex; align-items: center; gap: 4px; font-size: 13px; font-weight: 700; color: #16A34A; margin-top: 2px; }
.delta.down { color: #DC2626; }
.chart { margin-top: 14px; }
.chart svg { width: 100%; height: 140px; display: block; }
.chart .lbls { display: flex; justify-content: space-between; font-size: 12px; color: var(--muted); margin-top: 4px; }
.legend { display: flex; gap: 18px; font-size: 12.5px; color: var(--muted); margin-top: 12px; }
.legend i { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-right: 5px; }
.btn-yellow { background: var(--yellow); color: var(--ink); font-weight: 700; font-size: 13px; padding: 8px 14px; border-radius: 8px; display: inline-flex; align-items: center; gap: 6px; }
.btn-yellow:hover { background: #F2B807; }

/* Lists in side cards */
.rows { display: flex; flex-direction: column; }
.row-item { display: block; padding: 12px 0; border-bottom: 1px solid #F1F4F7; }
.row-item:last-child { border-bottom: 0; }
.row-item .d { font-size: 12px; color: var(--muted); font-weight: 600; }
.row-item .t { font-size: 14.5px; font-weight: 600; color: var(--ink); margin-top: 2px; line-height: 1.45; }
a.row-item:hover .t { color: var(--navy); text-decoration: underline; }
.card .empty { border: 0; background: transparent; padding: 24px 10px; }

@media (max-width: 1280px) { .grid { grid-template-columns: 1fr; } .courses { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 1100px) { .kpis { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 820px) { .kpis, .courses { grid-template-columns: 1fr; } }
</style>
</head>
<body>

<?php echo thsti_ui::sidebar('dashboard'); ?>

<main class="main">
    <?php echo thsti_ui::topbar(); ?>

    <!-- KPIs (Quick Insights) -->
    <div class="kpis">
        <div class="kpi c1"><div class="ic"><svg width="23" height="23" viewBox="0 0 24 24" fill="#fff"><path d="M6 2h12v2l-5 8 5 8v2H6v-2l5-8-5-8V2z"/></svg></div>
            <div><div class="val"><?php echo $hours; ?></div><div class="lbl">Hours Spent<br>on Courses</div></div></div>
        <div class="kpi c2"><div class="ic"><svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg></div>
            <div><div class="val"><?php echo str_pad((string)count($inprogress), 2, '0', STR_PAD_LEFT); ?></div><div class="lbl">Courses<br>in Progress</div></div></div>
        <div class="kpi c3"><div class="ic"><svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3"><polyline points="5 12 10 17 19 7"/></svg></div>
            <div><div class="val"><?php echo str_pad((string)count($completed), 2, '0', STR_PAD_LEFT); ?></div><div class="lbl">Courses<br>Completed</div></div></div>
        <div class="kpi c4"><div class="ic"><svg width="23" height="23" viewBox="0 0 24 24" fill="#fff"><path d="M12 2l2.9 6.9 7.1.6-5.4 4.7 1.6 7.3L12 17.8 5.8 21.5l1.6-7.3L2 9.5l7.1-.6L12 2z"/></svg></div>
            <div><div class="val"><?php echo str_pad((string)$certificates, 2, '0', STR_PAD_LEFT); ?></div><div class="lbl">Certificates<br>Earned</div></div></div>
    </div>

    <div class="grid">
        <!-- LEFT -->
        <div class="col">
            <div class="card">
                <div class="card-head"><div class="card-title">Courses in Progress</div><a class="link" href="<?php echo $u('/my/courses.php'); ?>">See All</a></div>
                <div class="courses">
                    <?php if (!$inprogress) {
                        echo thsti_sd_empty('No courses in progress.', 'Browse courses', (new moodle_url('/course/index.php'))->out(false));
                    }
                    foreach (array_slice($inprogress, 0, 3) as $c) {
                        if ($c->percent !== null) {
                            $p = round($c->percent);
                            $meta = '<span class="bar"><span data-w="' . $p . '"></span></span><span class="ccard-meta">' . $p . '% completed</span>';
                        } else {
                            $meta = '<span class="tag muted">Enrolled</span>';
                        }
                        echo thsti_sd_card($c, $meta);
                    } ?>
                </div>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">Completed Courses</div><a class="link" href="<?php echo $u('/my/courses.php'); ?>">See All</a></div>
                <div class="courses">
                    <?php if (!$completed) {
                        echo thsti_sd_empty('You have not completed any course yet.');
                    }
                    foreach (array_slice($completed, 0, 3) as $c) {
                        echo thsti_sd_card($c, '<span class="tag open">&#10003; Completed</span>');
                    } ?>
                </div>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">Upcoming Courses</div><a class="link" href="<?php echo $u('/course/index.php'); ?>">See All</a></div>
                <div class="courses">
                    <?php if (!$upcoming) {
                        echo thsti_sd_empty('No upcoming courses right now.');
                    }
                    foreach ($upcoming as $c) {
                        $meta = $upcominglabel === 'starts'
                            ? '<span class="tag new">Starts ' . userdate($c->startdate, get_string('strftimedatefullshort', 'langconfig')) . '</span>'
                            : '<span class="tag new">New course</span>';
                        echo thsti_sd_card($c, $meta);
                    } ?>
                </div>
            </div>
        </div>

        <!-- RIGHT -->
        <div class="col">
            <div class="card">
                <div class="card-head">
                    <div class="card-title">Progress</div>
                    <select class="prog-select" id="progressSelect" aria-label="Choose course">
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

            <div class="card">
                <div class="card-head"><div class="card-title">Learning Pts Earned</div>
                    <a class="btn-yellow" href="<?php echo $u('/my/courses.php'); ?>">My Courses <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg></a></div>
                <div class="big"><?php echo number_format($totalpoints); ?> <span style="font-size:16px;font-weight:700;color:var(--muted)">pts</span></div>
                <div class="delta<?php echo $delta < 0 ? ' down' : ''; ?>"><?php echo $delta < 0 ? '&darr;' : '&uarr;'; ?> <?php echo abs($delta); ?>% <span style="color:var(--muted);font-weight:500">vs last week</span></div>
                <div class="subtle" style="margin-top:6px">From <?php echo s($rangelabel); ?></div>
                <div class="chart">
                    <svg viewBox="0 0 <?php echo $chartw; ?> <?php echo $charth; ?>" preserveAspectRatio="none" aria-label="Points per day, last 6 days compared with last week">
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

            <div class="card">
                <div class="card-head"><div class="card-title">Upcoming Schedule</div><a class="link" href="<?php echo $calendarurl; ?>">Calendar</a></div>
                <?php if (!$schedule) : ?>
                    <div class="empty">Nothing scheduled in the next 30 days.</div>
                <?php else : ?>
                    <div class="rows">
                        <?php foreach ($schedule as $ev) : ?>
                            <a class="row-item" href="<?php echo s($ev->url); ?>">
                                <div class="d"><?php echo userdate($ev->timestart, get_string('strftimedaydatetime', 'langconfig')); ?></div>
                                <div class="t"><?php echo $ev->name; ?><?php echo $ev->coursename ? ' <span class="subtle">&middot; ' . $ev->coursename . '</span>' : ''; ?></div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">Latest Announcements</div><span class="subtle">As of <?php echo userdate($now, get_string('strftimedate', 'langconfig')); ?></span></div>
                <?php if (!$announcements) : ?>
                    <div class="empty">No announcements yet.</div>
                <?php else : ?>
                    <div class="rows">
                        <?php foreach ($announcements as $a) :
                            $ctx = context_course::instance($a->course);
                            $text = shorten_text(html_to_text(format_text($a->message, $a->messageformat, ['context' => $ctx]), 0, false), 110);
                            $discussionurl = $u('/mod/forum/discuss.php', ['d' => $DB->get_field('forum_posts', 'discussion', ['id' => $a->id])]);
                            ?>
                            <a class="row-item" href="<?php echo $discussionurl; ?>">
                                <div class="d"><?php echo userdate($a->timemodified, '%d %b, %Y'); ?></div>
                                <div class="t"><strong><?php echo format_string($a->subject); ?></strong> &mdash; <?php echo s($text); ?></div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">Recent Discussions</div><a class="link" href="<?php echo $u('/my/forum.php'); ?>">Open Forum</a></div>
                <?php if (!$recentdiscussions) : ?>
                    <div class="empty">No discussions yet. <a href="<?php echo $u('/my/forum.php'); ?>">Ask the first question</a></div>
                <?php else : ?>
                    <div class="rows">
                        <?php foreach ($recentdiscussions as $d) : ?>
                            <a class="row-item" href="<?php echo s($d->url); ?>">
                                <div class="d"><?php echo s($d->author); ?> &middot; <?php echo $d->replies; ?> repl<?php echo $d->replies == 1 ? 'y' : 'ies'; ?> &middot; <?php echo userdate($d->timemodified, '%d %b'); ?></div>
                                <div class="t"><?php echo $d->subject; ?></div>
                            </a>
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
