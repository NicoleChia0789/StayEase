# Module 04 — Promotion and Discount

Assigned student: Edalene Tay Xin Lei

Main entry points:
- pages.php — promotion list/form, public offers and pricing rules.
- actions.php — save, update, activate/deactivate and remove promotion/rule records.

Main tables: promo_codes, pricing_rules; usage is calculated against bookings. Removing a promotion or pricing rule is a soft deletion/status operation.

中文：优惠码与定价规则在预订报价时被读取；删除动作保留既有历史关联。
