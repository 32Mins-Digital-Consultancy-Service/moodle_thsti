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
 * Creates a BillDesk order and sends the user to the BillDesk payment page.
 *
 * @package    paygw_billdesk
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use core_payment\helper;
use paygw_billdesk\billdesk_client;
use paygw_billdesk\payment_processor;

require_login();
require_sesskey();

$component = required_param('component', PARAM_COMPONENT);
$paymentarea = required_param('paymentarea', PARAM_AREA);
$itemid = required_param('itemid', PARAM_INT);
$description = optional_param('description', '', PARAM_TEXT);

$PAGE->set_url(new moodle_url('/payment/gateway/billdesk/pay.php'));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('popup');
$PAGE->set_title(get_string('gatewayname', 'paygw_billdesk'));

$config = (object) helper::get_gateway_configuration($component, $paymentarea, $itemid, 'billdesk');
$payable = helper::get_payable($component, $paymentarea, $itemid);
$currency = $payable->get_currency();
if ($currency !== 'INR') {
    throw new moodle_exception('currencynotsupported', 'paygw_billdesk', '', $currency);
}
$surcharge = helper::get_gateway_surcharge('billdesk');
$cost = helper::get_rounded_cost($payable->get_amount(), $currency, $surcharge);
$amount = number_format($cost, 2, '.', '');

$client = billdesk_client::from_config($config);
$now = time();
$record = (object) [
    'orderid' => billdesk_client::generate_order_id(),
    'component' => $component,
    'paymentarea' => $paymentarea,
    'itemid' => $itemid,
    'userid' => $USER->id,
    'accountid' => $payable->get_account_id(),
    'amount' => $amount,
    'currency' => $currency,
    'status' => payment_processor::STATUS_CREATED,
    'timecreated' => $now,
    'timemodified' => $now,
];
$record->id = $DB->insert_record('paygw_billdesk', $record);

// AdditionalInfo1..4 are echoed back by BillDesk and shown in their reports.
$msg = $client->build_payment_message($record->orderid, $amount, [
    $USER->email,
    'USER' . $USER->id,
    $description,
    $component . ' ' . $paymentarea . ' ' . $itemid,
]);

$cancelurl = payment_processor::retry_url($component, $paymentarea, $itemid);
$options = [
    'msg' => $msg,
    'options' => [
        'enableChildWindowPosting' => true,
        'enablePaymentRetry' => true,
        'retry_attempt_count' => 3,
    ],
    'callbackUrl' => (new moodle_url('/payment/gateway/billdesk/return.php'))->out(false),
];

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('gatewayname', 'paygw_billdesk'));
echo html_writer::tag('p', get_string('payintro', 'paygw_billdesk', (object) [
    'amount' => $amount,
    'orderid' => $record->orderid,
]));
echo html_writer::div(
    html_writer::tag('button', get_string('paywithbilldesk', 'paygw_billdesk'),
        ['type' => 'button', 'id' => 'paygw-billdesk-pay', 'class' => 'btn btn-primary me-2']) .
    html_writer::link($cancelurl, get_string('cancel'), ['class' => 'btn btn-secondary']),
    'mt-3');
echo html_writer::tag('p', get_string('widgetnotloaded', 'paygw_billdesk'),
    ['id' => 'paygw-billdesk-error', 'class' => 'alert alert-danger mt-3', 'hidden' => 'hidden']);
// The BillDesk widget calls the global jQuery ($.ajax), which Moodle does not expose. Load Moodle's own
// copy as a plain global (hiding RequireJS's define so it does not register an AMD module twice).
echo html_writer::script('window.paygwBilldeskDefine = window.define; window.define = undefined;');
$jquery = glob($CFG->dirroot . '/lib/jquery/jquery-*.min.js');
echo html_writer::tag('script', '', ['src' => (new moodle_url('/lib/jquery/' . basename(end($jquery))))->out(false)]);
echo html_writer::script('window.define = window.paygwBilldeskDefine;');
// The widget builds its BillDesk iframe as soon as it loads, and that iframe posts "readyToInitiate" when it
// can accept a payment. bdPayment.initialize() called before that is lost and leaves BillDesk's loader
// covering the page, so listen first and start only once the iframe is ready.
echo html_writer::script('window.paygwBilldeskReady = false;
window.addEventListener("message", function(e) {
    if (e.data === "readyToInitiate" && /(^|\.)billdesk\.com$/.test(new URL(e.origin).hostname)) {
        window.paygwBilldeskReady = true;
    }
});');
echo html_writer::tag('script', '', ['src' => $client->get_widget_url()]);
echo html_writer::script('(function() {
    var config = ' . json_encode($options, JSON_UNESCAPED_SLASHES) . ';
    var button = document.getElementById("paygw-billdesk-pay");
    var waiting = null;
    function start() {
        if (waiting) {
            return;
        }
        var tries = 0;
        button.disabled = true;
        waiting = setInterval(function() {
            if (window.bdPayment && window.paygwBilldeskReady) {
                clearInterval(waiting);
                waiting = null;
                button.disabled = false;
                window.bdPayment.initialize(config);
            } else if (++tries > 100) {
                clearInterval(waiting);
                waiting = null;
                button.disabled = false;
                document.getElementById("paygw-billdesk-error").hidden = false;
            }
        }, 150);
    }
    button.addEventListener("click", start);
    start();
})();');
echo $OUTPUT->footer();
