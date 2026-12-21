-- Each booking has at most one terminal cancellation. Store its audit with the status change.
ALTER TABLE reservations
    ADD COLUMN IF NOT EXISTS cancelled_by_host_id BIGINT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS cancelled_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS cancellation_reason VARCHAR(32) NULL,
    ADD COLUMN IF NOT EXISTS cancellation_note VARCHAR(500) NULL;
