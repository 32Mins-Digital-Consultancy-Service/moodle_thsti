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
 * BRIC-THSTI learner "Discussion Forum": subject discussions with subject matter experts (SMEs).
 *
 * Lists the subject forums (every forum except Announcements) of the learner's courses and the
 * latest discussions. Platform / technical questions belong in Help (my/help.php).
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
$PAGE->set_url(new moodle_url('/my/forum.php'));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title('Discussion Forum');

$courses = thsti_ui::my_courses();
$forums = thsti_ui::discussion_forums($courses);
$discussions = thsti_ui::recent_discussions($forums, 15);

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="<?php echo s(current_language()); ?>">
<head>
<?php echo thsti_ui::head('Discussion Forum'); ?>
<style>
.page-title { font-size: 24px; font-weight: 800; color: var(--navy); }
.page-sub { font-size: 15px; color: var(--muted); margin: 4px 0 18px; max-width: 760px; }
.scope { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 20px; }
.scope .panel h2 { font-size: 15px; margin-bottom: 4px; }
.scope .panel p { font-size: 14px; color: var(--body); line-height: 1.55; }
.scope .panel.forum { border-left: 4px solid var(--navy); }
.scope .panel.help { border-left: 4px solid var(--yellow); }
.scope a.lnk { display: inline-block; margin-top: 8px; font-weight: 700; color: var(--navy); text-decoration: underline; font-size: 14px; }
.grid { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 18px; align-items: start; }
.sec-title { font-size: 17px; font-weight: 700; color: var(--navy); margin-bottom: 10px; }
.forum-card { background: #fff; border: 1px solid var(--line); border-radius: 10px; padding: 16px 18px; margin-bottom: 10px; }
.forum-card .fn { font-size: 16px; font-weight: 800; color: var(--ink); }
.forum-card .fc { font-size: 13px; color: var(--muted); margin-top: 2px; }
.forum-card .fi { font-size: 14px; color: var(--body); margin-top: 8px; line-height: 1.55; }
.forum-card .fa { display: flex; gap: 10px; margin-top: 12px; flex-wrap: wrap; }
.btn { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; font-weight: 700; padding: 9px 16px; border-radius: 6px; }
.btn.primary { background: var(--yellow); color: var(--ink); }
.btn.primary:hover { background: #F2B807; }
.btn.outline { border: 1px solid var(--navy); color: var(--navy); background: #fff; }
.btn.outline:hover { background: var(--navy); color: #fff; }
.disc { display: block; background: #fff; border: 1px solid var(--line); border-radius: 8px; padding: 12px 14px; margin-bottom: 8px; }
.disc:hover { border-color: var(--navy); }
.disc .dt { font-size: 15px; font-weight: 700; color: var(--ink); }
.disc .dm { font-size: 13px; color: var(--muted); margin-top: 3px; }
@media (max-width: 1100px) { .grid { grid-template-columns: 1fr; } }
@media (max-width: 700px) { .scope { grid-template-columns: 1fr; } }
</style>
</head>
<body>
<?php echo thsti_ui::sidebar('forum'); ?>
<main class="main">
    <?php echo thsti_ui::topbar(); ?>

    <h1 class="page-title">Discussion Forum</h1>
    <p class="page-sub">Ask subject-related questions and discuss course topics with fellow learners and our subject matter experts (SMEs).</p>

    <div class="scope">
        <div class="panel forum">
            <h2>Discussion Forum: academic questions</h2>
            <p>Questions about the course content, concepts, regulations or case studies. Answered by subject matter experts and peers.</p>
        </div>
        <div class="panel help">
            <h2>Help: platform &amp; technical support</h2>
            <p>Login, password, video playback, progress or certificate issues are handled by the support team.</p>
            <a class="lnk" href="<?php echo s(thsti_ui::url('/my/help.php')); ?>">Go to Help &rarr;</a>
        </div>
    </div>

    <div class="grid">
        <div>
            <div class="sec-title">Course forums</div>
            <?php if (!$forums) : ?>
                <div class="empty">No discussion forum is available in your courses yet.</div>
            <?php endif; ?>
            <?php foreach ($forums as $f) : ?>
                <div class="forum-card">
                    <div class="fn"><?php echo $f->name; ?></div>
                    <div class="fc"><?php echo $f->coursename; ?> &middot; <?php echo $f->discussions; ?> discussion<?php echo $f->discussions == 1 ? '' : 's'; ?></div>
                    <?php if ($f->intro) : ?><div class="fi"><?php echo s($f->intro); ?></div><?php endif; ?>
                    <div class="fa">
                        <a class="btn primary" href="<?php echo s($f->posturl); ?>">+ Ask a question</a>
                        <a class="btn outline" href="<?php echo s($f->url); ?>">View discussions</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div>
            <div class="sec-title">Latest discussions</div>
            <?php if (!$discussions) : ?>
                <div class="empty">No discussions yet. Be the first to ask a question.</div>
            <?php endif; ?>
            <?php foreach ($discussions as $d) : ?>
                <a class="disc" href="<?php echo s($d->url); ?>">
                    <div class="dt"><?php echo $d->subject; ?></div>
                    <div class="dm"><?php echo s($d->author); ?> &middot; <?php echo $d->replies; ?> repl<?php echo $d->replies == 1 ? 'y' : 'ies'; ?> &middot; <?php echo userdate($d->timemodified, '%d %b %Y'); ?></div>
                    <div class="dm"><?php echo $d->forumname; ?> &middot; <?php echo $d->coursename; ?></div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</main>
<?php echo thsti_ui::script(); ?>
</body>
</html>
