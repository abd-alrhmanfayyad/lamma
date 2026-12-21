# MyFatoorah Sandbox

1. New installations include both sandbox tables in [schema.sql](schema.sql). For older installations, apply [migrations/myfatoorah-sandbox.sql](migrations/myfatoorah-sandbox.sql) to create any missing sandbox tables, including the phase 8.1 review table.
2. Enable PHP cURL or HTTPS streams with OpenSSL and `allow_url_fopen`. Provide `MYFATOORAH_TEST_TOKEN` to PHP. For local XAMPP only, an ignored `config/myfatoorah.local.php` can return the [public demo token](https://docs.myfatoorah.com/docs/api-key) as a PHP string. Keep private keys outside the web root.
3. Open [Lamma on localhost](http://localhost/reservation-system/). The demo API rejected localhost by name, so keep the local callback on 127.0.0.1. The app redirects the browser back to localhost before starting the session, preserving the callback parameters. For other installations set `MYFATOORAH_TEST_CALLBACK` to the absolute payment-return.php URL without query parameters.
4. Use only [test cards](https://docs.myfatoorah.com/docs/test-cards) with fictional reservations. The public account is shared. Never enter personal or real card data.

The v3 hosted payment page uses the demo API and demo checkout only. The public Kuwait account converts the requested JOD amount to KWD. Verification matches the invoice, payment ID, PAID and SUCCESS statuses and the exact JOD display amount in thousandths. Sandbox receipts use the existing mock ledger method with an mf-test- transaction prefix to exclude them from real collections.

A published invoice locks the payment option for that hold. Returning or resuming checks the payment server-side. If the browser closes before returning, resume the booking before the hold expires to reconcile it. There is no background webhook. Expired and cancelled holds cannot be confirmed.

If a verified success arrives after a hold closes, `sandbox_payment_reviews` records the payment ID, reservation and verification time once. Join it with `sandbox_checkouts` on `reservation_id` for the invoice and amount. The booking and ledger stay unchanged. Without a callback or a timely retry, the app cannot detect a successful payment.

Run `C:\xampp\php\php.exe tests/run.php` from the project root for the [isolated test suite](../README.md), including offline gateway checks. The previous sandbox-checkout.php command runs the same suite.
