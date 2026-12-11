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

namespace paygw_billdesk;

use core_payment\helper;

/**
 * Applies BillDesk transaction results to Moodle orders.
 *
 * The browser return, the webhook and the reconciliation task all funnel through
 * apply_transaction(), which is locked per order so a payment is recorded and
 * delivered exactly once no matter which of them arrives first.
 *
 * @package    paygw_billdesk
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class payment_processor {

    /** Order created in Moodle, user not yet back from BillDesk. */
    public const STATUS_CREATED = 'created';
    /** BillDesk reported the payment as pending. */
    public const STATUS_PENDING = 'pending';
    /** Paid and delivered. */
    public const STATUS_SUCCESS = 'success';
    /** Payment failed or was cancelled. */
    public const STATUS_FAILED = 'failed';
    /** Paid, but the amount did not match. Needs manual review. */
    public const STATUS_REVIEW = 'review';
    /** Never completed. */
    public const STATUS_ABANDONED = 'abandoned';

    /** BillDesk auth_status for a successful payment. */
    public const AUTH_SUCCESS = '0300';
    /** BillDesk auth_status for a pending payment. */
    public const AUTH_PENDING = '0002';

    /** Email a payment receipt to the learner on success. Off for now. */
    public const SEND_RECEIPTS = false;

    /** Query API refund statuses: 0699 cancelled, 0799 refunded. */
    public const REFUND_STATUSES = ['0699', '0799'];

    /**
     * Builds the API client for the payment account an order belongs to.
     *
     * @param \stdClass $record paygw_billdesk record.
     * @return billdesk_client
     */
    public static function client_for_record(\stdClass $record): billdesk_client {
        $config = (object) helper::get_gateway_configuration($record->component, $record->paymentarea,
            (int) $record->itemid, 'billdesk');
        return billdesk_client::from_config($config);
    }

    /**
     * Verifies and applies a payment response "msg" (browser callback or server-to-server).
     *
     * @param string $msg
     * @return \stdClass The updated order record.
     */
    public static function process_response(string $msg): \stdClass {
        global $DB;

        $tokens = explode('|', trim($msg));
        $orderid = clean_param($tokens[1] ?? '', PARAM_ALPHANUMEXT);
        if ($orderid === '') {
            throw new \moodle_exception('invalidresponse', 'paygw_billdesk');
        }
        $record = $DB->get_record('paygw_billdesk', ['orderid' => $orderid], '*', MUST_EXIST);
        $client = self::client_for_record($record);
        return self::apply_transaction($record, $client->parse_payment_response($msg), $client);
    }

    /**
     * Asks BillDesk (Online Query API) for the current status of an order and applies it.
     *
     * @param \stdClass $record
     * @return \stdClass The updated order record.
     */
    public static function refresh_from_api(\stdClass $record): \stdClass {
        if ($record->status === self::STATUS_SUCCESS) {
            return $record;
        }
        $client = self::client_for_record($record);
        return self::apply_transaction($record, $client->query($record->orderid), $client);
    }

    /**
     * Applies a verified BillDesk transaction to an order.
     *
     * @param \stdClass $record
     * @param array $transaction Verified transaction payload.
     * @param billdesk_client $client
     * @return \stdClass
     */
    public static function apply_transaction(\stdClass $record, array $transaction, billdesk_client $client): \stdClass {
        global $DB;

        if (($transaction['orderid'] ?? '') !== $record->orderid ||
                ($transaction['mercid'] ?? '') !== $client->get_merchantid()) {
            throw new \moodle_exception('responsemismatch', 'paygw_billdesk');
        }

        $lockfactory = \core\lock\lock_config::get_lock_factory('paygw_billdesk');
        $lock = $lockfactory->get_lock('order_' . $record->orderid, 30);
        if (!$lock) {
            throw new \moodle_exception('lockfailed', 'paygw_billdesk');
        }

        try {
            // Re-read inside the lock: another request may have finished this order.
            $record = $DB->get_record('paygw_billdesk', ['id' => $record->id], '*', MUST_EXIST);
            if ($record->status === self::STATUS_SUCCESS) {
                return $record;
            }

            $authstatus = (string) ($transaction['auth_status'] ?? '');
            $record->authstatus = substr($authstatus, 0, 10);
            foreach (['transactionid' => 64, 'bankreference' => 64, 'txndate' => 30] as $field => $length) {
                $value = (string) ($transaction[$field] ?? '');
                if ($value !== '' && $value !== 'NA') {
                    $record->$field = substr($value, 0, $length);
                }
            }
            $record->errordescription = substr((string) ($transaction['error_description'] ?? ''), 0, 255);
            $record->timemodified = time();

            $refunded = in_array($transaction['refund_status'] ?? 'NA', self::REFUND_STATUSES, true);
            if ($authstatus === self::AUTH_SUCCESS && !$refunded) {
                if (!self::amounts_match($record->amount, $transaction['amount'] ?? null)) {
                    debugging("BillDesk order {$record->orderid}: paid amount does not match the order amount.",
                        DEBUG_NORMAL);
                    $record->status = self::STATUS_REVIEW;
                } else {
                    if (empty($record->paymentid)) {
                        $record->paymentid = helper::save_payment((int) $record->accountid, $record->component,
                            $record->paymentarea, (int) $record->itemid, (int) $record->userid,
                            (float) $record->amount, $record->currency, 'billdesk');
                        // Persist straight away so a delivery failure never records the payment twice.
                        $DB->update_record('paygw_billdesk', $record);
                    }
                    helper::deliver_order($record->component, $record->paymentarea, (int) $record->itemid,
                        (int) $record->paymentid, (int) $record->userid);
                    $record->status = self::STATUS_SUCCESS;
                }
            } else if ($authstatus === self::AUTH_PENDING) {
                $record->status = self::STATUS_PENDING;
            } else {
                $record->status = self::STATUS_FAILED;
            }

            $DB->update_record('paygw_billdesk', $record);
            // Receipt emails are switched off for now (THSTI request, Dec 2026). To turn them on,
            // set SEND_RECEIPTS to true; receipt::send() runs once per order.
            if (self::SEND_RECEIPTS && $record->status === self::STATUS_SUCCESS) {
                try {
                    receipt::send($record);
                } catch (\Throwable $e) {
                    debugging("BillDesk order {$record->orderid}: receipt email failed: " . $e->getMessage(),
                        DEBUG_NORMAL);
                }
            }
            return $record;
        } finally {
            $lock->release();
        }
    }

    /**
     * Where to send the learner when a payment is cancelled or did not succeed: the BRIC-THSTI
     * course payment page for course fees, otherwise the item's own page.
     *
     * @param string $component
     * @param string $paymentarea
     * @param int $itemid
     * @return \moodle_url
     */
    public static function retry_url(string $component, string $paymentarea, int $itemid): \moodle_url {
        global $CFG, $DB;
        if ($component === 'enrol_fee' && file_exists($CFG->dirroot . '/course/payment.php')) {
            $courseid = $DB->get_field('enrol', 'courseid', ['id' => $itemid]);
            if ($courseid) {
                return new \moodle_url('/course/payment.php', ['id' => $courseid]);
            }
        }
        return helper::get_success_url($component, $paymentarea, $itemid);
    }

    /**
     * Compares the stored amount with the amount BillDesk reports.
     *
     * @param string $expected
     * @param mixed $actual
     * @return bool
     */
    public static function amounts_match(string $expected, $actual): bool {
        if ($actual === null || !is_numeric($actual)) {
            return false;
        }
        return abs((float) $expected - (float) $actual) < 0.005;
    }
}
