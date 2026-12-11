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

/**
 * BillDesk payments report: every order with its paid / not paid status and BillDesk
 * references, a "Check with BillDesk" action (Online Query API) and CSV download.
 *
 * @package    paygw_billdesk
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use core\output\notification;
use paygw_billdesk\payment_processor;
use paygw_billdesk\receipt;

$status = optional_param('status', '', PARAM_ALPHA);
$search = trim(optional_param('search', '', PARAM_RAW_TRIMMED));
$page = optional_param('page', 0, PARAM_INT);
$download = optional_param('download', 0, PARAM_BOOL);
$check = optional_param('check', '', PARAM_ALPHANUMEXT);
$perpage = 50;

admin_externalpage_setup('paygw_billdesk_report', '', ['status' => $status, 'search' => $search]);
$context = context_system::instance();
require_capability('moodle/payment:viewpayments', $context);
$baseurl = new moodle_url('/payment/gateway/billdesk/report.php', ['status' => $status, 'search' => $search]);

// Ask BillDesk (Online Query API) for the live status of one order.
if ($check !== '' && confirm_sesskey()) {
    $record = $DB->get_record('paygw_billdesk', ['orderid' => $check], '*', MUST_EXIST);
    try {
        $record = payment_processor::refresh_from_api($record);
        redirect($baseurl, get_string('report_checked', 'paygw_billdesk', (object) [
            'orderid' => $record->orderid,
            'status' => get_string('status_' . $record->status, 'paygw_billdesk'),
        ]), null, notification::NOTIFY_SUCCESS);
    } catch (Throwable $e) {
        redirect($baseurl, get_string('report_checkfailed', 'paygw_billdesk', $e->getMessage()), null,
            notification::NOTIFY_ERROR);
    }
}

$statuses = ['success', 'pending', 'review', 'failed', 'created', 'abandoned'];
$where = [];
$params = [];
if (in_array($status, $statuses, true)) {
    $where[] = 'b.status = :status';
    $params['status'] = $status;
}
if ($search !== '') {
    $where[] = '(' . $DB->sql_like('b.orderid', ':s1', false) . ' OR ' . $DB->sql_like('u.email', ':s2', false) .
        ' OR ' . $DB->sql_like($DB->sql_fullname('u.firstname', 'u.lastname'), ':s3', false) . ')';
    $params['s1'] = $params['s2'] = $params['s3'] = '%' . $DB->sql_like_escape($search) . '%';
}
$wheresql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$userfields = \core_user\fields::for_name()->get_sql('u', false, '', 'uid', false)->selects;
$sql = "SELECT b.*, u.email, {$userfields}
          FROM {paygw_billdesk} b
     LEFT JOIN {user} u ON u.id = b.userid
          {$wheresql}
      ORDER BY b.timecreated DESC, b.id DESC";
$total = $DB->count_records_sql("SELECT COUNT(1) FROM {paygw_billdesk} b LEFT JOIN {user} u ON u.id = b.userid {$wheresql}",
    $params);

$headers = ['Date', 'Order number', 'Learner', 'Email', 'Course / item', 'Amount (INR)', 'Status', 'BillDesk txn ref',
    'Bank reference', 'BillDesk date', 'Message'];
$row = function(stdClass $r): array {
    [$item] = receipt::item($r);
    return [
        userdate($r->timecreated, '%d %b %Y, %H:%M'),
        $r->orderid,
        $r->email !== null ? fullname($r) : '-',
        (string) $r->email,
        $item,
        number_format((float) $r->amount, 2),
        get_string('status_' . $r->status, 'paygw_billdesk'),
        (string) $r->transactionid,
        (string) $r->bankreference,
        (string) $r->txndate,
        ($r->errordescription && $r->errordescription !== 'NA') ? $r->errordescription : '',
    ];
};

if ($download) {
    require_once($CFG->libdir . '/csvlib.class.php');
    $csv = new csv_export_writer();
    $csv->set_filename('billdesk-payments-' . date('Ymd'));
    $csv->add_data($headers);
    $rs = $DB->get_recordset_sql($sql, $params);
    foreach ($rs as $r) {
        $csv->add_data($row($r));
    }
    $rs->close();
    $csv->download_file();
    die();
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report', 'paygw_billdesk'));

// Totals.
$paid = $DB->get_record_sql("SELECT COUNT(1) AS n, COALESCE(SUM(" . $DB->sql_cast_char2real('amount') . "), 0) AS total
                               FROM {paygw_billdesk} WHERE status = 'success'");
echo html_writer::tag('p', html_writer::tag('strong', 'Paid orders: ' . $paid->n . ' &middot; Total received: INR ' .
    number_format((float) $paid->total, 2)));

// Filters.
$options = ['' => get_string('report_all', 'paygw_billdesk')];
foreach ($statuses as $s) {
    $options[$s] = get_string('status_' . $s, 'paygw_billdesk');
}
echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'd-flex flex-wrap gap-2 mb-3 align-items-center']);
echo html_writer::select($options, 'status', $status, false, ['class' => 'form-select w-auto']);
echo html_writer::empty_tag('input', ['type' => 'text', 'name' => 'search', 'value' => $search, 'class' => 'form-control w-auto',
    'placeholder' => get_string('report_search', 'paygw_billdesk'), 'size' => 30]);
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary', 'value' => get_string('filter')]);
echo html_writer::link(new moodle_url($baseurl, ['download' => 1]), 'Download CSV',
    ['class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');

$records = $DB->get_records_sql($sql, $params, $page * $perpage, $perpage);
if (!$records) {
    echo $OUTPUT->notification(get_string('report_none', 'paygw_billdesk'), notification::NOTIFY_INFO);
} else {
    $badges = ['success' => 'bg-success', 'pending' => 'bg-warning text-dark', 'review' => 'bg-warning text-dark',
        'failed' => 'bg-danger', 'created' => 'bg-secondary', 'abandoned' => 'bg-secondary'];
    $table = new html_table();
    $table->attributes['class'] = 'generaltable table-sm';
    $table->head = array_merge($headers, ['']);
    foreach ($records as $r) {
        $raw = $row($r);
        $cells = array_map('s', $raw);
        if ($r->email !== null) {
            $cells[2] = html_writer::link(new moodle_url('/user/profile.php', ['id' => $r->userid]), s($raw[2]));
        }
        $cells[6] = html_writer::span(s($raw[6]), 'badge ' . ($badges[$r->status] ?? 'bg-secondary'));
        $action = '';
        if ($r->status !== payment_processor::STATUS_SUCCESS) {
            $action = html_writer::link(new moodle_url($baseurl, ['check' => $r->orderid, 'sesskey' => sesskey()]),
                get_string('report_check', 'paygw_billdesk'), ['class' => 'btn btn-sm btn-outline-secondary text-nowrap']);
        }
        $cells[] = $action;
        $table->data[] = $cells;
    }
    echo html_writer::table($table);
    echo $OUTPUT->paging_bar($total, $page, $perpage, $baseurl);
}

echo $OUTPUT->footer();
