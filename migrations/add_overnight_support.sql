-- Migration: Add overnight shift support and missed checkout tracking
-- Date: 2025-12-18

-- 1. Add can_work_overnight flag to users table
ALTER TABLE users
ADD COLUMN can_work_overnight TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Whether user can have overnight shifts (check-in one day, check-out next day)';

-- 2. Add check_out_status to attendance table to track missed checkouts
ALTER TABLE attendance
ADD COLUMN check_out_status ENUM('completed', 'missed', 'overnight_pending') NULL DEFAULT NULL COMMENT 'Status of checkout: completed=normal, missed=auto-closed due to missed checkout, overnight_pending=waiting for next day checkout';

-- 3. Add index for faster queries on overnight shifts
ALTER TABLE attendance
ADD INDEX idx_check_out_status (check_out_status);

-- 4. Add index for faster queries on can_work_overnight users
ALTER TABLE users
ADD INDEX idx_can_work_overnight (can_work_overnight);

-- Example: Enable overnight for specific users (OPTIONAL - run manually as needed)
-- UPDATE users SET can_work_overnight = 1 WHERE email = 'nightshift@example.com';
