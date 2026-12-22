-- This limits how far ahead guests can book, in days.
ALTER TABLE properties
    ADD COLUMN IF NOT EXISTS booking_window_days SMALLINT UNSIGNED NOT NULL DEFAULT 10
    CHECK (booking_window_days > 0);
