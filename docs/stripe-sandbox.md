# Stripe test payments

Guests pay on Stripe's own page in test mode. No real money moves, and Lamma never sees a card number.

## Add the test key

Use the Windows Command Prompt (`cmd`).

1. Install the Stripe CLI, then close the window and open a new one.

   ```bat
   winget install Stripe.StripeCLI
   ```

2. Create a temporary Stripe sandbox. Use your own email address.

   ```bat
   stripe sandbox create --email you@example.com
   ```

3. Copy the example file and open the copy.

   ```bat
   cd /d C:\xampp\htdocs\reservation-system
   copy config\stripe.example.php config\stripe.local.php
   notepad config\stripe.local.php
   ```

4. Replace `PASTE-YOUR-TEST-KEY-HERE` with the `secret_key` from step 2 and save. Git ignores this file. Never put the key in the example file, a commit or a screenshot.

Only keys that start with `sk_test_` or `rkcs_test_` work. Lamma ignores live keys. PHP needs the `curl` extension, which XAMPP enables by default. If it does not load, see the [README](../README.md#database-updates-and-optional-features).

Pay with the card `4242 4242 4242 4242`, any future date and any 3 digits. The card `4000 0000 0000 0002` is always declined.

## Renew the key

The sandbox and its key stop working after 7 days. The payment page then says that Stripe refused the key. Sign out of the old sandbox, create a new one, and put the new key in `config/stripe.local.php`.

```bat
stripe logout
stripe sandbox create --email you@example.com
```

To keep a sandbox, run `stripe sandbox claim` before the 7 days end. It connects the sandbox to a Stripe account.

## US dollars

The Stripe sandbox does not accept JOD, so Stripe charges in USD. Everything in Lamma stays in JOD, also the saved payment.

The rate is fixed: 1 USD = 0.709 JOD. It is the constant `JOD_PER_USD` in `classes/payments/StripeSandbox.php`. The method `usdCents()` turns a JOD amount into cents and rounds to the nearest cent, so 15 JOD is 2116 cents. The payment page shows both amounts.

Change the rate only when no guest is paying. A payment page that opened with the old rate no longer matches, so its payment is refused.

Stripe also refuses very small payments, below 0.50 USD or about 0.36 JOD.

## How a payment works

1. A booking is held for 35 minutes. The Stripe page stays open for 31, because Stripe does not allow less than 30.
2. Paying and going back both open `payment-return.php`. It asks Stripe from the server and trusts nothing in the address.
3. The booking is confirmed only if Stripe says the page is paid and the reference, the amount in cents, the currency (USD) and test mode all match.
4. A guest who goes back keeps the hold and can pay again. Before a new page opens, Lamma asks Stripe about the old one. An open page is used again, a paid one confirms the booking, and only an expired one is replaced.

The payment choice, deposit or full, stays the same for the rest of that hold.

## When a guest is blocked

A blocked guest cannot come back to Lamma, so nobody would notice a payment on a page that is still open. After the block is saved, `SandboxCheckout::settleBlocked()` asks Stripe about every payment page of this guest without a saved result, also when the hold already ended.

- **Paid.** The payment is saved in the same way as for any other guest. After the end of the hold, it goes to `sandbox_payment_reviews`.
- **Not paid.** Lamma closes the Stripe page. If Stripe refuses, the guest may have just paid, so Lamma asks again.
- **No answer.** The block stays. `admin/users.php` shows a warning with a "Check again" button until every payment has a result.
- **A page that Stripe is just making.** Lamma closes it, and the guest never gets its address.

The warning also stays when Stripe does not know the page, for example after a new sandbox key, or when the paid amount does not match. Lamma cannot decide these cases. Look for the payment in the Stripe dashboard.

## Good to know

- **Cards and Apple Pay.** Lamma asks Stripe for cards only and hides Link, which also offered Bank and Klarna. Apple Pay or Google Pay can still appear, because Stripe has no setting for them in the code. To hide them, turn them off in the [Stripe payment method settings](https://dashboard.stripe.com/settings/payment_methods).
- **Late payments.** A hold can end before the Stripe page closes, for example when the guest starts late or check-in is near. The Stripe page shows when the hold ends. A later payment is saved in `sandbox_payment_reviews` and never confirms the booking. Join that table with `sandbox_checkouts` on `reservation_id` to see the amount.
- **No webhook.** Stripe cannot reach a site on localhost. If a guest pays, closes the tab and does not come back before the hold ends, Lamma does not notice the payment. It asks Stripe by itself only when an admin blocks the guest.
- **No automatic refund.** Cancelling a paid booking does not return the money. The guest is told so, and the host records the refund by hand.
- **Host earnings.** Test payments are saved with the method `mock`, so they never count as real earnings.
- **Another address.** If the site is not at `http://localhost/reservation-system/`, copy `config/site.example.php` to `config/site.local.php` and write the address there. Stripe sends guests back to it.
