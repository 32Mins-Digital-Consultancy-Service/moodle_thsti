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

/**
 * BillDesk payment gateway definition for the Moodle payment subsystem.
 *
 * @package    paygw_billdesk
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gateway extends \core_payment\gateway {

    /**
     * BillDesk settles in Indian Rupees only.
     *
     * @return string[]
     */
    public static function get_supported_currencies(): array {
        return ['INR'];
    }

    /**
     * Adds the BillDesk credentials to the payment account form.
     *
     * @param \core_payment\form\account_gateway $form
     */
    public static function add_configuration_to_gateway_form(\core_payment\form\account_gateway $form): void {
        $mform = $form->get_mform();

        $mform->addElement('text', 'merchantid', get_string('merchantid', 'paygw_billdesk'));
        $mform->setType('merchantid', PARAM_ALPHANUMEXT);
        $mform->addHelpButton('merchantid', 'merchantid', 'paygw_billdesk');

        $mform->addElement('text', 'securityid', get_string('securityid', 'paygw_billdesk'));
        $mform->setType('securityid', PARAM_ALPHANUMEXT);
        $mform->addHelpButton('securityid', 'securityid', 'paygw_billdesk');

        $mform->addElement('passwordunmask', 'checksumkey', get_string('checksumkey', 'paygw_billdesk'));
        $mform->setType('checksumkey', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('checksumkey', 'checksumkey', 'paygw_billdesk');

        if (payment_processor::SEND_RECEIPTS) {
            $mform->addElement('text', 'receiptcopy', get_string('receiptcopy', 'paygw_billdesk'), ['size' => 50]);
            $mform->setType('receiptcopy', PARAM_RAW_TRIMMED);
            $mform->addHelpButton('receiptcopy', 'receiptcopy', 'paygw_billdesk');
        }

        $mform->addElement('static', 'billdeskurls', get_string('billdeskurls', 'paygw_billdesk'),
            get_string('billdeskurls_desc', 'paygw_billdesk', [
                'return' => (new \moodle_url('/payment/gateway/billdesk/return.php'))->out(false),
                'webhook' => (new \moodle_url('/payment/gateway/billdesk/webhook.php'))->out(false),
            ]));

        $mform->addElement('text', 'widgeturl', get_string('widgeturl', 'paygw_billdesk'), ['size' => 70]);
        $mform->setType('widgeturl', PARAM_URL);
        $mform->addHelpButton('widgeturl', 'widgeturl', 'paygw_billdesk');
        $mform->setAdvanced('widgeturl');

        $mform->addElement('text', 'queryurl', get_string('queryurl', 'paygw_billdesk'), ['size' => 70]);
        $mform->setType('queryurl', PARAM_URL);
        $mform->addHelpButton('queryurl', 'queryurl', 'paygw_billdesk');
        $mform->setAdvanced('queryurl');
    }

    /**
     * Prevents enabling the gateway without credentials.
     *
     * @param \core_payment\form\account_gateway $form
     * @param \stdClass $data
     * @param array $files
     * @param array $errors
     */
    public static function validate_gateway_form(\core_payment\form\account_gateway $form,
            \stdClass $data, array $files, array &$errors): void {
        if (!empty($data->enabled) &&
                (empty($data->merchantid) || empty($data->securityid) || empty($data->checksumkey))) {
            $errors['enabled'] = get_string('gatewaycannotbeenabled', 'payment');
        }
        foreach (preg_split('/[\s,;]+/', (string) ($data->receiptcopy ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $email) {
            if (!validate_email($email)) {
                $errors['receiptcopy'] = get_string('invalidemail');
                break;
            }
        }
    }
}
