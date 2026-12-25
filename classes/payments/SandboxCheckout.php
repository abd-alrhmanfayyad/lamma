<?php

require_once __DIR__ . '/Payment.php';
require_once __DIR__ . '/StripeSandbox.php';
require_once __DIR__ . '/../accounts/User.php';

final class SandboxCheckout
{
    // The Stripe pages without a saved result: no payment and no review. A page that Stripe closed has no row.
    // Older rows hold an invoice number of the gateway before Stripe, so Stripe cannot answer for them.
    private const UNSETTLED = "FROM sandbox_checkouts c JOIN reservations r ON r.id = c.reservation_id
        WHERE (c.invoice_id IS NULL OR LEFT(c.invoice_id, 3) = 'cs_')
          AND NOT EXISTS (SELECT 1 FROM payments pay WHERE pay.reservation_id = c.reservation_id
              AND pay.payment_method = 'mock' AND pay.payment_status = 'paid')
          AND NOT EXISTS (SELECT 1 FROM sandbox_payment_reviews late WHERE late.reservation_id = c.reservation_id)";

    public function __construct(private PDO $pdo, private StripeSandbox $gateway)
    {
    }

    private function row(string $sql, array $params): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function find(int $id): ?array
    {
        return $this->row('SELECT * FROM sandbox_checkouts WHERE reservation_id = ?', [$id]);
    }

