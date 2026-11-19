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
 * Sets up the BRIC-THSTI sign-up form (/login/signup.php) and course registration form (course/registration.php).
 *
 * Creates the "Course registration" profile fields that store the forms' answers (safe to run again).
 * With --enable it also turns on email-based self-registration, allows login by email
 * and hides the guest login button.
 *
 *   php theme/lambda2/cli/setup_registration_fields.php [--enable]
 *
 * @package   theme_lambda2
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
// Load directly: works before the class cache knows these classes.
require_once(__DIR__ . '/../classes/thsti_signup.php');
require_once(__DIR__ . '/../classes/thsti_coursereg.php');

use theme_lambda2\thsti_coursereg;
use theme_lambda2\thsti_signup;

[$options] = cli_get_params(['enable' => false, 'help' => false], ['h' => 'help']);
if ($options['help']) {
    echo "Creates the registration profile fields. --enable also turns on self-registration.\n";
    exit(0);
}

$categoryname = 'Course registration';
$category = $DB->get_record('user_info_category', ['name' => $categoryname]);
if (!$category) {
    $category = (object)[
        'name' => $categoryname,
        'sortorder' => (int)$DB->get_field_sql('SELECT COALESCE(MAX(sortorder), 0) FROM {user_info_category}') + 1,
    ];
    $category->id = $DB->insert_record('user_info_category', $category);
    cli_writeln("Created category '$categoryname'.");
}

$sortorder = (int)$DB->get_field_sql('SELECT COALESCE(MAX(sortorder), 0) FROM {user_info_field} WHERE categoryid = ?',
    [$category->id]);
foreach (thsti_coursereg::PROFILE_FIELDS + thsti_signup::PROFILE_FIELDS as $shortname => $name) {
    if ($DB->record_exists('user_info_field', ['shortname' => $shortname])) {
        cli_writeln("  exists: $shortname");
        continue;
    }
    $DB->insert_record('user_info_field', (object)[
        'shortname' => $shortname,
        'name' => $name,
        'datatype' => 'text',
        'description' => '',
        'descriptionformat' => FORMAT_HTML,
        'categoryid' => $category->id,
        'sortorder' => ++$sortorder,
        'required' => 0,
        'locked' => 1,      // Learners see their answers; only admins change them.
        'visible' => 1,     // Visible to the learner and to staff who can see full profiles.
        'forceunique' => 0,
        'signup' => 0,      // The registration form adds its own fields.
        'defaultdata' => '',
        'defaultdataformat' => FORMAT_HTML,
        'param1' => 30,
        'param2' => 2048,
        'param3' => 0,
    ]);
    cli_writeln("  created: $shortname ($name)");
}

if ($options['enable']) {
    $auths = array_filter(explode(',', $CFG->auth ?? ''));
    if (!in_array('email', $auths)) {
        $auths[] = 'email';
        set_config('auth', implode(',', $auths));
    }
    set_config('registerauth', 'email');
    set_config('authloginviaemail', 1);
    set_config('guestloginbutton', 0);
    cli_writeln('Email-based self-registration enabled; login by email allowed; guest login button hidden.');
}

purge_all_caches();
cli_writeln('Done.');
