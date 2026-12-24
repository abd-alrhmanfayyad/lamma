-- Stripe ids are longer than the old invoice numbers, and capital and small letters are different in them.
ALTER TABLE sandbox_checkouts
    MODIFY invoice_id VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE sandbox_payment_reviews
    MODIFY payment_id VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL;

-- A Stripe payment page stays open for at least 30 minutes, so new holds last 35.
ALTER TABLE reservations
    ALTER COLUMN expires_at SET DEFAULT (CURRENT_TIMESTAMP() + INTERVAL 35 MINUTE);