    // Stripe sends the guest back with this random reference.
    public function findByReference(string $reference): ?array
    {
        return $this->row('SELECT c.*, r.user_id FROM sandbox_checkouts c
            JOIN reservations r ON r.id = c.reservation_id WHERE c.reference = ?', [$reference]);
    }

    // Match booking creation's property-first lock order. Never wait on HTTP under a lock.
    private function lockHold(int $id, int $user): ?array
    {
        $property = $this->row('SELECT o.property_id FROM reservations r
            JOIN booking_options o ON o.id = r.booking_option_id WHERE r.id = ? AND r.user_id = ?', [$id, $user]);
        if (!$property) {
            return null;
        }
        $this->pdo->beginTransaction();
        $this->row('SELECT id FROM properties WHERE id = ? FOR UPDATE', [$property['property_id']]);
        $hold = $this->row("SELECT r.*, o.property_id FROM reservations r
            JOIN booking_options o ON o.id = r.booking_option_id
            WHERE r.id = ? AND r.user_id = ? AND o.property_id = ? AND r.status = 'pending' FOR UPDATE",
            [$id, $user, $property['property_id']]);
        if (!$hold || $this->row("SELECT id FROM payments WHERE reservation_id = ? AND payment_status = 'paid'", [$id])) {
            return null;
        }
        $hold['until'] = min($hold['expires_at'], $hold['start_datetime']);
        return $hold['until'] > Property::bookingClock()->format('Y-m-d H:i:s') ? $hold : null;
    }

    // Returns the Stripe page to open, or the language key of a message for the guest.
    public function start(int $id, int $user, string $type, array $page): string
    {
        if (!$this->gateway->configured()) {
            return 'payment_setup';
        }
        try {
            $hold = $this->lockHold($id, $user);
            // A block waits until the new row below is saved, so it always finds this payment.
            if (!$hold || User::isBlocked($this->pdo, $user)) {
                return 'payment_unavailable';
            }
            if (!in_array($type, ['deposit', 'full'], true)
                || ($type === 'deposit' && !Payment::depositAvailable($hold))) {
                return 'payment_invalid';
            }
            // open() can update this row without taking the property lock.
            $existing = $this->row('SELECT * FROM sandbox_checkouts WHERE reservation_id = ? FOR UPDATE', [$id]);
            if ($existing && $existing['checkout_url']) {
                if ($existing['payment_type'] !== $type) {
                    return 'payment_invalid';
                }
                $this->pdo->rollBack();
                return $this->resume($existing + ['user_id' => $user], $page);
            }
            if ($existing && $this->isBeingCreated($id)) {
                return 'payment_preparing';
            }
            if ($existing) {
                // The request that made this row stopped before it got a payment page.
                $this->remove($existing['reference']);
            }
            $reference = bin2hex(random_bytes(16));
            $amount = $hold[$type === 'deposit' ? 'deposit_amount' : 'total_price'];
            $this->pdo->prepare('INSERT INTO sandbox_checkouts (reservation_id, reference, payment_type, amount)
                VALUES (?, ?, ?, ?)')->execute([$id, $reference, $type, $amount]);
            // Release the locks before waiting for Stripe.
            $this->pdo->commit();
            // The Stripe page can stay open longer than the hold, so it shows when the hold ends.
            $page['note'] = sprintf($page['note'], substr($hold['until'], 11, 5));
            return $this->open($reference, $amount, $page);
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    // The guest already has a payment page. Ask Stripe about it first, so nobody can pay twice.
    private function resume(array $checkout, array $page): string
    {
        $session = $this->gateway->find($checkout['invoice_id']);
        if ($session['payment_status'] === 'paid') {
            return $this->confirm($checkout, $session);
        }
        if ($session['status'] === 'open') {
            return $checkout['checkout_url'];
        }
        if ($session['status'] !== 'expired') {
            return 'payment_pending';
        }
        // Nobody can pay on an expired page, so it is safe to open a new one.
        $this->remove($checkout['reference']);
        return $this->start((int) $checkout['reservation_id'], (int) $checkout['user_id'], $checkout['payment_type'], $page);
    }

    private function isBeingCreated(int $id): bool
    {
        return $this->row('SELECT 1 FROM sandbox_checkouts WHERE reservation_id = ?
            AND created_at > CURRENT_TIMESTAMP - INTERVAL 1 MINUTE', [$id]) !== null;
    }

    private function open(string $reference, string $amount, array $page): string
    {
        try {
            $session = $this->gateway->create($reference, $amount, $page);
            $this->pdo->prepare('UPDATE sandbox_checkouts SET invoice_id = ?, checkout_url = ?
                WHERE reference = ? AND invoice_id IS NULL')->execute([$session['id'], $session['url'], $reference]);
        } catch (Throwable $error) {
            // The guest never got the address of a page, so nobody can pay.
            $this->remove($reference);
            throw $error;
        }
        $checkout = $this->findByReference($reference);
        if ($checkout && !User::isBlocked($this->pdo, (int) $checkout['user_id'])) {
            return $session['url'];
        }
        // An admin blocked the guest while Stripe was making this page, or another request removed its row.
        // Close the page and never show its address. If Stripe does not answer, the row stays for the admin.
        $checkout ? $this->settle($checkout) : $this->close($session['id']);
        return 'payment_unavailable';
    }

    private function remove(string $reference): void
    {
        $this->pdo->prepare('DELETE FROM sandbox_checkouts WHERE reference = ?')->execute([$reference]);
    }

    // A blocked guest cannot come back to check a payment, so Lamma asks Stripe about every page without a result.
    // Call this after the block is saved. Returns how many pages still have no known result.
    public function settleBlocked(int $user): int
    {
        // An old admin page must not close the payment page of a guest who is not blocked any more.
        if (!User::isBlocked($this->pdo, $user)) {
            return 0;
        }
        foreach ($this->unsettled($user) as $checkout) {
            try {
                $this->settle($checkout);
            } catch (Throwable $error) {
                error_log('Payment check failed: ' . get_class($error));
                if ($error instanceof StripeException && $error->getCode() === 0) {
                    // Without any answer from Stripe, the next page would only make the admin wait longer.
                    break;
                }
            }
        }
        return count($this->unsettled($user));
    }

    // The newest page comes first, because it is the one that can still be open.
    private function unsettled(int $user): array
    {
        $stmt = $this->pdo->prepare('SELECT c.*, r.user_id ' . self::UNSETTLED . '
            AND r.user_id = ? ORDER BY c.created_at DESC, c.reservation_id DESC');
        $stmt->execute([$user]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // The blocked guests with a payment that Lamma does not know the result of, with their booking numbers.
    public function blockedWaiting(): array
    {
        return $this->pdo->query("SELECT u.id, u.name, GROUP_CONCAT(w.reservation_id ORDER BY w.reservation_id SEPARATOR ', ') AS bookings
            FROM users u JOIN (SELECT c.reservation_id, r.user_id " . self::UNSETTLED . ") w ON w.user_id = u.id
            WHERE u.blocked_at IS NOT NULL GROUP BY u.id ORDER BY u.id")->fetchAll(PDO::FETCH_ASSOC);
    }

    // Finds out how one payment page ended and saves it. While that is not known, the row stays.
    private function settle(array $checkout): void
    {
        if (!$checkout['invoice_id']) {
            // The request that is making the page closes it by itself. After a minute that request has stopped.
            // The guest never got an address then, so nobody can pay.
            if (!$this->isBeingCreated((int) $checkout['reservation_id'])) {
                $this->pdo->prepare('DELETE FROM sandbox_checkouts WHERE reference = ? AND invoice_id IS NULL')
                    ->execute([$checkout['reference']]);
            }
            return;
        }
        $session = $this->gateway->find($checkout['invoice_id']);
        if ($session['payment_status'] !== 'paid' && $session['status'] === 'open') {
            $session = $this->close($checkout['invoice_id']);
        }
        if ($session['payment_status'] === 'paid') {
            $this->confirm($checkout, $session);
        } elseif ($session['status'] === 'expired') {
            // Nobody paid on this page, and nobody can pay on it now.
            $this->remove($checkout['reference']);
        }
    }

    private function close(string $invoiceId): array
    {
        try {
            return $this->gateway->expire($invoiceId);
        } catch (StripeException) {
            // The guest may have paid a moment ago, so ask again before deciding anything.
            return $this->gateway->find($invoiceId);
        }
    }

    // The guest is back from Stripe. Only Stripe's answer counts, never the address in the browser.
    public function verify(array $checkout): string
    {
        if (!$checkout['invoice_id']) {
            return 'payment_pending';
        }
        $session = $this->gateway->find($checkout['invoice_id']);
        return $session['payment_status'] === 'paid' ? $this->confirm($checkout, $session) : 'payment_pending';
    }

    // The payment must be the one we asked for: same page, booking, amount and currency.
    // Lamma keeps the amount in JOD, so convert it again and compare the cents.
    private function matches(array $checkout, array $session): bool
    {
        return $session['id'] === $checkout['invoice_id']
            && $session['client_reference_id'] === $checkout['reference']
            && $session['amount_total'] === StripeSandbox::usdCents($checkout['amount'])
            && $session['currency'] === 'usd'
            && $session['livemode'] === false;
    }

    private function confirm(array $checkout, array $session): string
    {
        if (!$this->matches($checkout, $session)) {
            error_log('Stripe payment does not match reservation ' . $checkout['reservation_id']);
            return 'payment_invalid';
        }
        $id = (int) $checkout['reservation_id'];
        $user = (int) $checkout['user_id'];
        $type = $checkout['payment_type'];
        $paymentId = $session['payment_intent'];
        $key = 'stripe-test-' . $paymentId;
        try {
            $hold = $this->lockHold($id, $user);
            if (!$hold) {
                if (!$this->pdo->inTransaction()) {
                    return 'payment_unavailable';
                }
                // The guest can reload the return page after the payment was already saved.
                if ($this->row("SELECT id FROM payments WHERE reservation_id = ? AND transaction_id = ?
                    AND payment_status = 'paid'", [$id, $key])) {
                    return 'payment_confirmed';
                }
                // A late payment cannot take back a closed slot or count as revenue.
                $stmt = $this->pdo->prepare("INSERT INTO sandbox_payment_reviews (payment_id, reservation_id)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE payment_id = VALUES(payment_id)");
                $stmt->execute([$paymentId, $id]);
                $this->pdo->commit();
                return 'payment_review';
            }
            if ($checkout['amount'] !== $hold[$type === 'deposit' ? 'deposit_amount' : 'total_price']
                || ($type === 'deposit' && !Payment::depositAvailable($hold))) {
                return 'payment_invalid';
            }
            // Keep sandbox receipts out of real host revenue and refunds.
            $this->pdo->prepare("INSERT INTO payments
                (reservation_id, amount, currency, payment_method, transaction_id, payment_status, paid_at)
                VALUES (?, ?, 'JOD', 'mock', ?, 'paid', ?)")
                ->execute([$id, $checkout['amount'], $key, Property::bookingClock()->format('Y-m-d H:i:s')]);
            $this->pdo->prepare("UPDATE reservations SET payment_type = ?, status = 'confirmed' WHERE id = ?")
                ->execute([$type, $id]);
            (new NotificationWriter($this->pdo))->bookingConfirmed($id, (int) $hold['property_id'], $user);
            $this->pdo->commit();
            return 'payment_confirmed';
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }
}
