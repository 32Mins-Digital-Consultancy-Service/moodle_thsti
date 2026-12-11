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

$string['apibaseurl'] = 'API base URL override';
$string['apibaseurl_help'] = 'Leave empty to use the standard BillDesk URL for the selected environment. Only set this if BillDesk gave you a different API host during onboarding.';
$string['apierror'] = 'BillDesk returned an error: {$a}';
$string['clientid'] = 'Client ID';
$string['clientid_help'] = 'The client ID issued by BillDesk. It is sent in the header of every signed request.';
$string['continuetobilldesk'] = 'Continue to BillDesk';
$string['currencynotsupported'] = 'BillDesk only accepts payments in INR, but this item is priced in {$a}.';
$string['environment'] = 'Environment';
$string['environment_help'] = 'Use UAT while testing with your BillDesk test credentials, and switch to Production once BillDesk has approved your integration.';
$string['environment_live'] = 'Production';
$string['environment_uat'] = 'UAT (testing)';
$string['gatewaydescription'] = 'BillDesk is an authorised payment gateway for processing card, UPI, net banking and wallet payments in India.';
$string['gatewayname'] = 'BillDesk';
$string['gatewaynotconfigured'] = 'The BillDesk gateway is not fully configured for this payment account.';
$string['invalidresponse'] = 'The response from BillDesk could not be read.';
$string['invalidsignature'] = 'The signature on the BillDesk response is not valid.';
$string['itemcode'] = 'Item code';
$string['itemcode_help'] = 'The item code agreed with BillDesk. Most merchants use DIRECT.';
$string['lockfailed'] = 'This order is already being processed. Please try again in a moment.';
$string['merchantid'] = 'Merchant ID';
$string['merchantid_help'] = 'Your BillDesk merchant ID (mercid).';
$string['noredirectlink'] = 'BillDesk did not return a payment page link for this order.';
$string['paymentfailed'] = 'Your payment was not successful. If your account was debited, the amount will be refunded by your bank.';
$string['paymentnotverified'] = 'We could not verify your payment. If money was taken from your account, it will be matched automatically within a few minutes; otherwise please contact the site administrator.';
$string['paymentpending'] = 'Your payment is still being confirmed by the bank. You will get access automatically once it is confirmed.';
$string['paymentreview'] = 'Your payment needs to be reviewed by the site administrator before access is granted.';
$string['paymentsuccessful'] = 'Payment successful. Thank you!';
$string['pluginname'] = 'BillDesk';
$string['pluginname_desc'] = 'The BillDesk plugin allows you to receive payments via BillDesk.';
$string['privacy:metadata:billdesk'] = 'To process a payment, some data is sent to BillDesk.';
$string['privacy:metadata:billdesk:amount'] = 'The amount being paid.';
$string['privacy:metadata:billdesk:ip'] = 'The IP address of the user making the payment.';
$string['privacy:metadata:billdesk:orderid'] = 'The order reference for the payment.';
$string['privacy:metadata:billdesk:useragent'] = 'The browser user agent of the user making the payment.';
$string['privacy:metadata:paygw_billdesk'] = 'Stores the BillDesk orders created for payments.';
$string['privacy:metadata:paygw_billdesk:amount'] = 'The amount of the order.';
$string['privacy:metadata:paygw_billdesk:orderid'] = 'The order reference sent to BillDesk.';
$string['privacy:metadata:paygw_billdesk:status'] = 'The status of the order.';
$string['privacy:metadata:paygw_billdesk:timecreated'] = 'The time the order was created.';
$string['privacy:metadata:paygw_billdesk:transactionid'] = 'The BillDesk transaction id.';
$string['privacy:metadata:paygw_billdesk:userid'] = 'The user who made the payment.';
$string['redirecting'] = 'Redirecting you to BillDesk to complete your payment…';
$string['responsemismatch'] = 'The BillDesk response does not match the order it claims to belong to.';
$string['secretkey'] = 'Secret key';
$string['secretkey_help'] = 'The HMAC secret key issued by BillDesk, used to sign requests and verify responses (HS256).';
$string['taskreconcile'] = 'Check the status of pending BillDesk payments';
