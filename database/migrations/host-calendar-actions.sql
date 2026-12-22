-- Manual bookings can include guests without an account.
ALTER TABLE reservations
    ADD COLUMN IF NOT EXISTS booking_source ENUM('online', 'manual') NOT NULL DEFAULT 'online',
    ADD COLUMN IF NOT EXISTS manual_guest_name VARCHAR(120) NULL,
    ADD COLUMN IF NOT EXISTS manual_guest_phone VARCHAR(40) NULL,
    ADD COLUMN IF NOT EXISTS manual_notes VARCHAR(500) NULL;

-- Preserve the existing column type, including the signedness used by the user foreign key.
SET @lamma_user_id_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservations' AND COLUMN_NAME = 'user_id');
SET @lamma_expires_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservations' AND COLUMN_NAME = 'expires_at');
SET @lamma_expires_default = (SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservations' AND COLUMN_NAME = 'expires_at');
SET @lamma_payment_type_default = (SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservations' AND COLUMN_NAME = 'payment_type');
-- A manual booking may have no user ID or payment deadline.
SET @lamma_calendar_ddl = CONCAT('ALTER TABLE reservations MODIFY COLUMN user_id ', @lamma_user_id_type,
    ' NULL DEFAULT NULL, MODIFY COLUMN expires_at ', @lamma_expires_type,
    ' NULL DEFAULT ', COALESCE(@lamma_expires_default, 'NULL'),
    ', MODIFY COLUMN payment_type ENUM(''full'', ''deposit'', ''none'', ''custom'') NOT NULL',
    COALESCE(CONCAT(' DEFAULT ', @lamma_payment_type_default), ''));
PREPARE lamma_calendar_statement FROM @lamma_calendar_ddl;
EXECUTE lamma_calendar_statement;
DEALLOCATE PREPARE lamma_calendar_statement;

ALTER TABLE payments
    ADD COLUMN IF NOT EXISTS recorded_by_host_id BIGINT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS transfer_reference VARCHAR(120) NULL,
    ADD COLUMN IF NOT EXISTS host_payment_notes VARCHAR(500) NULL;

-- Keep the current default when adding payment methods.
SET @lamma_payment_method_default = (SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments' AND COLUMN_NAME = 'payment_method');
SET @lamma_calendar_ddl = CONCAT(
    'ALTER TABLE payments MODIFY COLUMN payment_method ',
    'ENUM(''mock'', ''cash'', ''cliq'', ''bank_transfer'', ''e_wallet'', ''other'') NOT NULL',
    COALESCE(CONCAT(' DEFAULT ', @lamma_payment_method_default), ''));
PREPARE lamma_calendar_statement FROM @lamma_calendar_ddl;
EXECUTE lamma_calendar_statement;
DEALLOCATE PREPARE lamma_calendar_statement;
