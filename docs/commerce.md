# Course commerce and Razorpay

Each order purchases one course. Laravel snapshots the list price, discount, currency, title, and access duration. Amounts use integer minor units at the gateway and exact decimals in the ledger. The student sees the final price before opening Razorpay Standard Checkout. A configured course can offer lifetime access or a fixed number of days starting when capture is first confirmed.

## Deployment

1. Apply the database migration before publishing the web export. Keep gateway credentials in the Laravel secret store. Start in an isolated staging database with `RAZORPAY_MODE=test`, matching test API credentials, a dedicated test webhook secret, and `RAZORPAY_ENABLED=true`. Checkout is disabled by default and checks the key ID prefix against the configured mode. Start with INR. Enable USD, EUR or GBP only after the merchant account supports that currency.
2. Configure Razorpay automatic capture for the account. Send `payment.captured`, `payment.failed`, `order.paid`, `refund.created`, `refund.processed` and `refund.failed` to the HTTPS Laravel endpoint `/api/v1/webhooks/razorpay`. Preserve `X-Razorpay-Signature`, `X-Razorpay-Event-Id` and the original body bytes. The API requires outbound HTTPS access to `api.razorpay.com`. The web app loads the official script from `checkout.razorpay.com`; allow the Razorpay origins required by your merchant's checkout and payment methods in your content security policy.
3. On cPanel, run `php artisan schedule:run` every minute. The application reconciles in bounded batches every five minutes. An operator can run `php artisan commerce:reconcile --order=<local-id>` or use **Admin → Commerce → Reconciliation** for any order. Monitor the sanitized reconciliation warnings, the provider webhook delivery log, and open refund requests.
4. Complete the gateway's test-mode acceptance run on staging. Verify a captured payment, a failed attempt, closing the modal and resuming the same order, both HMAC checks, a duplicate webhook, and partial and full refunds. Confirm the learner sees the receipt and the expected access. Deploy live keys and a separate live webhook secret only after the staging run and the merchant’s live checkout approval. Keep test grants and orders in staging.

## Payment and coupon behavior

- `created` has a durable local receipt. `pending` has an issued provider order. A failed attempt sets `failed` and the learner can retry the same Razorpay order. A learner can mark an issued checkout `cancelled` locally and resume it. A matching late capture still settles because closing or cancelling the local checkout cannot cancel an in-flight Razorpay payment.
- Only a server-fetched capture with matching payment ID, order, amount, and currency settles the order. A successful browser callback first needs a valid signature and then a verified capture. An authorized payment is still pending. Verified captures, coupon redemption and access activation commit together.
- Webhook delivery IDs are stored with a digest and processing status. Payment and refund IDs are deduplicated by the ledger. A repeated delivery or callback cannot issue another grant or reverse an admin revocation.
- Coupon codes are case-insensitive, have optional limits and expiry, and can offer a percentage or a fixed-currency discount. An account can use a given coupon once. Creating the order reserves the coupon, and successful capture consumes it. An issued order keeps its quote and reservation across an interrupted checkout. Pending Razorpay orders can remain payable, so reconciliation preserves the reservation. Unissued orders cancelled before a provider request release it. A refund does not restore the coupon.
- If Razorpay stops responding while creating an order or refund, the app looks up that operation by receipt. It does not resubmit the financial request automatically. If a reference stays unresolved, verify it in the Razorpay dashboard and reconcile it before deciding how to resolve it. The scheduler checks open orders created in the last seven days, paid orders for up to 180 days, and outstanding refund requests. Webhooks and explicit reconciliation can cover older orders.

## Receipts, refunds and access

Learners can check status in **Purchase history**, print a purchase receipt after a confirmed capture, and submit a reason for a refund. The receipt is a payment record. The seller's tax invoice process applies separately. Billing staff decide refund eligibility and amount under the published terms and applicable law. A partial refund preserves the purchase access period. A verified full refund revokes only that purchase's access source. An independent manual grant or another valid source still applies. Refund request and decision records are separate from the payment ledger.

Admins can grant or revoke access with a reason under **Admin → Commerce → Course access**. Revoking access removes all current sources for that learner and course. Progress is retained. New verified purchases can create new grants. The checkout and provider responses avoid storing card details and the webhook store retains event IDs, hashes and states rather than bodies.

The source ledger is independent of browser checkout. Future Google Play and Apple integrations can map a separately verified platform transaction to a source and course grant after implementing their platform-specific verification, refund and purchase rules. This phase serves one-time web purchases.

## Verification

The automated tests use synthetic data and mocked Razorpay API responses, including signature rejection, unauthorized captures, failed retries, ambiguity during order creation, duplicate events, delayed capture, fixed-duration access, and partial and full refunds. Run the provider test-mode acceptance run with actual test credentials before enabling live mode.

- [Razorpay Standard Checkout](https://razorpay.com/docs/payments/payment-gateway/web-integration/standard/)
- [Official Razorpay Orders reference](https://github.com/razorpay/razorpay-php/blob/master/documents/order.md)
- [Official Razorpay Refunds reference](https://github.com/razorpay/razorpay-php/blob/master/documents/refund.md)
- [F5 Academy versioned API](openapi.json)
