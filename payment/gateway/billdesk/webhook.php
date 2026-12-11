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
 * Server-to-server notification endpoint. Register this URL with BillDesk as your webhook.
 *
 * @package    paygw_billdesk
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing
define('NO_MOODLE_COOKIES', true);

require_once(__DIR__ . '/../../../config.php');

use paygw_billdesk\billdesk_client;
use paygw_billdesk\payment_processor;

$body = trim((string) file_get_contents('php://input'));

// Accept either a raw JWS body or a form-encoded transaction_response field.
if (strpos($body, 'transaction_response=') === 0) {
    parse_str($body, $fields);
    $body = trim((string) ($fields['transaction_response'] ?? ''));
}

if ($body === '') {
    http_response_code(400);
    die('EMPTY');
}

try {
    $payload = billdesk_client::decode_unverified($body);
    if (($payload['objectid'] ?? 'transaction') !== 'transaction') {
        // Refund and other notifications are acknowledged but not handled here.
        http_response_code(200);
        die('IGNORED');
    }
    payment_processor::process_signed_response($body);
    http_response_code(200);
    echo 'OK';
} catch (dml_missing_record_exception $e) {
    http_response_code(404);
    echo 'UNKNOWN ORDER';
} catch (Throwable $e) {
    debugging('BillDesk webhook failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
    http_response_code(400);
    echo 'ERROR';
}
