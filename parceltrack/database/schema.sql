-- ParcelTrack Lite. Import into a new, selected database. No real personal data.
-- Use scripts/setup.php to create a database, least-privilege user and demo accounts.
CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fullname VARCHAR(100) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin','seller','rider') NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    session_version INT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parcels (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tracking_number CHAR(27) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    seller_id BIGINT UNSIGNED NOT NULL,
    assigned_rider_id BIGINT UNSIGNED NULL,
    recipient_name VARCHAR(100) NOT NULL,
    recipient_phone VARCHAR(25) NOT NULL,
    recipient_address VARCHAR(500) NOT NULL,
    weight DECIMAL(8,2) NOT NULL,
    current_status ENUM('Registered','Assigned','Out for Delivery','Delivered','Failed') NOT NULL DEFAULT 'Registered',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    delivered_at DATETIME NULL,
    anonymised_at DATETIME NULL,
    CONSTRAINT fk_parcel_seller FOREIGN KEY (seller_id) REFERENCES users(id),
    CONSTRAINT fk_parcel_rider FOREIGN KEY (assigned_rider_id) REFERENCES users(id),
    CONSTRAINT chk_weight CHECK (weight > 0 AND weight <= 1000),
    INDEX idx_seller_created (seller_id, created_at),
    INDEX idx_rider_status (assigned_rider_id, current_status),
    INDEX idx_status (current_status),
    INDEX idx_retention (delivered_at, anonymised_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS status_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parcel_id BIGINT UNSIGNED NOT NULL,
    status ENUM('Registered','Assigned','Out for Delivery','Delivered','Failed') NOT NULL,
    changed_by BIGINT UNSIGNED NOT NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    proof_photo_key VARCHAR(80) NULL,
    CONSTRAINT fk_history_parcel FOREIGN KEY (parcel_id) REFERENCES parcels(id),
    CONSTRAINT fk_history_actor FOREIGN KEY (changed_by) REFERENCES users(id),
    INDEX idx_history_parcel (parcel_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_user_id BIGINT UNSIGNED NULL,
    parcel_id BIGINT UNSIGNED NULL,
    event_type VARCHAR(60) NOT NULL,
    outcome VARCHAR(20) NOT NULL,
    occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users(id),
    CONSTRAINT fk_audit_parcel FOREIGN KEY (parcel_id) REFERENCES parcels(id),
    INDEX idx_audit_time (occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
    bucket_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    window_started BIGINT UNSIGNED NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    INDEX idx_window (window_started)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
