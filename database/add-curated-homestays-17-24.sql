-- Retired the illustrative listings previously inserted as homestays 17–24.
-- Keep old homestay rows and booking/draft history, but retire duplicate or
-- illustrative listings and remove their repeated listing photos.
-- For the replacement real inventory, import curate-verified-homestays.sql.
START TRANSACTION;
UPDATE homestays SET status='Inactive' WHERE homestay_id BETWEEN 14 AND 24;
DELETE FROM homestay_images WHERE homestay_id BETWEEN 14 AND 24;
COMMIT;
