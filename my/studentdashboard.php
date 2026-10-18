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
$assets = $CFG->wwwroot . '/theme/lambda2/pix/assets';

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/** Course card image: the course's own image, else one of the theme's stock images. */
function thsti_sd_course_image(stdClass $course): string {
    global $CFG;
    static $fallback = 0;
    $context = context_course::instance($course->id);
    $files = get_file_storage()->get_area_files($context->id, 'course', 'overviewfiles', 0, 'sortorder', false);
    foreach ($files as $file) {
        if ($file->is_valid_image()) {
            return moodle_url::make_pluginfile_url($file->get_contextid(), $file->get_component(),
                $file->get_filearea(), null, $file->get_filepath(), $file->get_filename())->out(false);
        }
    }
    $fallback = $fallback % 3 + 1;
    return $CFG->wwwroot . '/theme/lambda2/pix/assets/course-' . $fallback . '.jpg';
}

/** Course card markup. $meta is optional pre-escaped HTML under the title. */
function thsti_sd_card(stdClass $course, string $meta = '', string $class = ''): string {
    $url = (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false);
    $name = format_string($course->fullname, true, ['context' => context_course::instance($course->id)]);
    return '<a class="ccard ' . $class . '" href="' . s($url) . '">'
         . '<span class="ccard-img"><img src="' . s(thsti_sd_course_image($course)) . '" alt="" loading="lazy"></span>'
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

// Recently viewed: last accessed courses (any visible course the user opened).
$recent = [];
if ($lastaccess) {
    $recentids = array_slice(array_keys($lastaccess), 0, 6);
    foreach ($DB->get_records_list('course', 'id', $recentids) as $c) {
        if ($c->id != SITEID && ($c->visible || has_capability('moodle/course:viewhiddencourses', context_course::instance($c->id)))) {
            $c->lastaccess = $lastaccess[$c->id];
            $recent[$c->id] = $c;
        }
    }
    uasort($recent, fn($a, $b) => $b->lastaccess <=> $a->lastaccess);
    $recent = array_slice($recent, 0, 3, true);
}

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

$unread = $DB->count_records_select('notifications', 'useridto = :uid AND timeread IS NULL', ['uid' => $userid]);

// ---------------------------------------------------------------------------
// Template data
// ---------------------------------------------------------------------------
$fullname = fullname($USER);
$userpic = (new user_picture($USER))->get_url($PAGE)->out(false);
$searchcourses = array_values(array_map(fn($c) => [
    'name' => format_string($c->fullname),
    'url' => (new moodle_url('/course/view.php', ['id' => $c->id]))->out(false),
], $courses));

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
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard | BRIC-THSTI LMS</title>
<link rel="icon" href="<?php echo s($OUTPUT->favicon()->out(false)); ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root {
    --navy: #102A5C;
    --ink: #111827;
    --body: #374151;
    --muted: #6B7280;
    --line: #E5E7EB;
    --page: #F3F4F6;
    --soft: #F5F6F8;
    --yellow: #FFC72C;
    --green: #7AC943;
    --teal: #2E7D9A;
    --radius: 10px;
}
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Manrope', 'Segoe UI', Tahoma, sans-serif; background: var(--page); color: var(--ink); font-size: 14px; }
a { color: inherit; text-decoration: none; }
img { max-width: 100%; }

/* Sidebar */
.sidebar { position: fixed; inset: 0 auto 0 0; width: 220px; background: #fff; border-right: 1px solid var(--line);
    padding: 26px 20px; overflow-y: auto; z-index: 50; transition: transform .25s ease; }
.brand { display: flex; align-items: center; gap: 6px; margin-bottom: 44px; }
.brand img { height: 26px; width: auto; }
.menu-label { font-size: 10px; letter-spacing: .6px; color: var(--muted); font-weight: 600; margin: 0 0 12px 4px; }
.menu a { display: flex; align-items: center; gap: 12px; padding: 9px 12px; border-radius: 8px; color: var(--body);
    font-size: 13px; font-weight: 500; margin-bottom: 6px; transition: background .2s; }
.menu a svg { width: 17px; height: 17px; flex: 0 0 17px; }
.menu a:hover { background: var(--soft); }
.menu a.active { background: var(--soft); color: var(--navy); font-weight: 700; box-shadow: inset 0 0 0 1px var(--line); }

