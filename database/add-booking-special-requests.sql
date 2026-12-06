-- 在已建立的旧数据库中执行一次；全新导入已包含此栏位。
-- Apply once to an existing StayEase database. Fresh imports already contain this column.
ALTER TABLE bookings
ADD COLUMN special_requests VARCHAR(500) NULL AFTER total_price;
