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

// BillDesk is strict about characters in additional_info, so keep it simple.
$infotext = core_text::substr(trim(preg_replace('/[^A-Za-z0-9 .,_-]/', '', $description)), 0, 100);
$orderdate = new DateTime('now', new DateTimeZone('Asia/Kolkata'));

try {
    $order = $client->create_order([
        'orderid' => $record->orderid,
        'amount' => $amount,
        'order_date' => $orderdate->format('c'),
        'currency' => '356', // ISO 4217 numeric code for INR.
        'ru' => (new moodle_url('/payment/gateway/billdesk/return.php'))->out(false),
        'itemcode' => !empty($config->itemcode) ? $config->itemcode : 'DIRECT',
        'additional_info' => [
            'additional_info1' => $infotext !== '' ? $infotext : 'NA',
            'additional_info2' => (string) $USER->id,
        ],
        'device' => [
            'init_channel' => 'internet',
            'ip' => getremoteaddr(),
            'user_agent' => core_useragent::get_user_agent_string() ?: 'NA',
            'accept_header' => 'text/html',
        ],
    ]);
    $link = billdesk_client::find_redirect_link($order);
} catch (Throwable $e) {
    $DB->update_record('paygw_billdesk', (object) [
        'id' => $record->id,
        'status' => payment_processor::STATUS_FAILED,
        'timemodified' => time(),
    ]);
    throw $e;
}

if (!empty($order['bdorderid'])) {
    $DB->set_field('paygw_billdesk', 'bdorderid', substr((string) $order['bdorderid'], 0, 64), ['id' => $record->id]);
}

// Auto-submitting form to the BillDesk payment page, with a button as a fallback.
echo $OUTPUT->header();
echo html_writer::start_tag('form', [
    'id' => 'paygw-billdesk-redirect',
    'method' => strtoupper($link['method'] ?? 'POST'),
    'action' => $link['href'],
]);
foreach (($link['parameters'] ?? []) as $name => $value) {
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => (string) $value]);
}
echo html_writer::tag('p', get_string('redirecting', 'paygw_billdesk'));
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'class' => 'btn btn-primary',
    'value' => get_string('continuetobilldesk', 'paygw_billdesk'),
]);
echo html_writer::end_tag('form');
$PAGE->requires->js_init_code("document.getElementById('paygw-billdesk-redirect').submit();", true);
echo $OUTPUT->footer();
