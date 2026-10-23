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
 * Adds a "Discussion Forum" (standard forum for general use) to the General section of every course
 * that has no subject forum yet. Used by the learner Discussion Forum page (my/forum.php).
 * Safe to run more than once.
 *
 *   sudo -u www-data php theme/lambda2/cli/create_discussion_forums.php [--courseid=N]
 *
 * @package   theme_lambda2
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/mod/forum/lib.php');

[$options] = cli_get_params(['courseid' => 0, 'help' => false], ['h' => 'help']);
if ($options['help']) {
    echo "Adds a Discussion Forum to courses without one.\n  --courseid=N  only this course\n";
    exit(0);
}

\core\cron::setup_user(get_admin());

$where = 'id <> :site';
$params = ['site' => SITEID];
if ($options['courseid']) {
    $where .= ' AND id = :cid';
    $params['cid'] = (int)$options['courseid'];
}

foreach ($DB->get_records_select('course', $where, $params, 'id') as $course) {
    $has = $DB->record_exists_select('forum', "course = :c AND type <> 'news'", ['c' => $course->id]);
    if ($has) {
        cli_writeln("Course {$course->id}: already has a discussion forum, skipped.");
        continue;
    }
    $moduleinfo = (object)[
        'modulename' => 'forum',
        'course' => $course->id,
        'section' => 0,
        'visible' => 1,
        'name' => 'Discussion Forum',
        'introeditor' => ['format' => FORMAT_HTML, 'itemid' => 0, 'text' => '<p>Ask subject-related questions about this course and discuss the topics with fellow learners. '
            . 'Our subject matter experts (SMEs) answer questions here.</p>'
            . '<p>For login, video or other technical issues, please use <strong>Help</strong> instead.</p>'],
        'type' => 'general',
        'forcesubscribe' => FORUM_CHOOSESUBSCRIBE,
        'trackingtype' => FORUM_TRACKING_OPTIONAL,
        'maxbytes' => 0,
        'maxattachments' => 3,
        'completion' => COMPLETION_TRACKING_NONE,
        'cmidnumber' => 'thsti_discussion_forum',
        'grade_forum' => 0,
        'assessed' => 0,
    ];
    $cm = create_module($moduleinfo);
    cli_writeln("Course {$course->id}: created Discussion Forum (cmid {$cm->coursemodule}).");
}
