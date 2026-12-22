-- Match both foreign keys to the installed schema, including signedness.
SET @favorite_user_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'id');
SET @favorite_property_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'properties' AND COLUMN_NAME = 'id');

-- The user and property together identify a saved listing.
SET @favorite_ddl = CONCAT('CREATE TABLE IF NOT EXISTS favorites (
    user_id ', @favorite_user_type, ' NOT NULL,
    property_id ', @favorite_property_type, ' NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (user_id, property_id),
    KEY favorites_recent (user_id, created_at, property_id),
    KEY favorites_property (property_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE
) ENGINE=InnoDB');

PREPARE favorite_statement FROM @favorite_ddl;
EXECUTE favorite_statement;
DEALLOCATE PREPARE favorite_statement;
