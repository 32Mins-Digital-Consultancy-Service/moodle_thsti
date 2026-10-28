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
 * BRIC-THSTI "Courses" page: the user's enrolled courses and the courses available to join,
 * on two tabs, in the dashboard style. /my/courses.php redirects here (theme_lambda2\hook_callbacks).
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

$systemcontext = context_system::instance();
$PAGE->set_context($systemcontext);
$PAGE->set_url(new moodle_url('/my/allcourses.php'));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title('Courses');

$userid = (int)$USER->id;

// Enrolled courses, most recently accessed first.
$enrolled = thsti_ui::my_courses();
$lastaccess = $DB->get_records_menu('user_lastaccess', ['userid' => $userid], '', 'courseid, timeaccess');
foreach ($enrolled as $c) {
    $c->percent = \core_completion\progress::get_course_progress_percentage($c, $userid);
    $c->lastaccess = (int)($lastaccess[$c->id] ?? 0);
}
uasort($enrolled, fn($a, $b) => [$b->lastaccess, $b->id] <=> [$a->lastaccess, $a->id]);

// Available: courses this user can see but is not enrolled in.
$available = [];
foreach (core_course_category::top()->get_courses(['recursive' => true, 'sort' => ['sortorder' => 1]]) as $c) {
    if ($c->id == SITEID || isset($enrolled[$c->id])) {
        continue;
    }
    $label = 'By invitation';
    foreach (enrol_get_instances($c->id, true) as $instance) {
        if ($instance->enrol === 'fee' && (float)$instance->cost > 0) {
            $label = \core_payment\helper::get_cost_as_string((float)$instance->cost, $instance->currency);
            break;
        }
        if ($instance->enrol === 'self') {
            $label = 'Free';
        } else if ($instance->enrol === 'guest' && $label === 'By invitation') {
            $label = 'Guest access';
        }
    }
    $record = get_course($c->id);
    $record->enrollabel = $label;
    $record->categoryname = core_course_category::get($c->category, IGNORE_MISSING)?->get_formatted_name() ?? '';
    $available[$c->id] = $record;
}

$cancreate = has_capability('moodle/course:create', $systemcontext);
$sidebar = hook_callbacks::is_faculty() ? thsti_ui::faculty_sidebar_items() : null;
$u = fn(string $path, array $params = []) => s((new moodle_url($path, $params))->out(false));

