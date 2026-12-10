-- Add columns needed by newer versions of StayEase to an existing Supabase schema.
-- 为已建立的 Supabase 资料表补上新版 StayEase 使用的栏位。

BEGIN;

-- These timestamps mark discounts and pricing rules removed from the staff list.
-- 记录优惠码及价格规则从员工列表移除的时间。
ALTER TABLE public.promo_codes
    ADD COLUMN IF NOT EXISTS deleted_at timestamp without time zone;

ALTER TABLE public.pricing_rules
    ADD COLUMN IF NOT EXISTS deleted_at timestamp without time zone;

-- This timestamp marks resolved refund requests dismissed by staff.
-- 记录员工收起已处理退款申请的时间。
ALTER TABLE public.booking_refund_requests
    ADD COLUMN IF NOT EXISTS closed_at timestamp without time zone;

COMMIT;
