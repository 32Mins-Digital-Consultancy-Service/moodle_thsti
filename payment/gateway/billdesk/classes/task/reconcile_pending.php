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

namespace paygw_billdesk\task;

use paygw_billdesk\payment_processor;

/**
 * Asks BillDesk for the final status of orders that are still open, so payments are
 * delivered even if the user closed the browser and the webhook never arrived.
 *
 * @package    paygw_billdesk
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reconcile_pending extends \core\task\scheduled_task {

    /**
     * @return string
     */
    public function get_name(): string {
        return get_string('taskreconcile', 'paygw_billdesk');
    }

    /**
     * Checks up to 100 open orders between 15 minutes and 3 days old.
     */
    public function execute() {
        global $DB;

        $now = time();
        $records = $DB->get_records_select('paygw_billdesk',
            'status IN (:created, :pending) AND timecreated < :recent AND timecreated > :oldest',
            [
                'created' => payment_processor::STATUS_CREATED,
                'pending' => payment_processor::STATUS_PENDING,
                'recent' => $now - 15 * MINSECS,
                'oldest' => $now - 3 * DAYSECS,
            ],
            'timecreated ASC', '*', 0, 100);

        foreach ($records as $record) {
            try {
                $client = payment_processor::client_for_record($record);
                $transaction = $client->get_transaction($record->orderid);
                $updated = payment_processor::apply_transaction($record, $transaction, $client);
                mtrace("BillDesk order {$record->orderid}: {$updated->status}");
            } catch (\Throwable $e) {
                // An order the user never paid has no transaction at BillDesk; close it after a day.
                if ($record->status === payment_processor::STATUS_CREATED && $record->timecreated < $now - DAYSECS) {
                    $DB->update_record('paygw_billdesk', (object) [
                        'id' => $record->id,
                        'status' => payment_processor::STATUS_ABANDONED,
                        'timemodified' => $now,
                    ]);
                }
                mtrace("BillDesk order {$record->orderid}: " . $e->getMessage());
            }
        }
    }
}
