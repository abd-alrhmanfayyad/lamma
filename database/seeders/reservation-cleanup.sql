-- Verify the existing guard before replacing it. The seeder never installs this migration itself.
DELIMITER //
BEGIN NOT ATOMIC
    DECLARE snapshot_guard LONGTEXT;
    SELECT REGEXP_REPLACE(TRIM(ACTION_STATEMENT), '[[:space:]]+', ' ') INTO snapshot_guard
    FROM information_schema.TRIGGERS
    WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'reservation_property_no_delete'
      AND EVENT_OBJECT_TABLE = 'reservation_property_snapshots'
      AND ACTION_TIMING = 'BEFORE' AND EVENT_MANIPULATION = 'DELETE';

    IF snapshot_guard IS NULL OR BINARY snapshot_guard NOT IN (
        'SIGNAL SQLSTATE ''45000'' SET MESSAGE_TEXT = ''Reservation property snapshots are immutable''',
        'BEGIN IF NOT EXISTS (SELECT 1 FROM demo_seed_reservations WHERE reservation_id = OLD.reservation_id AND run_id = @lamma_demo_cleanup_run) THEN SIGNAL SQLSTATE ''45000'' SET MESSAGE_TEXT = ''Reservation property snapshots are immutable''; END IF; END'
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The reservation snapshot deletion guard has unexpected SQL';
    END IF;
END//
DELIMITER ;

SET @demo_reservation_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservations' AND COLUMN_NAME = 'id');
SET @demo_reservation_ddl = CONCAT('CREATE TABLE IF NOT EXISTS demo_seed_reservations (
    reservation_id ', @demo_reservation_type, ' NOT NULL,
    run_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (reservation_id),
    KEY demo_seed_reservations_run (run_id),
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE
) ENGINE=InnoDB');
PREPARE demo_reservation_statement FROM @demo_reservation_ddl;
EXECUTE demo_reservation_statement;
DEALLOCATE PREPARE demo_reservation_statement;

-- Only bookings registered to the current demo run qualify for cleanup.
DELIMITER //
CREATE OR REPLACE TRIGGER reservation_property_no_delete BEFORE DELETE ON reservation_property_snapshots
FOR EACH ROW
BEGIN
    IF NOT EXISTS (SELECT 1 FROM demo_seed_reservations WHERE reservation_id = OLD.reservation_id AND run_id = @lamma_demo_cleanup_run) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Reservation property snapshots are immutable';
    END IF;
END//
DELIMITER ;
