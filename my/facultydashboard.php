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
 * unanswered forum questions, pending grading, and a per-course progress download (CSV / Excel).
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
// CSV / Excel download of learner progress for one course.
// ---------------------------------------------------------------------------
$exportid = optional_param('export', 0, PARAM_INT);
if ($exportid && isset($taught[$exportid])) {
    require_sesskey();
    require_once($CFG->libdir . '/csvlib.class.php');
    $course = $taught[$exportid];
    $rows = thsti_fd_progress($course, thsti_fd_learners($course));
    $fmt = fn($t) => $t ? userdate($t, '%Y-%m-%d %H:%M') : '';
    $csv = new csv_export_writer();
    $csv->set_filename('learner-progress-' . clean_filename($course->shortname) . '-' . date('Ymd'));
    $csv->add_data(['Full name', 'Email', 'Enrolled on', 'Last access', 'Activities completed', 'Activities total',
        'Progress %', 'Course status', 'Completed on']);
    foreach ($rows as $r) {
        $status = $r->completed ? 'Completed' : (($r->done > 0) ? 'In progress' : 'Not started');
        $csv->add_data([fullname($r->user), $r->user->email, $fmt($r->enrolled), $fmt($r->lastaccess), $r->done, $r->tracked,
            $r->percent === null ? '' : round($r->percent), $status, $fmt($r->completed)]);
    }
    $csv->download_file();
    exit;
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

$u = fn(string $path, array $params = []) => s((new moodle_url($path, $params))->out(false));
$sidebar = [
    'dashboard' => ['Dashboard', thsti_ui::url(hook_callbacks::FACULTY_DASHBOARD), '<path d="M4 3h16a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zm3 10v4h2v-4H7zm4-6v10h2V7h-2zm4 3v7h2v-7h-2z"/>'],
    'courses' => ['My Courses', thsti_ui::url('/my/courses.php'), '<path d="M6 2h12a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm2 5v2h8V7H8zm0 4v2h8v-2H8zm0 4v2h5v-2H8z"/>'],
    'forum' => ['Discussion Forum', thsti_ui::url('/my/forum.php'), '<path d="M3 4h13a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H9l-4 3v-3H3a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zm18 4h1a1 1 0 0 1 1 1v10l-3-2.5h-8a2 2 0 0 1-2-2V16h7a3 3 0 0 0 3-3V8z"/>'],
    'schedule' => ['Schedule', thsti_ui::url('/calendar/view.php', ['view' => 'month']), '<path d="M7 2h2v2h6V2h2v2h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2V2zm-2 8v10h14V10H5z"/>'],
    'alerts' => ['Messages', thsti_ui::url('/message/index.php'), '<path d="M12 2a10 10 0 1 1-4.47 18.95L2 22l1.07-5.4A10 10 0 0 1 12 2z"/>'],
    'settings' => ['Settings', thsti_ui::url('/user/preferences.php'), '<path d="M19.4 13a7.5 7.5 0 0 0 0-2l2.1-1.6-2-3.4-2.5 1a7.6 7.6 0 0 0-1.7-1L15 3h-4l-.4 2.9a7.6 7.6 0 0 0-1.7 1l-2.5-1-2 3.4L6.6 11a7.5 7.5 0 0 0 0 2l-2.1 1.6 2 3.4 2.5-1c.5.4 1.1.7 1.7 1L11 21h4l.4-2.9c.6-.3 1.2-.6 1.7-1l2.5 1 2-3.4L19.4 13zM13 15.5a3.5 3.5 0 1 1 0-7 3.5 3.5 0 0 1 0 7z"/>'],
    'help' => ['Help', thsti_ui::url('/my/help.php'), '<path d="M5 2h14a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm6 13v2h2v-2h-2zm1-9a3.5 3.5 0 0 0-3.5 3.5h2A1.5 1.5 0 1 1 12 11a1 1 0 0 0-1 1v2h2v-1.2A3.5 3.5 0 0 0 12 6z"/>'],
];
$fmtdate = fn($t) => $t ? userdate($t, get_string('strftimedatefullshort', 'langconfig')) : 'Never';

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="<?php echo s(current_language()); ?>">
<head>
<?php echo thsti_ui::head('Faculty Dashboard'); ?>
<style>
.page-title { font-size: 24px; font-weight: 800; color: var(--navy); }
.page-sub { font-size: 15px; color: var(--muted); margin: 4px 0 18px; }
.kpis { display: grid; grid-template-columns: repeat(5, 1fr); gap: 12px; margin-bottom: 18px; }
.kpi { border-radius: 10px; color: #fff; padding: 16px; }
.kpi .v { font-size: 28px; font-weight: 800; line-height: 1.1; }
.kpi .l { font-size: 13px; opacity: .92; margin-top: 4px; }
.k1 { background: #0F2652; } .k2 { background: #0B6FB8; } .k3 { background: #16A34A; } .k4 { background: #B5651D; } .k5 { background: #7C3AED; }
.grid { display: grid; grid-template-columns: minmax(0, 1fr) 380px; gap: 18px; align-items: start; }
.panel + .panel { margin-top: 14px; }
.panel-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; gap: 10px; }
table { width: 100%; border-collapse: collapse; font-size: 14px; }
th { text-align: left; font-size: 12px; text-transform: uppercase; letter-spacing: .4px; color: var(--muted); padding: 8px 10px; border-bottom: 1px solid var(--line); }
td { padding: 12px 10px; border-bottom: 1px solid var(--soft); vertical-align: middle; }
td .cn { font-weight: 700; color: var(--ink); font-size: 15px; }
td .cm { font-size: 12.5px; color: var(--muted); }
.pbar { display: flex; align-items: center; gap: 8px; min-width: 120px; }
.pbar .bar { flex: 1; }
.pbar b { font-size: 13px; min-width: 36px; text-align: right; }
.acts { display: flex; gap: 6px; flex-wrap: wrap; }
.btn { display: inline-flex; align-items: center; gap: 5px; font-size: 12.5px; font-weight: 700; padding: 7px 11px; border-radius: 6px; white-space: nowrap; }
.btn.primary { background: var(--yellow); color: var(--ink); }
.btn.outline { border: 1px solid var(--navy); color: var(--navy); background: #fff; }
.btn.outline:hover { background: var(--navy); color: #fff; }
.mini a, .mini div.it { display: block; padding: 10px 0; border-bottom: 1px solid var(--soft); }
.mini a:last-child, .mini div.it:last-child { border-bottom: 0; }
.mini .mt { font-size: 14.5px; font-weight: 700; color: var(--ink); }
.mini .ms { font-size: 12.5px; color: var(--muted); margin-top: 2px; }
.mini a:hover .mt { color: var(--navy); text-decoration: underline; }
.tag { display: inline-block; font-size: 11.5px; font-weight: 700; padding: 3px 8px; border-radius: 999px; background: #FEF3C7; color: #92400E; }
.reports a { display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--soft); font-size: 14.5px; font-weight: 600; color: var(--ink); }
.reports a:last-child { border-bottom: 0; }
.reports a:hover { color: var(--navy); }
.tablewrap { overflow-x: auto; }
@media (max-width: 1200px) { .grid { grid-template-columns: 1fr; } .kpis { grid-template-columns: repeat(3, 1fr); } }
@media (max-width: 640px) { .kpis { grid-template-columns: repeat(2, 1fr); } }
</style>
</head>
<body>
<?php echo thsti_ui::sidebar('dashboard', $sidebar); ?>
<main class="main">
    <?php echo thsti_ui::topbar(); ?>

    <h1 class="page-title">Faculty Dashboard</h1>
    <p class="page-sub">Welcome, <?php echo s(fullname($USER)); ?>. Track your learners' progress, answer questions and download reports.</p>

    <div class="kpis">
        <div class="kpi k1"><div class="v"><?php echo count($taught); ?></div><div class="l">Courses I teach</div></div>
        <div class="kpi k2"><div class="v"><?php echo count($alllearners); ?></div><div class="l">Enrolled learners</div></div>
        <div class="kpi k3"><div class="v"><?php echo $avgcompletion; ?>%</div><div class="l">Average progress</div></div>
        <div class="kpi k4"><div class="v"><?php echo $totalcompleted; ?></div><div class="l">Course completions</div></div>
        <div class="kpi k5"><div class="v"><?php echo count($unanswered) + $pendinggrading; ?></div><div class="l">To do: questions &amp; grading</div></div>
    </div>

    <div class="grid">
        <div>
            <div class="panel">
                <div class="panel-head"><h2>My courses</h2></div>
                <?php if (!$coursestats) : ?>
                    <div class="empty">You are not assigned as a teacher in any course yet.</div>
                <?php else : ?>
                <div class="tablewrap"><table>
                    <thead><tr><th>Course</th><th>Learners</th><th>Average progress</th><th>Completed</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($coursestats as $cs) : $cid = $cs->course->id; $avg = $cs->avg === null ? null : round($cs->avg); ?>
                        <tr>
                            <td><div class="cn"><?php echo format_string($cs->course->fullname); ?></div>
                                <div class="cm"><?php echo $cs->notstarted; ?> not started &middot; last learner activity <?php echo $fmtdate($cs->lastactivity); ?></div></td>
                            <td><b><?php echo $cs->learners; ?></b></td>
                            <td><?php if ($avg === null) : ?><span class="cm">Completion tracking off</span><?php else : ?>
                                <div class="pbar"><span class="bar"><span data-w="<?php echo $avg; ?>"></span></span><b><?php echo $avg; ?>%</b></div><?php endif; ?></td>
                            <td><b><?php echo $cs->completed; ?></b> / <?php echo $cs->learners; ?></td>
                            <td><div class="acts">
                                <a class="btn outline" href="<?php echo $u('/course/view.php', ['id' => $cid]); ?>">Open</a>
                                <a class="btn outline" href="<?php echo $u('/report/progress/index.php', ['course' => $cid]); ?>">Activity report</a>
                                <a class="btn primary" href="<?php echo $u('/my/facultydashboard.php', ['export' => $cid, 'sesskey' => sesskey()]); ?>">&#8595; Download</a>
                            </div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
                <?php endif; ?>
            </div>

            <div class="panel">
                <div class="panel-head"><h2>Learners needing attention</h2><span class="cm" style="font-size:13px;color:var(--muted)">Not completed and inactive for <?php echo $atriskdays; ?>+ days</span></div>
                <?php if (!$atrisk) : ?>
                    <div class="empty">Everyone is on track.</div>
                <?php else : ?>
                <div class="tablewrap"><table>
                    <thead><tr><th>Learner</th><th>Course</th><th>Progress</th><th>Last access</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($atrisk, 0, 12) as $a) : $r = $a->row; $p = $r->percent === null ? null : round($r->percent); ?>
                        <tr>
                            <td><div class="cn" style="font-size:14px"><?php echo s(fullname($r->user)); ?></div><div class="cm"><?php echo s($r->user->email); ?></div></td>
                            <td class="cm"><?php echo format_string($a->course->shortname); ?></td>
                            <td><?php echo $p === null ? '&mdash;' : '<div class="pbar"><span class="bar"><span data-w="' . $p . '"></span></span><b>' . $p . '%</b></div>'; ?></td>
                            <td><?php echo $r->lastaccess ? $fmtdate($r->lastaccess) : '<span class="tag">Never</span>'; ?></td>
                            <td><a class="btn outline" href="<?php echo $u('/message/index.php', ['id' => $r->user->id]); ?>">Message</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
                <?php endif; ?>
            </div>
        </div>

        <div>
            <div class="panel">
                <div class="panel-head"><h2>Unanswered questions</h2><a class="btn outline" href="<?php echo $u('/my/forum.php'); ?>">Forum</a></div>
                <?php if (!$unanswered) : ?>
                    <div class="empty">No unanswered questions.</div>
                <?php else : ?>
                    <div class="mini">
                        <?php foreach ($unanswered as $d) : ?>
                            <a href="<?php echo $u('/mod/forum/discuss.php', ['d' => $d->id]); ?>"><div class="mt"><?php echo format_string($d->name); ?></div>
                                <div class="ms"><?php echo isset($askers[$d->userid]) ? s(fullname($askers[$d->userid])) : ''; ?> &middot; <?php echo format_string($taught[$d->course]->shortname); ?> &middot; <?php echo userdate($d->timemodified, '%d %b'); ?></div></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="panel">
                <div class="panel-head"><h2>Pending grading</h2></div>
                <p style="font-size:15px"><b style="font-size:24px;color:var(--navy)"><?php echo $pendinggrading; ?></b> assignment submission<?php echo $pendinggrading == 1 ? '' : 's'; ?> waiting for a grade.</p>
            </div>

            <div class="panel reports">
                <div class="panel-head"><h2>Reports</h2></div>
                <?php foreach ($coursestats as $cs) : $cid = $cs->course->id; ?>
                    <div class="cm" style="font-size:12.5px;color:var(--muted);margin-top:6px;font-weight:700"><?php echo format_string($cs->course->shortname); ?></div>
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
