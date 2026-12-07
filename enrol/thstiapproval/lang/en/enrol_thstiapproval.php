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
 * Strings for enrol_thstiapproval.
 *
 * @package   enrol_thstiapproval
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Registration approval';
$string['pluginname_desc'] = 'Learners who submit the course registration form are added to the course as "Approval pending". '
    . 'Teachers or administrators approve them (the learner is enrolled and emailed) or reject them with a note.';
$string['privacy:metadata'] = 'The Registration approval enrolment plugin stores no personal data of its own; enrolments are kept in Moodle\'s standard enrolment tables.';
$string['thstiapproval:config'] = 'Configure Registration approval instances';
$string['thstiapproval:manage'] = 'Approve or reject course registrations';
$string['thstiapproval:unenrol'] = 'Unenrol users from the course (Registration approval)';

$string['pending'] = 'Approval pending';
$string['approve'] = 'Approve';
$string['reject'] = 'Reject';
$string['approveselected'] = 'Approve selected registrations';
$string['rejectselected'] = 'Reject selected registrations';
$string['approveconfirm'] = 'Approve these registrations? Each learner is enrolled in the course and receives an email.';
$string['rejectconfirm'] = 'Reject these registrations? Each learner is removed from the course and receives an email with the note below.';
$string['rejectone'] = 'Reject the registration of {$a->user} for {$a->course}?';
$string['rejectnote'] = 'Note to the learner (optional)';
$string['rejectnote_help'] = 'Included in the rejection email, for example the reason or what to do next.';
$string['approved'] = '{$a} registration(s) approved; the learners were enrolled and emailed.';
$string['rejected'] = '{$a} registration(s) rejected; the learners were emailed.';
$string['notpending'] = 'This registration is no longer pending.';

$string['approvedsubject'] = 'You are now enrolled: {$a}';
$string['approvedbody'] = 'Dear {$a->firstname},

Your registration for "{$a->course}" has been approved. You are now enrolled — start learning:
{$a->url}

Regards,
BRIC-THSTI LMS';
$string['approvedbodyhtml'] = '<p>Dear {$a->firstname},</p><p>Your registration for <strong>{$a->course}</strong> has been approved. You are now enrolled — start learning:</p><p><a href="{$a->url}">{$a->url}</a></p><p>Regards,<br>BRIC-THSTI LMS</p>';
$string['rejectedsubject'] = 'Course registration not approved: {$a}';
$string['rejectedbody'] = 'Dear {$a->firstname},

Your registration for "{$a->course}" has not been approved.
{$a->note}
You can review the course and register again at:
{$a->url}

Regards,
BRIC-THSTI LMS';
$string['rejectedbodyhtml'] = '<p>Dear {$a->firstname},</p><p>Your registration for <strong>{$a->course}</strong> has not been approved.</p>{$a->notehtml}<p>You can review the course and register again at: <a href="{$a->url}">{$a->url}</a></p><p>Regards,<br>BRIC-THSTI LMS</p>';
$string['rejectednotelabel'] = 'Note from THSTI:';