/** One course card. */
function thsti_ac_card(stdClass $c, string $meta, string $button, string $url): string {
    $name = format_string($c->fullname, true, ['context' => context_course::instance($c->id)]);
    return '<a class="ccard" href="' . s($url) . '" data-name="' . s(core_text::strtolower(strip_tags($name))) . '">'
        . '<span class="ccard-img"><img src="' . s(thsti_ui::course_image($c)) . '" alt="" loading="lazy"></span>'
        . '<span class="ccard-body"><span class="ccard-title">' . $name . '</span>' . $meta
        . '<span class="ccard-btn">' . $button . '</span></span></a>';
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="<?php echo s(current_language()); ?>">
<head>
<?php echo thsti_ui::head('Courses'); ?>
<style>
.title-row { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 18px; }
.page-title { font-size: 26px; font-weight: 800; color: var(--navy); }
.admin-actions { display: flex; gap: 10px; }
.btn { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; font-weight: 700; padding: 10px 16px; border-radius: 8px; }
.btn.primary { background: var(--yellow); color: var(--ink); }
.btn.primary:hover { background: #F2B807; }
.btn.outline { border: 1px solid var(--navy); color: var(--navy); background: #fff; }
.btn.outline:hover { background: var(--navy); color: #fff; }
.card { background: #fff; border-radius: 16px; padding: 22px; box-shadow: 0 1px 3px rgba(16,24,40,.06), 0 1px 2px rgba(16,24,40,.04); }
.toolbar { display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap; margin-bottom: 20px; border-bottom: 1px solid var(--line); }
.tabs { display: flex; gap: 6px; }
.tab { background: none; border: 0; border-bottom: 3px solid transparent; padding: 10px 14px 12px; font: inherit; font-size: 15px; font-weight: 700; color: var(--muted); cursor: pointer; margin-bottom: -1px; }
.tab .count { display: inline-block; min-width: 24px; padding: 2px 8px; margin-left: 6px; border-radius: 999px; background: var(--soft); color: var(--body); font-size: 12.5px; }
.tab.active { color: var(--navy); border-bottom-color: var(--yellow); }
.tab.active .count { background: var(--navy); color: #fff; }
.filter { position: relative; margin-bottom: 10px; }
.filter svg { position: absolute; left: 13px; top: 50%; transform: translateY(-50%); color: var(--ink); }
.filter input { width: 280px; max-width: 100%; height: 40px; border: 1px solid var(--line); border-radius: 10px; background: #F7FAFC; padding: 0 14px 0 38px; font: inherit; font-size: 14px; outline: none; }
.filter input:focus { background: #fff; box-shadow: 0 0 0 2px rgba(16,42,92,.15); }
.courses { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; }
.ccard { border: 1px solid var(--line); border-radius: 14px; overflow: hidden; background: #fff; display: flex; flex-direction: column; transition: transform .22s, box-shadow .22s, border-color .22s; }
.ccard:hover { transform: translateY(-4px); box-shadow: 0 12px 28px rgba(16,24,40,.12); border-color: transparent; }
.ccard-img { display: block; height: 170px; background: linear-gradient(135deg, var(--navy), #1B3A73); overflow: hidden; }
.ccard-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
.ccard-body { padding: 16px; display: flex; flex-direction: column; gap: 10px; flex: 1; }
.ccard-title { font-size: 16px; font-weight: 700; color: var(--ink); line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; min-height: 45px; }
.ccard-meta { font-size: 13px; color: var(--muted); font-weight: 600; }
.ccard .bar { height: 7px; }
.tag { align-self: flex-start; font-size: 12px; font-weight: 700; padding: 4px 10px; border-radius: 6px; }
.tag.done { background: #DCFCE7; color: #166534; }
.tag.free { background: #E3F2FD; color: #1565C0; }
.tag.paid { background: #FEF3C7; color: #92400E; }
.tag.muted { background: #F1F4F7; color: #4B5563; }
.ccard-btn { margin-top: auto; padding-top: 4px; }
.ccard-btn span { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; font-weight: 700; padding: 9px 16px; border-radius: 8px; background: var(--navy); color: #fff; }
.ccard-btn span.alt { background: var(--yellow); color: var(--ink); }
.panel-pane[hidden] { display: none; }
.card .empty { grid-column: 1 / -1; }
.no-match { display: none; grid-column: 1 / -1; text-align: center; color: var(--muted); padding: 24px 0; }
@media (max-width: 1200px) { .courses { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 700px) { .courses { grid-template-columns: 1fr; } .filter input { width: 100%; } .filter { width: 100%; } }
</style>
</head>
<body>
<?php echo thsti_ui::sidebar('courses', $sidebar); ?>
<main class="main">
    <?php echo thsti_ui::topbar(); ?>

    <div class="title-row">
        <h1 class="page-title">Courses</h1>
        <?php if ($cancreate) : ?>
            <div class="admin-actions">
                <a class="btn outline" href="<?php echo $u('/course/management.php'); ?>">Manage courses</a>
                <a class="btn primary" href="<?php echo $u('/course/edit.php', ['category' => core_course_category::get_default()->id]); ?>">+ Create course</a>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="toolbar">
            <div class="tabs" role="tablist">
                <button class="tab<?php echo $enrolled || !$available ? ' active' : ''; ?>" role="tab" data-pane="enrolled" aria-selected="<?php echo $enrolled || !$available ? 'true' : 'false'; ?>">Enrolled Courses<span class="count"><?php echo count($enrolled); ?></span></button>
                <button class="tab<?php echo !$enrolled && $available ? ' active' : ''; ?>" role="tab" data-pane="available" aria-selected="<?php echo !$enrolled && $available ? 'true' : 'false'; ?>">Available Courses<span class="count"><?php echo count($available); ?></span></button>
            </div>
            <div class="filter">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.2" y2="16.2"/></svg>
                <input type="search" id="courseFilter" placeholder="Search courses" aria-label="Search courses">
            </div>
        </div>

        <div class="panel-pane" id="pane-enrolled"<?php echo $enrolled || !$available ? '' : ' hidden'; ?>>
            <div class="courses">
                <?php if (!$enrolled) : ?>
                    <div class="empty">You are not enrolled in any course yet. Browse <strong>Available Courses</strong> to get started.</div>
                <?php endif; ?>
                <?php foreach ($enrolled as $c) {
                    if ($c->percent === null) {
                        $meta = '<span class="tag muted">Enrolled</span>';
                        $btn = '<span>Open course</span>';
                    } else if ($c->percent >= 100) {
                        $meta = '<span class="tag done">&#10003; Completed</span>';
                        $btn = '<span>Review course</span>';
                    } else {
                        $p = round($c->percent);
                        $meta = '<span class="bar"><span data-w="' . $p . '"></span></span><span class="ccard-meta">' . $p . '% completed</span>';
                        $btn = '<span>' . ($p > 0 ? 'Continue' : 'Start course') . '</span>';
                    }
                    echo thsti_ac_card($c, $meta, $btn, thsti_ui::overview_url($c->id));
                } ?>
                <div class="no-match">No courses match your search.</div>
            </div>
        </div>

        <div class="panel-pane" id="pane-available"<?php echo !$enrolled && $available ? '' : ' hidden'; ?>>
            <div class="courses">
                <?php if (!$available) : ?>
                    <div class="empty">No other courses are available right now.</div>
                <?php endif; ?>
                <?php foreach ($available as $c) {
                    $cls = $c->enrollabel === 'Free' ? 'free' : ($c->enrollabel === 'By invitation' || $c->enrollabel === 'Guest access' ? 'muted' : 'paid');
                    $meta = '<span class="tag ' . $cls . '">' . s($c->enrollabel) . '</span>'
                        . ($c->categoryname ? '<span class="ccard-meta">' . $c->categoryname . '</span>' : '');
                    echo thsti_ac_card($c, $meta, '<span class="alt">View &amp; enrol</span>', thsti_ui::overview_url($c->id));
                } ?>
                <div class="no-match">No courses match your search.</div>
            </div>
        </div>
    </div>
</main>
<script>
(function() {
    var tabs = document.querySelectorAll('.tab'), input = document.getElementById('courseFilter');
    function filter() {
        var q = input.value.trim().toLowerCase();
        document.querySelectorAll('.panel-pane').forEach(function(pane) {
            var shown = 0;
            pane.querySelectorAll('.ccard').forEach(function(card) {
                var ok = !q || card.dataset.name.indexOf(q) !== -1;
                card.style.display = ok ? '' : 'none';
                if (ok) { shown++; }
            });
            var none = pane.querySelector('.no-match');
            none.style.display = (q && !shown && pane.querySelector('.ccard')) ? 'block' : 'none';
        });
    }
    tabs.forEach(function(tab) {
        tab.addEventListener('click', function() {
            tabs.forEach(function(t) { t.classList.remove('active'); t.setAttribute('aria-selected', 'false'); });
            tab.classList.add('active');
            tab.setAttribute('aria-selected', 'true');
            document.querySelectorAll('.panel-pane').forEach(function(p) { p.hidden = p.id !== 'pane-' + tab.dataset.pane; });
        });
    });
    input.addEventListener('input', filter);
})();
</script>
<?php echo thsti_ui::script(); ?>
</body>
</html>
