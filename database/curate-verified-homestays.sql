-- 用真实房源示例替换八笔示范资料，并保留既有订单关联。
-- Replace eight sample rows with real property examples while keeping booking links.
-- Replaces the eight illustrative active rows with real property examples.
-- Existing rows 17–24 are retained as inactive so historical bookings/drafts
-- keep their original property names. New rows 25–32 use public property facts
-- and official image URLs. Availability and prices in StayEase remain demo data.
START TRANSACTION;

UPDATE homestays
SET
    status = 'Inactive'
WHERE
    homestay_id BETWEEN 17 AND 24;

-- IDs 14–16 are duplicate copies of the 12 current real listings. Retire them
-- while preserving booking/draft history; remove only their listing photos.
UPDATE homestays
SET
    status = 'Inactive'
WHERE
    homestay_id BETWEEN 14 AND 16;

DELETE FROM homestay_images
WHERE
    homestay_id BETWEEN 14 AND 24;

UPDATE homestays
SET
    name = '4Balance Homestay OUG',
    city = 'OUG',
    state = 'Kuala Lumpur',
    address = '6, Jalan Awan Selimpat, Taman Yarl, 58200 Kuala Lumpur',
    description = 'A six-bedroom bungalow for up to 22 guests in OUG. The official listing highlights a BBQ pit, foosball and a gym corner.',
    bedrooms = 6,
    bathrooms = 4,
    capacity = 22,
    base_price = 1288.00,
    status = 'Active'
WHERE
    homestay_id = 1;

UPDATE homestays
SET
    name = 'Societe Suites Hartamas · One Bedroom',
    city = 'Desa Sri Hartamas',
    state = 'Kuala Lumpur',
    address = 'Menara SCP Societe, 23, Jalan 19/70a, Desa Sri Hartamas, 50480 Kuala Lumpur',
    description = 'A 60 m² serviced suite for two with a separate bedroom and living area, one king bed, kitchenette, microwave, washer and dryer, high-speed Wi-Fi and complimentary parking. Guests can also use the residence pool and gym.',
    bedrooms = 1,
    bathrooms = 1,
    capacity = 2,
    base_price = 220.00,
    status = 'Active'
WHERE
    homestay_id = 2;

UPDATE homestays
SET
    name = 'The Ooak Suites · One Bedroom',
    city = 'Mont Kiara',
    state = 'Kuala Lumpur',
    address = 'The Ooak @ Kiara 163, No. 5, Jalan Kiara 4, Mont Kiara, 50480 Kuala Lumpur',
    description = 'A 76 m² one-bedroom suite for up to four guests, with a separate bedroom and living area, king bed and two single mattresses, kitchenette, washer and dryer, high-speed Wi-Fi and complimentary parking. The residence has a rooftop sky pool.',
    bedrooms = 1,
    bathrooms = 1,
    capacity = 4,
    base_price = 210.00,
    status = 'Active'
WHERE
    homestay_id = 3;

UPDATE homestays
SET
    name = '4Balance Homestay Seapark',
    city = 'Petaling Jaya',
    state = 'Selangor',
    address = 'Seapark, Petaling Jaya, Selangor',
    description = 'A three-bedroom whole-home stay for up to 14 guests in Seapark. The official listing highlights VR, basketball, Nintendo, karaoke and a cinema room, with cafes and food within walking distance.',
    bedrooms = 3,
    bathrooms = 2,
    capacity = 14,
    base_price = 588.00,
    status = 'Active'
