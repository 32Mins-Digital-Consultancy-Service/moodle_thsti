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
     * Verifies and applies a signed transaction response (browser return or webhook).
     *
     * @param string $jws
     * @return \stdClass The updated order record.
     */
    public static function process_signed_response(string $jws): \stdClass {
        global $DB;
        $unverified = billdesk_client::decode_unverified($jws);
        $orderid = clean_param($unverified['orderid'] ?? '', PARAM_ALPHANUMEXT);
        if ($orderid === '') {
            throw new \moodle_exception('invalidresponse', 'paygw_billdesk');
        }
        $record = $DB->get_record('paygw_billdesk', ['orderid' => $orderid], '*', MUST_EXIST);
        $client = self::client_for_record($record);
        $transaction = $client->verify($jws);
        return self::apply_transaction($record, $transaction, $client);
    }

    /**
     * Asks BillDesk for the current status of an order and applies it.
     *
     * @param string $orderid
     * @return \stdClass The updated order record.
     */
    public static function refresh_from_api(string $orderid): \stdClass {
        global $DB;
        $record = $DB->get_record('paygw_billdesk', ['orderid' => $orderid], '*', MUST_EXIST);
        if ($record->status === self::STATUS_SUCCESS) {
            return $record;
        }
        $client = self::client_for_record($record);
        return self::apply_transaction($record, $client->get_transaction($orderid), $client);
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
            if (!empty($transaction['transactionid'])) {
                $record->transactionid = substr((string) $transaction['transactionid'], 0, 64);
            }
            $record->timemodified = time();

            if ($authstatus === self::AUTH_SUCCESS) {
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
            return $record;
        } finally {
            $lock->release();
        }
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
