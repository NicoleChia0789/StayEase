-- 在已建立的旧数据库中执行一次；全新导入已包含此栏位。
-- Apply once to an existing StayEase database. Fresh imports already include the field.
ALTER TABLE users
ADD COLUMN travel_preference VARCHAR(255) NULL AFTER phone;
