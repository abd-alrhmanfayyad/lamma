-- Run after favorite-price-alerts.sql. Run this migration before enabling notification producers.
SET @notification_user_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'id');
SET @notification_ddl = CONCAT('CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id ', @notification_user_type, ' NOT NULL,
    type VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    event_key VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    property_id BIGINT UNSIGNED NOT NULL,
    subject_id BIGINT UNSIGNED NULL,
    favorite_alert_id BIGINT UNSIGNED NULL,
    created_at DATETIME(6) NOT NULL,
    read_at DATETIME(6) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY notifications_recipient_event (user_id, event_key),
    UNIQUE KEY notifications_favorite_alert (favorite_alert_id),
    KEY notifications_inbox (user_id, id),
    KEY notifications_unread (user_id, read_at, id),
    KEY notifications_type (user_id, type, id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (favorite_alert_id) REFERENCES favorite_price_alerts(id) ON DELETE CASCADE
) ENGINE=InnoDB');
PREPARE notification_statement FROM @notification_ddl;
EXECUTE notification_statement;
DEALLOCATE PREPARE notification_statement;

-- Existing alerts have no original timestamp. Stamp valid alerts at migration time.
INSERT INTO notifications (user_id, type, event_key, property_id, favorite_alert_id, created_at)
SELECT a.user_id, 'price_drop', CONCAT('price_drop:', a.id), a.property_id, a.id, UTC_TIMESTAMP(6)
FROM favorite_price_alerts a
JOIN properties p ON p.id = a.property_id AND p.approval_status = 'approved' AND p.is_active = 1
JOIN booking_options o ON o.property_id = a.property_id AND o.booking_type = a.booking_type
    AND o.is_active = 1 AND o.price = a.new_price
WHERE a.old_price > a.new_price
-- A second run should leave read receipts alone.
ON DUPLICATE KEY UPDATE read_at = notifications.read_at;
