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
 * Server-to-server ("direct") response URL. Give this URL to BillDesk.
 *
 * BillDesk sends the same "msg" as the browser response, by GET or POST.
 *
 * @package    paygw_billdesk
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);

require_once(__DIR__ . '/../../../config.php');

use paygw_billdesk\payment_processor;

$msg = optional_param('msg', '', PARAM_RAW_TRIMMED);
if ($msg === '') {
    // Some setups post the bare message as the request body.
    $body = trim((string) file_get_contents('php://input'));
    if (strpos($body, 'msg=') === 0) {
        parse_str($body, $fields);
        $body = trim((string) ($fields['msg'] ?? ''));
    }
    $msg = $body;
}
if ($msg === '') {
    http_response_code(400);
    die('EMPTY');
}

try {
    payment_processor::process_response($msg);
    http_response_code(200);
    echo 'OK';
} catch (dml_missing_record_exception $e) {
    http_response_code(404);
    echo 'UNKNOWN ORDER';
} catch (Throwable $e) {
    debugging('BillDesk server response failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
    http_response_code(400);
    echo 'ERROR';
}
