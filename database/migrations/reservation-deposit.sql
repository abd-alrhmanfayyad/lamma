-- Backfill legacy deposits from recorded payments when possible.
ALTER TABLE reservations ADD COLUMN IF NOT EXISTS deposit_amount DECIMAL(10,3) NULL AFTER total_price;

UPDATE reservations r
JOIN booking_options o ON o.id = r.booking_option_id
JOIN properties p ON p.id = o.property_id
SET r.deposit_amount = COALESCE(
    CASE WHEN r.payment_type = 'deposit' THEN (
        SELECT LEAST(pay.amount, r.total_price)
        FROM payments pay
        WHERE pay.reservation_id = r.id AND pay.payment_status IN ('paid', 'refunded')
        ORDER BY pay.paid_at DESC, pay.id DESC LIMIT 1
    ) END,
    ROUND(r.total_price * p.deposit_percentage * 0.01, 3)
)
WHERE r.deposit_amount IS NULL;

-- Require a deposit amount once all older bookings have one.
ALTER TABLE reservations MODIFY COLUMN deposit_amount DECIMAL(10,3) NOT NULL;
