-- Run after favorites.sql. Keep only the latest current drop for each saved option.
SET @alert_user_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'favorites' AND COLUMN_NAME = 'user_id');
SET @alert_property_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'favorites' AND COLUMN_NAME = 'property_id');
-- Each saved listing can have separate alerts for day use and overnight stays.
SET @alert_ddl = CONCAT('CREATE TABLE IF NOT EXISTS favorite_price_alerts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id ', @alert_user_type, ' NOT NULL,
    property_id ', @alert_property_type, ' NOT NULL,
    booking_type ENUM(''day_use'', ''overnight'') NOT NULL,
    old_price DECIMAL(10,3) NOT NULL,
    new_price DECIMAL(10,3) NOT NULL,
    UNIQUE KEY saved_rate (user_id, property_id, booking_type),
    KEY changed_rate (property_id, booking_type),
    FOREIGN KEY (user_id, property_id) REFERENCES favorites(user_id, property_id) ON DELETE CASCADE
) ENGINE=InnoDB');
PREPARE alert_statement FROM @alert_ddl;
EXECUTE alert_statement;
DEALLOCATE PREPARE alert_statement;
