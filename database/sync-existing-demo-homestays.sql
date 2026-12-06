-- 对已存在的 StayEase 演示数据库执行一次。
-- Apply once to an existing StayEase demo database.
-- Existing bookings and drafts are preserved: the original seeded listings are
-- deactivated, and verified listings are inserted with IDs 13 and 15.
START TRANSACTION;

UPDATE homestays
SET
    status = 'Inactive'
WHERE
    homestay_id BETWEEN 1 AND 12
    AND name IN (
        'The Tides Langkawi',
        'Sawah Padi Cottage',
        'Kasih Heritage Loft',
        'Bukit Hijau Hillside House',
        'Sora Glasshouse',
        'Awan Rainforest House',
        'Gua Villa Ipoh',
        'Sekinchan Paddy Cabin',
        'Riverside Melaka Townhouse',
        'Desaru Beach House',
        'Kinabalu Seaview Suite',
        'Semporna Island Cabin'
    );

INSERT INTO
    tags (tag_id, tag_name)
VALUES
    (11, 'bbq'),
    (12, 'free_parking'),
    (13, 'foosball'),
    (14, 'gym'),
    (15, 'laundry'),
    (16, 'balcony'),
    (17, 'sky_pool')
ON DUPLICATE KEY UPDATE
    tag_name = VALUES(tag_name);

INSERT INTO
    homestays (
        homestay_id,
        name,
        state,
        city,
        address,
        description,
        bedrooms,
        bathrooms,
        capacity,
        base_price,
        status
    )
VALUES
    (
        13,
        '4Balance Homestay OUG',
        'Kuala Lumpur',
        'OUG',
        '6, Jalan Awan Selimpat, Taman Yarl, 58200 Kuala Lumpur',
        'A six-bedroom whole-house bungalow for group stays, with a full kitchen, free parking, Wi-Fi, family-friendly space and pet-friendly accommodation. The official listing highlights a BBQ pit, foosball and a gym corner.',
        6,
        4,
        22,
        888.00,
        'Active'
    ),
    (
        15,
        'The Ooak Suites · One Bedroom',
        'Kuala Lumpur',
        'Mont Kiara',
        'The Ooak @ Kiara 163, No. 5, Jalan Kiara 4, Mont Kiara, 50480 Kuala Lumpur',
        'A 76 m² one-bedroom suite for up to four guests, with a separate bedroom and living area, kitchenette, in-suite washer and dryer, high-speed Wi-Fi and complimentary parking. The residence also lists a rooftop sky pool.',
        1,
        1,
        4,
        210.00,
        'Active'
    )
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    state = VALUES(state),
    city = VALUES(city),
    address = VALUES(address),
    description = VALUES(description),
    bedrooms = VALUES(bedrooms),
    bathrooms = VALUES(bathrooms),
    capacity = VALUES(capacity),
    base_price = VALUES(base_price),
    status = VALUES(status);

DELETE FROM homestay_images
WHERE
    homestay_id IN (13, 15);

INSERT INTO
    homestay_images (homestay_id, image_path, is_cover, sort_order)
VALUES
    (13, 'uploads/homestays/13/photo-01.webp', 1, 0),
    (13, 'uploads/homestays/13/photo-02.webp', 0, 1),
    (13, 'uploads/homestays/13/photo-03.webp', 0, 2),
    (13, 'uploads/homestays/13/photo-04.webp', 0, 3),
    (13, 'uploads/homestays/13/photo-05.webp', 0, 4),
    (15, 'uploads/homestays/15/photo-01.jpg', 1, 0),
    (15, 'uploads/homestays/15/photo-02.jpg', 0, 1),
    (15, 'uploads/homestays/15/photo-03.jpg', 0, 2),
    (15, 'uploads/homestays/15/photo-04.jpg', 0, 3);

DELETE FROM homestay_tags
WHERE
    homestay_id IN (13, 15);

INSERT INTO
    homestay_tags (homestay_id, tag_id)
VALUES
    (13, 3),
    (13, 4),
    (13, 8),
    (13, 9),
    (13, 11),
    (13, 12),
    (13, 13),
    (13, 14),
    (15, 6),
    (15, 8),
    (15, 9),
    (15, 15),
    (15, 16),
    (15, 17);

COMMIT;
