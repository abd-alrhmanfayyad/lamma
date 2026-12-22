-- Match the original payment key type for the foreign key on existing installations.
SET @lamma_payment_key_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments' AND COLUMN_NAME = 'id');
SET @lamma_reservation_key_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservations' AND COLUMN_NAME = 'id');
-- Corrections point to a specific payment. Refunds belong to the booking.
SET @lamma_adjustments_ddl = CONCAT('CREATE TABLE IF NOT EXISTS payment_adjustments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id ', @lamma_reservation_key_type, ' NOT NULL,
    payment_id ', @lamma_payment_key_type, ' NULL,
    adjustment_type ENUM(''refund'', ''correction'') NOT NULL,
    amount DECIMAL(10,3) NOT NULL,
    corrected_amount DECIMAL(10,3) NULL,
    payment_method VARCHAR(20) NULL,
    transfer_reference VARCHAR(120) NULL,
    private_reason VARCHAR(500) NULL,
    recorded_at DATETIME NOT NULL,
    recorded_by_host_id BIGINT UNSIGNED NOT NULL,
    attempt_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY payment_adjustment_attempt (attempt_id),
    KEY payment_adjustment_reservation (reservation_id, id),
    KEY payment_adjustment_source (payment_id, id),
    FOREIGN KEY (reservation_id) REFERENCES reservations(id),
    FOREIGN KEY (payment_id) REFERENCES payments(id),
    CHECK ((adjustment_type = ''refund'' AND amount > 0 AND payment_id IS NULL
        AND payment_method IS NOT NULL AND corrected_amount IS NULL)
        OR (adjustment_type = ''correction'' AND amount <> 0 AND payment_id IS NOT NULL
            AND private_reason IS NOT NULL AND corrected_amount IS NOT NULL AND corrected_amount >= 0))
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4');
PREPARE lamma_adjustments_statement FROM @lamma_adjustments_ddl;
EXECUTE lamma_adjustments_statement;
DEALLOCATE PREPARE lamma_adjustments_statement;

-- The ledger keeps the original receipt and represents returns as deductions.
CREATE OR REPLACE SQL SECURITY INVOKER VIEW payment_ledger AS
SELECT pay.reservation_id, pay.id AS payment_id, 0 AS adjustment_id,
       _utf8mb4'payment' COLLATE utf8mb4_unicode_ci AS entry_type, pay.amount,
       CONVERT(pay.currency USING utf8mb4) COLLATE utf8mb4_unicode_ci AS currency,
       CONVERT(pay.payment_method USING utf8mb4) COLLATE utf8mb4_unicode_ci AS payment_method,
       pay.transaction_id, pay.paid_at, pay.recorded_by_host_id,
       CONVERT(pay.transfer_reference USING utf8mb4) COLLATE utf8mb4_unicode_ci AS transfer_reference,
       CONVERT(pay.host_payment_notes USING utf8mb4) COLLATE utf8mb4_unicode_ci AS host_payment_notes,
       NULL AS corrected_amount
FROM payments pay WHERE pay.payment_status = 'paid'
UNION ALL
SELECT adj.reservation_id, adj.payment_id, adj.id,
       CONVERT(adj.adjustment_type USING utf8mb4) COLLATE utf8mb4_unicode_ci,
       CASE WHEN adj.adjustment_type = 'refund' THEN -adj.amount ELSE adj.amount END,
       _utf8mb4'JOD' COLLATE utf8mb4_unicode_ci,
       COALESCE(CONVERT(adj.payment_method USING utf8mb4) COLLATE utf8mb4_unicode_ci,
                CONVERT(pay.payment_method USING utf8mb4) COLLATE utf8mb4_unicode_ci),
       NULL, adj.recorded_at, adj.recorded_by_host_id,
       CONVERT(adj.transfer_reference USING utf8mb4) COLLATE utf8mb4_unicode_ci,
       CONVERT(adj.private_reason USING utf8mb4) COLLATE utf8mb4_unicode_ci, adj.corrected_amount
FROM payment_adjustments adj LEFT JOIN payments pay ON pay.id = adj.payment_id;
