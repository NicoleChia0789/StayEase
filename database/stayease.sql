-- =====================================================================
-- 主数据库：建表与演示资料。 / Main database: creates tables and inserts demo data.
--  StayEase  |  AMCS2194 Mini Project  |  Shared database (v1 DRAFT)
--  Target: MariaDB 10.4+ (XAMPP) / MySQL 8.0+
--  Import:  phpMyAdmin > Import, or:  mysql -u root < stayease.sql
--
--  Naming rules
--    tables   : plural snake_case            (homestays, promo_codes)
--    columns  : snake_case                   (check_in, base_price)
--    PK       : <singular_table>_id          (homestay_id)
--    FK       : same name as the PK it points to (user_id, homestay_id)
--    status   : ENUM, Title Case, EXACTLY as listed below (do not invent new values)
--    delete   : "soft delete" = change status, never DELETE rows that have history
-- =====================================================================
CREATE DATABASE IF NOT EXISTS stayease CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE stayease;

SET
    FOREIGN_KEY_CHECKS = 0;

DROP VIEW IF EXISTS v_homestay_ratings;

DROP TABLE IF EXISTS reviews,
payments,
booking_drafts,
bookings,
blocked_dates,
pricing_rules,
promo_codes,
homestay_images,
homestay_tags,
tags,
homestays,
users;

SET
    FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. users                                        (Member A - Customer)
