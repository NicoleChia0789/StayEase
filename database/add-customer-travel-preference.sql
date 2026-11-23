-- Apply once to an existing StayEase database. Fresh imports already include the field.
ALTER TABLE users ADD COLUMN travel_preference VARCHAR(255) NULL AFTER phone;
