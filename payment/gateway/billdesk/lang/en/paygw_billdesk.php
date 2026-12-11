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
 * Strings for the BillDesk payment gateway.
 *
 * @package    paygw_billdesk
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['apierror'] = 'BillDesk returned an error: {$a}';
$string['billdeskurls'] = 'URLs to give BillDesk';
$string['billdeskurls_desc'] = 'Return (callback) URL: <code>{$a->return}</code><br>Server-to-server response URL: <code>{$a->webhook}</code>';
$string['checksumkey'] = 'Checksum key';
$string['checksumkey_help'] = 'The checksum (HMAC) key issued by BillDesk. It signs every payment request and verifies every response. Keep it secret.';
$string['currencynotsupported'] = 'BillDesk only accepts payments in INR, but this item is priced in {$a}.';
$string['gatewaydescription'] = 'BillDesk is an authorised payment gateway for processing card, UPI, net banking and wallet payments in India.';
$string['gatewayname'] = 'BillDesk';
$string['gatewaynotconfigured'] = 'The BillDesk gateway is not fully configured for this payment account.';
$string['invalidresponse'] = 'The response from BillDesk could not be read.';
$string['invalidsignature'] = 'The checksum on the BillDesk response is not valid.';
$string['lockfailed'] = 'This order is already being processed. Please try again in a moment.';
$string['merchantid'] = 'Merchant ID';
$string['merchantid_help'] = 'Your BillDesk Merchant ID (for example THSTI, or BDSKUATY for BillDesk testing).';
$string['payintro'] = 'Amount to pay: <strong>INR {$a->amount}</strong><br>Order number: {$a->orderid}<br>The BillDesk payment window opens automatically. If it does not, click the button below.';
$string['paymentfailed'] = 'Your payment was not successful. If your account was debited, the amount will be refunded by your bank.';
$string['paymentnotverified'] = 'We could not verify your payment. If money was taken from your account, it will be matched automatically within a few minutes; otherwise please contact the site administrator.';
$string['paymentpending'] = 'Your payment is still being confirmed by the bank. You will get access automatically once it is confirmed.';
$string['paymentreview'] = 'Your payment needs to be reviewed by the site administrator before access is granted.';
$string['paymentsuccessful'] = 'Payment successful. Thank you!';
$string['paywithbilldesk'] = 'Pay with BillDesk';
$string['pluginname'] = 'BillDesk';
$string['pluginname_desc'] = 'The BillDesk plugin allows you to receive payments via BillDesk.';
$string['privacy:metadata:billdesk'] = 'To process a payment, some data is sent to BillDesk.';
$string['privacy:metadata:billdesk:amount'] = 'The amount being paid.';
$string['privacy:metadata:billdesk:description'] = 'The description of the item being paid for.';
$string['privacy:metadata:billdesk:email'] = 'The email address of the user making the payment.';
$string['privacy:metadata:billdesk:orderid'] = 'The order reference for the payment.';
$string['privacy:metadata:billdesk:userid'] = 'The id of the user making the payment.';
$string['privacy:metadata:paygw_billdesk'] = 'Stores the BillDesk orders created for payments.';
$string['privacy:metadata:paygw_billdesk:amount'] = 'The amount of the order.';
$string['privacy:metadata:paygw_billdesk:orderid'] = 'The order reference sent to BillDesk.';
$string['privacy:metadata:paygw_billdesk:status'] = 'The status of the order.';
$string['privacy:metadata:paygw_billdesk:timecreated'] = 'The time the order was created.';
$string['privacy:metadata:paygw_billdesk:transactionid'] = 'The BillDesk transaction id.';
$string['privacy:metadata:paygw_billdesk:userid'] = 'The user who made the payment.';
$string['queryurl'] = 'Query API URL';
$string['queryurl_help'] = 'BillDesk Online Query API, used to confirm payments whose response did not arrive. Leave empty for the default (https://www.billdesk.com/pgidsk/PGIQueryController). This server\'s public IP address must be whitelisted by BillDesk.';
$string['responsemismatch'] = 'The BillDesk response does not match the order it claims to belong to.';
$string['securityid'] = 'Security ID';
$string['securityid_help'] = 'The Security ID issued by BillDesk with your Merchant ID (for example thsti).';
$string['taskreconcile'] = 'Check the status of pending BillDesk payments';
$string['widgetnotloaded'] = 'The BillDesk payment window could not be loaded. Please check your internet connection, disable pop-up or script blockers for this site, and try again.';
$string['widgeturl'] = 'Checkout widget URL';
$string['widgeturl_help'] = 'The BillDesk checkout script. Leave empty for the default (https://pgi.billdesk.com/payments-checkout-widget/src/app.bundle.js).';
