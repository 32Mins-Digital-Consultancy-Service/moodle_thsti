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
 * BRIC-THSTI course overview page ("Dashboard - Course Overview" design).
 *
 * Learners see this page the first time they open a course in a session
 * (theme_lambda2\hook_callbacks). It shows the course hero (title, rating, language,
 * duration, progress, summary, Continue Learning / Enrol button), what you will learn,
 * the syllabus, skills, faculty profile (links to course/faculty.php) and learner reviews.
 *
 * NOTE: not course/overview.php - that is Moodle 5.0's own "Course activities overview" page.
 *
 * Optional course custom fields (create with theme/lambda2/cli/create_course_overview_fields.php):
 *   learningobjectives (textarea, one point per line), skills (text, comma separated), duration (text).
 * Ratings and reviews appear when the tool_courserating plugin is installed.
 *
 * @package   core_course
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../config.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/enrollib.php');
require_once($CFG->dirroot . '/course/lib.php');

use theme_lambda2\thsti_coursereg;
use theme_lambda2\thsti_faculty;
use theme_lambda2\thsti_ui;

$courseid = optional_param('id', 0, PARAM_INT);
if (!$courseid || $courseid == SITEID) {
    redirect(new moodle_url('/course/index.php'));
}

// Visitors who are not logged in may read this page: it is the course's public description.
// Learning, registration and enrolment still need a login (those pages call require_login).
if (!thsti_ui::is_visitor() || !empty($CFG->forcelogin)) {
    require_login(null, false);
}

