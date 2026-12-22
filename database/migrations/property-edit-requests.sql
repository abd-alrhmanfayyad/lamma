-- Use the source key definitions so the migration also works with signed IDs.
SET @lamma_edit_property_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'properties' AND COLUMN_NAME = 'id');
SET @lamma_edit_user_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'id');

-- Only pending requests compete for the same property ID.
SET @lamma_edit_ddl = CONCAT('CREATE TABLE IF NOT EXISTS property_edit_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    property_id ', @lamma_edit_property_type, ' NOT NULL,
    owner_id ', @lamma_edit_user_type, ' NOT NULL,
    status ENUM(''pending'', ''withdrawn'', ''rejected'', ''approved'') NOT NULL DEFAULT ''pending'',
    current_version INT UNSIGNED NOT NULL DEFAULT 1,
    base_snapshot JSON NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    pending_property_id ', @lamma_edit_property_type, ' GENERATED ALWAYS AS
        (CASE WHEN status = ''pending'' THEN property_id END) PERSISTENT,
    PRIMARY KEY (id),
    UNIQUE KEY property_edit_one_pending (pending_property_id),
    UNIQUE KEY property_edit_request_scope (id, property_id, owner_id),
    KEY property_edit_property_history (property_id, id),
    KEY property_edit_pending_queue (status, id),
    FOREIGN KEY (property_id) REFERENCES properties(id),
    FOREIGN KEY (owner_id) REFERENCES users(id),
    CHECK (current_version > 0),
    CHECK (JSON_TYPE(base_snapshot) = ''OBJECT'')
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4');
PREPARE lamma_edit_statement FROM @lamma_edit_ddl;
EXECUTE lamma_edit_statement;
DEALLOCATE PREPARE lamma_edit_statement;

-- Save each revision separately so earlier edits stay available.
CREATE TABLE IF NOT EXISTS property_edit_revisions (
    request_id BIGINT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL,
    snapshot JSON NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (request_id, version),
    FOREIGN KEY (request_id) REFERENCES property_edit_requests(id),
    CHECK (version > 0),
    CHECK (JSON_TYPE(snapshot) = 'OBJECT')
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4;

-- Tie the decision to the exact version the reviewer saw.
SET @lamma_edit_ddl = CONCAT('CREATE TABLE IF NOT EXISTS property_edit_decisions (
    request_id BIGINT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL,
    decision ENUM(''withdrawn'', ''rejected'', ''approved'') NOT NULL,
    actor_id ', @lamma_edit_user_type, ' NOT NULL,
    reason VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (request_id),
    FOREIGN KEY (request_id, version) REFERENCES property_edit_revisions(request_id, version),
    FOREIGN KEY (actor_id) REFERENCES users(id),
    CHECK ((decision = ''rejected'' AND reason IS NOT NULL AND CHAR_LENGTH(TRIM(reason)) > 0)
        OR (decision IN (''withdrawn'', ''approved'') AND reason IS NULL))
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4');
PREPARE lamma_edit_statement FROM @lamma_edit_ddl;
EXECUTE lamma_edit_statement;
DEALLOCATE PREPARE lamma_edit_statement;

-- Uploads need an expiry until a request claims them.
SET @lamma_edit_ddl = CONCAT('CREATE TABLE IF NOT EXISTS property_edit_uploads (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    property_id ', @lamma_edit_property_type, ' NOT NULL,
    owner_id ', @lamma_edit_user_type, ' NOT NULL,
    request_id BIGINT UNSIGNED NULL,
    storage_key VARCHAR(37) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    mime_type VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    size_bytes INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY property_edit_upload_storage (storage_key),
    KEY property_edit_upload_expiry (expires_at, id),
    FOREIGN KEY (property_id) REFERENCES properties(id),
    FOREIGN KEY (owner_id) REFERENCES users(id),
    FOREIGN KEY (request_id, property_id, owner_id) REFERENCES property_edit_requests(id, property_id, owner_id),
    CHECK (request_id IS NOT NULL OR expires_at IS NOT NULL),
    CHECK (mime_type IN (''image/jpeg'', ''image/png'', ''image/webp'')),
    CHECK (size_bytes BETWEEN 1 AND 5242880)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4');
PREPARE lamma_edit_statement FROM @lamma_edit_ddl;
EXECUTE lamma_edit_statement;
DEALLOCATE PREPARE lamma_edit_statement;

-- A revision or terminal decision is append-only even at the SQL boundary.
CREATE TRIGGER IF NOT EXISTS property_edit_revision_no_update BEFORE UPDATE ON property_edit_revisions
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Property edit revisions are immutable';

CREATE TRIGGER IF NOT EXISTS property_edit_revision_no_delete BEFORE DELETE ON property_edit_revisions
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Property edit revisions are immutable';

CREATE TRIGGER IF NOT EXISTS property_edit_decision_no_update BEFORE UPDATE ON property_edit_decisions
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Property edit decisions are immutable';

CREATE TRIGGER IF NOT EXISTS property_edit_decision_no_delete BEFORE DELETE ON property_edit_decisions
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Property edit decisions are immutable';
