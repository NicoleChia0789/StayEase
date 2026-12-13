-- Run against the selected StayEase MariaDB database if these columns are missing.
-- Existing records and foreign keys are preserved.
ALTER TABLE promo_codes ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL DEFAULT NULL;
ALTER TABLE pricing_rules ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL DEFAULT NULL;