WHERE
    homestay_id = 13;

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
        25,
        'Masbro Village Triangle Homestay',
        'Melaka',
        'Paya Rumput',
        'Lot 291, Jalan Paya Rumput, Batu 7½, 76450 Melaka',
        'A colourful triangular guesthouse in Paya Rumput, Melaka, with two queen beds and a sofa bed, a kitchen, air-conditioning, outdoor swimming pools and gated parking. The property allows up to six guests per unit.',
        2,
        2,
        6,
        280.00,
        'Active'
    ),
    (
        26,
        'Atlante Melaka Homestay',
        'Melaka',
        'Bertam',
        '42, Jalan Bertam Indah 1, Taman Bertam Indah, 76450 Melaka',
        'A three-bedroom terrace home in Bertam with two queen beds and two single beds, a living-room TV, Netflix and air-conditioning. The kitchen has utensils, a refrigerator, water dispenser, stove, kettle and air fryer. The listing also shows a kids’ pool and BBQ facilities.',
        3,
        1,
        6,
        249.00,
        'Active'
    ),
    (
        27,
        'Homestay De Adina · Pantai Cenang',
        'Kedah',
        'Langkawi',
        'Adina Drive-In Motel, Pantai Cenang, 07000 Langkawi, Kedah',
        'A three-bedroom, two-bathroom family stay for up to eight guests near Pantai Cenang. Features include a living room, TV, air-conditioning, mini refrigerator, washing machine and parking beside the unit.',
        3,
        2,
        8,
        450.00,
        'Active'
    ),
    (
        28,
        'Adina Pool Villa · Pantai Cenang',
        'Kedah',
        'Langkawi',
        'Adina Drive-In Motel, Pantai Cenang, 07000 Langkawi, Kedah',
        'A three-bedroom villa for up to ten guests, with three bathrooms, a private swimming pool, TV, air-conditioning, refrigerator and parking beside the unit. Located a short distance from Pantai Cenang.',
        3,
        3,
        10,
        720.00,
        'Active'
    ),
    (
        29,
        'Societe Suites · Studio',
        'Kuala Lumpur',
        'Desa Sri Hartamas',
        'Menara SCP Societe, 23, Jalan 19/70a, Desa Sri Hartamas, 50480 Kuala Lumpur',
        'A 46 m² serviced studio for two with a king bed, kitchenette, cooking utensils, microwave, washer and dryer, high-speed Wi-Fi and complimentary parking. Building amenities include a rooftop pool and gym.',
        0,
        1,
        2,
        180.00,
        'Active'
    ),
    (
        30,
        'Societe Suites · Duplex',
        'Kuala Lumpur',
        'Desa Sri Hartamas',
        'Menara SCP Societe, 23, Jalan 19/70a, Desa Sri Hartamas, 50480 Kuala Lumpur',
        'A 93 m² two-level serviced suite for two, with a king bed, separate living and sleeping areas, kitchenette, washer and dryer, high-speed Wi-Fi and complimentary parking.',
        1,
        1,
        2,
        280.00,
        'Active'
    ),
    (
        31,
        'Societe Suites · Two Bedroom',
        'Kuala Lumpur',
        'Desa Sri Hartamas',
        'Menara SCP Societe, 23, Jalan 19/70a, Desa Sri Hartamas, 50480 Kuala Lumpur',
        'A 102 m² family suite for up to four, with two bedrooms, a shared living room, full kitchen, washer and dryer, high-speed Wi-Fi and complimentary parking. Building amenities include an infinity pool and gym.',
        2,
        2,
        4,
        360.00,
        'Active'
    ),
    (
        32,
        'The Ooak Suites · Studio with Balcony',
        'Kuala Lumpur',
        'Mont Kiara',
        'The Ooak @ Kiara 163, No. 5, Jalan Kiara 4, Mont Kiara, 50480 Kuala Lumpur',
        'A 48 m² serviced studio for two, with a king bed, private balcony, en-suite bathroom, kitchenette and high-floor views. The residence offers high-speed Wi-Fi, complimentary parking and a rooftop sky pool.',
        0,
        1,
        2,
        240.00,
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
    status = 'Active';

DELETE FROM homestay_images
WHERE
    homestay_id IN (1, 2, 3, 13, 25, 26, 27, 28, 29, 30, 31, 32);

INSERT INTO
    homestay_images (homestay_id, image_path, is_cover, sort_order)
VALUES
    (
        1,
        'https://4balancehomestay.com/wp-content/themes/4balancehomestay/assets/images/units/OUG/4B9/oug-cover.avif',
        1,
        0
    ),
    (
        1,
        'https://4balancehomestay.com/wp-content/themes/4balancehomestay/assets/images/units/OUG/4B9/1LivingRoom1/oug-living-room-1-1.avif',
        0,
        1
    ),
    (
        1,
        'https://4balancehomestay.com/wp-content/themes/4balancehomestay/assets/images/units/OUG/4B9/1LivingRoom1/oug-living-room-1-2.avif',
        0,
        2
    ),
    (
        1,
        'https://4balancehomestay.com/wp-content/themes/4balancehomestay/assets/images/units/OUG/4B9/1LivingRoom1/oug-living-room-1-3.avif',
        0,
        3
    ),
    (
        1,
        'https://4balancehomestay.com/wp-content/themes/4balancehomestay/assets/images/units/OUG/4B9/1LivingRoom1/oug-living-room-1-4.avif',
        0,
        4
    ),
    (
        2,
        'https://bamboohospitality.com.my/uploads/1b3a6b53-8f40-4ff4-8bdc-afebd5fca8ad.jpg',
        1,
        0
    ),
    (
        3,
        'https://bamboohospitality.com.my/uploads/ooak/1br/89f9c432-f90e-4691-ae15-05ff2171bb7d.jpg',
        1,
        0
    ),
    (
        13,
        'https://4balancehomestay.com/wp-content/themes/4balancehomestay/assets/images/units/Seapark/4B3/1LivingRoom/seapark-living-room-1.avif',
        1,
        0
    ),
    (
        13,
        'https://4balancehomestay.com/wp-content/themes/4balancehomestay/assets/images/units/Seapark/4B3/1LivingRoom/seapark-living-room-2.webp',
        0,
        1
    ),
    (
        13,
        'https://4balancehomestay.com/wp-content/themes/4balancehomestay/assets/images/units/Seapark/4B3/1LivingRoom/seapark-living-room-3.avif',
        0,
        2
    ),
    (
        13,
        'https://4balancehomestay.com/wp-content/themes/4balancehomestay/assets/images/units/Seapark/4B3/1LivingRoom/seapark-living-room-4.webp',
        0,
        3
    ),
    (
        13,
        'https://4balancehomestay.com/wp-content/themes/4balancehomestay/assets/images/units/Seapark/4B3/1LivingRoom/seapark-living-room-5.webp',
        0,
        4
    ),
    (
        25,
        'https://www.masbrovillage.com/images/8.jpg',
        1,
        0
    ),
    (
        25,
        'https://www.masbrovillage.com/images/ban8.jpg',
        0,
        1
    ),
    (
        25,
        'https://www.masbrovillage.com/images/ban11.jpg',
        0,
        2
    ),
    (
        25,
        'https://www.masbrovillage.com/images/6.jpg',
        0,
        3
    ),
    (
        26,
        'https://atlantehomestay.my.canva.site/images/4eba09d7222fcebb7c57e3f0c996d4c2.jpg',
        1,
        0
    ),
    (
        26,
        'https://atlantehomestay.my.canva.site/images/d378f11606c9623ed1c640849c294aef.jpg',
        0,
        1
    ),
    (
        26,
        'https://atlantehomestay.my.canva.site/images/6a2380829babb67a359f9a0f489b805d.jpg',
        0,
        2
    ),
    (
        26,
        'https://atlantehomestay.my.canva.site/images/f596f43d03733f5a8674eb277e7dd73e.jpg',
        0,
        3
    ),
    (
        26,
        'https://atlantehomestay.my.canva.site/images/0d4930bc754024b3fa84eee072094ab8.jpg',
        0,
        4
    ),
    (
        27,
        'https://www.adinalangkawi.com/assets/titles/Apartment/IMG_4607.jpeg',
        1,
        0
    ),
    (
        27,
        'https://www.adinalangkawi.com/assets/titles/Apartment/IMG_4615.jpeg',
        0,
        1
    ),
    (
        27,
        'https://www.adinalangkawi.com/assets/titles/Apartment/IMG_4617.jpeg',
        0,
        2
    ),
    (
        27,
        'https://www.adinalangkawi.com/assets/titles/Apartment/IMG_4620.jpeg',
        0,
        3
    ),
    (
        27,
        'https://www.adinalangkawi.com/assets/titles/Apartment/IMG_4627.jpeg',
        0,
        4
    ),
    (
        28,
        'https://www.adinalangkawi.com/assets/titles/ADINA_POOL_VILLA/Screenshot%202024-07-01%20at%202.05.16%20PM.png',
        1,
        0
    ),
    (
        28,
        'https://res.cloudinary.com/dhp2rvoz6/image/upload/v1760196346/DSC09906_ydnj2x.jpg',
        0,
        1
    ),
    (
        28,
        'https://res.cloudinary.com/dhp2rvoz6/image/upload/v1760196345/DSC09910_funn6u.jpg',
        0,
        2
    ),
    (
        29,
        'https://bamboohospitality.com.my/uploads/0f44ee72-e28c-44ba-8423-de6481e73900.jpg',
        1,
        0
    ),
    (
        30,
        'https://bamboohospitality.com.my/uploads/27dea271-304e-4b6e-8c76-f2e7414229fe.jpg',
        1,
        0
    ),
    (
        31,
        'https://bamboohospitality.com.my/uploads/69f5fa45-0c00-4db0-b562-4e60c372387a.jpg',
        1,
        0
    ),
    (
        32,
        'https://bamboohospitality.com.my/uploads/website/f1f0a07c-6113-4c2c-ac44-4dcbee5b8154.jpg',
        1,
        0
    ),
    (
        32,
        'https://bamboohospitality.com.my/uploads/website/53d1c01d-b72a-40ff-b62c-910660224192.jpg',
        0,
        1
    ),
    (
        32,
        'https://bamboohospitality.com.my/uploads/website/1573182f-1f4e-4452-bf88-0621d519413c.jpg',
        0,
        2
    );

DELETE FROM homestay_tags
WHERE
    homestay_id BETWEEN 25 AND 32;

DELETE FROM homestay_tags
WHERE
    homestay_id IN (2, 3);

INSERT INTO
    homestay_tags (homestay_id, tag_id)
VALUES
    (2, 8),
    (2, 9),
    (2, 12),
    (2, 15),
    (2, 17),
    (3, 8),
    (3, 9),
    (3, 12),
    (3, 15),
    (3, 17);

INSERT INTO
    homestay_tags (homestay_id, tag_id)
VALUES
    (25, 3),
    (25, 5),
    (25, 8),
    (25, 9),
    (25, 12),
    (26, 3),
    (26, 5),
    (26, 8),
    (26, 9),
    (26, 11),
    (26, 12),
    (27, 3),
    (27, 8),
    (27, 9),
    (27, 12),
    (27, 15),
    (28, 3),
    (28, 5),
    (28, 8),
    (28, 12),
    (29, 6),
    (29, 8),
    (29, 9),
    (29, 12),
    (29, 15),
    (29, 17),
    (30, 6),
    (30, 8),
    (30, 9),
    (30, 12),
    (30, 15),
    (31, 3),
    (31, 6),
    (31, 8),
    (31, 9),
    (31, 12),
    (31, 15),
    (31, 17),
    (32, 6),
    (32, 8),
    (32, 9),
    (32, 12),
    (32, 16),
    (32, 17);

COMMIT;
