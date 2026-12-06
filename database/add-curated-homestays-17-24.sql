-- 将旧示例房源 17–24 标记为下架，保留订单和草稿历史。
-- Retire the old example listings 17–24 while preserving booking and draft history.
-- Retired the illustrative listings previously inserted as homestays 17–24.
-- Keep old homestay rows and booking/draft history, but retire duplicate or
-- illustrative listings and remove their repeated listing photos.
-- For the replacement real inventory, import curate-verified-homestays.sql.
START TRANSACTION;

UPDATE homestays
SET
    status = 'Inactive'
WHERE
    homestay_id BETWEEN 14 AND 24;

DELETE FROM homestay_images
WHERE
    homestay_id BETWEEN 14 AND 24;

COMMIT;
