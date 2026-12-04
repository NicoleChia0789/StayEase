-- StayEase 当前数据库结构参考，供 ERD 和 data dictionary 使用。
-- Current StayEase schema reference for the ERD and data dictionary.
-- Current table structure from the app schema, including travel_preference,
-- booking_drafts, special_requests and supported payment methods.
-- Structure only: no customer, booking, payment or review seed rows are included.
-- Use an empty StayEase database before importing; this script does not drop tables.
-- Target: MariaDB 10.4+ / MySQL 8.0+

CREATE DATABASE IF NOT EXISTS stayease CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE stayease;
CREATE TABLE users (
  user_id        INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  full_name      VARCHAR(100)  NOT NULL,
  email          VARCHAR(100)  NOT NULL,
  password_hash  VARCHAR(255)  NOT NULL,          -- password_hash() output, never plain text
  phone          VARCHAR(20)   NOT NULL,
  travel_preference VARCHAR(255) NULL,
  role           ENUM('User','Staff')      NOT NULL DEFAULT 'User',
  status         ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',   -- Inactive = soft delete / banned
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_email (email) --确保同一个邮箱不能注册多次。
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. homestays                    住宿的主要资料 (Member A - Homestay)
-- ---------------------------------------------------------------------
CREATE TABLE homestays (
  homestay_id  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  name         VARCHAR(100)  NOT NULL,            -- e.g. "The Tides Langkawi" (used by filter)
  state        VARCHAR(50)   NOT NULL,            -- e.g. Kedah, Penang  (used by filter + recommendation)
  city         VARCHAR(50)   NOT NULL,
  address      VARCHAR(255)  NOT NULL,
  description  TEXT          NULL,                -- written by AI Description Generator, edited by staff
  bedrooms     TINYINT UNSIGNED NOT NULL,
  bathrooms    TINYINT UNSIGNED NOT NULL,
  capacity     TINYINT UNSIGNED NOT NULL,         -- max guests
  check_in_time TIME NOT NULL DEFAULT '15:00:00',
  check_out_time TIME NOT NULL DEFAULT '12:00:00',
  base_price   DECIMAL(10,2) NOT NULL,            -- RM per night before any pricing rule
  status       ENUM('Active','Maintenance','Inactive') NOT NULL DEFAULT 'Active',  -- Inactive = soft delete
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (homestay_id),
  KEY idx_homestays_location (state, city),
  KEY idx_homestays_status (status),
  CONSTRAINT chk_homestays_capacity CHECK (capacity > 0),     -- CHECK 约束确保容量和价格大于 0
  CONSTRAINT chk_homestays_price    CHECK (base_price > 0)  
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE homestay_images (
  image_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  homestay_id  INT UNSIGNED NOT NULL,
  image_path   VARCHAR(255) NOT NULL,             -- relative path under /uploads, file itself is NOT in the DB
  is_cover     TINYINT(1)   NOT NULL DEFAULT 0,
  sort_order   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (image_id),
  KEY idx_images_homestay (homestay_id),
  CONSTRAINT fk_images_homestay FOREIGN KEY (homestay_id)
    REFERENCES homestays (homestay_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tags are a fixed vocabulary shared by: homestay filter, AI description prompt
CREATE TABLE tags (
  tag_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tag_name  VARCHAR(30)  NOT NULL,
  PRIMARY KEY (tag_id),
  UNIQUE KEY uq_tags_name (tag_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE homestay_tags (
  homestay_id  INT UNSIGNED NOT NULL,
  tag_id       INT UNSIGNED NOT NULL,
  PRIMARY KEY (homestay_id, tag_id),              -- composite key (many-to-many link table)
  CONSTRAINT fk_htags_homestay FOREIGN KEY (homestay_id) REFERENCES homestays (homestay_id) ON DELETE CASCADE,
  CONSTRAINT fk_htags_tag      FOREIGN KEY (tag_id)      REFERENCES tags (tag_id)           ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. promo_codes + pricing_rules                  (Member B - Promotion)
-- ---------------------------------------------------------------------
CREATE TABLE promo_codes (
  promo_id        INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  code            VARCHAR(30)   NOT NULL,
  description     VARCHAR(255)  NULL,
  discount_type   ENUM('Percent','Fixed') NOT NULL,
  discount_value  DECIMAL(10,2) NOT NULL,         -- 10 = 10%  (Percent)  or  RM 50  (Fixed)
  min_nights      TINYINT UNSIGNED NOT NULL DEFAULT 1,
  min_amount      DECIMAL(10,2) NOT NULL DEFAULT 0,   -- minimum spend, checked AFTER pricing rules
  valid_from      DATE NOT NULL,
  valid_to        DATE NOT NULL,
  usage_limit     INT UNSIGNED NOT NULL,          -- usage count = COUNT of non-cancelled bookings with this promo_id
  status          ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',   -- Inactive = soft delete
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (promo_id),
  UNIQUE KEY uq_promo_code (code),
  CONSTRAINT chk_promo_value   CHECK (discount_value > 0),
  CONSTRAINT chk_promo_percent CHECK (discount_type <> 'Percent' OR discount_value <= 100),
  CONSTRAINT chk_promo_dates   CHECK (valid_to >= valid_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pricing_rules (
  rule_id         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  homestay_id     INT UNSIGNED  NULL,             -- NULL = applies to every homestay
  rule_name       VARCHAR(100)  NOT NULL,
  rule_type       ENUM('Seasonal','Weekend','Long Stay') NOT NULL,
  start_date      DATE NULL,                      -- Seasonal only (inclusive)
  end_date        DATE NULL,                      -- Seasonal only (inclusive)
  min_nights      TINYINT UNSIGNED NULL,          -- Long Stay only
  adjust_percent  DECIMAL(5,2) NOT NULL,          -- +30 = surcharge 30%,  -10 = discount 10%
  status          ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',   -- Inactive = soft delete
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (rule_id),
  KEY idx_rules_homestay (homestay_id),
  CONSTRAINT fk_rules_homestay FOREIGN KEY (homestay_id) REFERENCES homestays (homestay_id),
  CONSTRAINT chk_rules_percent  CHECK (adjust_percent BETWEEN -100 AND 300),
  CONSTRAINT chk_rules_seasonal CHECK (rule_type <> 'Seasonal'  OR (start_date IS NOT NULL AND end_date IS NOT NULL AND end_date >= start_date)),
  CONSTRAINT chk_rules_longstay CHECK (rule_type <> 'Long Stay' OR min_nights IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  booking_id      INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  user_id         INT UNSIGNED  NOT NULL,         -- the guest
  homestay_id     INT UNSIGNED  NOT NULL,
  promo_id        INT UNSIGNED  NULL,
  created_by      INT UNSIGNED  NULL,             -- staff user_id if Walk-in / Phone, else NULL
  check_in        DATE NOT NULL,
  check_out       DATE NOT NULL,
  guests          TINYINT UNSIGNED NOT NULL,
  -- price snapshot (saved at booking time so later rule changes do not rewrite history)
  room_total      DECIMAL(10,2) NOT NULL,         -- sum of nightly prices after Seasonal/Weekend rules
  rule_discount   DECIMAL(10,2) NOT NULL DEFAULT 0,   -- Long Stay discount
  promo_discount  DECIMAL(10,2) NOT NULL DEFAULT 0,   -- promo code discount
  total_price     DECIMAL(10,2) NOT NULL,         -- = room_total - rule_discount - promo_discount
  special_requests VARCHAR(500) NULL,
  status          ENUM('Pending','Confirmed','Checked-in','Checked-out','Cancelled') NOT NULL DEFAULT 'Pending',
  booking_source  ENUM('Online','Walk-in','Phone') NOT NULL DEFAULT 'Online',
  cancel_reason   VARCHAR(255) NULL,
  cancelled_at    DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (booking_id),
  KEY idx_bookings_availability (homestay_id, check_in, check_out),
  KEY idx_bookings_user (user_id),
  KEY idx_bookings_status (status),
  CONSTRAINT fk_bookings_user     FOREIGN KEY (user_id)     REFERENCES users (user_id),
  CONSTRAINT fk_bookings_homestay FOREIGN KEY (homestay_id) REFERENCES homestays (homestay_id),
  CONSTRAINT fk_bookings_promo    FOREIGN KEY (promo_id)    REFERENCES promo_codes (promo_id),
  CONSTRAINT fk_bookings_creator  FOREIGN KEY (created_by)  REFERENCES users (user_id),
  CONSTRAINT chk_bookings_dates   CHECK (check_out > check_in),
  CONSTRAINT chk_bookings_guests  CHECK (guests > 0),
  CONSTRAINT chk_bookings_total   CHECK (total_price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Drafts are private to their customer and do not reserve availability.
CREATE TABLE booking_drafts (
  draft_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id          INT UNSIGNED NOT NULL,
  homestay_id      INT UNSIGNED NOT NULL,
  check_in         DATE NULL,
  check_out        DATE NULL,
  guests           TINYINT UNSIGNED NOT NULL DEFAULT 2,
  promo_code       VARCHAR(30) NULL,
  special_requests VARCHAR(500) NULL,
  estimated_total  DECIMAL(10,2) NOT NULL DEFAULT 0,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (draft_id),
  KEY idx_drafts_user (user_id),
  CONSTRAINT fk_drafts_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_drafts_homestay FOREIGN KEY (homestay_id) REFERENCES homestays (homestay_id) ON DELETE CASCADE,
  CONSTRAINT chk_drafts_dates CHECK (check_out IS NULL OR check_in IS NULL OR check_out > check_in),
  CONSTRAINT chk_drafts_total CHECK (estimated_total >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE blocked_dates (
  block_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  homestay_id  INT UNSIGNED NOT NULL,
  created_by   INT UNSIGNED NOT NULL,             -- staff user_id
  start_date   DATE NOT NULL,                     -- inclusive
  end_date     DATE NOT NULL,                     -- inclusive
  reason       ENUM('Maintenance','Company Use','Other') NOT NULL,
  note         VARCHAR(255) NULL,
  status       ENUM('Active','Removed') NOT NULL DEFAULT 'Active',   -- Removed = soft delete
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (block_id),
  KEY idx_blocks_availability (homestay_id, start_date, end_date),
  CONSTRAINT fk_blocks_homestay FOREIGN KEY (homestay_id) REFERENCES homestays (homestay_id),
  CONSTRAINT fk_blocks_creator  FOREIGN KEY (created_by)  REFERENCES users (user_id),
  CONSTRAINT chk_blocks_dates   CHECK (end_date >= start_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. payments                                     (Member C - Payment)
--    Customer checkout is simulated; staff may record manually verified bank transfer or e-wallet / QR payments. Never store card numbers.
-- ---------------------------------------------------------------------
CREATE TABLE payments (
  payment_id      INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  booking_id      INT UNSIGNED  NOT NULL,
  verified_by     INT UNSIGNED  NULL,             -- staff audit user for refunds; retained for historical compatibility
  amount          DECIMAL(10,2) NOT NULL,
  payment_type    ENUM('Deposit','Full','Balance') NOT NULL,
  payment_method  ENUM('Credit/Debit Card','Online Banking','E-Wallet','Bank Transfer','Other') NOT NULL,
  reference_no    VARCHAR(50)   NULL,
  proof_path      VARCHAR(255)  NULL,             -- uploaded transfer slip (path only)
  status          ENUM('Pending','Paid','Rejected','Void','Refunded','Partially Refunded') NOT NULL DEFAULT 'Pending', -- legacy Rejected retained for compatibility
  refund_amount   DECIMAL(10,2) NOT NULL DEFAULT 0,
  refund_reason   VARCHAR(255) NULL,
  refunded_at     DATETIME NULL,
  remarks         VARCHAR(255)  NULL,
  paid_at         DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (payment_id),
  KEY idx_payments_booking (booking_id),
  KEY idx_payments_status (status),
  CONSTRAINT fk_payments_booking  FOREIGN KEY (booking_id)  REFERENCES bookings (booking_id),
  CONSTRAINT fk_payments_verifier FOREIGN KEY (verified_by) REFERENCES users (user_id),
  CONSTRAINT chk_payments_amount  CHECK (amount > 0),
  CONSTRAINT chk_payments_refund  CHECK (refund_amount >= 0 AND refund_amount <= amount)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_refund_log (
  refund_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  payment_id   INT UNSIGNED NOT NULL,
  staff_id     INT UNSIGNED NOT NULL,
  amount       DECIMAL(10,2) NOT NULL,
  reason       VARCHAR(255) NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (refund_id),
  KEY idx_refund_log_payment (payment_id),
  CONSTRAINT fk_refund_log_payment FOREIGN KEY (payment_id) REFERENCES payments (payment_id) ON DELETE CASCADE,
  CONSTRAINT fk_refund_log_staff FOREIGN KEY (staff_id) REFERENCES users (user_id),
  CONSTRAINT chk_refund_log_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One request per cancelled booking; Approved is not Refunded until payout is recorded.
CREATE TABLE booking_refund_requests (
  refund_request_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_id INT UNSIGNED NOT NULL,
  cancellation_reason VARCHAR(255) NOT NULL,
  requested_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  status ENUM('Pending Approval','Approved','Rejected','Refunded','No Refund Due') NOT NULL DEFAULT 'Pending Approval',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. reviews                                      (Member C - Review)
--    One review per booking (UNIQUE booking_id). Guest and homestay are
--    reached through bookings, so they are NOT repeated here (3NF).
-- ---------------------------------------------------------------------
CREATE TABLE reviews (
  review_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_id   INT UNSIGNED NOT NULL,
  replied_by   INT UNSIGNED NULL,
  rating       TINYINT UNSIGNED NOT NULL,
  comment      TEXT NULL,
  status       ENUM('Visible','Hidden') NOT NULL DEFAULT 'Visible',    -- Hidden = deleted by staff (moderation)
  hidden_reason VARCHAR(255) NULL,
  hidden_by    INT UNSIGNED NULL,
  hidden_at    DATETIME NULL,
  staff_reply  TEXT NULL,
  replied_at   DATETIME NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (review_id),
  UNIQUE KEY uq_reviews_booking (booking_id),
  CONSTRAINT fk_reviews_booking FOREIGN KEY (booking_id) REFERENCES bookings (booking_id),
  CONSTRAINT fk_reviews_replier FOREIGN KEY (replied_by) REFERENCES users (user_id),
  CONSTRAINT fk_reviews_hidden_by FOREIGN KEY (hidden_by) REFERENCES users (user_id),
  CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE review_moderation_log (
  log_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  review_id   INT UNSIGNED NOT NULL,
  action      ENUM('Hidden','Visible') NOT NULL,
  reason      VARCHAR(255) NULL,
  staff_id    INT UNSIGNED NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (log_id),
  KEY idx_review_moderation_review (review_id),
  CONSTRAINT fk_review_moderation_review FOREIGN KEY (review_id) REFERENCES reviews (review_id),
  CONSTRAINT fk_review_moderation_staff FOREIGN KEY (staff_id) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Helper view: average rating per homestay (used by homestay list, PDF report)
CREATE VIEW v_homestay_ratings AS
SELECT b.homestay_id,
       ROUND(AVG(r.rating), 2) AS avg_rating,
       COUNT(*)                AS review_count
FROM reviews r
JOIN bookings b ON b.booking_id = r.booking_id
WHERE r.status = 'Visible'
GROUP BY b.homestay_id;

-- =====================================================================
