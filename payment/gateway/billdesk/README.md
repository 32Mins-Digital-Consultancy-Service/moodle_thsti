# BillDesk payment gateway for Moodle (`paygw_billdesk`)

Lets learners pay for Moodle courses (Enrolment on payment) or any other Moodle
payable item through BillDesk, using the BillDesk v1.2 JOSE (HS256) API.

Requires Moodle 4.1 or later. Currency: INR only.

## How it works

1. The learner clicks **Select payment type → BillDesk** in Moodle.
2. `pay.php` creates an order with BillDesk (`/payments/ve1_2/orders/create`),
   saves it in `paygw_billdesk`, and auto-posts the learner to BillDesk's payment page.
3. BillDesk posts the signed `transaction_response` back to `return.php`.
   The signature is verified, and on `auth_status = 0300` the payment is recorded
   and the learner is enrolled.
4. `webhook.php` receives the same result server-to-server, in case the learner closes
   the browser before returning.
5. A scheduled task (every 15 minutes) calls `/payments/ve1_2/transactions/get` for
   orders still open, so pending payments (`0002`) are completed automatically.

All three paths are locked per order, so a payment is recorded and delivered once.

## Installation

1. Unzip into `<moodle>/payment/gateway/billdesk`, or upload the ZIP at
   *Site administration → Plugins → Install plugins*.
2. Visit *Site administration → Notifications* to install.
3. Enable it at *Site administration → Plugins → Payment gateways → Manage payment gateways*.

## Configuration

1. *Site administration → Payments → Payment accounts* → open (or create) an account
   → **BillDesk**.
2. Enter **Merchant ID**, **Client ID** and **Secret key** from BillDesk, choose
   **UAT** for testing, and tick **Enable**.
3. On the course, add the **Enrolment on payment** method, choose this payment account,
   set the cost and set the currency to **Indian Rupee (INR)**.

### Give BillDesk these URLs

| Purpose     | URL                                                    |
|-------------|--------------------------------------------------------|
| Return URL  | `https://YOUR-MOODLE/payment/gateway/billdesk/return.php`  |
| Webhook URL | `https://YOUR-MOODLE/payment/gateway/billdesk/webhook.php` |

BillDesk usually needs both whitelisted, and the webhook is registered on their side.

### API hosts

Default hosts are `https://uat1.billdesk.com/u2` (UAT) and `https://api.billdesk.com`
(Production). If your BillDesk onboarding document lists different hosts, put the host
in **API base URL override** without the `/payments/...` path.

## Order statuses (`paygw_billdesk.status`)

| Status      | Meaning                                                         |
|-------------|-----------------------------------------------------------------|
| `created`   | Order created, learner sent to BillDesk                          |
| `pending`   | BillDesk reported `0002`; the task keeps checking for up to 3 days |
| `success`   | Paid (`0300`), recorded in Moodle payments, learner enrolled    |
| `failed`    | Failed or cancelled (`0399` or any other code)                  |
| `review`    | Paid but the amount did not match; check manually               |
| `abandoned` | Never paid, closed after 24 hours                               |

## Not included yet

- Refunds (`/payments/ve1_2/refunds/create`).
- The JWE (encrypted + signed) variant of the API; this plugin uses HS256 JWS only.
