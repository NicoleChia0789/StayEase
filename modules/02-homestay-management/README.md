# Module 02 — Homestay Management

Assigned student: Chia Koh Suan

Main entry points:
- pages.php — staff inventory, homestay form and AI description screen.
- actions.php — create/update/remove listings, facilities, photos and descriptions.
- functions.php — photo validation, temporary staging and storage.
- ai-description-service.php — Gemini request and photo preparation.
- home-search.php, stays-page.php, stay-detail.php — customer-facing discovery pages.

Main tables: homestays, homestay_images, tags, homestay_tags. A homestay with history is made inactive; one without history can be permanently removed.

中文：房源照片及关联设施分开存储；有历史的房源会保留并停用。
