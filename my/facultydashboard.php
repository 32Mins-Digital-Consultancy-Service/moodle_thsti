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
 * BRIC-THSTI Faculty Dashboard.
 *
 * Teachers (editing / non-editing) land here after login (theme_lambda2\hook_callbacks).
 * Shows the courses they teach, learner progress and completion, learners needing attention,
 * unanswered forum questions, pending grading, recent learner activity, schedule and announcements.
 *
 * @package   core_my
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../config.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/enrollib.php');

use theme_lambda2\hook_callbacks;
use theme_lambda2\thsti_ui;

require_login(null, false);
if (isguestuser()) {
    redirect(new moodle_url('/login/index.php'));
}

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/my/facultydashboard.php'));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title('Faculty Dashboard');

$now = time();
$atriskdays = 14;

// ---------------------------------------------------------------------------
// Courses this user teaches (has the gradebook "view all" capability in).
// ---------------------------------------------------------------------------
$taught = [];
foreach (enrol_get_users_courses($USER->id, true, ['enablecompletion', 'startdate', 'enddate']) as $c) {
    if ($c->id != SITEID && has_capability('moodle/grade:viewall', context_course::instance($c->id))) {
        $taught[$c->id] = $c;
    }
}
if (!$taught && !is_siteadmin()) {
    redirect(new moodle_url('/my/'));
}

/** Learners (enrolled users who are students) of a course. */
function thsti_fd_learners(stdClass $course): array {
    $out = [];
    foreach (get_enrolled_users(context_course::instance($course->id), '', 0, 'u.*', 'u.lastname, u.firstname', 0, 0, true) as $u) {
        if (hook_callbacks::is_student((int)$u->id)) {
            $out[$u->id] = $u;
        }
    }
    return $out;
}