$course = get_course($courseid);
$context = context_course::instance($course->id);
if (!core_course_category::can_view_course_info($course) && !is_enrolled($context, null, '', true)) {
    throw new moodle_exception('coursehidden', '', $CFG->wwwroot . '/course/index.php');
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/course/course_overview.php', ['id' => $course->id]));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title(format_string($course->fullname));

// From now on, opening this course in this session goes straight into it (see hook_callbacks).
$SESSION->thsti_overview_seen[$course->id] = true;

$userid = (int)$USER->id;
$dbman = $DB->get_manager();

// ---------------------------------------------------------------------------
// Enrolment, progress and the main button
// ---------------------------------------------------------------------------
$isenrolled = is_enrolled($context, $USER, '', true);
$canenter = $isenrolled || can_access_course($course, null, '', true) || has_capability('moodle/course:view', $context);
$percent = null;
if ($isenrolled) {
    $percent = \core_completion\progress::get_course_progress_percentage($course, $userid);
    if ($DB->record_exists_select('course_completions', 'userid = :uid AND course = :cid AND timecompleted IS NOT NULL',
            ['uid' => $userid, 'cid' => $course->id])) {
        $percent = 100;
    }
}

$canselfenrol = false;
foreach (enrol_get_instances($course->id, true) as $instance) {
    if (in_array($instance->enrol, ['self', 'guest', 'fee', 'paypal'], true)) {
        $canselfenrol = true;
        break;
    }
}

$feeinstance = $canenter ? null : thsti_coursereg::fee_instance($course);
$feetext = $feeinstance ? thsti_coursereg::fee_text($feeinstance) : '';
$paymentdue = $feeinstance && $userid && thsti_coursereg::is_registered($course->id);

if ($canenter) {
    $btnlabel = ($percent !== null && $percent >= 100) ? 'Review Course' : (($percent ?? 0) > 0 ? 'Continue Learning' : 'Start Learning');
    $btnurl = thsti_ui::url('/course/view.php', ['id' => $course->id]);
} else if (!thsti_coursereg::is_registered($course->id)) {
    // Learners fill in the Short Course Registration Form first (course/registration.php).
    $btnlabel = 'Register for this Course';
    $btnurl = thsti_ui::url('/course/registration.php', ['id' => $course->id]);
} else if ($feeinstance) {
    // Paid course: enrolled automatically once the payment succeeds.
    $btnlabel = 'Pay ' . $feetext . ' & Enrol';
    $btnurl = thsti_ui::url('/course/payment.php', ['id' => $course->id]);
} else if ($canselfenrol) {
    $btnlabel = 'Enrol Now';
    $btnurl = thsti_ui::url('/enrol/index.php', ['id' => $course->id]);
} else {
    // Registered; a teacher/admin approves them on the Participants page (enrol_thstiapproval).
    $btnlabel = 'Approval pending';
    $btnurl = '';
}
// enrol_get_plugin() loads the plugin's lib.php (and returns null where the plugin is not installed).
$approvalpending = !$canenter && !$feeinstance && $userid && enrol_get_plugin('thstiapproval')
    && enrol_thstiapproval_plugin::is_pending($course->id, $userid);

// ---------------------------------------------------------------------------
// Course details
// ---------------------------------------------------------------------------
$summary = file_rewrite_pluginfile_urls($course->summary, 'pluginfile.php', $context->id, 'course', 'summary', null);
$summary = format_text($summary, $course->summaryformat, ['context' => $context, 'overflowdiv' => false]);

$langcode = $course->lang ?: ($CFG->lang ?? 'en');
$translations = get_string_manager()->get_list_of_translations();
$language = isset($translations[$langcode])
    ? trim(preg_replace('/\s*\x{200E}?\([^)]*\)\x{200E}?\s*$/u', '', $translations[$langcode]))
    : 'English';

// Custom fields.
$custom = [];
foreach (\core_course\customfield\course_handler::create()->get_instance_data($course->id, true) as $data) {
    $custom[$data->get_field()->get('shortname')] = $data->get_value();
}
$duration = trim((string)($custom['duration'] ?? ''));

$objectives = [];
if (!empty($custom['learningobjectives'])) {
    $text = preg_replace('#<\s*(br|/p|/li|/div)\s*/?>#i', "\n", (string)$custom['learningobjectives']);
    $objectives = array_values(array_filter(array_map(fn($l) => trim(html_entity_decode(strip_tags($l))),
        explode("\n", $text))));
}
$skills = [];
if (!empty($custom['skills'])) {
    $skills = array_values(array_filter(array_map('trim', preg_split('/[,\n]+/', strip_tags((string)$custom['skills'])))));
}
if (!$skills && core_tag_tag::is_enabled('core', 'course')) {
    // Fallback: the course's tags.
    $skills = array_values(array_map(fn($t) => $t->get_display_name(false),
        core_tag_tag::get_item_tags('core', 'course', $course->id)));
}
$caneditcourse = has_capability('moodle/course:update', $context);

// Ratings (tool_courserating plugin, if installed).
$rating = null;
if ($dbman->table_exists('tool_courserating_rating')) {
    $rows = $DB->get_records_sql_menu("
        SELECT rating, COUNT(id)
          FROM {tool_courserating_rating}
         WHERE courseid = :cid
      GROUP BY rating", ['cid' => $course->id]);
    $count = array_sum($rows);
    if ($count) {
        $sum = 0;
        $dist = [];
        for ($star = 5; $star >= 1; $star--) {
            $n = (int)($rows[$star] ?? 0);
            $sum += $star * $n;
            $dist[$star] = round($n / $count * 100, 2);
        }
        $rating = (object)['avg' => round($sum / $count, 1), 'count' => $count, 'dist' => $dist];
    }
}
$fmtcount = fn(int $n) => $n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'k' : (string)$n;

// Syllabus.
$modinfo = get_fast_modinfo($course, $userid);
$completioninfo = new completion_info($course);
$tracking = $isenrolled && $completioninfo->is_enabled();
$syllabus = [];
foreach ($modinfo->get_section_info_all() as $section) {
    if (!empty($section->component)) {
        continue;   // Delegated sections (subsections) are listed inside their parent.
    }
    if (!$section->uservisible && !$section->visible) {
        continue;
    }
    $items = [];
    foreach ($modinfo->sections[$section->section] ?? [] as $cmid) {
        $cm = $modinfo->cms[$cmid];
        if (!$cm->visible || $cm->deletioninprogress || $cm->modname === 'label') {
            continue;
        }
        $done = false;
        if ($tracking && $cm->completion != COMPLETION_TRACKING_NONE) {
            $state = $completioninfo->get_data($cm, true, $userid)->completionstate;
            $done = in_array($state, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true);
        }
        $items[] = (object)[
            'name' => $cm->get_formatted_name(),
            'icon' => $cm->get_icon_url()->out(false),
            'url' => ($canenter && $cm->uservisible && $cm->url) ? $cm->url->out(false) : '',
            'done' => $done,
        ];
    }
    if ($section->section == 0 && !$items) {
        continue;
    }
    $syllabus[] = (object)[
        'name' => get_section_name($course, $section),
        'items' => $items,
    ];
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html<?php echo thsti_ui::html_attributes(); ?>>
<head>
<?php echo thsti_ui::head(format_string($course->fullname, true, ['escape' => false])); ?>
<style>
.hero { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 20px; background: #fff; border: 1px solid var(--line);
    border-radius: var(--radius); padding: 10px 10px 10px 18px; margin-bottom: 14px; }
.hero-info { padding: 4px 0 6px; display: flex; flex-direction: column; }
.crumbs { font-size: 11px; color: var(--muted); display: flex; gap: 6px; align-items: center; flex-wrap: wrap; margin-bottom: 14px; }
.crumbs a:hover { color: var(--navy); text-decoration: underline; }
.crumbs .cur { color: var(--ink); font-weight: 600; }
.hero h1 { font-size: 30px; font-weight: 400; line-height: 1.25; letter-spacing: -.3px; margin-bottom: 14px; }
.hero h1 strong { font-weight: 800; }
.meta { display: flex; align-items: center; gap: 10px; font-size: 12px; font-weight: 600; flex-wrap: wrap; margin-bottom: 14px; }
.meta .sep { width: 1px; height: 12px; background: var(--ink); }
.meta .dur { margin-left: auto; display: inline-flex; align-items: center; gap: 5px; background: var(--soft); border: 1px solid var(--line);
    border-radius: 6px; padding: 3px 8px; font-weight: 500; }
.hero .bar { height: 5px; }
.pct { font-size: 11px; color: var(--muted); margin: 6px 0 14px; }
.summary { font-size: 14.5px; color: var(--muted); line-height: 1.6; position: relative; }
.summary.clamped { max-height: 6.4em; overflow: hidden; }
.summary p { margin-bottom: 6px; }
.readmore { background: none; border: 0; font: inherit; font-size: 14px; color: var(--ink); text-decoration: underline; cursor: pointer; align-self: flex-start; margin-top: 2px; }
.cta { display: block; margin-top: 16px; background: var(--yellow); color: var(--ink); text-align: center; font-weight: 700; font-size: 15px;
    padding: 12px; border-radius: 6px; transition: background .2s; }
.cta:hover { background: #F2B807; }
.cta.disabled { background: var(--line); color: var(--muted); cursor: not-allowed; }
.hero-img { border-radius: 8px; overflow: hidden; min-height: 240px; background: linear-gradient(135deg, var(--navy), #1B3A73); }
.hero-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
.cols { display: grid; grid-template-columns: minmax(0, 1fr) 380px; gap: 14px; align-items: start; }
.stack { display: flex; flex-direction: column; gap: 14px; }
.learn ul { list-style: none; margin-top: 12px; }
.learn li { position: relative; padding-left: 16px; font-size: 13.5px; color: var(--muted); line-height: 1.5; margin-bottom: 4px; }
.learn li::before { content: ''; position: absolute; left: 4px; top: .6em; width: 4px; height: 4px; border-radius: 50%; background: var(--muted); }
.chapter { border-bottom: 1px solid var(--line); }
.chapter:last-child { border-bottom: 0; }
.chapter-head { width: 100%; display: flex; align-items: center; gap: 12px; padding: 13px 4px; background: none; border: 0; font: inherit; cursor: pointer; text-align: left; }
.chapter-head .t { font-size: 14.5px; color: var(--ink); flex: 0 1 auto; }
.chip { display: inline-flex; align-items: center; gap: 5px; background: var(--soft); border-radius: 5px; padding: 2px 7px; font-size: 11px; font-weight: 600; white-space: nowrap; }
.chapter-head .chev { margin-left: auto; transition: transform .25s; flex: 0 0 auto; }
.chapter.open .chev { transform: rotate(180deg); }
.chapter-body { display: none; padding: 0 4px 12px; }
.chapter.open .chapter-body { display: block; }
.item { display: flex; align-items: center; gap: 10px; padding: 7px 8px; border-radius: 6px; font-size: 13px; color: var(--body); }
a.item:hover { background: var(--soft); color: var(--navy); }
.item img { width: 20px; height: 20px; }
.item .ok { margin-left: auto; color: #16A34A; font-size: 11px; font-weight: 700; }
.item.none { color: var(--muted); font-style: italic; }
.tags { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
.tag { border: 1px solid var(--line); border-radius: 999px; padding: 4px 12px; font-size: 12px; color: var(--body); }
.inst { display: flex; gap: 14px; align-items: center; margin-top: 10px; padding: 6px; border-radius: 10px; }
a.inst:hover { background: var(--soft); }
a.inst:hover .n { color: var(--navy); text-decoration: underline; }
.fac-all { font-size: 12.5px; font-weight: 700; color: var(--navy); text-decoration: underline; }
.inst img { width: 56px; height: 56px; border-radius: 50%; object-fit: cover; flex: 0 0 56px; background: var(--soft); }
.inst .n { font-size: 13.5px; font-weight: 700; margin-bottom: 3px; }
.inst .b { font-size: 11.5px; color: var(--muted); line-height: 1.45; }
.rev-head { display: flex; justify-content: space-between; align-items: baseline; }
.rev-head span { font-size: 12px; color: var(--muted); }
.rev-avg { font-size: 26px; font-weight: 800; margin: 10px 0 4px; }
.rev-row { display: grid; grid-template-columns: 52px 1fr 52px; gap: 8px; align-items: center; font-size: 11.5px; color: var(--muted); margin-top: 8px; }
.rev-row .bar { height: 6px; }
.rev-row .v { text-align: right; }
.muted-note { font-size: 12.5px; color: var(--muted); margin-top: 10px; }
@media (max-width: 1100px) { .cols { grid-template-columns: 1fr; } }
@media (max-width: 760px) {
    .hero { grid-template-columns: 1fr; padding: 14px; }
    .hero-img { order: -1; min-height: 180px; }
    .hero h1 { font-size: 24px; }
}
</style>
</head>
<body>
<?php echo thsti_ui::sidebar('courses'); ?>
<main class="main">
    <?php echo thsti_ui::topbar(); ?>

    <section class="hero">
        <div class="hero-info">
            <nav class="crumbs" aria-label="Breadcrumb">
                <a href="<?php echo s(thsti_ui::dashboard_url()); ?>">Home</a><span>&rsaquo;</span>
                <a href="<?php echo s(thsti_ui::url('/course/index.php')); ?>">Course Catalog</a><span>&rsaquo;</span>
                <span class="cur">Course Details</span>
            </nav>
            <h1><?php echo thsti_ui::course_title_html($course->fullname); ?></h1>
            <div class="meta">
                <?php if ($rating) : ?>
                    <span>&#9733; <?php echo $rating->avg; ?></span><span class="sep"></span>
                    <span><?php echo $fmtcount($rating->count); ?> Reviews</span><span class="sep"></span>
                <?php endif; ?>
                <span><?php echo s($language); ?></span>
                <?php if ($duration !== '') : ?>
                    <span class="dur"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/></svg><?php echo s($duration); ?></span>
                <?php endif; ?>
            </div>
            <?php if ($percent !== null) : $p = round($percent); ?>
                <div class="bar"><span data-w="<?php echo $p; ?>"></span></div>
                <div class="pct"><?php echo $p; ?>% completed</div>
            <?php elseif ($isenrolled) : ?>
                <div class="pct">You are enrolled in this course</div>
            <?php elseif ($paymentdue) : ?>
                <div class="pct">Your registration is complete. Pay the course fee of <?php echo s($feetext); ?> to get access &mdash;
                    you are enrolled automatically once the payment succeeds.
                    <a href="<?php echo s(thsti_ui::url('/course/registration.php', ['id' => $course->id])); ?>"
                        style="text-decoration:underline">Update details</a></div>
            <?php elseif ($feeinstance) : ?>
                <div class="pct">Course fee: <?php echo s($feetext); ?></div>
            <?php elseif ($approvalpending) : ?>
                <div class="pct">Your registration is awaiting approval. You will receive an email once it is approved.
                    <a href="<?php echo s(thsti_ui::url('/course/registration.php', ['id' => $course->id])); ?>"
                        style="text-decoration:underline">Update details</a></div>
            <?php elseif (!$canenter && thsti_coursereg::is_registered($course->id)) : ?>
                <div class="pct">Your registration has been received<?php echo $canselfenrol ? '' : '. THSTI will confirm your enrolment'; ?>.
                    <a href="<?php echo s(thsti_ui::url('/course/registration.php', ['id' => $course->id])); ?>"
                        style="text-decoration:underline">Update details</a></div>
            <?php endif; ?>
            <?php if (trim(strip_tags($summary)) !== '') : ?>
                <div class="summary clamped" id="summary"><?php echo $summary; ?></div>
                <button class="readmore" id="readMore" type="button" hidden>read more</button>
            <?php endif; ?>
            <?php if ($btnurl) : ?>
                <a class="cta" href="<?php echo s($btnurl); ?>"><?php echo s($btnlabel); ?></a>
            <?php else : ?>
                <span class="cta disabled" aria-disabled="true"><?php echo s($btnlabel); ?></span>
            <?php endif; ?>
        </div>
        <div class="hero-img"><img src="<?php echo s(thsti_ui::course_image($course)); ?>" alt=""></div>
    </section>

    <div class="cols">
        <div class="stack">
            <?php if ($objectives) : ?>
                <section class="panel learn">
                    <h2>What you will learn</h2>
                    <ul><?php foreach ($objectives as $o) { echo '<li>' . s($o) . '</li>'; } ?></ul>
                </section>
            <?php endif; ?>

            <section class="panel">
                <h2>Course Syllabus</h2>
                <?php if (!$syllabus) : ?>
                    <p class="muted-note">The syllabus will appear here once content is added.</p>
                <?php endif; ?>
                <div style="margin-top:8px">
                    <?php foreach ($syllabus as $i => $ch) : $n = count($ch->items); ?>
                        <div class="chapter<?php echo $i === 0 ? ' open' : ''; ?>">
                            <button class="chapter-head" type="button" aria-expanded="<?php echo $i === 0 ? 'true' : 'false'; ?>">
                                <span class="t"><?php echo $ch->name; ?></span>
                                <span class="chip"><svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor"><path d="M4 4h16v2H4zm0 7h16v2H4zm0 7h10v2H4z"/></svg><?php echo $n . ' ' . ($n === 1 ? 'item' : 'items'); ?></span>
                                <svg class="chev" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="chapter-body">
                                <?php if (!$ch->items) : ?><div class="item none">No activities yet</div><?php endif; ?>
                                <?php foreach ($ch->items as $it) :
                                    $tag = $it->url ? 'a' : 'div'; ?>
                                    <<?php echo $tag; ?> class="item"<?php echo $it->url ? ' href="' . s($it->url) . '"' : ''; ?>>
                                        <img src="<?php echo s($it->icon); ?>" alt=""><span><?php echo $it->name; ?></span>
                                        <?php if ($it->done) : ?><span class="ok">&#10003; Done</span><?php endif; ?>
                                    </<?php echo $tag; ?>>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>

        <div class="stack">
            <section class="panel">
                <h2>Skills</h2>
                <?php if ($skills) : ?>
                    <div class="tags"><?php foreach ($skills as $sk) { echo '<span class="tag">' . s($sk) . '</span>'; } ?></div>
                <?php elseif ($caneditcourse) : ?>
                    <p class="muted-note">No skills listed yet. Add them in
                        <a href="<?php echo s(thsti_ui::url('/course/edit.php', ['id' => $course->id])); ?>" style="text-decoration:underline">Course settings</a>
                        &rarr; Course overview &rarr; Skills (comma separated).</p>
                <?php else : ?>
                    <p class="muted-note">Skills for this course will be listed soon.</p>
                <?php endif; ?>
            </section>

            <section class="panel">
                <div class="rev-head"><h2>Faculty Profile</h2>
                    <a class="fac-all" href="<?php echo s(thsti_ui::url('/course/faculty.php', ['id' => $course->id])); ?>">View all</a></div>
                <?php foreach (thsti_faculty::FACULTY as $slug => $fac) : ?>
                    <a class="inst" href="<?php echo s(thsti_ui::url('/course/faculty.php', ['id' => $course->id]) . '#' . $slug); ?>">
                        <img src="<?php echo s(thsti_faculty::photo_url($slug)); ?>" alt="">
                        <div>
                            <div class="n"><?php echo s($fac['name']); ?></div>
                            <div class="b"><?php echo s($fac['role']); ?></div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </section>

            <?php if ($rating) : ?>
                <section class="panel">
                    <div class="rev-head"><h2>Learner reviews</h2><span><?php echo number_format($rating->count); ?> reviews</span></div>
                    <div class="rev-avg">&#9733; <?php echo $rating->avg; ?></div>
                    <?php foreach ($rating->dist as $star => $pc) : ?>
                        <div class="rev-row"><span><?php echo $star; ?> Stars</span><div class="bar"><span data-w="<?php echo $pc; ?>"></span></div><span class="v"><?php echo number_format($pc, 2); ?>%</span></div>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        </div>
    </div>
</main>
<script>
(function() {
    document.querySelectorAll('.chapter-head').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var open = btn.parentNode.classList.toggle('open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });
    var summary = document.getElementById('summary'), more = document.getElementById('readMore');
    if (summary && more && summary.scrollHeight > summary.clientHeight + 4) {
        more.hidden = false;
        more.addEventListener('click', function() {
            var clamped = summary.classList.toggle('clamped');
            more.textContent = clamped ? 'read more' : 'read less';
        });
    } else if (summary) {
        summary.classList.remove('clamped');
    }
})();
</script>
<?php echo thsti_ui::script(); ?>
</body>
</html>
