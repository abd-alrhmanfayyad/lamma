-- Reuse the same checkout if the guest resumes payment.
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

-- Record each late payment only once, even if the callback repeats.
CREATE TABLE IF NOT EXISTS sandbox_payment_reviews (
    payment_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    reservation_id INT NOT NULL,
    verified_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES sandbox_checkouts(reservation_id)
) ENGINE=InnoDB;