--    One table for both roles. role: User = customer, Staff
-- ---------------------------------------------------------------------
CREATE TABLE users (
    user_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL, -- password_hash() output, never plain text
    phone VARCHAR(20) NOT NULL,
    travel_preference VARCHAR(255) NULL,
    role ENUM('User', 'Staff') NOT NULL DEFAULT 'User',
    status ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active', -- Inactive = soft delete / banned
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_users_email (email) #确保同一个邮箱不能注册多次。
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. homestays                    住宿的主要资料 (Member A - Homestay)
-- ---------------------------------------------------------------------
CREATE TABLE homestays (
    homestay_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL, -- e.g. "The Tides Langkawi" (used by filter)
    state VARCHAR(50) NOT NULL, -- e.g. Kedah, Penang  (used by filter + recommendation)
    city VARCHAR(50) NOT NULL,
    address VARCHAR(255) NOT NULL,
    description TEXT NULL, -- written by AI Description Generator, edited by staff
    bedrooms TINYINT UNSIGNED NOT NULL,
    bathrooms TINYINT UNSIGNED NOT NULL,
    capacity TINYINT UNSIGNED NOT NULL, -- max guests
    check_in_time TIME NOT NULL DEFAULT '15:00:00',
    check_out_time TIME NOT NULL DEFAULT '12:00:00',
    base_price DECIMAL(10, 2) NOT NULL, -- RM per night before any pricing rule
    status ENUM('Active', 'Maintenance', 'Inactive') NOT NULL DEFAULT 'Active', -- Inactive = soft delete
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (homestay_id),
    KEY idx_homestays_location (state, city),
    KEY idx_homestays_status (status),
    CONSTRAINT chk_homestays_capacity CHECK (capacity > 0), -- CHECK 约束确保容量和价格大于 0
    CONSTRAINT chk_homestays_price CHECK (base_price > 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE homestay_images (
    image_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    homestay_id INT UNSIGNED NOT NULL,
    image_path VARCHAR(255) NOT NULL, -- relative path under /uploads, file itself is NOT in the DB
    is_cover TINYINT(1) NOT NULL DEFAULT 0,
    sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (image_id),
    KEY idx_images_homestay (homestay_id),
    CONSTRAINT fk_images_homestay FOREIGN KEY (homestay_id) REFERENCES homestays (homestay_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Tags are a fixed vocabulary shared by: homestay filter, AI description prompt
CREATE TABLE tags (
    tag_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tag_name VARCHAR(30) NOT NULL,
    is_custom TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (tag_id),
    UNIQUE KEY uq_tags_name (tag_name)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE homestay_tags (
    homestay_id INT UNSIGNED NOT NULL,
    tag_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (homestay_id, tag_id), -- composite key (many-to-many link table)
    CONSTRAINT fk_htags_homestay FOREIGN KEY (homestay_id) REFERENCES homestays (homestay_id) ON DELETE CASCADE,
    CONSTRAINT fk_htags_tag FOREIGN KEY (tag_id) REFERENCES tags (tag_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. promo_codes + pricing_rules                  (Member B - Promotion)
-- ---------------------------------------------------------------------
CREATE TABLE promo_codes (
    promo_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(30) NOT NULL,
    description VARCHAR(255) NULL,
    discount_type ENUM('Percent', 'Fixed') NOT NULL,
    discount_value DECIMAL(10, 2) NOT NULL, -- 10 = 10%  (Percent)  or  RM 50  (Fixed)
    min_nights TINYINT UNSIGNED NOT NULL DEFAULT 1,
    min_amount DECIMAL(10, 2) NOT NULL DEFAULT 0, -- minimum spend, checked AFTER pricing rules
    valid_from DATE NOT NULL,
    valid_to DATE NOT NULL,
    usage_limit INT UNSIGNED NOT NULL, -- usage count = COUNT of non-cancelled bookings with this promo_id
    status ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active', -- Inactive = soft delete
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (promo_id),
    UNIQUE KEY uq_promo_code (code),
    CONSTRAINT chk_promo_value CHECK (discount_value > 0),
    CONSTRAINT chk_promo_percent CHECK (
        discount_type <> 'Percent'
        OR discount_value <= 100
    ),
    CONSTRAINT chk_promo_dates CHECK (valid_to >= valid_from)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE pricing_rules (
    rule_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    homestay_id INT UNSIGNED NULL, -- NULL = applies to every homestay
    rule_name VARCHAR(100) NOT NULL,
    rule_type ENUM('Seasonal', 'Weekend', 'Long Stay') NOT NULL,
    start_date DATE NULL, -- Seasonal only (inclusive)
    end_date DATE NULL, -- Seasonal only (inclusive)
    min_nights TINYINT UNSIGNED NULL, -- Long Stay only
    adjust_percent DECIMAL(5, 2) NOT NULL, -- +30 = surcharge 30%,  -10 = discount 10%
    status ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active', -- Inactive = soft delete
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (rule_id),
    KEY idx_rules_homestay (homestay_id),
    CONSTRAINT fk_rules_homestay FOREIGN KEY (homestay_id) REFERENCES homestays (homestay_id),
    CONSTRAINT chk_rules_percent CHECK (adjust_percent BETWEEN -100 AND 300),
    CONSTRAINT chk_rules_seasonal CHECK (
        rule_type <> 'Seasonal'
        OR (
            start_date IS NOT NULL
            AND end_date IS NOT NULL
            AND end_date >= start_date
        )
    ),
    CONSTRAINT chk_rules_longstay CHECK (
        rule_type <> 'Long Stay'
        OR min_nights IS NOT NULL
    )
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. bookings + blocked_dates                     (Member B - Booking & Availability)
--    A date is UNAVAILABLE when an active booking OR an active block covers it.
--    Active booking  = status IN ('Pending','Confirmed','Checked-in')
--    Overlap test (bookings): new.check_in < old.check_out AND new.check_out > old.check_in
--    Overlap test (blocks)  : new.check_in <= block.end_date AND new.check_out > block.start_date
--      (block start_date and end_date are BOTH blocked nights)
--    Nights are not stored: nights = DATEDIFF(check_out, check_in)
-- ---------------------------------------------------------------------
CREATE TABLE bookings (
    booking_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL, -- the guest
    homestay_id INT UNSIGNED NOT NULL,
    promo_id INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL, -- staff user_id if Walk-in / Phone, else NULL
    check_in DATE NOT NULL,
    check_out DATE NOT NULL,
    guests TINYINT UNSIGNED NOT NULL,
    -- price snapshot (saved at booking time so later rule changes do not rewrite history)
    room_total DECIMAL(10, 2) NOT NULL, -- sum of nightly prices after Seasonal/Weekend rules
    rule_discount DECIMAL(10, 2) NOT NULL DEFAULT 0, -- Long Stay discount
    promo_discount DECIMAL(10, 2) NOT NULL DEFAULT 0, -- promo code discount
    total_price DECIMAL(10, 2) NOT NULL, -- = room_total - rule_discount - promo_discount
    special_requests VARCHAR(500) NULL,
    status ENUM(
        'Pending',
        'Confirmed',
        'Checked-in',
        'Checked-out',
        'Cancelled'
    ) NOT NULL DEFAULT 'Pending',
    booking_source ENUM('Online', 'Walk-in', 'Phone') NOT NULL DEFAULT 'Online',
    cancel_reason VARCHAR(255) NULL,
    cancel_request_status ENUM('None', 'Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'None',
    cancel_requested_at DATETIME NULL,
    cancel_decision_reason VARCHAR(255) NULL,
    cancel_decided_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (booking_id),
    KEY idx_bookings_availability (homestay_id, check_in, check_out),
    KEY idx_bookings_user (user_id),
    KEY idx_bookings_status (status),
    CONSTRAINT fk_bookings_user FOREIGN KEY (user_id) REFERENCES users (user_id),
    CONSTRAINT fk_bookings_homestay FOREIGN KEY (homestay_id) REFERENCES homestays (homestay_id),
    CONSTRAINT fk_bookings_promo FOREIGN KEY (promo_id) REFERENCES promo_codes (promo_id),
    CONSTRAINT fk_bookings_creator FOREIGN KEY (created_by) REFERENCES users (user_id),
    CONSTRAINT chk_bookings_dates CHECK (check_out > check_in),
    CONSTRAINT chk_bookings_guests CHECK (guests > 0),
    CONSTRAINT chk_bookings_total CHECK (total_price >= 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Drafts are private to their customer and do not reserve availability.
CREATE TABLE booking_drafts (
    draft_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    homestay_id INT UNSIGNED NOT NULL,
    check_in DATE NULL,
    check_out DATE NULL,
    guests TINYINT UNSIGNED NOT NULL DEFAULT 2,
    promo_code VARCHAR(30) NULL,
    special_requests VARCHAR(500) NULL,
    estimated_total DECIMAL(10, 2) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (draft_id),
    KEY idx_drafts_user (user_id),
    CONSTRAINT fk_drafts_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT fk_drafts_homestay FOREIGN KEY (homestay_id) REFERENCES homestays (homestay_id) ON DELETE CASCADE,
    CONSTRAINT chk_drafts_dates CHECK (
        check_out IS NULL
        OR check_in IS NULL
        OR check_out > check_in
    ),
    CONSTRAINT chk_drafts_total CHECK (estimated_total >= 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE blocked_dates (
    block_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    homestay_id INT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NOT NULL, -- staff user_id
    start_date DATE NOT NULL, -- inclusive
    end_date DATE NOT NULL, -- inclusive
    reason ENUM('Maintenance', 'Company Use', 'Other') NOT NULL,
    note VARCHAR(255) NULL,
    status ENUM('Active', 'Removed') NOT NULL DEFAULT 'Active', -- Removed = soft delete
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (block_id),
    KEY idx_blocks_availability (homestay_id, start_date, end_date),
    CONSTRAINT fk_blocks_homestay FOREIGN KEY (homestay_id) REFERENCES homestays (homestay_id),
    CONSTRAINT fk_blocks_creator FOREIGN KEY (created_by) REFERENCES users (user_id),
    CONSTRAINT chk_blocks_dates CHECK (end_date >= start_date)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. payments                                     (Member C - Payment)
--    Customer checkout is simulated; staff may record manually verified bank transfer or e-wallet / QR payments. Never store card numbers.
-- ---------------------------------------------------------------------
CREATE TABLE payments (
    payment_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id INT UNSIGNED NOT NULL,
    verified_by INT UNSIGNED NULL, -- staff who verified an offline payment or processed a refund
    amount DECIMAL(10, 2) NOT NULL,
    payment_type ENUM('Deposit', 'Full', 'Balance') NOT NULL,
    payment_method ENUM(
        'Credit/Debit Card',
        'Online Banking',
        'E-Wallet',
        'Bank Transfer',
        'Other'
    ) NOT NULL,
    reference_no VARCHAR(50) NULL,
    proof_path VARCHAR(255) NULL, -- uploaded transfer slip (path only)
    status ENUM(
        'Pending',
        'Paid',
        'Rejected',
        'Void',
        'Refunded',
        'Partially Refunded'
    ) NOT NULL DEFAULT 'Pending',
    refund_amount DECIMAL(10, 2) NOT NULL DEFAULT 0,
    refund_reason VARCHAR(255) NULL,
    refunded_at DATETIME NULL,
    remarks VARCHAR(255) NULL,
    paid_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (payment_id),
    KEY idx_payments_booking (booking_id),
    KEY idx_payments_status (status),
    CONSTRAINT fk_payments_booking FOREIGN KEY (booking_id) REFERENCES bookings (booking_id),
    CONSTRAINT fk_payments_verifier FOREIGN KEY (verified_by) REFERENCES users (user_id),
    CONSTRAINT chk_payments_amount CHECK (amount > 0),
    CONSTRAINT chk_payments_refund CHECK (
        refund_amount >= 0
        AND refund_amount <= amount
    )
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Keep each staff refund as a separate history item, including partial refunds.
CREATE TABLE payment_refund_log (
    refund_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    payment_id INT UNSIGNED NOT NULL,
    staff_id INT UNSIGNED NOT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    reason VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (refund_id),
    KEY idx_refund_log_payment (payment_id),
    CONSTRAINT fk_refund_log_payment FOREIGN KEY (payment_id) REFERENCES payments (payment_id) ON DELETE CASCADE,
    CONSTRAINT fk_refund_log_staff FOREIGN KEY (staff_id) REFERENCES users (user_id),
    CONSTRAINT chk_refund_log_amount CHECK (amount > 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- A cancelled paid booking has one refund request. Approval and actual payout are separate steps.
CREATE TABLE booking_refund_requests (
    refund_request_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id INT UNSIGNED NOT NULL,
    cancellation_reason VARCHAR(255) NOT NULL,
    requested_amount DECIMAL(10, 2) NOT NULL DEFAULT 0,
    status ENUM(
        'Pending Approval',
        'Approved',
        'Rejected',
        'Refunded',
        'No Refund Due'
    ) NOT NULL DEFAULT 'Pending Approval',
    decision_reason VARCHAR(255) NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_by INT UNSIGNED NULL,
    decided_at DATETIME NULL,
    processed_by INT UNSIGNED NULL,
    processed_at DATETIME NULL,
    PRIMARY KEY (refund_request_id),
    UNIQUE KEY uq_refund_request_booking (booking_id),
    KEY idx_refund_request_status (status),
    CONSTRAINT fk_refund_request_booking FOREIGN KEY (booking_id) REFERENCES bookings (booking_id) ON DELETE CASCADE,
    CONSTRAINT fk_refund_request_decider FOREIGN KEY (decided_by) REFERENCES users (user_id),
    CONSTRAINT fk_refund_request_processor FOREIGN KEY (processed_by) REFERENCES users (user_id),
    CONSTRAINT chk_refund_request_amount CHECK (requested_amount >= 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. reviews                                      (Member C - Review)
--    One review per booking (UNIQUE booking_id). Guest and homestay are
--    reached through bookings, so they are NOT repeated here (3NF).
-- ---------------------------------------------------------------------
CREATE TABLE reviews (
    review_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id INT UNSIGNED NOT NULL,
    replied_by INT UNSIGNED NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment TEXT NULL,
    is_demo TINYINT(1) NOT NULL DEFAULT 0, -- 1 = assignment sample, not a real guest review
    status ENUM('Visible', 'Hidden') NOT NULL DEFAULT 'Visible', -- Hidden = deleted by staff (moderation)
    hidden_reason VARCHAR(255) NULL,
    hidden_by INT UNSIGNED NULL,
    hidden_at DATETIME NULL,
    staff_reply TEXT NULL,
    replied_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (review_id),
    UNIQUE KEY uq_reviews_booking (booking_id),
    CONSTRAINT fk_reviews_booking FOREIGN KEY (booking_id) REFERENCES bookings (booking_id),
    CONSTRAINT fk_reviews_replier FOREIGN KEY (replied_by) REFERENCES users (user_id),
    CONSTRAINT fk_reviews_hidden_by FOREIGN KEY (hidden_by) REFERENCES users (user_id),
    CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE review_moderation_log (
    log_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    review_id INT UNSIGNED NOT NULL,
    action ENUM('Hidden', 'Visible') NOT NULL,
    reason VARCHAR(255) NULL,
    staff_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (log_id),
    KEY idx_review_moderation_review (review_id),
    CONSTRAINT fk_review_moderation_review FOREIGN KEY (review_id) REFERENCES reviews (review_id),
    CONSTRAINT fk_review_moderation_staff FOREIGN KEY (staff_id) REFERENCES users (user_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Helper view: average rating per homestay (used by homestay list, PDF report)
CREATE VIEW v_homestay_ratings AS
SELECT
    b.homestay_id,
    ROUND(AVG (r.rating), 2) AS avg_rating,
    COUNT(*) AS review_count
FROM
    reviews r
    JOIN bookings b ON b.booking_id = r.booking_id
WHERE
    r.status = 'Visible'
    AND r.is_demo = 0
    AND r.comment NOT LIKE 'Rude comment removed by staff%'
    AND r.comment NOT LIKE 'Great location in the heart of George Town%'
    AND (
        b.status = 'Checked-out'
        OR (
            b.status = 'Confirmed'
            AND b.check_out <= CURRENT_DATE
        )
    )
GROUP BY
    b.homestay_id;

-- =====================================================================
--  SAMPLE DATA (demo only)   all demo accounts use password:  Password123
--    Staff : admin@stayease.my , hafiz@stayease.my
--    User  : alya@example.com , daniel@example.com , siti@example.com ...
--  Dates are around 6 Nov 2026 so there are past, current and future bookings.
-- =====================================================================
USE stayease;

SET NAMES utf8mb4;

INSERT INTO
    users (
        user_id,
        full_name,
        email,
        password_hash,
        phone,
        role,
        status
    )
VALUES
    (
        1,
        'Aisyah Rahman',
        'admin@stayease.my',
        '$2y$10$9sNlyfcpBfyaCUMGWvtQzO.UPtiW5WTeJQhv/Qytukx7pznSOKQuy',
        '012-3456789',
        'Staff',
        'Active'
    ),
    (
        2,
        'Hafiz Ismail',
        'hafiz@stayease.my',
        '$2y$10$9sNlyfcpBfyaCUMGWvtQzO.UPtiW5WTeJQhv/Qytukx7pznSOKQuy',
        '013-2223344',
        'Staff',
        'Active'
    ),
    (
        3,
        'Nur Alya Nordin',
        'alya@example.com',
        '$2y$10$9sNlyfcpBfyaCUMGWvtQzO.UPtiW5WTeJQhv/Qytukx7pznSOKQuy',
        '011-11112222',
        'User',
        'Active'
    ),
    (
        4,
        'Daniel Lee',
        'daniel@example.com',
        '$2y$10$9sNlyfcpBfyaCUMGWvtQzO.UPtiW5WTeJQhv/Qytukx7pznSOKQuy',
        '016-5557788',
        'User',
        'Active'
    ),
    (
        5,
        'Siti Hajar',
        'siti@example.com',
        '$2y$10$9sNlyfcpBfyaCUMGWvtQzO.UPtiW5WTeJQhv/Qytukx7pznSOKQuy',
        '019-8889900',
        'User',
        'Active'
    ),
    (
        6,
        'Tan Wei Jie',
        'weijie@example.com',
        '$2y$10$9sNlyfcpBfyaCUMGWvtQzO.UPtiW5WTeJQhv/Qytukx7pznSOKQuy',
        '017-4443322',
        'User',
        'Active'
    ),
    (
        7,
        'Priya Nair',
        'priya@example.com',
        '$2y$10$9sNlyfcpBfyaCUMGWvtQzO.UPtiW5WTeJQhv/Qytukx7pznSOKQuy',
        '012-9998877',
        'User',
        'Active'
    ),
    (
        8,
        'Kevin Ong',
        'kevin@example.com',
        '$2y$10$9sNlyfcpBfyaCUMGWvtQzO.UPtiW5WTeJQhv/Qytukx7pznSOKQuy',
        '014-6667788',
        'User',
        'Inactive'
    );

INSERT INTO
    homestays (
        homestay_id,
        name,
        state,
        city,
        address,
        description,
        bedrooms,
        bathrooms,
        capacity,
        base_price,
        status
    )
VALUES
    (
        1,
        '4Balance Homestay OUG',
        'Kuala Lumpur',
        'OUG',
        '6, Jalan Awan Selimpat, Taman Yarl, 58200 Kuala Lumpur',
        'A six-bedroom bungalow for up to 22 guests in OUG. The official listing highlights a BBQ pit, foosball and a gym corner.',
        6,
        4,
        22,
        1288.00,
        'Active'
    ),
    (
        2,
        'Societe Suites Hartamas · One Bedroom',
        'Kuala Lumpur',
        'Desa Sri Hartamas',
        'Menara SCP Societe, 23, Jalan 19/70a, Desa Sri Hartamas, 50480 Kuala Lumpur',
        'A 60 m² serviced suite for two, with a separate bedroom and living area, king bed, kitchenette, microwave, washer and dryer, high-speed Wi-Fi and complimentary parking.',
        1,
        1,
        2,
        220.00,
        'Active'
    ),
    (
        3,
        'The Ooak Suites · One Bedroom',
        'Kuala Lumpur',
        'Mont Kiara',
        'The Ooak @ Kiara 163, No. 5, Jalan Kiara 4, Mont Kiara, 50480 Kuala Lumpur',
        'A 76 m² one-bedroom suite for up to four guests, with a separate bedroom and living area, kitchenette, in-suite washer and dryer, high-speed Wi-Fi and complimentary parking. The residence also lists a rooftop sky pool.',
        1,
        1,
        4,
        210.00,
        'Active'
    ),
    (
        4,
        'Sample property 4 (inactive)',
        'Penang',
        'Balik Pulau',
        'Sample record',
        NULL,
        3,
        2,
        5,
        380.00,
        'Inactive'
    ),
    (
        5,
        'Sample property 5 (inactive)',
        'Pahang',
        'Cameron Highlands',
        'Sample record',
        NULL,
        2,
        1,
        4,
        350.00,
        'Inactive'
    ),
    (
        6,
        'Sample property 6 (inactive)',
        'Pahang',
        'Janda Baik',
        'Sample record',
        NULL,
        3,
        2,
        6,
        420.00,
        'Inactive'
    ),
    (
        7,
        'Sample property 7 (inactive)',
        'Perak',
        'Ipoh',
        'Sample record',
        NULL,
        3,
        2,
        5,
        300.00,
        'Inactive'
    ),
    (
        8,
        'Sample property 8 (inactive)',
        'Selangor',
        'Sekinchan',
        'Sample record',
        NULL,
        2,
        1,
        4,
        260.00,
        'Inactive'
    ),
    (
        9,
        'Sample property 9 (inactive)',
        'Melaka',
        'Melaka City',
        'Sample record',
        NULL,
        3,
        2,
        6,
        340.00,
        'Inactive'
    ),
    (
        10,
        'Sample property 10 (inactive)',
        'Johor',
        'Desaru',
        'Sample record',
        NULL,
        4,
        3,
        8,
        400.00,
        'Inactive'
    ),
    (
        11,
        'Sample property 11 (inactive)',
        'Sabah',
        'Kota Kinabalu',
        'Sample record',
        NULL,
        1,
        1,
        3,
        360.00,
        'Inactive'
    ),
    (
        12,
        'Sample property 12 (inactive)',
        'Sabah',
        'Semporna',
        'Sample record',
        NULL,
        2,
        1,
        4,
        500.00,
        'Inactive'
    );

INSERT INTO
    homestays (
        homestay_id,
        name,
        state,
        city,
        address,
        description,
        bedrooms,
        bathrooms,
        capacity,
        base_price,
        status
    )
VALUES
    (
        13,
        '4Balance Homestay Seapark',
        'Selangor',
        'Petaling Jaya',
        'Seapark, Petaling Jaya, Selangor',
        'A modern three-bedroom whole-home stay in Seapark, Petaling Jaya, for up to 14 guests. The official listing highlights VR gaming, Nintendo Switch, karaoke, a kitchen, free Wi-Fi and parking. The neighbourhood has cafes and local dining nearby.',
        3,
        2,
        14,
        588.00,
        'Active'
    );

-- The additional curated listings used by the current application inventory.
-- IDs 14–24 are intentionally not reused to preserve old booking references.
INSERT INTO
    homestays (
        homestay_id,
        name,
        state,
        city,
        address,
        description,
        bedrooms,
        bathrooms,
        capacity,
        base_price,
        status
    )
VALUES
    (
        25,
        'Masbro Village Triangle Homestay',
        'Melaka',
        'Paya Rumput',
        'Lot 291, Jalan Paya Rumput, Batu 7½, 76450 Melaka',
        'A colourful triangular guesthouse in Paya Rumput, Melaka, with two queen beds and a sofa bed, a kitchen, air-conditioning, outdoor swimming pools and gated parking. The property allows up to six guests per unit.',
        2,
        2,
        6,
        280.00,
        'Active'
    ),
    (
        26,
        'Atlante Melaka Homestay',
        'Melaka',
        'Bertam',
        '42, Jalan Bertam Indah 1, Taman Bertam Indah, 76450 Melaka',
        'A three-bedroom terrace home in Bertam with two queen beds and two single beds, a living-room TV, Netflix and air-conditioning. The kitchen has utensils, a refrigerator, water dispenser, stove, kettle and air fryer. The listing also shows a kids’ pool and BBQ facilities.',
        3,
        1,
        6,
        249.00,
        'Active'
    ),
    (
        27,
        'Homestay De Adina · Pantai Cenang',
        'Kedah',
        'Langkawi',
        'Adina Drive-In Motel, Pantai Cenang, 07000 Langkawi, Kedah',
        'A three-bedroom, two-bathroom family stay for up to eight guests near Pantai Cenang. Features include a living room, TV, air-conditioning, mini refrigerator, washing machine and parking beside the unit.',
        3,
        2,
        8,
        450.00,
        'Active'
    ),
    (
        28,
        'Adina Pool Villa · Pantai Cenang',
        'Kedah',
        'Langkawi',
        'Adina Drive-In Motel, Pantai Cenang, 07000 Langkawi, Kedah',
        'A three-bedroom villa for up to ten guests, with three bathrooms, a private swimming pool, TV, air-conditioning, refrigerator and parking beside the unit. Located a short distance from Pantai Cenang.',
        3,
        3,
        10,
        720.00,
        'Active'
    ),
    (
        29,
        'Societe Suites · Studio',
        'Kuala Lumpur',
        'Desa Sri Hartamas',
        'Menara SCP Societe, 23, Jalan 19/70a, Desa Sri Hartamas, 50480 Kuala Lumpur',
        'A 46 m² serviced studio for two with a king bed, kitchenette, cooking utensils, microwave, washer and dryer, high-speed Wi-Fi and complimentary parking. Building amenities include a rooftop pool and gym.',
        0,
        1,
        2,
        180.00,
        'Active'
    ),
    (
        30,
        'Societe Suites · Duplex',
        'Kuala Lumpur',
        'Desa Sri Hartamas',
        'Menara SCP Societe, 23, Jalan 19/70a, Desa Sri Hartamas, 50480 Kuala Lumpur',
        'A 93 m² two-level serviced suite for two, with a king bed, separate living and sleeping areas, kitchenette, washer and dryer, high-speed Wi-Fi and complimentary parking.',
        1,
        1,
        2,
        280.00,
        'Active'
    ),
    (
        31,
        'Societe Suites · Two Bedroom',
        'Kuala Lumpur',
        'Desa Sri Hartamas',
        'Menara SCP Societe, 23, Jalan 19/70a, Desa Sri Hartamas, 50480 Kuala Lumpur',
        'A 102 m² family suite for up to four, with two bedrooms, a shared living room, full kitchen, washer and dryer, high-speed Wi-Fi and complimentary parking. Building amenities include an infinity pool and gym.',
        2,
        2,
        4,
        360.00,
        'Active'
    ),
    (
        32,
        'The Ooak Suites · Studio with Balcony',
        'Kuala Lumpur',
        'Mont Kiara',
        'The Ooak @ Kiara 163, No. 5, Jalan Kiara 4, Mont Kiara, 50480 Kuala Lumpur',
        'A 48 m² serviced studio for two, with a king bed, private balcony, en-suite bathroom, kitchenette and high-floor views. The residence offers high-speed Wi-Fi, complimentary parking and a rooftop sky pool.',
        0,
        1,
        2,
        240.00,
        'Active'
    );

-- Staff-created Dear homestay, kept with its current local photos and selected facilities.
INSERT INTO
    homestays (
        homestay_id,
        name,
        state,
        city,
        address,
        description,
        bedrooms,
        bathrooms,
        capacity,
        base_price,
        status
    )
VALUES
    (
        38,
        'Dear homestay',
        'SELANGOR',
        'Batu Caves, Selangor',
        'No,100 Jalan BP60, Taman Bukit Permata, 68100 Batu Caves, Selangor.',
        'Welcome to Dear homestay, located in Batu Caves, Selangor! This cozy and inviting property features a well-maintained bedroom complete with a comfortable bed, stylish wall art, and modern furnishings. The attached bathroom is clean and includes a glass-enclosed shower, a sink with a mirror, and fresh towels neatly arranged on shelving. Guests can enjoy a convenient kitchenette area equipped with a microwave, toaster, coffee maker, and organized snack storage. The homestay also offers verified facilities such as laundry and a fun foosball setup, making it a practical and delightful choice for your stay. Experience a relaxing and pleasant atmosphere throughout your visit.',
        1,
        1,
        2,
        60.00,
        'Active'
    );

INSERT INTO
    homestay_images (homestay_id, image_path, is_cover, sort_order)
VALUES
    (1, 'uploads/homestays/1/photo-01.webp', 1, 0),
    (1, 'uploads/homestays/1/photo-02.webp', 0, 1),
    (1, 'uploads/homestays/1/photo-03.webp', 0, 2),
    (1, 'uploads/homestays/1/photo-04.webp', 0, 3),
    (1, 'uploads/homestays/1/photo-05.webp', 0, 4),
    (2, 'uploads/homestays/2/photo-01.jpg', 1, 0),
    (2, 'uploads/homestays/2/photo-02.jpg', 0, 1),
    (2, 'uploads/homestays/2/photo-03.webp', 0, 2),
    (2, 'uploads/homestays/2/photo-04.jpg', 0, 3),
    (3, 'uploads/homestays/3/photo-01.jpg', 1, 0),
    (3, 'uploads/homestays/3/photo-02.jpg', 0, 1),
    (3, 'uploads/homestays/3/photo-03.jpg', 0, 2),
    (3, 'uploads/homestays/3/photo-04.jpg', 0, 3),
    (
        13,
        'uploads/homestays/13/seapark-photo-01.jpg',
        1,
        0
    ),
    (
        13,
        'uploads/homestays/13/seapark-photo-02.webp',
        0,
        1
    ),
    (
        13,
        'uploads/homestays/13/seapark-photo-03.webp',
        0,
        2
    ),
    (
        13,
        'uploads/homestays/13/seapark-photo-04.webp',
        0,
        3
    ),
    (
        13,
        'uploads/homestays/13/seapark-photo-05.webp',
        0,
        4
    ),
    (
        25,
        'https://www.masbrovillage.com/images/8.jpg',
        1,
        0
    ),
    (
        25,
        'https://www.masbrovillage.com/images/ban8.jpg',
        0,
        1
    ),
    (
        25,
        'https://www.masbrovillage.com/images/ban11.jpg',
        0,
        2
    ),
    (
        25,
        'https://www.masbrovillage.com/images/6.jpg',
        0,
        3
    ),
    (
        26,
        'https://atlantehomestay.my.canva.site/images/4eba09d7222fcebb7c57e3f0c996d4c2.jpg',
        1,
        0
    ),
    (
        26,
        'https://atlantehomestay.my.canva.site/images/d378f11606c9623ed1c640849c294aef.jpg',
        0,
        1
    ),
    (
        26,
        'https://atlantehomestay.my.canva.site/images/6a2380829babb67a359f9a0f489b805d.jpg',
        0,
        2
    ),
    (
        26,
        'https://atlantehomestay.my.canva.site/images/f596f43d03733f5a8674eb277e7dd73e.jpg',
        0,
        3
    ),
    (
        26,
        'https://atlantehomestay.my.canva.site/images/0d4930bc754024b3fa84eee072094ab8.jpg',
        0,
        4
    ),
    (
        27,
        'https://www.adinalangkawi.com/assets/titles/Apartment/IMG_4607.jpeg',
        1,
        0
    ),
    (
        27,
        'https://www.adinalangkawi.com/assets/titles/Apartment/IMG_4615.jpeg',
        0,
        1
    ),
    (
        27,
        'https://www.adinalangkawi.com/assets/titles/Apartment/IMG_4617.jpeg',
        0,
        2
    ),
    (
        27,
        'https://www.adinalangkawi.com/assets/titles/Apartment/IMG_4620.jpeg',
        0,
        3
    ),
    (
        27,
        'https://www.adinalangkawi.com/assets/titles/Apartment/IMG_4627.jpeg',
        0,
        4
    ),
    (
        28,
        'https://www.adinalangkawi.com/assets/titles/ADINA_POOL_VILLA/Screenshot%202024-07-01%20at%202.05.16%20PM.png',
        1,
        0
    ),
    (
        28,
        'https://res.cloudinary.com/dhp2rvoz6/image/upload/v1760196346/DSC09906_ydnj2x.jpg',
        0,
        1
    ),
    (
        28,
        'https://res.cloudinary.com/dhp2rvoz6/image/upload/v1760196345/DSC09910_funn6u.jpg',
        0,
        2
    ),
    (
        29,
        'https://bamboohospitality.com.my/uploads/0f44ee72-e28c-44ba-8423-de6481e73900.jpg',
        1,
        0
    ),
    (
        30,
        'https://bamboohospitality.com.my/uploads/27dea271-304e-4b6e-8c76-f2e7414229fe.jpg',
        1,
        0
    ),
    (
        31,
        'https://bamboohospitality.com.my/uploads/69f5fa45-0c00-4db0-b562-4e60c372387a.jpg',
        1,
        0
    ),
    (
        32,
        'https://bamboohospitality.com.my/uploads/website/f1f0a07c-6113-4c2c-ac44-4dcbee5b8154.jpg',
        1,
        0
    ),
    (
        32,
        'https://bamboohospitality.com.my/uploads/website/53d1c01d-b72a-40ff-b62c-910660224192.jpg',
        0,
        1
    ),
    (
        32,
        'https://bamboohospitality.com.my/uploads/website/1573182f-1f4e-4452-bf88-0621d519413c.jpg',
        0,
        2
    ),
    (4, 'uploads/homestays/4/cover.jpg', 1, 0),
    (5, 'uploads/homestays/5/cover.jpg', 1, 0),
    (6, 'uploads/homestays/6/cover.jpg', 1, 0),
    (7, 'uploads/homestays/7/cover.jpg', 1, 0),
    (8, 'uploads/homestays/8/cover.jpg', 1, 0),
    (9, 'uploads/homestays/9/cover.jpg', 1, 0),
    (10, 'uploads/homestays/10/cover.jpg', 1, 0),
    (11, 'uploads/homestays/11/cover.jpg', 1, 0),
    (12, 'uploads/homestays/12/cover.jpg', 1, 0),
    (
        38,
        'uploads/homestays/38/photo-ff60007680ca4757.jpg',
        1,
        0
    ),
    (
        38,
        'uploads/homestays/38/photo-80b5259c147c3ddf.jpg',
        0,
        1
    ),
    (
        38,
        'uploads/homestays/38/photo-26742e6f51e8240a.jpg',
        0,
        2
    ),
    (
        38,
        'uploads/homestays/38/photo-d864291f8105171d.jpg',
        0,
        3
    );

INSERT INTO
    tags (tag_id, tag_name)
VALUES
    (1, 'beachfront'),
    (2, 'quiet'),
    (3, 'family_friendly'),
    (4, 'pet_friendly'),
    (5, 'pool'),
    (6, 'city_center'),
    (7, 'nature'),
    (8, 'wifi'),
    (9, 'kitchen'),
    (10, 'romantic'),
    (11, 'bbq'),
    (12, 'free_parking'),
    (13, 'foosball'),
    (14, 'gym'),
    (15, 'laundry'),
    (16, 'balcony'),
    (17, 'sky_pool');

INSERT INTO
    homestay_tags (homestay_id, tag_id)
VALUES
    (1, 3),
    (1, 4),
    (1, 8),
    (1, 9),
    (1, 11),
    (1, 12),
    (1, 13),
    (1, 14),
    (2, 6),
    (2, 8),
    (2, 9),
    (2, 15),
    (3, 6),
    (3, 8),
    (3, 9),
    (3, 15),
    (3, 16),
    (3, 17);

INSERT INTO
    homestay_tags (homestay_id, tag_id)
VALUES
    (13, 3),
    (13, 6),
    (13, 8),
    (13, 9),
    (13, 12);

INSERT INTO
    homestay_tags (homestay_id, tag_id)
VALUES
    (25, 3),
    (25, 5),
    (25, 8),
    (25, 9),
    (25, 12),
    (26, 3),
    (26, 5),
    (26, 8),
    (26, 9),
    (26, 11),
    (26, 12),
    (27, 3),
    (27, 8),
    (27, 9),
    (27, 12),
    (27, 15),
    (28, 3),
    (28, 5),
    (28, 8),
    (28, 12),
    (29, 6),
    (29, 8),
    (29, 9),
    (29, 12),
    (29, 15),
    (29, 17),
    (30, 6),
    (30, 8),
    (30, 9),
    (30, 12),
    (30, 15),
    (31, 3),
    (31, 6),
    (31, 8),
    (31, 9),
    (31, 12),
    (31, 15),
    (31, 17),
    (32, 6),
    (32, 8),
    (32, 9),
    (32, 12),
    (32, 16),
    (32, 17);

INSERT INTO
    homestay_tags (homestay_id, tag_id)
VALUES
    (38, 13),
    (38, 15);

INSERT INTO
    promo_codes (
        promo_id,
        code,
        description,
        discount_type,
        discount_value,
        min_nights,
        min_amount,
        valid_from,
        valid_to,
        usage_limit,
        status
    )
VALUES
    (
        1,
        'WELCOME10',
        '10% off for any stay',
        'Percent',
        10.00,
        1,
        200.00,
        '2026-01-01',
        '2026-12-31',
        100,
        'Active'
    ),
    (
        2,
        'FIXED50',
        'RM50 off stays above RM400',
        'Fixed',
        50.00,
        1,
        400.00,
        '2026-10-01',
        '2027-03-31',
        50,
        'Active'
    ),
    (
        3,
        'MERDEKA25',
        'Merdeka special 25% off (expired)',
        'Percent',
        25.00,
        2,
        300.00,
        '2026-08-25',
        '2026-09-05',
        30,
        'Inactive'
    ),
    (
        4,
        'STAYWARM15',
        'Save 15% on a longer Malaysian escape.',
        'Percent',
        15.00,
        2,
        500.00,
        CURRENT_DATE,
        '2027-12-31',
        120,
        'Active'
    ),
    (
        5,
        'MIDWEEK60',
        'RM 60 off eligible midweek stays.',
        'Fixed',
        60.00,
        2,
        400.00,
        CURRENT_DATE,
        '2027-12-31',
        80,
        'Active'
    ),
    (
        6,
        'FAMILY5',
        'A little extra room for family trips: 5% off.',
        'Percent',
        5.00,
        3,
        700.00,
        CURRENT_DATE,
        '2027-12-31',
        100,
        'Active'
    );

INSERT INTO
    pricing_rules (
        rule_id,
        homestay_id,
        rule_name,
        rule_type,
        start_date,
        end_date,
        min_nights,
        adjust_percent,
        status
    )
VALUES
    (
        1,
        NULL,
        'Weekend Rate (Sat & Sun nights)',
        'Weekend',
        NULL,
        NULL,
        NULL,
        15.00,
        'Active'
    ),
    (
        2,
        NULL,
        'Year-End School Holiday',
        'Seasonal',
        '2026-12-12',
        '2027-01-03',
        NULL,
        25.00,
        'Active'
    ),
    (
        3,
        NULL,
        'Chinese New Year 2027',
        'Seasonal',
        '2027-02-05',
        '2027-02-09',
        NULL,
        30.00,
        'Active'
    ),
    (
        4,
        NULL,
        'Long Stay 3+ nights',
        'Long Stay',
        NULL,
        NULL,
        3,
        -10.00,
        'Active'
    ),
    (
        5,
        10,
        'Desaru Peak Season (Dec)',
        'Seasonal',
        '2026-12-01',
        '2026-12-31',
        NULL,
        10.00,
        'Inactive'
    );

INSERT INTO
    bookings (
        booking_id,
        user_id,
        homestay_id,
        promo_id,
        created_by,
        check_in,
        check_out,
        guests,
        room_total,
        rule_discount,
        promo_discount,
        total_price,
        status,
        booking_source,
        cancel_reason,
        cancelled_at
    )
VALUES
    (
        1,
        3,
        1,
        NULL,
        NULL,
        '2026-09-04',
        '2026-09-07',
        4,
        1485.00,
        148.50,
        0,
        1336.50,
        'Checked-out',
        'Online',
        NULL,
        NULL
    ),
    (
        2,
        4,
        6,
        1,
        NULL,
        '2026-09-18',
        '2026-09-20',
        2,
        966.00,
        0,
        96.60,
        869.40,
        'Checked-out',
        'Online',
        NULL,
        NULL
    ),
    (
        3,
        5,
        3,
        NULL,
        NULL,
        '2026-10-09',
        '2026-10-12',
        2,
        1056.00,
        105.60,
        0,
        950.40,
        'Checked-out',
        'Online',
        NULL,
        NULL
    ),
    (
        4,
        3,
        10,
        2,
        NULL,
        '2026-10-23',
        '2026-10-25',
        6,
        920.00,
        0,
        50,
        870.00,
        'Checked-out',
        'Online',
        NULL,
        NULL
    ),
    (
        5,
        6,
        2,
        NULL,
        NULL,
        '2026-10-30',
        '2026-11-02',
        3,
        924.00,
        92.40,
        0,
        831.60,
        'Checked-out',
        'Online',
        NULL,
        NULL
    ),
    (
        6,
        7,
        4,
        1,
        NULL,
        '2026-11-13',
        '2026-11-15',
        4,
        874.00,
        0,
        87.40,
        786.60,
        'Confirmed',
        'Online',
        NULL,
        NULL
    ),
    (
        7,
        4,
        1,
        1,
        NULL,
        '2026-11-20',
        '2026-11-23',
        5,
        1485.00,
        148.50,
        133.65,
        1202.85,
        'Pending',
        'Online',
        NULL,
        NULL
    ),
    (
        8,
        5,
        5,
        NULL,
        NULL,
        '2026-12-18',
        '2026-12-21',
        2,
        1417.50,
        141.75,
        0,
        1275.75,
        'Confirmed',
        'Online',
        NULL,
        NULL
    ),
    (
        9,
        6,
        9,
        2,
        NULL,
        '2026-12-26',
        '2026-12-28',
        4,
        901.00,
        0,
        50,
        851.00,
        'Cancelled',
        'Online',
        'Change of travel plan',
        '2026-12-01 10:00:00'
    ),
    (
        10,
        7,
        7,
        NULL,
        2,
        '2026-11-27',
        '2026-11-29',
        4,
        690.00,
        0,
        0,
        690.00,
        'Confirmed',
        'Phone',
        NULL,
        NULL
    ),
    (
        11,
        3,
        11,
        NULL,
        NULL,
        '2027-02-05',
        '2027-02-08',
        2,
        1512.00,
        151.20,
        0,
        1360.80,
        'Pending',
        'Online',
        NULL,
        NULL
    ),
    (
        12,
        4,
        8,
        NULL,
        NULL,
        '2026-09-25',
        '2026-09-27',
        3,
        598.00,
        0,
        0,
        598.00,
        'Checked-out',
        'Online',
        NULL,
        NULL
    );

INSERT INTO
    blocked_dates (
        homestay_id,
        created_by,
        start_date,
        end_date,
        reason,
        note,
        status
    )
VALUES
    (
        11,
        1,
        '2026-11-16',
        '2026-11-18',
        'Maintenance',
        'Aircond servicing',
        'Active'
    ),
    (
        1,
        1,
        '2026-12-24',
        '2026-12-26',
        'Company Use',
        'Staff retreat',
        'Active'
    ),
    (
        9,
        2,
        '2026-10-05',
        '2026-10-06',
        'Maintenance',
        'Roof repair (completed early)',
        'Removed'
    );

INSERT INTO
    payments (
        booking_id,
        verified_by,
        amount,
        payment_type,
        payment_method,
        reference_no,
        status,
        refund_amount,
        remarks,
        paid_at
    )
VALUES
    (
        1,
        1,
        1336.50,
        'Full',
        'Online Banking',
        'FPX-0001',
        'Paid',
        0,
        NULL,
        '2026-08-30 14:05:00'
    ),
    (
        2,
        1,
        869.40,
        'Full',
        'E-Wallet',
        'TNG-0002',
        'Paid',
        0,
        NULL,
        '2026-09-10 09:20:00'
    ),
    (
        3,
        2,
        950.40,
        'Full',
        'Online Banking',
        'TRF-0003',
        'Paid',
        0,
        NULL,
        '2026-10-02 18:40:00'
    ),
    (
        4,
        1,
        870.00,
        'Full',
        'Online Banking',
        'FPX-0004',
        'Paid',
        0,
        NULL,
        '2026-10-15 11:00:00'
    ),
    (
        5,
        2,
        831.60,
        'Full',
        'E-Wallet',
        'TNG-0005',
        'Paid',
        0,
        NULL,
        '2026-10-25 20:15:00'
    ),
    (
        6,
        1,
        786.60,
        'Full',
        'Online Banking',
        'FPX-0006',
        'Paid',
        0,
        NULL,
        '2026-11-01 10:30:00'
    ),
    (
        7,
        NULL,
        1202.85,
        'Full',
        'Online Banking',
        'TRF-0007',
        'Pending',
        0,
        'Awaiting staff verification',
        NULL
    ),
    (
        8,
        1,
        1275.75,
        'Full',
        'Online Banking',
        'FPX-0008',
        'Paid',
        0,
        NULL,
        '2026-11-03 16:45:00'
    ),
    (
        9,
        2,
        851.00,
        'Full',
        'E-Wallet',
        'TNG-0009',
        'Refunded',
        425.50,
        '50% refund per cancellation policy',
        '2026-11-04 13:10:00'
    ),
    (
        10,
        2,
        690.00,
        'Full',
        'Online Banking',
        NULL,
        'Paid',
        0,
        'Paid at office',
        '2026-11-04 15:00:00'
    ),
    (
        12,
        1,
        598.00,
        'Full',
        'Online Banking',
        'FPX-0012',
        'Paid',
        0,
        NULL,
        '2026-09-12 08:55:00'
    ),
    (
        12,
        1,
        30.00,
        'Balance',
        'Online Banking',
        NULL,
        'Void',
        0,
        'Entered by mistake',
        NULL
    );

-- Assignment review fixtures: clearly marked demo stays, payments and reviews.
-- They are not genuine guest feedback or real payments. This block keeps the shared
-- assignment database populated while keeping demo ratings out of official averages.
INSERT INTO
    bookings (
        booking_id,
        user_id,
        homestay_id,
        check_in,
        check_out,
        guests,
        room_total,
        total_price,
        special_requests,
        status,
        booking_source,
        created_at,
        updated_at
    )
VALUES
    (
        13,
        3,
        1,
        '2025-09-02',
        '2025-09-04',
        2,
        2576.00,
        2576.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-08-19 10:00:00',
        '2025-08-19 10:00:00'
    ),
    (
        14,
        4,
        2,
        '2025-09-05',
        '2025-09-07',
        2,
        440.00,
        440.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-08-22 10:00:00',
        '2025-08-22 10:00:00'
    ),
    (
        15,
        5,
        3,
        '2025-09-08',
        '2025-09-10',
        2,
        420.00,
        420.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-08-25 10:00:00',
        '2025-08-25 10:00:00'
    ),
    (
        16,
        6,
        4,
        '2025-09-11',
        '2025-09-13',
        2,
        760.00,
        760.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-08-28 10:00:00',
        '2025-08-28 10:00:00'
    ),
    (
        17,
        7,
        5,
        '2025-09-14',
        '2025-09-16',
        2,
        700.00,
        700.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-08-31 10:00:00',
        '2025-08-31 10:00:00'
    ),
    (
        18,
        3,
        6,
        '2025-09-17',
        '2025-09-19',
        2,
        840.00,
        840.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-09-03 10:00:00',
        '2025-09-03 10:00:00'
    ),
    (
        19,
        4,
        7,
        '2025-09-20',
        '2025-09-22',
        2,
        600.00,
        600.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-09-06 10:00:00',
        '2025-09-06 10:00:00'
    ),
    (
        20,
        5,
        8,
        '2025-09-23',
        '2025-09-25',
        2,
        520.00,
        520.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-09-09 10:00:00',
        '2025-09-09 10:00:00'
    ),
    (
        21,
        6,
        9,
        '2025-09-26',
        '2025-09-28',
        2,
        680.00,
        680.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-09-12 10:00:00',
        '2025-09-12 10:00:00'
    ),
    (
        22,
        7,
        10,
        '2025-09-29',
        '2025-10-01',
        2,
        800.00,
        800.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-09-15 10:00:00',
        '2025-09-15 10:00:00'
    ),
    (
        23,
        3,
        11,
        '2025-10-02',
        '2025-10-04',
        2,
        720.00,
        720.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-09-18 10:00:00',
        '2025-09-18 10:00:00'
    ),
    (
        24,
        4,
        12,
        '2025-10-05',
        '2025-10-07',
        2,
        1000.00,
        1000.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-09-21 10:00:00',
        '2025-09-21 10:00:00'
    ),
    (
        25,
        5,
        13,
        '2025-10-08',
        '2025-10-10',
        2,
        1176.00,
        1176.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-09-24 10:00:00',
        '2025-09-24 10:00:00'
    ),
    (
        26,
        6,
        25,
        '2025-10-11',
        '2025-10-13',
        2,
        560.00,
        560.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-09-27 10:00:00',
        '2025-09-27 10:00:00'
    ),
    (
        27,
        7,
        26,
        '2025-10-14',
        '2025-10-16',
        2,
        498.00,
        498.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-09-30 10:00:00',
        '2025-09-30 10:00:00'
    ),
    (
        28,
        3,
        27,
        '2025-10-17',
        '2025-10-19',
        2,
        900.00,
        900.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-10-03 10:00:00',
        '2025-10-03 10:00:00'
    ),
    (
        29,
        4,
        28,
        '2025-10-20',
        '2025-10-22',
        2,
        1440.00,
        1440.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-10-06 10:00:00',
        '2025-10-06 10:00:00'
    ),
    (
        30,
        5,
        29,
        '2025-10-23',
        '2025-10-25',
        2,
        360.00,
        360.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-10-09 10:00:00',
        '2025-10-09 10:00:00'
    ),
    (
        31,
        6,
        30,
        '2025-10-26',
        '2025-10-28',
        2,
        560.00,
        560.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-10-12 10:00:00',
        '2025-10-12 10:00:00'
    ),
    (
        32,
        7,
        31,
        '2025-10-29',
        '2025-10-31',
        2,
        720.00,
        720.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-10-15 10:00:00',
        '2025-10-15 10:00:00'
    ),
    (
        33,
        3,
        32,
        '2025-11-01',
        '2025-11-03',
        2,
        480.00,
        480.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-10-18 10:00:00',
        '2025-10-18 10:00:00'
    ),
    (
        34,
        4,
        38,
        '2025-11-04',
        '2025-11-06',
        2,
        120.00,
        120.00,
        'DEMO_ASSIGNMENT_REVIEW_FIXTURE',
        'Checked-out',
        'Online',
        '2025-10-21 10:00:00',
        '2025-10-21 10:00:00'
    );

INSERT INTO
    payments (
        booking_id,
        amount,
        payment_type,
        payment_method,
        reference_no,
        status,
        remarks,
        paid_at,
        created_at,
        updated_at
    )
SELECT
    booking_id,
    total_price,
    'Full',
    'Online Banking',
    CONCAT('DEMO-RVW-', homestay_id),
    'Paid',
    'Demo assignment fixture; no real payment was made.',
    DATE_SUB(check_in, INTERVAL 3 DAY),
    DATE_SUB(check_in, INTERVAL 3 DAY),
    DATE_SUB(check_in, INTERVAL 3 DAY)
FROM
    bookings
WHERE
    booking_id BETWEEN 13 AND 34;

INSERT INTO
    reviews (
        booking_id,
        rating,
        comment,
        is_demo,
        status,
        created_at,
        updated_at
    )
VALUES
    (
        13,
        5,
        'The OUG location worked well for our group, and the generous shared space made it easy for everyone to settle in together.',
        1,
        'Visible',
        '2025-09-05 10:00:00',
        '2025-09-05 10:00:00'
    ),
    (
        14,
        5,
        'The Hartamas suite was a comfortable base for a short city visit, with useful places nearby for meals and errands.',
        1,
        'Visible',
        '2025-09-08 10:00:00',
        '2025-09-08 10:00:00'
    ),
    (
        15,
        5,
        'Mont Kiara was convenient for our visit, and the suite gave us a comfortable place to relax after a busy day.',
        1,
        'Visible',
        '2025-09-11 10:00:00',
        '2025-09-11 10:00:00'
    ),
    (
        16,
        5,
        'We enjoyed the quieter hillside setting and the slower pace around the property. It made a relaxing base for our short break.',
        1,
        'Visible',
        '2025-09-14 10:00:00',
        '2025-09-14 10:00:00'
    ),
    (
        17,
        5,
        'The glasshouse has a lovely feel to it, and the surrounding highland scenery made the stay feel like a proper change of pace.',
        1,
        'Visible',
        '2025-09-17 10:00:00',
        '2025-09-17 10:00:00'
    ),
    (
        18,
        5,
        'Janda Baik made a peaceful setting for our visit. It was a comfortable place to return to after spending time outdoors.',
        1,
        'Visible',
        '2025-09-20 10:00:00',
        '2025-09-20 10:00:00'
    ),
    (
        19,
        5,
        'A comfortable place to return to after exploring Ipoh. The location made it easy to plan a relaxed weekend around town.',
        1,
        'Visible',
        '2025-09-23 10:00:00',
        '2025-09-23 10:00:00'
    ),
    (
        20,
        5,
        'Staying near Sekinchan gave us a peaceful countryside break. We liked having time to enjoy the open surroundings.',
        1,
        'Visible',
        '2025-09-26 10:00:00',
        '2025-09-26 10:00:00'
    ),
    (
        21,
        5,
        'The Melaka location made it convenient to plan our town visit, and the home gave us a comfortable place to unwind afterwards.',
        1,
        'Visible',
        '2025-09-29 10:00:00',
        '2025-09-29 10:00:00'
    ),
    (
        22,
        5,
        'Desaru was a lovely coastal base for our short stay, and it was easy to settle into a slower holiday routine.',
        1,
        'Visible',
        '2025-10-02 10:00:00',
        '2025-10-02 10:00:00'
    ),
    (
        23,
        5,
        'We enjoyed the sea views and the easygoing feel of the stay. It was a pleasant base for seeing Kota Kinabalu.',
        1,
        'Visible',
        '2025-10-05 10:00:00',
        '2025-10-05 10:00:00'
    ),
    (
        24,
        5,
        'The island setting made this stay memorable. We appreciated the calm atmosphere after a day out on the water.',
        1,
        'Visible',
        '2025-10-08 10:00:00',
        '2025-10-08 10:00:00'
    ),
    (
        25,
        5,
        'Seapark was convenient for food nearby, and the home gave our group a comfortable place to spend time together.',
        1,
        'Visible',
        '2025-10-11 10:00:00',
        '2025-10-11 10:00:00'
    ),
    (
        26,
        5,
        'The distinctive triangular design made the stay fun, and the Paya Rumput location was a handy base for our Melaka trip.',
        1,
        'Visible',
        '2025-10-14 10:00:00',
        '2025-10-14 10:00:00'
    ),
    (
        27,
        5,
        'The house had a welcoming family feel, and Bertam was a practical starting point for our time in Melaka.',
        1,
        'Visible',
        '2025-10-17 10:00:00',
        '2025-10-17 10:00:00'
    ),
    (
        28,
        5,
        'Pantai Cenang was easy to reach from this family stay. The layout gave our group room to settle in after a day out.',
        1,
        'Visible',
        '2025-10-20 10:00:00',
        '2025-10-20 10:00:00'
    ),
    (
        29,
        5,
        'Having a private pool at the villa made it easy to enjoy a quiet afternoon together between outings around Langkawi.',
        1,
        'Visible',
        '2025-10-23 10:00:00',
        '2025-10-23 10:00:00'
    ),
    (
        30,
        5,
        'The studio was a compact and comfortable base in Desa Sri Hartamas, with useful places nearby for meals and errands.',
        1,
        'Visible',
        '2025-10-26 10:00:00',
        '2025-10-26 10:00:00'
    ),
    (
        31,
        5,
        'The two-level layout gave the suite a little separation between relaxing and sleeping. Desa Sri Hartamas was convenient for our visit.',
        1,
        'Visible',
        '2025-10-29 10:00:00',
        '2025-10-29 10:00:00'
    ),
    (
        32,
        5,
        'The two-bedroom layout worked well for our small family, and the shared living space made evenings together comfortable.',
        1,
        'Visible',
        '2025-11-01 10:00:00',
        '2025-11-01 10:00:00'
    ),
    (
        33,
        5,
        'We enjoyed the private balcony and high-floor outlook. The studio made a comfortable base for a short Kuala Lumpur stay.',
        1,
        'Visible',
        '2025-11-04 10:00:00',
        '2025-11-04 10:00:00'
    ),
    (
        34,
        5,
        'The Batu Caves location was convenient for our visit, and the homestay felt like a simple, comfortable place to recharge.',
        1,
        'Visible',
        '2025-11-07 10:00:00',
        '2025-11-07 10:00:00'
    );
