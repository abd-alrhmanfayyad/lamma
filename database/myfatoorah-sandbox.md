# MyFatoorah Sandbox

1. Apply `database/myfatoorah-sandbox.sql` to the local reservation_system database.
2. Enable PHP cURL or HTTPS streams with OpenSSL and `allow_url_fopen`. Provide `MYFATOORAH_TEST_TOKEN` to PHP. For local XAMPP only, an ignored `config/myfatoorah.local.php` can return the [public demo token](https://docs.myfatoorah.com/docs/api-key) as a PHP string. Keep private keys outside the web root.
3. Open [Lamma on localhost](http://localhost/reservation-system/). The demo API rejected localhost by name, so keep the local callback on 127.0.0.1. The app redirects the browser back to localhost before starting the session, preserving the callback parameters. For other installations set `MYFATOORAH_TEST_CALLBACK` to the absolute payment-return.php URL without query parameters.
4. Use only [test cards](https://docs.myfatoorah.com/docs/test-cards) with fictional reservations. The public account is shared. Never enter personal or real card data.

The v3 hosted payment page uses the demo API and demo checkout only. The public Kuwait account converts the requested JOD amount to KWD. Verification matches the invoice, payment ID, PAID and SUCCESS statuses and the exact JOD display amount in thousandths. Sandbox receipts use the existing mock ledger method with an mf-test- transaction prefix to exclude them from real collections.

A published invoice locks the payment option for that hold. Returning or resuming checks the payment server-side. If the browser closes before returning, resume the booking before the hold expires to reconcile it. There is no background webhook. Expired and cancelled holds cannot be confirmed.

Run `C:\xampp\php\php.exe tests/sandbox-checkout.php` from the project root for the offline gateway tests. They require local MariaDB and use connection-scoped temporary tables.
