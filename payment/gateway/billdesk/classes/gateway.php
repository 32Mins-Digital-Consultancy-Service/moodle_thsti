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

        $mform->addElement('text', 'clientid', get_string('clientid', 'paygw_billdesk'));
        $mform->setType('clientid', PARAM_ALPHANUMEXT);
        $mform->addHelpButton('clientid', 'clientid', 'paygw_billdesk');

        $mform->addElement('passwordunmask', 'secretkey', get_string('secretkey', 'paygw_billdesk'));
        $mform->setType('secretkey', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('secretkey', 'secretkey', 'paygw_billdesk');

        $environments = [
            'uat' => get_string('environment_uat', 'paygw_billdesk'),
            'live' => get_string('environment_live', 'paygw_billdesk'),
        ];
        $mform->addElement('select', 'environment', get_string('environment', 'paygw_billdesk'), $environments);
        $mform->setDefault('environment', 'uat');
        $mform->addHelpButton('environment', 'environment', 'paygw_billdesk');

        $mform->addElement('text', 'itemcode', get_string('itemcode', 'paygw_billdesk'));
        $mform->setType('itemcode', PARAM_ALPHANUMEXT);
        $mform->setDefault('itemcode', 'DIRECT');
        $mform->addHelpButton('itemcode', 'itemcode', 'paygw_billdesk');

        $mform->addElement('text', 'apibaseurl', get_string('apibaseurl', 'paygw_billdesk'));
        $mform->setType('apibaseurl', PARAM_URL);
        $mform->addHelpButton('apibaseurl', 'apibaseurl', 'paygw_billdesk');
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
                (empty($data->merchantid) || empty($data->clientid) || empty($data->secretkey))) {
            $errors['enabled'] = get_string('gatewaycannotbeenabled', 'payment');
        }
    }
}
