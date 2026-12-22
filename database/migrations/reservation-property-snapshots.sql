-- Install after the base reservation tables. Keep existing reservation/payment records intact.
SET @lamma_reservation_key = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservations' AND COLUMN_NAME = 'id');
SET @lamma_snapshot_ddl = CONCAT('CREATE TABLE IF NOT EXISTS reservation_property_snapshots (
    reservation_id ', @lamma_reservation_key, ' NOT NULL,
    name_ar VARCHAR(150) NOT NULL,
    name_en VARCHAR(150) NOT NULL,
    city_ar VARCHAR(80) NOT NULL,
    city_en VARCHAR(80) NOT NULL,
    address_ar VARCHAR(255) NULL,
    address_en VARCHAR(255) NULL,
    PRIMARY KEY (reservation_id),
    FOREIGN KEY (reservation_id) REFERENCES reservations(id)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4');
PREPARE lamma_snapshot_statement FROM @lamma_snapshot_ddl;
EXECUTE lamma_snapshot_statement;
DEALLOCATE PREPARE lamma_snapshot_statement;

-- Both manual bookings and online holds acquire the property lock before insertion.
-- Capture the listing at creation, even if payment happens after a publication.
CREATE TRIGGER IF NOT EXISTS reservation_property_capture AFTER INSERT ON reservations
FOR EACH ROW INSERT INTO reservation_property_snapshots
    (reservation_id, name_ar, name_en, city_ar, city_en, address_ar, address_en)
SELECT NEW.id, p.name_ar, p.name_en, p.city_ar, p.city_en, p.address_ar, p.address_en
FROM booking_options o JOIN properties p ON p.id = o.property_id
WHERE o.id = NEW.booking_option_id;

-- The current identity is the best available baseline for pre-migration reservations.
-- A repeat run must never rewrite history with a later listing.
INSERT INTO reservation_property_snapshots
    (reservation_id, name_ar, name_en, city_ar, city_en, address_ar, address_en)
SELECT r.id, p.name_ar, p.name_en, p.city_ar, p.city_en, p.address_ar, p.address_en
FROM reservations r JOIN booking_options o ON o.id = r.booking_option_id
JOIN properties p ON p.id = o.property_id
LEFT JOIN reservation_property_snapshots s ON s.reservation_id = r.id
WHERE s.reservation_id IS NULL;

-- Keep saved listing details intact even if someone edits the table directly.
CREATE TRIGGER IF NOT EXISTS reservation_property_no_update BEFORE UPDATE ON reservation_property_snapshots
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Reservation property snapshots are immutable';

CREATE TRIGGER IF NOT EXISTS reservation_property_no_delete BEFORE DELETE ON reservation_property_snapshots
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Reservation property snapshots are immutable';