/* Main + topbar */
.main { margin-left: 220px; padding: 18px 26px 40px; min-height: 100vh; }
.topbar { display: flex; align-items: center; gap: 18px; padding-bottom: 16px; margin-bottom: 18px; border-bottom: 1px solid #D1D5DB; }
.hamburger { display: none; background: none; border: 0; cursor: pointer; color: var(--ink); }
.search { position: relative; flex: 1; }
.search svg { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--ink); }
.search input { width: 100%; height: 40px; border: 0; border-radius: 999px; background: #fff; padding: 0 16px 0 40px;
    font: inherit; font-size: 13px; box-shadow: 0 1px 3px rgba(0,0,0,.05); outline: none; }
.search input:focus { box-shadow: 0 0 0 2px rgba(16,42,92,.2); }
.search-results { position: absolute; top: calc(100% + 6px); left: 0; right: 0; background: #fff; border-radius: 10px;
    box-shadow: 0 10px 30px rgba(0,0,0,.12); overflow: hidden; z-index: 60; display: none; }
.search-results a, .search-results div { display: block; padding: 10px 16px; font-size: 13px; border-bottom: 1px solid var(--soft); }
.search-results a:hover { background: var(--soft); }
.icon-btn { position: relative; display: inline-flex; color: var(--ink); background: none; border: 0; cursor: pointer; }
.icon-btn .dot { position: absolute; top: -2px; right: -2px; width: 8px; height: 8px; border-radius: 50%; background: #EF4444; border: 2px solid var(--page); }
.user { position: relative; }
.user-btn { display: flex; align-items: center; gap: 6px; background: none; border: 0; cursor: pointer; }
.user-btn img { width: 30px; height: 30px; border-radius: 50%; object-fit: cover; border: 1px solid var(--line); }
.user-menu { position: absolute; right: 0; top: calc(100% + 10px); width: 220px; background: #fff; border-radius: 8px;
    box-shadow: 0 10px 30px rgba(0,0,0,.14); padding: 16px; display: none; z-index: 60; }
.user-menu.open, .search-results.open { display: block; }
.user-menu .nm { font-weight: 700; font-size: 14px; }
.user-menu .em { font-size: 12px; color: var(--muted); margin-bottom: 12px; word-break: break-all; }
.user-menu hr { border: 0; border-top: 1px solid var(--line); margin: 10px 0; }
.user-menu a { display: block; font-size: 13px; color: var(--body); padding: 5px 0; }
.user-menu a:hover { color: var(--navy); }

/* Layout */
.grid { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 14px; align-items: start; }
.col { display: flex; flex-direction: column; gap: 0; }
.right { gap: 12px; }
.section { padding: 4px 0 16px; border-bottom: 1px solid #D1D5DB; margin-bottom: 14px; }
.section:last-child { border-bottom: 0; }
.sec-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
.sec-head h2 { font-size: 15px; font-weight: 700; }
.see-all { font-size: 11px; font-weight: 700; color: var(--navy); }
.see-all:hover { text-decoration: underline; }
.panel { background: #fff; border-radius: var(--radius); padding: 14px 14px 16px; border: 1px solid var(--line); }
.panel h2 { font-size: 15px; font-weight: 700; }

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
.ccard-title { font-size: 14px; font-weight: 500; color: var(--ink); line-height: 1.35; display: -webkit-box;
    -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.cards.two .ccard-title { font-size: 15px; min-height: 2.7em; }
.bar { height: 6px; background: #EEF0F3; border-radius: 4px; overflow: hidden; margin-top: auto; }
.bar span { display: block; height: 100%; width: 0; border-radius: 4px; background: linear-gradient(90deg, var(--teal), var(--green));
    transition: width .8s ease; }
.ccard-meta { font-size: 10px; color: var(--muted); }

/* Badges */
.badges { display: grid; grid-template-columns: repeat(5, 1fr); gap: 6px; }
.badge { background: #fff; border: 1px solid var(--line); border-radius: 6px; padding: 12px 6px 10px; text-align: center;
    display: flex; flex-direction: column; align-items: center; gap: 4px; }
.badge-img { width: 74px; height: 74px; border-radius: 50%; display: flex; align-items: center; justify-content: center;
    background: radial-gradient(circle at 35% 30%, #fff, #E5E7EB 70%); box-shadow: inset 0 0 0 4px #F3F4F6, 0 2px 6px rgba(0,0,0,.12); overflow: hidden; }
.badge-img img { width: 100%; height: 100%; object-fit: cover; }
.badge .bn { font-size: 13px; font-weight: 600; margin-top: 6px; line-height: 1.2; }
.badge .bs { font-size: 8.5px; color: var(--muted); }
.badge.lock .badge-img { background: #fff; box-shadow: inset 0 0 0 3px #111827, inset 0 0 0 7px #fff, inset 0 0 0 8px #9CA3AF, 0 2px 6px rgba(0,0,0,.12); }

/* Quick insights */
.insights { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; margin-top: 10px; }
.ins { border-radius: 4px; color: #fff; text-align: center; padding: 8px 4px 7px; display: flex; flex-direction: column; align-items: center; gap: 3px; }
.ins .ic { width: 28px; height: 28px; border-radius: 50%; background: rgba(255,255,255,.22); display: flex; align-items: center; justify-content: center; }
.ins .v { font-size: 15px; font-weight: 700; }
.ins .l { font-size: 8px; line-height: 1.15; }
.ins.c1 { background: #0F2652; } .ins.c2 { background: #B5651D; } .ins.c3 { background: #16A34A; } .ins.c4 { background: #0B6FB8; }

/* Progress donut */
.prog-head { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
.prog-head select { border: 1px solid var(--line); background: var(--soft); border-radius: 6px; padding: 7px 8px; font: inherit;
    font-size: 11.5px; color: var(--muted); max-width: 140px; }
.donut { position: relative; width: 170px; height: 170px; margin: 18px auto 4px; }
.donut svg { width: 100%; height: 100%; transform: rotate(-90deg); }
.donut-txt { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; }
.donut-txt .p { font-size: 27px; font-weight: 800; color: #16A34A; }
.donut-txt .p small { font-size: 14px; }
.donut-txt .c { font-size: 10px; color: var(--muted); line-height: 1.3; margin-top: 2px; }

/* Points chart */
.pts-head { display: flex; justify-content: space-between; align-items: center; }
.btn-yellow { background: var(--yellow); color: var(--ink); font-weight: 700; font-size: 11px; padding: 7px 12px; border-radius: 5px;
    display: inline-flex; align-items: center; gap: 6px; }
.btn-yellow:hover { background: #F2B807; }
.pts-row { display: flex; align-items: baseline; gap: 10px; margin: 12px 0 6px; flex-wrap: wrap; }
.pts-row .big { font-size: 15px; font-weight: 800; }
.pts-row .delta { font-size: 9px; color: #16A34A; font-weight: 600; }
.pts-row .delta.down { color: #DC2626; }
.pts-row .range { margin-left: auto; font-size: 10px; color: var(--body); }
.chart svg { width: 100%; height: auto; display: block; }
.chart .lbls { display: flex; justify-content: space-between; font-size: 9px; color: var(--muted); margin-top: 4px; }
.legend { display: flex; gap: 16px; font-size: 9px; color: var(--muted); margin-top: 10px; }
.legend i { display: inline-block; width: 7px; height: 7px; border-radius: 50%; margin-right: 5px; }

/* Announcements */
.ann-asof { font-size: 9px; color: var(--muted); margin: 2px 0 10px; }
.ann { padding: 6px 0 10px; }
.ann .d { font-size: 13px; font-weight: 600; }
.ann .t { font-size: 12px; color: var(--muted); line-height: 1.5; margin-top: 2px; }
.ann a.t:hover { color: var(--navy); }

.empty { background: #fff; border: 1px dashed #D1D5DB; border-radius: 8px; padding: 22px 14px; text-align: center; color: var(--muted); font-size: 12.5px; grid-column: 1 / -1; }
.empty a { color: var(--navy); font-weight: 700; text-decoration: underline; }

@media (max-width: 1200px) {
    .grid { grid-template-columns: 1fr; }
    .right { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
}
@media (max-width: 860px) {
    .sidebar { transform: translateX(-100%); box-shadow: 0 0 30px rgba(0,0,0,.15); }
    .sidebar.open { transform: none; }
    .main { margin-left: 0; padding: 14px 16px 30px; }
    .hamburger { display: inline-flex; }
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

<aside class="sidebar" id="sidebar">
    <a class="brand" href="<?php echo s($CFG->wwwroot); ?>/">
        <img src="<?php echo s($assets); ?>/bric.png" alt="BRIC">
        <img src="<?php echo s($assets); ?>/thsti.jpg" alt="THSTI">
    </a>
    <div class="menu-label">MENU</div>
    <nav class="menu">
        <a class="active" href="<?php echo $u('/my/studentdashboard.php'); ?>"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M4 3h16a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zm3 10v4h2v-4H7zm4-6v10h2V7h-2zm4 3v7h2v-7h-2z"/></svg>Dashboard</a>
        <a href="<?php echo $u('/my/courses.php'); ?>"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M6 2h12a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm2 5v2h8V7H8zm0 4v2h8v-2H8zm0 4v2h5v-2H8z"/></svg>Courses</a>
        <a href="<?php echo $u('/user/files.php'); ?>"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M3 5a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5z"/></svg>Documents</a>
        <a href="<?php echo $u('/message/output/popup/notifications.php'); ?>"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 1 1-4.47 18.95L2 22l1.07-5.4A10 10 0 0 1 12 2zm-4 9a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm4 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm4 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3z"/></svg>Alerts</a>
        <a href="<?php echo $u('/calendar/view.php', ['view' => 'month']); ?>"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M7 2h2v2h6V2h2v2h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2V2zm-2 8v10h14V10H5z"/></svg>Schedule</a>
        <a href="<?php echo $u('/user/preferences.php'); ?>"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M19.4 13a7.5 7.5 0 0 0 0-2l2.1-1.6-2-3.4-2.5 1a7.6 7.6 0 0 0-1.7-1L15 3h-4l-.4 2.9a7.6 7.6 0 0 0-1.7 1l-2.5-1-2 3.4L6.6 11a7.5 7.5 0 0 0 0 2l-2.1 1.6 2 3.4 2.5-1c.5.4 1.1.7 1.7 1L11 21h4l.4-2.9c.6-.3 1.2-.6 1.7-1l2.5 1 2-3.4L19.4 13zM13 15.5a3.5 3.5 0 1 1 0-7 3.5 3.5 0 0 1 0 7z"/></svg>Settings</a>
        <a href="<?php echo s($CFG->wwwroot); ?>/#faq"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M5 2h14a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm6 13v2h2v-2h-2zm1-9a3.5 3.5 0 0 0-3.5 3.5h2A1.5 1.5 0 1 1 12 11a1 1 0 0 0-1 1v2h2v-1.2A3.5 3.5 0 0 0 12 6z"/></svg>Help</a>
    </nav>
</aside>

<main class="main">
    <header class="topbar">
        <button class="hamburger" id="menuBtn" aria-label="Open menu"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
        <form class="search" action="<?php echo $u('/course/search.php'); ?>" method="get" role="search">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.2" y2="16.2"/></svg>
            <input type="search" name="search" id="courseSearch" placeholder="Search for Courses" autocomplete="off" aria-label="Search for courses">
            <div class="search-results" id="searchResults"></div>
        </form>
        <a class="icon-btn" href="<?php echo $u('/message/output/popup/notifications.php'); ?>" aria-label="Notifications">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="currentColor"><path d="M12 22a2.5 2.5 0 0 0 2.45-2h-4.9A2.5 2.5 0 0 0 12 22zm7-6V11a7 7 0 0 0-5.5-6.84V3a1.5 1.5 0 0 0-3 0v1.16A7 7 0 0 0 5 11v5l-2 2v1h18v-1l-2-2z"/></svg>
            <?php if ($unread) : ?><span class="dot"></span><?php endif; ?>
        </a>
        <div class="user">
            <button class="user-btn" id="userBtn" aria-haspopup="true" aria-expanded="false">
                <img src="<?php echo s($userpic); ?>" alt="">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"/></svg>
            </button>
            <div class="user-menu" id="userMenu">
                <div class="nm"><?php echo s($fullname); ?></div>
                <div class="em"><?php echo s($USER->email); ?></div>
                <hr>
                <a href="<?php echo $u('/user/profile.php', ['id' => $userid]); ?>">Profile</a>
                <a href="<?php echo $u('/grade/report/overview/index.php'); ?>">Reports</a>
                <a href="<?php echo $u('/user/preferences.php'); ?>">Preferences</a>
                <hr>
                <a href="<?php echo $u('/login/logout.php', ['sesskey' => sesskey()]); ?>">Log out</a>
            </div>
        </div>
    </header>

    <div class="grid">
        <!-- LEFT -->
        <div class="col">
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
                <div class="sec-head"><h2>Recently Viewed Courses</h2><a class="see-all" href="<?php echo $u('/my/courses.php'); ?>">See All</a></div>
                <div class="cards three">
                    <?php if (!$recent) {
                        echo thsti_sd_empty('Courses you open will appear here.');
                    }
                    foreach ($recent as $c) {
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
                    <div class="ins c1"><span class="ic"><svg width="14" height="14" viewBox="0 0 24 24" fill="#fff"><path d="M6 2h12v2l-5 8 5 8v2H6v-2l5-8-5-8V2z"/></svg></span><span class="v"><?php echo $hours; ?></span><span class="l">Hours Spent<br>on Courses</span></div>
                    <div class="ins c2"><span class="ic"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg></span><span class="v"><?php echo str_pad((string)count($inprogress), 2, '0', STR_PAD_LEFT); ?></span><span class="l">Courses<br>in Progress</span></div>
                    <div class="ins c3"><span class="ic"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3"><polyline points="5 12 10 17 19 7"/></svg></span><span class="v"><?php echo str_pad((string)count($completed), 2, '0', STR_PAD_LEFT); ?></span><span class="l">Courses<br>Completed</span></div>
                    <div class="ins c4"><span class="ic"><svg width="14" height="14" viewBox="0 0 24 24" fill="#fff"><path d="M12 2l2.9 6.9 7.1.6-5.4 4.7 1.6 7.3L12 17.8 5.8 21.5l1.6-7.3L2 9.5l7.1-.6L12 2z"/></svg></span><span class="v"><?php echo str_pad((string)$certificates, 2, '0', STR_PAD_LEFT); ?></span><span class="l">Certificates<br>Earned</span></div>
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
                    <a class="btn-yellow" href="<?php echo $u('/grade/report/overview/index.php'); ?>">View Report <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg></a>
                </div>
                <div class="pts-row">
                    <span class="big"><?php echo number_format($totalpoints); ?> pts</span>
                    <span class="delta<?php echo $delta < 0 ? ' down' : ''; ?>"><?php echo $delta < 0 ? '&darr;' : '&uarr;'; ?> <?php echo abs($delta); ?>% <span style="color:var(--muted);font-weight:500">vs last week</span></span>
                    <span class="range">From <?php echo s($rangelabel); ?></span>
                </div>
                <div class="chart">
                    <svg viewBox="0 0 <?php echo $chartw; ?> <?php echo $charth; ?>" preserveAspectRatio="none" aria-label="Points per day, last 6 days compared with last week">
                        <?php for ($g = 1; $g <= 3; $g++) : $gy = round($g * $charth / 4); ?>
                            <line x1="0" y1="<?php echo $gy; ?>" x2="<?php echo $chartw; ?>" y2="<?php echo $gy; ?>" stroke="#E5E7EB" stroke-dasharray="3 3"/>
                        <?php endfor; ?>
                        <line x1="0" y1="<?php echo $charth - 1; ?>" x2="<?php echo $chartw; ?>" y2="<?php echo $charth - 1; ?>" stroke="#D1D5DB"/>
                        <polyline points="<?php echo $points($lastweek); ?>" fill="none" stroke="#3E7FA0" stroke-width="2.5" stroke-linejoin="round"/>
                        <polyline points="<?php echo $points($thisweek); ?>" fill="none" stroke="#7AC943" stroke-width="2.5" stroke-linejoin="round"/>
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
        </div>
    </div>
</main>

<script>
(function() {
    // Progress bars.
    document.querySelectorAll('.bar span[data-w]').forEach(function(el) {
        requestAnimationFrame(function() { el.style.width = el.dataset.w + '%'; });
    });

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

    // Sidebar (mobile).
    var sidebar = document.getElementById('sidebar');
    document.getElementById('menuBtn').addEventListener('click', function(e) {
        e.stopPropagation();
        sidebar.classList.toggle('open');
    });

    // User dropdown.
    var userBtn = document.getElementById('userBtn'), userMenu = document.getElementById('userMenu');
    userBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        var open = userMenu.classList.toggle('open');
        userBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    // Search (enrolled courses as you type; Enter searches the whole catalogue).
    var courses = <?php echo json_encode($searchcourses); ?>;
    var input = document.getElementById('courseSearch'), results = document.getElementById('searchResults');
    function esc(t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; }
    input.addEventListener('input', function() {
        var q = this.value.trim().toLowerCase();
        if (q.length < 2) { results.classList.remove('open'); return; }
        var hits = courses.filter(function(c) { return c.name.toLowerCase().indexOf(q) !== -1; }).slice(0, 6);
        results.innerHTML = hits.length
            ? hits.map(function(c) { return '<a href="' + esc(c.url) + '">' + esc(c.name) + '</a>'; }).join('')
            : '<div>Press Enter to search all courses</div>';
        results.classList.add('open');
    });

    document.addEventListener('click', function(e) {
        if (!e.target.closest('.user')) { userMenu.classList.remove('open'); userBtn.setAttribute('aria-expanded', 'false'); }
        if (!e.target.closest('.search')) { results.classList.remove('open'); }
        if (!e.target.closest('.sidebar')) { sidebar.classList.remove('open'); }
    });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') { userMenu.classList.remove('open'); results.classList.remove('open'); sidebar.classList.remove('open'); }
    });
})();
</script>
</body>
</html>
