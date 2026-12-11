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

/**
 * BillDesk PG "Checkout v1.1" protocol: pipe-delimited messages signed with an
 * upper-case HMAC-SHA256 checksum.
 *
 * Request  : MerchantID|CustomerID|NA|TxnAmount|NA|NA|NA|INR|NA|R|SecurityID|NA|NA|F|AI1..AI7|NA|Checksum
 * Response : MerchantID|CustomerID|TxnReferenceNo|BankReferenceNo|TxnAmount|BankID|BankMerchantID|TxnType|
 *            CurrencyName|ItemCode|SecurityType|SecurityID|SecurityPassword|TxnDate|AuthStatus|SettlementType|
 *            AI1..AI7|ErrorStatus|ErrorDescription|Checksum
 * Query    : 0122|MerchantID|CustomerID|yyyymmddHHMMSS|Checksum  →  0130|<response fields>|Filler6|
 *            RefundStatus|TotalRefundAmount|LastRefundDate|LastRefundRefNo|QueryStatus|Checksum
 *
 * @package    paygw_billdesk
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class billdesk_client {

    /** Default checkout widget script. */
    public const DEFAULT_WIDGET_URL = 'https://pgi.billdesk.com/payments-checkout-widget/src/app.bundle.js';

    /** Default Online Query API endpoint. */
    public const DEFAULT_QUERY_URL = 'https://www.billdesk.com/pgidsk/PGIQueryController';

    /** Number of tokens in a payment response, checksum included. */
    public const RESPONSE_TOKENS = 26;

    /** Number of tokens in a query (0130) response, checksum included. */
    public const QUERY_TOKENS = 33;

    /** @var string */
    private $merchantid;

    /** @var string */
    private $securityid;

    /** @var string */
    private $checksumkey;

    /** @var string */
    private $widgeturl;

    /** @var string */
    private $queryurl;

    /**
     * Constructor.
     *
     * @param string $merchantid
     * @param string $securityid
     * @param string $checksumkey
     * @param string $widgeturl Empty for the default.
     * @param string $queryurl Empty for the default.
     */
    public function __construct(string $merchantid, string $securityid, string $checksumkey,
            string $widgeturl = '', string $queryurl = '') {
        if ($merchantid === '' || $securityid === '' || $checksumkey === '') {
            throw new \moodle_exception('gatewaynotconfigured', 'paygw_billdesk');
        }
        $this->merchantid = $merchantid;
        $this->securityid = $securityid;
        $this->checksumkey = $checksumkey;
        $this->widgeturl = $widgeturl !== '' ? $widgeturl : self::DEFAULT_WIDGET_URL;
        $this->queryurl = $queryurl !== '' ? $queryurl : self::DEFAULT_QUERY_URL;
    }

    /**
     * Builds a client from a payment account's gateway configuration.
     *
     * @param \stdClass $config
     * @return self
     */
    public static function from_config(\stdClass $config): self {
        return new self(trim($config->merchantid ?? ''), trim($config->securityid ?? ''),
            trim($config->checksumkey ?? ''), trim($config->widgeturl ?? ''), trim($config->queryurl ?? ''));
    }

    /**
     * @return string
     */
    public function get_merchantid(): string {
        return $this->merchantid;
    }

    /**
     * @return string
     */
    public function get_widget_url(): string {
        return $this->widgeturl;
    }

    /**
     * BillDesk checksum: HMAC-SHA256 of the message, hex, upper case.
     *
     * @param string $message
     * @return string
     */
    public function checksum(string $message): string {
        return strtoupper(hash_hmac('sha256', $message, $this->checksumkey));
    }

    /**
     * Builds the signed "msg" for the checkout widget.
     *
     * @param string $customerid Unique merchant order number.
     * @param string $amount Amount in Rs.Ps format, e.g. 1500.00.
     * @param string[] $additionalinfo Up to 7 values (AdditionalInfo1..7).
     * @return string
     */
    public function build_payment_message(string $customerid, string $amount, array $additionalinfo = []): string {
        $info = [];
        for ($i = 0; $i < 7; $i++) {
            $info[] = self::clean_token($additionalinfo[$i] ?? '');
        }
        $tokens = array_merge(
            [$this->merchantid, $customerid, 'NA', $amount, 'NA', 'NA', 'NA', 'INR', 'NA', 'R',
                $this->securityid, 'NA', 'NA', 'F'],
            $info,
            ['NA']
        );
        $message = implode('|', $tokens);
        return $message . '|' . $this->checksum($message);
    }

    /**
     * Verifies and reads a payment response (browser callback or server-to-server).
     *
     * @param string $msg
     * @return array Normalised transaction (see read_fields()).
     */
    public function parse_payment_response(string $msg): array {
        $tokens = $this->verified_tokens($msg, self::RESPONSE_TOKENS);
        return self::read_fields($tokens, 0);
    }

    /**
     * Asks the Online Query API for the status of an order.
     *
     * Requires this server's public IP to be whitelisted at BillDesk.
     *
     * @param string $customerid
     * @return array Normalised transaction plus refund_status.
     */
    public function query(string $customerid): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $now = new \DateTime('now', new \DateTimeZone('Asia/Kolkata'));
        $request = implode('|', ['0122', $this->merchantid, $customerid, $now->format('YmdHis')]);
        $request .= '|' . $this->checksum($request);

        $curl = new \curl();
        $body = trim((string) $curl->post($this->queryurl, ['msg' => $request], ['CURLOPT_TIMEOUT' => 30]));
        if ($curl->get_errno()) {
            throw new \moodle_exception('apierror', 'paygw_billdesk', '', $curl->error);
        }
        $httpcode = (int) ($curl->get_info()['http_code'] ?? 0);
        if ($httpcode < 200 || $httpcode >= 300) {
            throw new \moodle_exception('apierror', 'paygw_billdesk', '', 'HTTP ' . $httpcode);
        }

        $tokens = $this->verified_tokens($body, self::QUERY_TOKENS);
        if ($tokens[0] !== '0130') {
            throw new \moodle_exception('invalidresponse', 'paygw_billdesk');
        }
        if ($tokens[31] !== 'Y') {
            throw new \moodle_exception('apierror', 'paygw_billdesk', '',
                'query not processed: ' . self::readable($tokens[25]));
        }
        $transaction = self::read_fields($tokens, 1);
        $transaction['refund_status'] = $tokens[27];
        return $transaction;
    }

    /**
     * Splits a message and checks its trailing checksum.
     *
     * @param string $msg
     * @param int $count Expected number of tokens.
     * @return string[]
     */
    private function verified_tokens(string $msg, int $count): array {
        $msg = trim($msg);
        $tokens = explode('|', $msg);
        if (count($tokens) !== $count) {
            throw new \moodle_exception('invalidresponse', 'paygw_billdesk');
        }
        $received = strtoupper(trim((string) array_pop($tokens)));
        $expected = $this->checksum(implode('|', $tokens));
        if (!hash_equals($expected, $received)) {
            throw new \moodle_exception('invalidsignature', 'paygw_billdesk');
        }
        return array_map('trim', $tokens);
    }

    /**
     * Maps response tokens to named fields.
     *
     * @param string[] $tokens
     * @param int $offset 0 for a payment response, 1 for a query response (leading 0130).
     * @return array
     */
    private static function read_fields(array $tokens, int $offset): array {
        $t = function(int $i) use ($tokens, $offset): string {
            return (string) ($tokens[$i + $offset] ?? '');
        };
        return [
            'mercid' => $t(0),
            'orderid' => $t(1),
            'transactionid' => $t(2),
            'bankreference' => $t(3),
            'amount' => $t(4),
            'txndate' => $t(13),
            'auth_status' => $t(14),
            'additional_info' => array_map($t, range(16, 22)),
            'error_status' => $t(23),
            'error_description' => self::readable($t(24)),
            'refund_status' => 'NA',
        ];
    }

    /**
     * Makes a value safe to place in a pipe-delimited message.
     *
     * @param string $value
     * @param int $maxlength
     * @return string 'NA' when empty.
     */
    public static function clean_token(string $value, int $maxlength = 100): string {
        $value = trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9@._\- ]/', '', $value)));
        $value = substr($value, 0, $maxlength);
        return $value === '' ? 'NA' : $value;
    }

    /**
     * Trims an error text from BillDesk for logs and messages.
     *
     * @param string $text
     * @return string
     */
    private static function readable(string $text): string {
        return substr(trim(strip_tags($text)), 0, 255);
    }

    /**
     * Generates a unique alphanumeric order number (CustomerID), 20 characters.
     *
     * @return string
     */
    public static function generate_order_id(): string {
        return 'LMS' . date('ymdHis') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    }
}
