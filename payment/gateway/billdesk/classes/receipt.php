<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace paygw_billdesk;

use core_payment\helper;

/**
 * Payment confirmation email ("receipt") sent by the LMS when a BillDesk payment succeeds:
 * to the learner, and optionally a copy to the addresses set on the payment account.
 *
 * @package    paygw_billdesk
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class receipt {

    /**
     * Describes what was paid for: name and a link.
     *
     * @param \stdClass $record paygw_billdesk record.
     * @return array [name, url]
     */
    public static function item(\stdClass $record): array {
        global $DB;
        if ($record->component === 'enrol_fee') {
            $courseid = $DB->get_field('enrol', 'courseid', ['id' => $record->itemid]);
            if ($courseid && ($course = $DB->get_record('course', ['id' => $courseid]))) {
                // Plain text; escape it where it goes into HTML.
                return [format_string($course->fullname, true,
                        ['context' => \context_course::instance($course->id), 'escape' => false]),
                    new \moodle_url('/course/view.php', ['id' => $course->id])];
            }
        }
        return [$record->component . ' #' . $record->itemid,
            helper::get_success_url($record->component, $record->paymentarea, (int) $record->itemid)];
    }

    /**
     * Sends the receipt for a successful order.
     *
     * @param \stdClass $record paygw_billdesk record with status success.
     */
    public static function send(\stdClass $record): void {
        global $SITE;

        $user = \core_user::get_user($record->userid);
        if (!$user || $user->deleted) {
            return;
        }
        [$itemname, $itemurl] = self::item($record);
        $a = (object) [
            'name' => fullname($user),
            'item' => $itemname,
            'url' => $itemurl->out(false),
            'amount' => 'INR ' . number_format((float) $record->amount, 2),
            'orderid' => $record->orderid,
            'transactionid' => $record->transactionid ?: '-',
            'bankreference' => $record->bankreference ?: '-',
            'date' => $record->txndate ?: userdate($record->timemodified, get_string('strftimedatetime', 'langconfig')),
            'email' => $user->email,
            'site' => format_string($SITE->fullname),
        ];
        $subject = get_string('receiptsubject', 'paygw_billdesk', $a);
        $ahtml = (object) array_map('s', (array) $a);
        $html = get_string('receipthtml', 'paygw_billdesk', $ahtml);
        $text = html_to_text($html);
        $from = \core_user::get_noreply_user();

        email_to_user($user, $from, $subject, $text, $html);

        // Copy for THSTI (accounts/finance), if set on the payment account.
        $config = (object) helper::get_gateway_configuration($record->component, $record->paymentarea,
            (int) $record->itemid, 'billdesk');
        $copyhtml = get_string('receiptcopyhtml', 'paygw_billdesk', $ahtml) . $html;
        foreach (preg_split('/[\s,;]+/', (string) ($config->receiptcopy ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $email) {
            if (!validate_email($email)) {
                continue;
            }
            $recipient = \core_user::get_noreply_user();
            $recipient->id = -99;
            $recipient->email = $email;
            $recipient->firstname = $email;
            $recipient->lastname = '';
            $recipient->mailformat = 1;
            $recipient->emailstop = 0;
            email_to_user($recipient, $from, $subject . ' - ' . fullname($user), html_to_text($copyhtml), $copyhtml);
        }
    }
}
