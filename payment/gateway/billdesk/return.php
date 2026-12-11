<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * callbackUrl for the BillDesk checkout widget.
 *
 * Step 1: BillDesk posts the signed "msg" here (a cross-site POST, so the learner's
 * session cookie may not be sent). It is verified and applied without touching the
 * session, then the browser is redirected to step 2.
 * Step 2: a normal GET with the learner's session shows the outcome.
 *
 * @package    paygw_billdesk
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if (!empty($_POST['msg']) || !empty($_GET['msg'])) {
    define('NO_MOODLE_COOKIES', true);
}

require_once(__DIR__ . '/../../../config.php');

use core\output\notification;
use core_payment\helper;
use paygw_billdesk\payment_processor;

$PAGE->set_url(new moodle_url('/payment/gateway/billdesk/return.php'));
$PAGE->set_context(context_system::instance());

$msg = optional_param('msg', '', PARAM_RAW_TRIMMED);
if ($msg !== '') {
    $orderid = clean_param(explode('|', $msg)[1] ?? '', PARAM_ALPHANUMEXT);
    try {
        payment_processor::process_response($msg);
    } catch (Throwable $e) {
        // Leave the order open: the webhook or the reconcile task will settle it.
        debugging('BillDesk return failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
    }
    redirect(new moodle_url('/payment/gateway/billdesk/return.php', ['orderid' => $orderid]));
}

require_login(null, false);
$orderid = required_param('orderid', PARAM_ALPHANUMEXT);
$record = $DB->get_record('paygw_billdesk', ['orderid' => $orderid, 'userid' => $USER->id]);
if (!$record) {
    redirect(new moodle_url('/'), get_string('paymentnotverified', 'paygw_billdesk'), null,
        notification::NOTIFY_ERROR);
}

if (in_array($record->status, [payment_processor::STATUS_CREATED, payment_processor::STATUS_PENDING], true)) {
    // The response did not arrive or could not be verified: ask BillDesk directly.
    try {
        $record = payment_processor::refresh_from_api($record);
    } catch (Throwable $e) {
        debugging('BillDesk status query failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
    }
}

$url = helper::get_success_url($record->component, $record->paymentarea, (int) $record->itemid);
if ($record->status !== payment_processor::STATUS_SUCCESS) {
    $url = payment_processor::retry_url($record->component, $record->paymentarea, (int) $record->itemid);
}
switch ($record->status) {
    case payment_processor::STATUS_SUCCESS:
        redirect($url, get_string('paymentsuccessful', 'paygw_billdesk'), 0, notification::NOTIFY_SUCCESS);
        break;
    case payment_processor::STATUS_CREATED:
        redirect($url, get_string('paymentnotverified', 'paygw_billdesk'), null, notification::NOTIFY_WARNING);
        break;
    case payment_processor::STATUS_PENDING:
        redirect($url, get_string('paymentpending', 'paygw_billdesk'), null, notification::NOTIFY_WARNING);
        break;
    case payment_processor::STATUS_REVIEW:
        redirect($url, get_string('paymentreview', 'paygw_billdesk'), null, notification::NOTIFY_WARNING);
        break;
    default:
        $message = get_string('paymentfailed', 'paygw_billdesk');
        if (!empty($record->errordescription) && $record->errordescription !== 'NA') {
            $message .= ' (' . s($record->errordescription) . ')';
        }
        redirect($url, $message, null, notification::NOTIFY_ERROR);
}
