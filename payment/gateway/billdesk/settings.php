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
 * Site-level settings for the BillDesk payment gateway.
 *
 * @package    paygw_billdesk
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    \core_payment\helper::add_common_gateway_settings($settings, 'paygw_billdesk');
}

// Payments report (Site administration > Reports > BillDesk payments).
$ADMIN->add('reports', new admin_externalpage('paygw_billdesk_report', get_string('report', 'paygw_billdesk'),
    new moodle_url('/payment/gateway/billdesk/report.php'), 'moodle/payment:viewpayments'));
