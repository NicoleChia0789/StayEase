# Module 03 — Booking and Availability

Assigned student: Edalene Tay Xin Lei

Main entry points:
- pages.php and customer-availability-calendar.php — customer/staff booking and calendar pages.
- actions.php — booking status, cancellation and block-date CRUD.
- draft-actions.php — save, update and delete booking drafts.

Main tables: bookings, booking_drafts, blocked_dates, with related users, homestays, promotions and payments. Drafts do not reserve dates. Removing a date block changes its status to Removed.

中文：订单、草稿和房源封锁日期由不同资料表管理；草稿不会占用可订日期。
