-- Match the foreign key types to the installed schema, including signedness.
SET @review_reservation_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservations' AND COLUMN_NAME = 'id');
SET @review_property_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'properties' AND COLUMN_NAME = 'id');
SET @review_user_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'id');

-- The app stores review times in UTC. Each booking gets one review.
SET @review_ddl = CONCAT('CREATE TABLE IF NOT EXISTS property_reviews (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id ', @review_reservation_type, ' NOT NULL,
    property_id ', @review_property_type, ' NOT NULL,
    user_id ', @review_user_type, ' NOT NULL,
    stars TINYINT UNSIGNED NOT NULL CHECK (stars BETWEEN 1 AND 5),
    comment VARCHAR(1000) NULL,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY property_reviews_reservation (reservation_id),
    KEY property_reviews_recent (property_id, created_at, id),
    KEY property_reviews_user (user_id),
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
    FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4');

PREPARE review_statement FROM @review_ddl;
EXECUTE review_statement;
DEALLOCATE PREPARE review_statement;
