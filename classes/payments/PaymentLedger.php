<?php

require_once __DIR__ . '/Payment.php';

class PaymentLedger
{
    public static function withBalance(array $booking): array
    {
        // A closed booking can have payment history without a balance due.
        $closed = in_array($booking['status'], ['cancelled', 'expired'], true);
        $remaining = $closed ? 0 : max(0, Payment::mills($booking['total_price']) - self::mills($booking['paid_amount']));
        $booking['remaining_amount'] = Payment::money($remaining);
        return $booking;
    }

    public static function paidSql(string $reservationId): string
    {
        $payments = self::originalsSql($reservationId);
        // Refunds are stored as positive amounts. Corrections already carry their sign.
        $adjustments = "COALESCE((SELECT SUM(CASE WHEN adj.adjustment_type = 'refund' THEN -adj.amount ELSE adj.amount END)
            FROM payment_adjustments adj WHERE adj.reservation_id = $reservationId), 0)";
        return "($payments + $adjustments)";
    }

    public static function originalsSql(string $reservationId, bool $simulated = false): string
    {
        $method = $simulated ? " AND pay.payment_method = 'mock'" : '';
        return "COALESCE((SELECT SUM(pay.amount) FROM payments pay
            WHERE pay.reservation_id = $reservationId AND pay.payment_status = 'paid' AND pay.currency = 'JOD'$method), 0)";
    }

    public static function refundedSql(string $reservationId): string
    {
        return "COALESCE((SELECT SUM(adj.amount) FROM payment_adjustments adj
            WHERE adj.reservation_id = $reservationId AND adj.adjustment_type = 'refund'), 0)";
    }

    public static function versionSql(string $reservationId): string
    {
        return "COALESCE((SELECT MAX(adj.id) FROM payment_adjustments adj WHERE adj.reservation_id = $reservationId), 0)";
    }

    // Stripe test payments are saved as "mock", so they never count as real money.
    // The transaction id tells them apart from the older mock payments.
    public static function methodName(?string $method, ?string $transactionId): ?string
    {
        return $method === 'mock' && str_starts_with($transactionId ?? '', 'stripe-test-') ? 'stripe' : $method;
    }

    public static function mills(string $amount): int
    {
        return str_starts_with($amount, '-') ? -Payment::mills(substr($amount, 1)) : Payment::mills($amount);
    }

    public static function money(int $mills): string
    {
        return ($mills < 0 ? '-' : '') . Payment::money(abs($mills));
    }
}
