CREATE TABLE IF NOT EXISTS sandbox_checkouts (
    reservation_id INT NOT NULL PRIMARY KEY,
    reference CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    payment_type ENUM('deposit','full') NOT NULL,
    amount DECIMAL(10,3) NOT NULL CHECK (amount > 0),
    invoice_id VARCHAR(64) UNIQUE,
    checkout_url VARCHAR(2048),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id)
) ENGINE=InnoDB;
