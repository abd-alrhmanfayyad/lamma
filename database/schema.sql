-- The whole Lamma database, for MariaDB 10.11. Import it once, into an empty database only.

SET NAMES utf8mb4;

CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `phone` varchar(25) DEFAULT NULL,
  `role` enum('admin','user') NOT NULL DEFAULT 'user',
  -- Controls whether this account can add new listings.
  `can_list_properties` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `session_version` int(10) unsigned NOT NULL DEFAULT 1,
  -- NULL means the account is open. Otherwise it is the time an admin blocked it.
  `blocked_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name_ar` varchar(80) NOT NULL,
  `name_en` varchar(80) NOT NULL,
  `description_ar` text DEFAULT NULL,
  `description_en` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name_ar`),
  UNIQUE KEY `name_en` (`name_en`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `amenities` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name_ar` varchar(80) NOT NULL,
  `name_en` varchar(80) NOT NULL,
  `icon` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name_ar` (`name_ar`),
  UNIQUE KEY `name_en` (`name_en`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `properties` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `owner_id` int(11) DEFAULT NULL,
  `category_id` int(11) NOT NULL,
  `name_ar` varchar(150) NOT NULL,
  `name_en` varchar(150) NOT NULL,
  `description_ar` text NOT NULL,
  `description_en` text NOT NULL,
  `city_ar` varchar(80) NOT NULL,
  `city_en` varchar(80) NOT NULL,
  `address_ar` varchar(255) NOT NULL,
  `address_en` varchar(255) NOT NULL,
  -- Exact place, shown to everyone on the property page. NULL means no pin yet.
  `latitude` decimal(9,6) DEFAULT NULL,
  `longitude` decimal(9,6) DEFAULT NULL,
  `capacity` int(11) NOT NULL,
  `deposit_percentage` decimal(5,2) NOT NULL DEFAULT 20.00,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `approval_status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `rejection_reason` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `booking_window_days` smallint(5) unsigned NOT NULL DEFAULT 10 CHECK (`booking_window_days` > 0),
  PRIMARY KEY (`id`),
  KEY `category_id` (`category_id`),
  KEY `fk_properties_owner` (`owner_id`),
  CONSTRAINT `fk_properties_owner` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`),
  CONSTRAINT `properties_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`),
  CONSTRAINT `chk_deposit_percentage` CHECK (`deposit_percentage` > 0 and `deposit_percentage` <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `property_amenities` (
  `property_id` int(11) NOT NULL,
  `amenity_id` int(11) NOT NULL,
  PRIMARY KEY (`property_id`,`amenity_id`),
  KEY `amenity_id` (`amenity_id`),
  CONSTRAINT `property_amenities_ibfk_1` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE,
  CONSTRAINT `property_amenities_ibfk_2` FOREIGN KEY (`amenity_id`) REFERENCES `amenities` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `property_images` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `property_id` int(11) NOT NULL,
  `image_path` varchar(255) NOT NULL,
  `is_main` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `property_id` (`property_id`),
  CONSTRAINT `property_images_ibfk_1` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Day use and overnight stays can have different rates and hours.
CREATE TABLE `booking_options` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `property_id` int(11) NOT NULL,
  `booking_type` enum('day_use','overnight') NOT NULL,
  `price` decimal(10,3) NOT NULL,
  `check_in` time NOT NULL,
  `check_out` time NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `property_id` (`property_id`,`booking_type`),
  CONSTRAINT `booking_options_ibfk_1` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`price` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `blocked_dates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `property_id` int(11) NOT NULL,
  `start_datetime` datetime NOT NULL,
  `end_datetime` datetime NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `property_id` (`property_id`),
  CONSTRAINT `blocked_dates_ibfk_1` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE,
  CONSTRAINT `CONSTRAINT_1` CHECK (`end_datetime` > `start_datetime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Store weekly closures once per weekday.
CREATE TABLE `property_weekly_closures` (
  `property_id` int(11) NOT NULL,
  `day_of_week` tinyint(4) NOT NULL,
  PRIMARY KEY (`property_id`,`day_of_week`),
  CONSTRAINT `property_weekly_closures_ibfk_1` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE,
  CONSTRAINT `CONSTRAINT_1` CHECK (`day_of_week` between 0 and 6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reservations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `booking_option_id` int(11) NOT NULL,
  `start_datetime` datetime NOT NULL,
  `end_datetime` datetime NOT NULL,
  `guests_count` int(11) NOT NULL,
  -- Keep the agreed price and deposit even if the host changes rates.
  `total_price` decimal(10,3) NOT NULL,
  `deposit_amount` decimal(10,3) NOT NULL,
  `payment_type` enum('full','deposit','none','custom') NOT NULL,
  `status` enum('pending','confirmed','cancelled','completed','expired') NOT NULL DEFAULT 'pending',
  `expires_at` datetime DEFAULT (current_timestamp() + interval 35 minute),
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `booking_source` enum('online','manual') NOT NULL DEFAULT 'online',
  `manual_guest_name` varchar(120) DEFAULT NULL,
  `manual_guest_phone` varchar(40) DEFAULT NULL,
  `manual_notes` varchar(500) DEFAULT NULL,
  `cancelled_by_host_id` bigint(20) unsigned DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `cancellation_reason` varchar(32) DEFAULT NULL,
  `cancellation_note` varchar(500) DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `booking_option_id` (`booking_option_id`),
  KEY `reservations_status_end_idx` (`status`,`end_datetime`),
  CONSTRAINT `reservations_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `reservations_ibfk_2` FOREIGN KEY (`booking_option_id`) REFERENCES `booking_options` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`guests_count` > 0),
  CONSTRAINT `CONSTRAINT_2` CHECK (`total_price` > 0),
  CONSTRAINT `CONSTRAINT_3` CHECK (`end_datetime` > `start_datetime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reservation_property_snapshots` (
  `reservation_id` int(11) NOT NULL,
  `name_ar` varchar(150) NOT NULL,
  `name_en` varchar(150) NOT NULL,
  `city_ar` varchar(80) NOT NULL,
  `city_en` varchar(80) NOT NULL,
  `address_ar` varchar(255) DEFAULT NULL,
  `address_en` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`reservation_id`),
  CONSTRAINT `reservation_property_snapshots_ibfk_1` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reservation_id` int(11) NOT NULL,
  `amount` decimal(10,3) NOT NULL,
  `currency` char(3) NOT NULL DEFAULT 'JOD',
  `payment_method` enum('mock','cash','cliq','bank_transfer','e_wallet','other') NOT NULL,
  `transaction_id` varchar(100) DEFAULT NULL,
  `payment_status` enum('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  `paid_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `recorded_by_host_id` bigint(20) unsigned DEFAULT NULL,
  `transfer_reference` varchar(120) DEFAULT NULL,
  `host_payment_notes` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transaction_id` (`transaction_id`),
  KEY `reservation_id` (`reservation_id`),
  CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A correction records the difference and points to the original payment.
CREATE TABLE `payment_adjustments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reservation_id` int(11) NOT NULL,
  `payment_id` int(11) DEFAULT NULL,
  `adjustment_type` enum('refund','correction') NOT NULL,
  `amount` decimal(10,3) NOT NULL,
  `corrected_amount` decimal(10,3) DEFAULT NULL,
  `payment_method` varchar(20) DEFAULT NULL,
  `transfer_reference` varchar(120) DEFAULT NULL,
  `private_reason` varchar(500) DEFAULT NULL,
  `recorded_at` datetime NOT NULL,
  `recorded_by_host_id` bigint(20) unsigned NOT NULL,
  `attempt_id` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payment_adjustment_attempt` (`attempt_id`),
  KEY `payment_adjustment_reservation` (`reservation_id`,`id`),
  KEY `payment_adjustment_source` (`payment_id`,`id`),
  CONSTRAINT `payment_adjustments_ibfk_1` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`),
  CONSTRAINT `payment_adjustments_ibfk_2` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`adjustment_type` = 'refund' and `amount` > 0 and `payment_id` is null and `payment_method` is not null and `corrected_amount` is null or `adjustment_type` = 'correction' and `amount` <> 0 and `payment_id` is not null and `private_reason` is not null and `corrected_amount` is not null and `corrected_amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `sandbox_checkouts` (
  `reservation_id` int(11) NOT NULL,
  `reference` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `payment_type` enum('deposit','full') NOT NULL,
  `amount` decimal(10,3) NOT NULL CHECK (`amount` > 0),
  -- The id of the Stripe payment page. Older rows keep their invoice number.
  `invoice_id` varchar(255) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `checkout_url` varchar(2048) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`reservation_id`),
  UNIQUE KEY `reference` (`reference`),
  UNIQUE KEY `invoice_id` (`invoice_id`),
  CONSTRAINT `sandbox_checkouts_ibfk_1` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A late sandbox payment goes to review after the hold closes.
CREATE TABLE `sandbox_payment_reviews` (
  `payment_id` varchar(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `reservation_id` int(11) NOT NULL,
  `verified_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`payment_id`),
  KEY `reservation_id` (`reservation_id`),
  CONSTRAINT `sandbox_payment_reviews_ibfk_1` FOREIGN KEY (`reservation_id`) REFERENCES `sandbox_checkouts` (`reservation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `property_reviews` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reservation_id` int(11) NOT NULL,
  `property_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `stars` tinyint(3) unsigned NOT NULL CHECK (`stars` between 1 and 5),
  `comment` varchar(1000) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  -- Guests can edit a review but can only leave one per stay.
  UNIQUE KEY `property_reviews_reservation` (`reservation_id`),
  KEY `property_reviews_recent` (`property_id`,`created_at`,`id`),
  KEY `property_reviews_user` (`user_id`),
  CONSTRAINT `property_reviews_ibfk_1` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `property_reviews_ibfk_2` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE,
  CONSTRAINT `property_reviews_ibfk_3` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `favorites` (
  `user_id` int(11) NOT NULL,
  `property_id` int(11) NOT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`user_id`,`property_id`),
  KEY `favorites_recent` (`user_id`,`created_at`,`property_id`),
  KEY `favorites_property` (`property_id`),
  CONSTRAINT `favorites_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `favorites_ibfk_2` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `favorite_price_alerts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `property_id` int(11) NOT NULL,
  `booking_type` enum('day_use','overnight') NOT NULL,
  `old_price` decimal(10,3) NOT NULL,
  `new_price` decimal(10,3) NOT NULL,
  PRIMARY KEY (`id`),
  -- Track day and overnight price drops separately.
  UNIQUE KEY `saved_rate` (`user_id`,`property_id`,`booking_type`),
  KEY `changed_rate` (`property_id`,`booking_type`),
  CONSTRAINT `favorite_price_alerts_ibfk_1` FOREIGN KEY (`user_id`, `property_id`) REFERENCES `favorites` (`user_id`, `property_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `type` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_key` varchar(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `property_id` bigint(20) unsigned NOT NULL,
  `subject_id` bigint(20) unsigned DEFAULT NULL,
  `favorite_alert_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` datetime(6) NOT NULL,
  `read_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  -- Each recipient gets the event only once.
  UNIQUE KEY `notifications_recipient_event` (`user_id`,`event_key`),
  UNIQUE KEY `notifications_favorite_alert` (`favorite_alert_id`),
  KEY `notifications_inbox` (`user_id`,`id`),
  KEY `notifications_unread` (`user_id`,`read_at`,`id`),
  KEY `notifications_type` (`user_id`,`type`,`id`),
  CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `notifications_ibfk_2` FOREIGN KEY (`favorite_alert_id`) REFERENCES `favorite_price_alerts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `property_edit_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `property_id` int(11) NOT NULL,
  `owner_id` int(11) NOT NULL,
  `status` enum('pending','withdrawn','rejected','approved') NOT NULL DEFAULT 'pending',
  `current_version` int(10) unsigned NOT NULL DEFAULT 1,
  `base_snapshot` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`base_snapshot`)),
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  -- Only pending requests get a property ID here, so past requests never block a new one.
  `pending_property_id` int(11) GENERATED ALWAYS AS (case when `status` = 'pending' then `property_id` end) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `property_edit_request_scope` (`id`,`property_id`,`owner_id`),
  UNIQUE KEY `property_edit_one_pending` (`pending_property_id`),
  KEY `property_edit_property_history` (`property_id`,`id`),
  KEY `property_edit_pending_queue` (`status`,`id`),
  KEY `owner_id` (`owner_id`),
  CONSTRAINT `property_edit_requests_ibfk_1` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`),
  CONSTRAINT `property_edit_requests_ibfk_2` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`current_version` > 0),
  CONSTRAINT `CONSTRAINT_2` CHECK (json_type(`base_snapshot`) = 'OBJECT')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `property_edit_revisions` (
  `request_id` bigint(20) unsigned NOT NULL,
  `version` int(10) unsigned NOT NULL,
  `snapshot` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`snapshot`)),
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`request_id`,`version`),
  CONSTRAINT `property_edit_revisions_ibfk_1` FOREIGN KEY (`request_id`) REFERENCES `property_edit_requests` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`version` > 0),
  CONSTRAINT `CONSTRAINT_2` CHECK (json_type(`snapshot`) = 'OBJECT')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `property_edit_decisions` (
  `request_id` bigint(20) unsigned NOT NULL,
  `version` int(10) unsigned NOT NULL,
  `decision` enum('withdrawn','rejected','approved') NOT NULL,
  `actor_id` int(11) NOT NULL,
  `reason` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`request_id`),
  KEY `request_id` (`request_id`,`version`),
  KEY `actor_id` (`actor_id`),
  CONSTRAINT `property_edit_decisions_ibfk_1` FOREIGN KEY (`request_id`, `version`) REFERENCES `property_edit_revisions` (`request_id`, `version`),
  CONSTRAINT `property_edit_decisions_ibfk_2` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`decision` = 'rejected' and `reason` is not null and char_length(trim(`reason`)) > 0 or `decision` in ('withdrawn','approved') and `reason` is null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `property_edit_uploads` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `property_id` int(11) NOT NULL,
  `owner_id` int(11) NOT NULL,
  `request_id` bigint(20) unsigned DEFAULT NULL,
  `storage_key` varchar(37) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `mime_type` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `size_bytes` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `property_edit_upload_storage` (`storage_key`),
  KEY `property_edit_upload_expiry` (`expires_at`,`id`),
  KEY `property_id` (`property_id`),
  KEY `owner_id` (`owner_id`),
  KEY `request_id` (`request_id`,`property_id`,`owner_id`),
  CONSTRAINT `property_edit_uploads_ibfk_1` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`),
  CONSTRAINT `property_edit_uploads_ibfk_2` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`),
  CONSTRAINT `property_edit_uploads_ibfk_3` FOREIGN KEY (`request_id`, `property_id`, `owner_id`) REFERENCES `property_edit_requests` (`id`, `property_id`, `owner_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`request_id` is not null or `expires_at` is not null),
  CONSTRAINT `CONSTRAINT_2` CHECK (`mime_type` in ('image/jpeg','image/png','image/webp')),
  CONSTRAINT `CONSTRAINT_3` CHECK (`size_bytes` between 1 and 5242880)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- The ledger keeps the original receipt and represents returns as deductions.
CREATE SQL SECURITY INVOKER VIEW payment_ledger AS
SELECT pay.reservation_id, pay.id AS payment_id, 0 AS adjustment_id,
       _utf8mb4'payment' COLLATE utf8mb4_unicode_ci AS entry_type, pay.amount,
       CONVERT(pay.currency USING utf8mb4) COLLATE utf8mb4_unicode_ci AS currency,
       CONVERT(pay.payment_method USING utf8mb4) COLLATE utf8mb4_unicode_ci AS payment_method,
       pay.transaction_id, pay.paid_at, pay.recorded_by_host_id,
       CONVERT(pay.transfer_reference USING utf8mb4) COLLATE utf8mb4_unicode_ci AS transfer_reference,
       CONVERT(pay.host_payment_notes USING utf8mb4) COLLATE utf8mb4_unicode_ci AS host_payment_notes,
       NULL AS corrected_amount
FROM payments pay WHERE pay.payment_status = 'paid'
UNION ALL
SELECT adj.reservation_id, adj.payment_id, adj.id,
       CONVERT(adj.adjustment_type USING utf8mb4) COLLATE utf8mb4_unicode_ci,
       CASE WHEN adj.adjustment_type = 'refund' THEN -adj.amount ELSE adj.amount END,
       _utf8mb4'JOD' COLLATE utf8mb4_unicode_ci,
       COALESCE(CONVERT(adj.payment_method USING utf8mb4) COLLATE utf8mb4_unicode_ci,
                CONVERT(pay.payment_method USING utf8mb4) COLLATE utf8mb4_unicode_ci),
       NULL, adj.recorded_at, adj.recorded_by_host_id,
       CONVERT(adj.transfer_reference USING utf8mb4) COLLATE utf8mb4_unicode_ci,
       CONVERT(adj.private_reason USING utf8mb4) COLLATE utf8mb4_unicode_ci, adj.corrected_amount
FROM payment_adjustments adj LEFT JOIN payments pay ON pay.id = adj.payment_id;

-- Save the listing details when the guest books, before any later edits.
CREATE TRIGGER reservation_property_capture AFTER INSERT ON reservations
FOR EACH ROW INSERT INTO reservation_property_snapshots
    (reservation_id, name_ar, name_en, city_ar, city_en, address_ar, address_en)
SELECT NEW.id, p.name_ar, p.name_en, p.city_ar, p.city_en, p.address_ar, p.address_en
FROM booking_options o JOIN properties p ON p.id = o.property_id
WHERE o.id = NEW.booking_option_id;

CREATE TRIGGER reservation_property_no_update BEFORE UPDATE ON reservation_property_snapshots
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Reservation property snapshots are immutable';

CREATE TRIGGER reservation_property_no_delete BEFORE DELETE ON reservation_property_snapshots
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Reservation property snapshots are immutable';

-- Keep each revision and final decision intact for future reference.
CREATE TRIGGER property_edit_revision_no_update BEFORE UPDATE ON property_edit_revisions
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Property edit revisions are immutable';

CREATE TRIGGER property_edit_revision_no_delete BEFORE DELETE ON property_edit_revisions
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Property edit revisions are immutable';

CREATE TRIGGER property_edit_decision_no_update BEFORE UPDATE ON property_edit_decisions
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Property edit decisions are immutable';

CREATE TRIGGER property_edit_decision_no_delete BEFORE DELETE ON property_edit_decisions
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Property edit decisions are immutable';

-- Reference data used by the listing form and optional demo seeder.
INSERT INTO categories (id, name_ar, name_en) VALUES
  (1, 'شاليهات', 'Chalets'),
  (2, 'مزارع', 'Farms'),
  (3, 'أكواخ', 'Cabins'),
  (4, 'فلل', 'Villas');

INSERT INTO amenities (id, name_ar, name_en, icon) VALUES
  (1, 'مسبح', 'Swimming Pool', 'bi-water'),
  (2, 'إنترنت', 'Wi-Fi', 'bi-wifi'),
  (3, 'موقف سيارات', 'Parking', 'bi-car-front'),
  (4, 'تكييف', 'Air Conditioning', 'bi-snow'),
  (5, 'مكان للشواء', 'BBQ Area', 'bi-fire'),
  (6, 'تلفزيون', 'TV', 'bi-tv'),
  (7, 'مطبخ', 'Kitchen', 'bi-cup-hot'),
  (8, 'حديقة', 'Garden', 'bi-tree');
