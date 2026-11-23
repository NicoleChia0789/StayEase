-- Apply once to an existing StayEase database. Fresh imports already contain this column.
ALTER TABLE bookings ADD COLUMN special_requests VARCHAR(500) NULL AFTER total_price;
