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

namespace paygw_billdesk\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\writer;

/**
 * Privacy provider for the BillDesk payment gateway.
 *
 * @package    paygw_billdesk
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements \core_privacy\local\metadata\provider, \core_payment\privacy\paygw_provider {

    /**
     * Describes the data stored and sent to BillDesk.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_external_location_link('billdesk', [
            'email' => 'privacy:metadata:billdesk:email',
            'userid' => 'privacy:metadata:billdesk:userid',
            'description' => 'privacy:metadata:billdesk:description',
            'amount' => 'privacy:metadata:billdesk:amount',
            'orderid' => 'privacy:metadata:billdesk:orderid',
        ], 'privacy:metadata:billdesk');

        $collection->add_database_table('paygw_billdesk', [
            'userid' => 'privacy:metadata:paygw_billdesk:userid',
            'orderid' => 'privacy:metadata:paygw_billdesk:orderid',
            'transactionid' => 'privacy:metadata:paygw_billdesk:transactionid',
            'amount' => 'privacy:metadata:paygw_billdesk:amount',
            'status' => 'privacy:metadata:paygw_billdesk:status',
            'timecreated' => 'privacy:metadata:paygw_billdesk:timecreated',
        ], 'privacy:metadata:paygw_billdesk');

        return $collection;
    }

    /**
     * Exports the BillDesk details of a payment.
     *
     * @param \context $context
     * @param array $subcontext
     * @param \stdClass $payment
     */
    public static function export_payment_data(\context $context, array $subcontext, \stdClass $payment) {
        global $DB;
        $subcontext[] = get_string('gatewayname', 'paygw_billdesk');
        $record = $DB->get_record('paygw_billdesk', ['paymentid' => $payment->id]);
        if ($record) {
            writer::with_context($context)->export_data($subcontext, (object) [
                'orderid' => $record->orderid,
                'transactionid' => $record->transactionid,
                'amount' => $record->amount,
                'status' => $record->status,
            ]);
        }
    }

    /**
     * Deletes BillDesk records for the given payments.
     *
     * @param string $paymentsql
     * @param array $paymentparams
     */
    public static function delete_data_for_payment_sql(string $paymentsql, array $paymentparams) {
        global $DB;
        $DB->delete_records_select('paygw_billdesk', "paymentid IN ({$paymentsql})", $paymentparams);
    }
}
