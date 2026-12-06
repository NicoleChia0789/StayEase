-- 当前 XAMPP 数据库的一次性图片与房源资料更新。
-- One-time photo and listing update for the current XAMPP database.
-- Refreshes media for retained verified listings. Existing bookings and drafts
-- are untouched; retired homestay IDs 14 and 16 are intentionally not recreated.
START TRANSACTION;

UPDATE homestay_images
SET
    image_path = CASE sort_order
        WHEN 0 THEN 'uploads/homestays/13/photo-01.webp'
        WHEN 1 THEN 'uploads/homestays/13/photo-02.webp'
        WHEN 2 THEN 'uploads/homestays/13/photo-03.webp'
        WHEN 3 THEN 'uploads/homestays/13/photo-04.webp'
        ELSE 'uploads/homestays/13/photo-05.webp'
    END
WHERE
    homestay_id = 13;

DELETE FROM homestay_images
WHERE
    homestay_id = 15;

INSERT INTO
    homestay_images (homestay_id, image_path, is_cover, sort_order)
VALUES
    (15, 'uploads/homestays/15/photo-01.jpg', 1, 0),
    (15, 'uploads/homestays/15/photo-02.jpg', 0, 1),
    (15, 'uploads/homestays/15/photo-03.jpg', 0, 2),
    (15, 'uploads/homestays/15/photo-04.jpg', 0, 3);

COMMIT;
