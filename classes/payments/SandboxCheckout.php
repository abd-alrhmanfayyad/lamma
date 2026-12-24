<?php

require_once __DIR__ . '/Payment.php';
require_once __DIR__ . '/StripeSandbox.php';

final class SandboxCheckout
{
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
            if (!$hold) {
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
            $stmt = $this->pdo->prepare('UPDATE sandbox_checkouts SET invoice_id = ?, checkout_url = ?
                WHERE reference = ? AND invoice_id IS NULL');
            $stmt->execute([$session['id'], $session['url'], $reference]);
            return $stmt->rowCount() === 1 ? $session['url'] : 'payment_unavailable';
        } catch (Throwable $error) {
            $this->remove($reference);
            throw $error;
        }
    }

    private function remove(string $reference): void
    {
        $this->pdo->prepare('DELETE FROM sandbox_checkouts WHERE reference = ?')->execute([$reference]);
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
