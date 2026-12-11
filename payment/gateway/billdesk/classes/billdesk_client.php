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
 * Minimal client for the BillDesk v1.2 (JOSE / HS256) payments API.
 *
 * Every request body is a JWS compact token signed with the merchant's HMAC secret,
 * and every successful response is a JWS that must be verified before it is trusted.
 *
 * @package    paygw_billdesk
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class billdesk_client {

    /** Standard API hosts. Confirm these against your BillDesk onboarding document. */
    public const BASE_URLS = [
        'uat' => 'https://uat1.billdesk.com/u2',
        'live' => 'https://api.billdesk.com',
    ];

    /** @var string Create order endpoint. */
    public const PATH_CREATE_ORDER = '/payments/ve1_2/orders/create';

    /** @var string Retrieve transaction endpoint. */
    public const PATH_GET_TRANSACTION = '/payments/ve1_2/transactions/get';

    /** @var string */
    private $merchantid;
    /** @var string */
    private $clientid;
    /** @var string */
    private $secretkey;
    /** @var string */
    private $baseurl;

    /**
     * Constructor.
     *
     * @param string $merchantid BillDesk mercid.
     * @param string $clientid BillDesk client id.
     * @param string $secretkey HMAC secret.
     * @param string $environment 'uat' or 'live'.
     * @param string $baseurl Optional override for the API host.
     */
    public function __construct(string $merchantid, string $clientid, string $secretkey,
            string $environment = 'uat', string $baseurl = '') {
        $this->merchantid = $merchantid;
        $this->clientid = $clientid;
        $this->secretkey = $secretkey;
        if ($baseurl === '') {
            $baseurl = self::BASE_URLS[$environment] ?? self::BASE_URLS['uat'];
        }
        $this->baseurl = rtrim($baseurl, '/');
    }

    /**
     * Builds a client from a payment account's gateway configuration.
     *
     * @param \stdClass $config
     * @return self
     */
    public static function from_config(\stdClass $config): self {
        if (empty($config->merchantid) || empty($config->clientid) || empty($config->secretkey)) {
            throw new \moodle_exception('gatewaynotconfigured', 'paygw_billdesk');
        }
        return new self($config->merchantid, $config->clientid, $config->secretkey,
            $config->environment ?? 'uat', trim($config->apibaseurl ?? ''));
    }

    /**
     * @return string
     */
    public function get_merchantid(): string {
        return $this->merchantid;
    }

    /**
     * Creates an order. The merchant id is added automatically.
     *
     * @param array $order Order fields (orderid, amount, order_date, currency, ru, ...).
     * @return array Verified order response.
     */
    public function create_order(array $order): array {
        return $this->call(self::PATH_CREATE_ORDER, ['mercid' => $this->merchantid] + $order);
    }

    /**
     * Retrieves the latest transaction for a merchant order id.
     *
     * @param string $orderid
     * @return array Verified transaction object.
     */
    public function get_transaction(string $orderid): array {
        return $this->call(self::PATH_GET_TRANSACTION, ['mercid' => $this->merchantid, 'orderid' => $orderid]);
    }

    /**
     * Signs a payload as a JWS compact token (HS256).
     *
     * @param array $payload
     * @return string
     */
    public function sign(array $payload): string {
        $header = ['alg' => 'HS256', 'clientid' => $this->clientid];
        $segments = [
            self::b64url_encode(json_encode($header, JSON_UNESCAPED_SLASHES)),
            self::b64url_encode(json_encode($payload, JSON_UNESCAPED_SLASHES)),
        ];
        $segments[] = self::b64url_encode(hash_hmac('sha256', implode('.', $segments), $this->secretkey, true));
        return implode('.', $segments);
    }

    /**
     * Verifies a JWS from BillDesk and returns its payload.
     *
     * @param string $jws
     * @return array
     */
    public function verify(string $jws): array {
        $parts = explode('.', trim($jws));
        if (count($parts) !== 3) {
            throw new \moodle_exception('invalidresponse', 'paygw_billdesk');
        }
        [$header64, $payload64, $signature64] = $parts;

        $header = json_decode(self::b64url_decode($header64), true);
        if (!is_array($header) || ($header['alg'] ?? '') !== 'HS256') {
            throw new \moodle_exception('invalidsignature', 'paygw_billdesk');
        }
        $expected = hash_hmac('sha256', $header64 . '.' . $payload64, $this->secretkey, true);
        if (!hash_equals($expected, self::b64url_decode($signature64))) {
            throw new \moodle_exception('invalidsignature', 'paygw_billdesk');
        }
        $payload = json_decode(self::b64url_decode($payload64), true);
        if (!is_array($payload)) {
            throw new \moodle_exception('invalidresponse', 'paygw_billdesk');
        }
        return $payload;
    }

    /**
     * Reads a JWS payload WITHOUT verifying it. Only use this to find which order (and
     * therefore which secret) a response belongs to, then call verify().
     *
     * @param string $jws
     * @return array
     */
    public static function decode_unverified(string $jws): array {
        $parts = explode('.', trim($jws));
        if (count($parts) !== 3) {
            throw new \moodle_exception('invalidresponse', 'paygw_billdesk');
        }
        $payload = json_decode(self::b64url_decode($parts[1]), true);
        if (!is_array($payload)) {
            throw new \moodle_exception('invalidresponse', 'paygw_billdesk');
        }
        return $payload;
    }

    /**
     * Finds the "redirect" link in a create-order response.
     *
     * @param array $order
     * @return array Link with href, method and parameters.
     */
    public static function find_redirect_link(array $order): array {
        foreach ($order['links'] ?? [] as $link) {
            if (is_array($link) && ($link['rel'] ?? '') === 'redirect' && !empty($link['href'])) {
                return $link;
            }
        }
        throw new \moodle_exception('noredirectlink', 'paygw_billdesk');
    }

    /**
     * Generates a unique alphanumeric merchant order id (23 characters).
     *
     * @return string
     */
    public static function generate_order_id(): string {
        return 'MDL' . date('ymdHis') . strtoupper(bin2hex(random_bytes(4)));
    }

    /**
     * Sends a signed request and returns the verified response payload.
     *
     * @param string $path
     * @param array $payload
     * @return array
     */
    private function call(string $path, array $payload): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $now = new \DateTime('now', new \DateTimeZone('Asia/Kolkata'));
        $curl = new \curl();
        $curl->setHeader([
            'Content-Type: application/jose',
            'Accept: application/jose',
            'BD-Traceid: ' . strtoupper(bin2hex(random_bytes(16))),
            'BD-Timestamp: ' . $now->format('YmdHis'),
        ]);
        $body = (string) $curl->post($this->baseurl . $path, $this->sign($payload), ['CURLOPT_TIMEOUT' => 30]);

        if ($curl->get_errno()) {
            throw new \moodle_exception('apierror', 'paygw_billdesk', '', $curl->error);
        }
        $info = $curl->get_info();
        $httpcode = (int) ($info['http_code'] ?? 0);
        $body = trim($body);
        $isjws = substr_count($body, '.') === 2 && strpos($body, '{') !== 0;

        if ($httpcode >= 200 && $httpcode < 300) {
            // Successful responses must be signed; never trust an unsigned success.
            if (!$isjws) {
                throw new \moodle_exception('invalidresponse', 'paygw_billdesk');
            }
            return $this->verify($body);
        }

        // Error responses: read them for a useful message, signed or not.
        $error = $isjws ? self::decode_unverified($body) : (json_decode($body, true) ?: []);
        $message = $error['message'] ?? ($error['error_type'] ?? ('HTTP ' . $httpcode));
        if (!empty($error['error_code'])) {
            $message .= ' (' . $error['error_code'] . ')';
        }
        throw new \moodle_exception('apierror', 'paygw_billdesk', '', $message);
    }

    /**
     * @param string $data
     * @return string
     */
    public static function b64url_encode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * @param string $data
     * @return string
     */
    public static function b64url_decode(string $data): string {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? '' : $decoded;
    }
}
