ALTER TABLE reservations
    ADD COLUMN IF NOT EXISTS completed_at DATETIME NULL,
    ADD INDEX IF NOT EXISTS reservations_status_end_idx (status, end_datetime);

-- Booking dates use Amman time. The fixed offset covers installations without timezone tables.
SET @lamma_completion_cutoff = COALESCE(CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', 'Asia/Amman'),
    UTC_TIMESTAMP() + INTERVAL 3 HOUR);

UPDATE reservations SET status = 'completed', completed_at = end_datetime
WHERE status = 'confirmed' AND end_datetime <= @lamma_completion_cutoff;

-- Fill in missing completion times without changing recorded ones.
UPDATE reservations SET completed_at = end_datetime
WHERE status = 'completed' AND completed_at IS NULL AND end_datetime <= @lamma_completion_cutoff;
