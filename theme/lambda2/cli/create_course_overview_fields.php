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
 * Creates the course custom fields used by the BRIC-THSTI course overview page
 * (course/course_overview.php). Safe to run more than once.
 *
 *   sudo -u www-data php theme/lambda2/cli/create_course_overview_fields.php
 *
 * Fields (category "Course overview", only visible to course editors on the course settings form):
 *   learningobjectives  textarea  "What you will learn", one point per line
 *   skills              text      comma-separated skills
 *   duration            text      e.g. "1h 30m"
 *
 * @package   theme_lambda2
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');

$handler = \core_course\customfield\course_handler::create();
$fields = [
    'learningobjectives' => ['textarea', 'What you will learn (one point per line)'],
    'skills' => ['text', 'Skills (comma separated)'],
    'duration' => ['text', 'Course duration (e.g. 1h 30m)'],
];

$existing = [];
foreach ($handler->get_fields() as $field) {
    $existing[$field->get('shortname')] = true;
}

$categoryid = null;
foreach ($handler->get_categories_with_fields() as $category) {
    if ($category->get('name') === 'Course overview') {
        $categoryid = $category->get('id');
    }
}
if (!$categoryid) {
    $categoryid = $handler->create_category('Course overview');
    mtrace("Created category 'Course overview' ($categoryid)");
}

foreach ($fields as $shortname => [$type, $name]) {
    if (isset($existing[$shortname])) {
        mtrace("Field '$shortname' already exists - skipped");
        continue;
    }
    $config = ['required' => 0, 'uniquevalues' => 0, 'locked' => 0, 'visibility' => 0];
    if ($type === 'textarea') {
        $config += ['defaultvalue' => '', 'defaultvalueformat' => FORMAT_HTML];
    } else {
        $config += ['defaultvalue' => '', 'displaysize' => 50, 'maxlength' => 1333, 'ispassword' => 0, 'link' => '', 'linktarget' => ''];
    }
    $field = \core_customfield\field_controller::create(0, (object)[
        'type' => $type,
        'name' => $name,
        'shortname' => $shortname,
        'categoryid' => $categoryid,
        'description' => '',
        'descriptionformat' => FORMAT_HTML,
        'configdata' => json_encode($config),
    ]);
    $field->save();
    mtrace("Created field '$shortname' ($type)");
}
\cache_helper::purge_by_event('changesincoursecat');
mtrace('Done.');