/** Per-learner progress rows for a course. */
function thsti_fd_progress(stdClass $course, array $learners): array {
    global $DB;
    $completion = new completion_info($course);
    $tracked = $completion->is_enabled() ? count($completion->get_activities()) : 0;
    $completedat = $DB->get_records_select_menu('course_completions', 'course = :c AND timecompleted IS NOT NULL',
        ['c' => $course->id], '', 'userid, timecompleted');
    $lastaccess = $DB->get_records_menu('user_lastaccess', ['courseid' => $course->id], '', 'userid, timeaccess');
    $done = $DB->get_records_sql_menu("
        SELECT cmc.userid, COUNT(cmc.id)
          FROM {course_modules_completion} cmc
          JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
         WHERE cm.course = :c AND cm.completion > 0 AND cm.deletioninprogress = 0 AND cmc.completionstate IN (1, 2)
      GROUP BY cmc.userid", ['c' => $course->id]);
    $enrolled = $DB->get_records_sql_menu("
        SELECT ue.userid, MIN(ue.timecreated)
          FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
         WHERE e.courseid = :c GROUP BY ue.userid", ['c' => $course->id]);
    $rows = [];
    foreach ($learners as $u) {
        $percent = \core_completion\progress::get_course_progress_percentage($course, $u->id);
        $rows[$u->id] = (object)[
            'user' => $u,
            'percent' => $percent,
            'done' => (int)($done[$u->id] ?? 0),
            'tracked' => $tracked,
            'completed' => (int)($completedat[$u->id] ?? 0),
            'lastaccess' => (int)($lastaccess[$u->id] ?? 0),
            'enrolled' => (int)($enrolled[$u->id] ?? 0),
        ];
    }
    return $rows;
}

// ---------------------------------------------------------------------------
// Dashboard data.
// ---------------------------------------------------------------------------
$coursestats = [];
$atrisk = [];
$alllearners = [];
$totalcompleted = 0;
$sumpercent = 0;
$tracked = 0;
foreach ($taught as $course) {
    $learners = thsti_fd_learners($course);
    $rows = thsti_fd_progress($course, $learners);
    $cs = (object)['course' => $course, 'learners' => count($rows), 'completed' => 0, 'avg' => null, 'notstarted' => 0,
        'lastactivity' => 0];
    $sum = 0;
    $n = 0;
    foreach ($rows as $r) {
        $alllearners[$r->user->id] = true;
        if ($r->completed) {
            $cs->completed++;
        } else if ($r->done == 0) {
            $cs->notstarted++;
        }
        if ($r->percent !== null) {
            $sum += $r->percent;
            $n++;
        }
        $cs->lastactivity = max($cs->lastactivity, $r->lastaccess);
        if (!$r->completed && ($r->lastaccess < $now - $atriskdays * DAYSECS)) {
            $atrisk[] = (object)['row' => $r, 'course' => $course];
        }
    }
    if ($n) {
        $cs->avg = $sum / $n;
        $sumpercent += $sum;
        $tracked += $n;
    }
    $totalcompleted += $cs->completed;
    $coursestats[] = $cs;
}
usort($atrisk, fn($a, $b) => $a->row->lastaccess <=> $b->row->lastaccess);
$avgcompletion = $tracked ? round($sumpercent / $tracked) : 0;

// Unanswered questions (discussions without replies) in subject forums of these courses.
$unanswered = [];
$pendinggrading = 0;
if ($taught) {
    [$insql, $params] = $DB->get_in_or_equal(array_keys($taught), SQL_PARAMS_NAMED, 'tc');
    $unanswered = $DB->get_records_sql("
        SELECT d.id, d.name, d.timemodified, d.userid, f.course, f.name AS forumname
          FROM {forum_discussions} d
          JOIN {forum} f ON f.id = d.forum
         WHERE f.course $insql AND f.type <> 'news'
           AND (SELECT COUNT(p.id) FROM {forum_posts} p WHERE p.discussion = d.id) = 1
      ORDER BY d.timemodified DESC", $params, 0, 6);
    $pendinggrading = (int)$DB->count_records_sql("
        SELECT COUNT(s.id)
          FROM {assign_submission} s
          JOIN {assign} a ON a.id = s.assignment
     LEFT JOIN {assign_grades} g ON g.assignment = s.assignment AND g.userid = s.userid AND g.attemptnumber = s.attemptnumber
         WHERE a.course $insql AND s.latest = 1 AND s.status = 'submitted'
           AND (g.id IS NULL OR g.grade IS NULL OR g.grade < 0 OR g.timemodified < s.timemodified)", $params);
}
$askers = $unanswered ? $DB->get_records_list('user', 'id', array_unique(array_column($unanswered, 'userid'))) : [];

// Recent learner activity: latest activity completions in these courses.
$recentactivity = [];
$announcements = [];
$newsforums = [];
if ($taught) {
    [$insql, $params] = $DB->get_in_or_equal(array_keys($taught), SQL_PARAMS_NAMED, 'ra');
    $rows = $DB->get_records_sql("
        SELECT cmc.id, cmc.userid, cmc.coursemoduleid, cmc.timemodified, cm.course
          FROM {course_modules_completion} cmc
          JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
         WHERE cm.course $insql AND cmc.completionstate IN (1, 2)
      ORDER BY cmc.timemodified DESC", $params, 0, 20);
    $people = $rows ? $DB->get_records_list('user', 'id', array_unique(array_column($rows, 'userid'))) : [];
    foreach ($rows as $r) {
        if (!isset($people[$r->userid]) || !hook_callbacks::is_student((int)$r->userid)) {
            continue;
        }
        $cms = get_fast_modinfo($taught[$r->course])->get_cms();
        if (!isset($cms[$r->coursemoduleid])) {
            continue;
        }
        $recentactivity[] = (object)['user' => $people[$r->userid], 'cm' => $cms[$r->coursemoduleid],
            'time' => (int)$r->timemodified, 'course' => $taught[$r->course]];
        if (count($recentactivity) >= 6) {
            break;
        }
    }

    $announcements = $DB->get_records_sql("
        SELECT d.id, d.name, d.timemodified, f.course
          FROM {forum_discussions} d
          JOIN {forum} f ON f.id = d.forum
         WHERE f.type = 'news' AND f.course $insql
      ORDER BY d.timemodified DESC", $params, 0, 3);
    foreach ($DB->get_records_select('forum', "type = 'news' AND course $insql", $params) as $f) {
        $newsforums[$f->course] = $f->id;
    }
}
$events = thsti_ui::upcoming_events($taught, 30, 4);

$u = fn(string $path, array $params = []) => s((new moodle_url($path, $params))->out(false));
$sidebar = thsti_ui::faculty_sidebar_items();
$fmtdate = fn($t) => $t ? userdate($t, get_string('strftimedatefullshort', 'langconfig')) : 'Never';

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="<?php echo s(current_language()); ?>">
<head>
<?php echo thsti_ui::head('Faculty Dashboard'); ?>
<style>
.card { background: #fff; border-radius: 16px; padding: 22px; box-shadow: 0 1px 3px rgba(16,24,40,.06), 0 1px 2px rgba(16,24,40,.04); }
.card-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 16px; flex-wrap: wrap; }
.card-title { font-size: 17px; font-weight: 700; color: var(--navy); }
.link { font-size: 13px; font-weight: 700; color: var(--navy); }
.link:hover { text-decoration: underline; }
.subtle { font-size: 13px; color: var(--muted); }
.welcome { margin: 0 0 18px; }
.welcome h1 { font-size: 24px; font-weight: 800; color: var(--navy); }
.welcome p { font-size: 15px; color: var(--muted); margin-top: 2px; }

.kpis { display: grid; grid-template-columns: repeat(5, 1fr); gap: 16px; margin-bottom: 20px; }
.kpi { border-radius: 16px; padding: 18px; display: flex; align-items: center; gap: 14px; color: #fff; }
.kpi .ic { width: 46px; height: 46px; flex: 0 0 46px; border-radius: 12px; background: rgba(255,255,255,.2); display: flex; align-items: center; justify-content: center; }
.kpi .val { font-size: 26px; font-weight: 800; line-height: 1.05; }
.kpi .lbl { font-size: 13px; opacity: .95; line-height: 1.3; margin-top: 3px; }
.k1 { background: #0F2652; } .k2 { background: #0B6FB8; } .k3 { background: #16A34A; } .k4 { background: #B5651D; } .k5 { background: #7C3AED; }

.grid { display: grid; grid-template-columns: minmax(0, 1fr) 372px; gap: 20px; align-items: start; }
.col { display: flex; flex-direction: column; gap: 20px; }

/* My courses */
.fcourses { display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; }
.fcourse { border: 1px solid var(--line); border-radius: 14px; overflow: hidden; display: flex; flex-direction: column; background: #fff; }
.fcourse .img { height: 150px; background: linear-gradient(135deg, var(--navy), #1B3A73); }
.fcourse .img img { width: 100%; height: 100%; object-fit: cover; display: block; }
.fcourse .body { padding: 16px; display: flex; flex-direction: column; gap: 10px; flex: 1; }
.fcourse .nm { font-size: 16px; font-weight: 700; color: var(--ink); line-height: 1.35; }
.fcourse .stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
.fcourse .st { background: var(--soft); border-radius: 10px; padding: 8px; text-align: center; }
.fcourse .st b { display: block; font-size: 18px; color: var(--navy); }
.fcourse .st span { font-size: 11.5px; color: var(--muted); font-weight: 600; }
.pbar { display: flex; align-items: center; gap: 8px; }
.pbar .bar { flex: 1; height: 7px; }
.pbar b { font-size: 13px; min-width: 38px; text-align: right; }
.acts { display: flex; gap: 8px; flex-wrap: wrap; margin-top: auto; }
.btn { display: inline-flex; align-items: center; gap: 5px; font-size: 13px; font-weight: 700; padding: 8px 12px; border-radius: 8px; white-space: nowrap; }
.btn.primary { background: var(--yellow); color: var(--ink); }
.btn.primary:hover { background: #F2B807; }
.btn.outline { border: 1px solid var(--navy); color: var(--navy); background: #fff; }
.btn.outline:hover { background: var(--navy); color: #fff; }

/* Tables and lists */
table { width: 100%; border-collapse: collapse; font-size: 14px; }
th { text-align: left; font-size: 12px; text-transform: uppercase; letter-spacing: .4px; color: var(--muted); padding: 8px 10px; border-bottom: 1px solid var(--line); }
td { padding: 12px 10px; border-bottom: 1px solid var(--soft); vertical-align: middle; }
td .cn { font-weight: 700; color: var(--ink); }
td .cm { font-size: 12.5px; color: var(--muted); }
.tablewrap { overflow-x: auto; }
.tag { display: inline-block; font-size: 11.5px; font-weight: 700; padding: 3px 8px; border-radius: 999px; background: #FEF3C7; color: #92400E; }
.rows { display: flex; flex-direction: column; }
.row-item { display: flex; gap: 12px; align-items: center; padding: 12px 0; border-bottom: 1px solid #F1F4F7; }
.row-item:last-child { border-bottom: 0; }
.row-item img.av { width: 36px; height: 36px; border-radius: 50%; object-fit: cover; flex: 0 0 36px; }
.row-item img.ic { width: 24px; height: 24px; flex: 0 0 24px; }
.row-item .tx { min-width: 0; }
.row-item .d { font-size: 12px; color: var(--muted); font-weight: 600; }
.row-item .t { font-size: 14.5px; font-weight: 600; color: var(--ink); line-height: 1.45; }
a.row-item:hover .t { color: var(--navy); text-decoration: underline; }
.big { font-size: 30px; font-weight: 800; color: var(--navy); }
.reports a { display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--soft); font-size: 14.5px; font-weight: 600; color: var(--ink); }
.reports a:last-child { border-bottom: 0; }
.reports a:hover { color: var(--navy); }
.reports .grp { font-size: 12.5px; color: var(--muted); font-weight: 700; margin-top: 8px; }
.card .empty { border: 0; background: transparent; padding: 20px 10px; }

@media (max-width: 1350px) { .kpis { grid-template-columns: repeat(3, 1fr); } }
@media (max-width: 1280px) { .grid { grid-template-columns: 1fr; } }
@media (max-width: 900px) { .fcourses { grid-template-columns: 1fr; } }
@media (max-width: 640px) { .kpis { grid-template-columns: repeat(2, 1fr); } }
</style>
</head>
<body>
<?php echo thsti_ui::sidebar('dashboard', $sidebar); ?>
<main class="main">
    <?php echo thsti_ui::topbar(); ?>

    <div class="welcome">
        <h1>Faculty Dashboard</h1>
        <p>Welcome, <?php echo s(fullname($USER)); ?>. Track your learners, answer their questions and follow course progress.</p>
    </div>

    <div class="kpis">
        <div class="kpi k1"><div class="ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="#fff"><path d="M6 2h12a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm2 5v2h8V7H8zm0 4v2h8v-2H8z"/></svg></div>
            <div><div class="val"><?php echo count($taught); ?></div><div class="lbl">Courses<br>I teach</div></div></div>
        <div class="kpi k2"><div class="ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="#fff"><path d="M16 11a4 4 0 1 0-4-4 4 4 0 0 0 4 4zm-8 0a3 3 0 1 0-3-3 3 3 0 0 0 3 3zm0 2c-2.7 0-6 1.3-6 4v2h6v-2c0-1.1.4-2.2 1.2-3-.4 0-.8-1-1.2-1zm8 0c-3.3 0-8 1.7-8 5v2h16v-2c0-3.3-4.7-5-8-5z"/></svg></div>
            <div><div class="val"><?php echo count($alllearners); ?></div><div class="lbl">Enrolled<br>learners</div></div></div>
        <div class="kpi k3"><div class="ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.6"><path d="M3 17l6-6 4 4 8-8"/><path d="M14 7h7v7"/></svg></div>
            <div><div class="val"><?php echo $avgcompletion; ?>%</div><div class="lbl">Average<br>progress</div></div></div>
        <div class="kpi k4"><div class="ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3"><polyline points="5 12 10 17 19 7"/></svg></div>
            <div><div class="val"><?php echo $totalcompleted; ?></div><div class="lbl">Course<br>completions</div></div></div>
        <div class="kpi k5"><div class="ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="#fff"><path d="M3 4h13a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H9l-4 3v-3H3a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/></svg></div>
            <div><div class="val"><?php echo count($unanswered) + $pendinggrading; ?></div><div class="lbl">Questions &amp;<br>grading to do</div></div></div>
    </div>

    <div class="grid">
        <!-- LEFT -->
        <div class="col">
            <div class="card">
                <div class="card-head"><div class="card-title">My Courses</div><a class="link" href="<?php echo $u('/my/courses.php'); ?>">See All</a></div>
                <?php if (!$coursestats) : ?>
                    <div class="empty">You are not assigned as a teacher in any course yet.</div>
                <?php else : ?>
                    <div class="fcourses">
                        <?php foreach ($coursestats as $cs) : $cid = $cs->course->id; $avg = $cs->avg === null ? null : round($cs->avg); ?>
                            <div class="fcourse">
                                <div class="img"><img src="<?php echo s(thsti_ui::course_image($cs->course)); ?>" alt="" loading="lazy"></div>
                                <div class="body">
                                    <div class="nm"><?php echo format_string($cs->course->fullname); ?></div>
                                    <div class="stats">
                                        <div class="st"><b><?php echo $cs->learners; ?></b><span>Learners</span></div>
                                        <div class="st"><b><?php echo $cs->completed; ?></b><span>Completed</span></div>
                                        <div class="st"><b><?php echo $cs->notstarted; ?></b><span>Not started</span></div>
                                    </div>
                                    <?php if ($avg === null) : ?>
                                        <div class="subtle">Completion tracking is off</div>
                                    <?php else : ?>
                                        <div class="pbar"><span class="bar"><span data-w="<?php echo $avg; ?>"></span></span><b><?php echo $avg; ?>%</b></div>
                                        <div class="subtle">Average progress &middot; last learner activity <?php echo $fmtdate($cs->lastactivity); ?></div>
                                    <?php endif; ?>
                                    <div class="acts">
                                        <a class="btn primary" href="<?php echo $u('/course/view.php', ['id' => $cid]); ?>">Open course</a>
                                        <a class="btn outline" href="<?php echo $u('/user/index.php', ['id' => $cid]); ?>">Participants</a>
                                        <a class="btn outline" href="<?php echo $u('/report/progress/index.php', ['course' => $cid]); ?>">Progress</a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">Learners Needing Attention</div><span class="subtle">Not completed and inactive for <?php echo $atriskdays; ?>+ days</span></div>
                <?php if (!$atrisk) : ?>
                    <div class="empty">Everyone is on track.</div>
                <?php else : ?>
                <div class="tablewrap"><table>
                    <thead><tr><th>Learner</th><th>Course</th><th>Progress</th><th>Last access</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($atrisk, 0, 10) as $a) : $r = $a->row; $p = $r->percent === null ? null : round($r->percent); ?>
                        <tr>
                            <td><div class="cn"><?php echo s(fullname($r->user)); ?></div><div class="cm"><?php echo s($r->user->email); ?></div></td>
                            <td class="cm"><?php echo format_string($a->course->shortname); ?></td>
                            <td><?php echo $p === null ? '&mdash;' : '<div class="pbar" style="min-width:110px"><span class="bar"><span data-w="' . $p . '"></span></span><b>' . $p . '%</b></div>'; ?></td>
                            <td><?php echo $r->lastaccess ? $fmtdate($r->lastaccess) : '<span class="tag">Never</span>'; ?></td>
                            <td><a class="btn outline" href="<?php echo $u('/message/index.php', ['id' => $r->user->id]); ?>">Message</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">Recent Learner Activity</div><span class="subtle">Latest completed activities</span></div>
                <?php if (!$recentactivity) : ?>
                    <div class="empty">No learner activity yet.</div>
                <?php else : ?>
                    <div class="rows">
                        <?php foreach ($recentactivity as $ra) : ?>
                            <div class="row-item">
                                <img class="av" src="<?php echo s((new user_picture($ra->user))->get_url($PAGE)->out(false)); ?>" alt="">
                                <div class="tx"><div class="t"><?php echo s(fullname($ra->user)); ?> completed &ldquo;<?php echo $ra->cm->get_formatted_name(); ?>&rdquo;</div>
                                    <div class="d"><?php echo format_string($ra->course->shortname); ?> &middot; <?php echo userdate($ra->time, get_string('strftimedatetimeshort', 'langconfig')); ?></div></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- RIGHT -->
        <div class="col">
            <div class="card">
                <div class="card-head"><div class="card-title">Unanswered Questions</div><a class="link" href="<?php echo $u('/my/forum.php'); ?>">Open Forum</a></div>
                <?php if (!$unanswered) : ?>
                    <div class="empty">No unanswered questions.</div>
                <?php else : ?>
                    <div class="rows">
                        <?php foreach ($unanswered as $d) : ?>
                            <a class="row-item" href="<?php echo $u('/mod/forum/discuss.php', ['d' => $d->id]); ?>"><div class="tx">
                                <div class="d"><?php echo isset($askers[$d->userid]) ? s(fullname($askers[$d->userid])) : ''; ?> &middot; <?php echo format_string($taught[$d->course]->shortname); ?> &middot; <?php echo userdate($d->timemodified, '%d %b'); ?></div>
                                <div class="t"><?php echo format_string($d->name); ?></div></div></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">Pending Grading</div></div>
                <div class="big"><?php echo $pendinggrading; ?></div>
                <div class="subtle">assignment submission<?php echo $pendinggrading == 1 ? '' : 's'; ?> waiting for a grade</div>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">Upcoming Schedule</div><a class="link" href="<?php echo $u('/calendar/view.php', ['view' => 'month']); ?>">Calendar</a></div>
                <?php if (!$events) : ?>
                    <div class="empty">Nothing scheduled in the next 30 days.</div>
                <?php else : ?>
                    <div class="rows">
                        <?php foreach ($events as $ev) : ?>
                            <a class="row-item" href="<?php echo s($ev->url); ?>"><div class="tx">
                                <div class="d"><?php echo userdate($ev->timestart, get_string('strftimedaydatetime', 'langconfig')); ?></div>
                                <div class="t"><?php echo $ev->name; ?></div></div></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">Latest Announcements</div>
                    <?php if (count($newsforums) === 1) : ?><a class="btn primary" href="<?php echo $u('/mod/forum/post.php', ['forum' => reset($newsforums)]); ?>">+ Post</a><?php endif; ?></div>
                <?php if (!$announcements) : ?>
                    <div class="empty">No announcements yet.</div>
                <?php else : ?>
                    <div class="rows">
                        <?php foreach ($announcements as $an) : ?>
                            <a class="row-item" href="<?php echo $u('/mod/forum/discuss.php', ['d' => $an->id]); ?>"><div class="tx">
                                <div class="d"><?php echo userdate($an->timemodified, '%d %b, %Y'); ?> &middot; <?php echo format_string($taught[$an->course]->shortname); ?></div>
                                <div class="t"><?php echo format_string($an->name); ?></div></div></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if (count($newsforums) > 1) : ?>
                    <div class="acts" style="margin-top:10px">
                        <?php foreach ($newsforums as $cid => $fid) : ?>
                            <a class="btn outline" href="<?php echo $u('/mod/forum/post.php', ['forum' => $fid]); ?>">+ <?php echo format_string($taught[$cid]->shortname); ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card reports">
                <div class="card-head" style="margin-bottom:4px"><div class="card-title">Reports</div></div>
                <?php foreach ($coursestats as $cs) : $cid = $cs->course->id; ?>
                    <div class="grp"><?php echo format_string($cs->course->shortname); ?></div>
                    <a href="<?php echo $u('/report/progress/index.php', ['course' => $cid]); ?>">Activity completion <span>&rarr;</span></a>
                    <a href="<?php echo $u('/report/completion/index.php', ['course' => $cid]); ?>">Course completion <span>&rarr;</span></a>
                    <a href="<?php echo $u('/report/outline/index.php', ['id' => $cid]); ?>">Activity views <span>&rarr;</span></a>
                    <a href="<?php echo $u('/grade/report/grader/index.php', ['id' => $cid]); ?>">Gradebook <span>&rarr;</span></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</main>
<?php echo thsti_ui::script(); ?>
</body>
</html>
