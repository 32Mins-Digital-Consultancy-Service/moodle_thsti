# BillDesk payment gateway for Moodle (`paygw_billdesk`)

Lets learners pay for Moodle courses (Enrolment on payment) or any other Moodle
payable item through BillDesk **PG Checkout v1.1** (pipe-delimited messages with an
HMAC-SHA256 checksum), the integration THSTI's BillDesk merchant account uses.

Requires Moodle 4.1 or later. Currency: INR only.

## How it works

1. The learner clicks **Select payment type → BillDesk** in Moodle.
2. `pay.php` saves an order in `paygw_billdesk` (order number = BillDesk *CustomerID*),
   builds the signed request `msg` on the server and opens the BillDesk checkout widget
   (`bdPayment.initialize`).
3. BillDesk posts the signed response `msg` to `return.php` (callbackUrl). The checksum,
   merchant id and order number are verified; on AuthStatus `0300` the payment is recorded
   and the learner is enrolled.
4. `webhook.php` receives the same `msg` server-to-server (GET or POST), in case the learner
   closes the browser before returning.
5. A scheduled task (every 15 minutes) asks the Online Query API (`0122`/`0130`) about
   orders still open, so pending (`0002`) payments are completed automatically.

All paths are locked per order, so a payment is recorded and delivered once.

## Configuration

1. *Site administration → Plugins → Payment gateways → Manage payment gateways*: enable BillDesk.
2. *Site administration → Payments → Payment accounts* → open (or create) an account → **BillDesk**:
   enter **Merchant ID**, **Security ID** and **Checksum key**, tick **Enable**.
3. On the course, add **Enrolment on payment**, choose the account, set the cost, currency **INR**.

### Give BillDesk

| What                              | Value                                                       |
|-----------------------------------|-------------------------------------------------------------|
| Return / callback URL             | `https://YOUR-MOODLE/payment/gateway/billdesk/return.php`   |
| Server-to-server response URL     | `https://YOUR-MOODLE/payment/gateway/billdesk/webhook.php`  |
| Server public IP (Query API, S2S) | the Moodle server's static public IP                        |

BillDesk sends server-to-server responses from 210.210.24.74; allow it if a firewall is in front.

For testing, BillDesk's demo merchant is `BDSKUATY` / security id `bdskuaty` with the
checksum key BillDesk provides.

## Order statuses (`paygw_billdesk.status`)

| Status      | Meaning                                                            |
|-------------|--------------------------------------------------------------------|
| `created`   | Order created, widget opened                                       |
| `pending`   | AuthStatus `0002`; the task keeps checking for up to 3 days        |
| `success`   | Paid (`0300`), recorded in Moodle payments, learner enrolled       |
| `failed`    | `0399`, `0001`, `NA`, or cancelled/refunded per the Query API      |
| `review`    | Paid but the amount did not match; check manually                  |
| `abandoned` | Never paid, closed after 24 hours                                  |

`txndate` (BillDesk TxnDate) is stored because the Refund API needs it.

## Not included yet

- Refunds (`PGIRefundController`, request type `0400`) – do them from the BillDesk merchant portal.
