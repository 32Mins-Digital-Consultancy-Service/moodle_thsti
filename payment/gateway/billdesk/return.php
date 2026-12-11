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
 * Return URL ("ru") that BillDesk posts the user back to after payment.
 *
 * @package    paygw_billdesk
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use core\output\notification;
use core_payment\helper;
use paygw_billdesk\payment_processor;

$jws = optional_param('transaction_response', '', PARAM_RAW_TRIMMED);
$orderid = optional_param('orderid', '', PARAM_ALPHANUMEXT);

$PAGE->set_url(new moodle_url('/payment/gateway/billdesk/return.php'));
$PAGE->set_context(context_system::instance());

try {
    if ($jws !== '') {
        $record = payment_processor::process_signed_response($jws);
    } else if ($orderid !== '') {
        // No signed response (e.g. the user cancelled): ask BillDesk directly.
        $record = payment_processor::refresh_from_api($orderid);
    } else {
        throw new moodle_exception('invalidresponse', 'paygw_billdesk');
    }
} catch (Throwable $e) {
    debugging('BillDesk return failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
    redirect(new moodle_url('/'), get_string('paymentnotverified', 'paygw_billdesk'), null,
        notification::NOTIFY_ERROR);
}

$url = helper::get_success_url($record->component, $record->paymentarea, (int) $record->itemid);

switch ($record->status) {
    case payment_processor::STATUS_SUCCESS:
        redirect($url, get_string('paymentsuccessful', 'paygw_billdesk'), 0, notification::NOTIFY_SUCCESS);
        break;
    case payment_processor::STATUS_PENDING:
        redirect($url, get_string('paymentpending', 'paygw_billdesk'), null, notification::NOTIFY_WARNING);
        break;
    case payment_processor::STATUS_REVIEW:
        redirect($url, get_string('paymentreview', 'paygw_billdesk'), null, notification::NOTIFY_WARNING);
        break;
    default:
        redirect($url, get_string('paymentfailed', 'paygw_billdesk'), null, notification::NOTIFY_ERROR);
}
