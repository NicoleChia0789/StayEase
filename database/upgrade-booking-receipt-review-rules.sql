-- 已建立数据库的一次性订单、收据及评价资料升级。
-- One-time booking, receipt and review-data migration for an existing StayEase database.
-- Fresh databases already receive these fields from stayease.sql.
ALTER TABLE homestays
ADD COLUMN check_in_time TIME NOT NULL DEFAULT '15:00:00',
ADD COLUMN check_out_time TIME NOT NULL DEFAULT '12:00:00';

ALTER TABLE payments
MODIFY COLUMN status ENUM(
    'Pending',
    'Paid',
    'Rejected',
    'Void',
    'Refunded',
    'Partially Refunded'
) NOT NULL DEFAULT 'Pending',
ADD COLUMN refund_reason VARCHAR(255) NULL,
ADD COLUMN refunded_at DATETIME NULL;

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

ALTER TABLE reviews
ADD COLUMN hidden_reason VARCHAR(255) NULL,
ADD COLUMN hidden_by INT UNSIGNED NULL,
ADD COLUMN hidden_at DATETIME NULL,
ADD CONSTRAINT fk_reviews_hidden_by FOREIGN KEY (hidden_by) REFERENCES users (user_id);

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
