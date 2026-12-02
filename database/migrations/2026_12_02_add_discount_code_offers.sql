UPDATE coupons
SET max_uses = 5
WHERE max_uses IS NULL OR max_uses > 5;

ALTER TABLE coupons
    MODIFY COLUMN discount_type ENUM('fixed', 'percent', 'shipping_fixed') NOT NULL,
    MODIFY COLUMN max_uses INT UNSIGNED NOT NULL DEFAULT 5;

INSERT INTO coupons (
    code, discount_type, discount_value, starts_at, ends_at,
    min_order_vnd, max_uses, allow_stackable, is_active
)
SELECT 'TPET10', 'percent', 10, NOW(), DATE_ADD(NOW(), INTERVAL 90 DAY),
       500000, 5, 0, 1
WHERE NOT EXISTS (SELECT 1 FROM coupons WHERE code = 'TPET10');

INSERT INTO coupons (
    code, discount_type, discount_value, starts_at, ends_at,
    min_order_vnd, max_uses, allow_stackable, is_active
)
SELECT 'TPET5', 'percent', 5, NOW(), DATE_ADD(NOW(), INTERVAL 90 DAY),
       250000, 5, 0, 1
WHERE NOT EXISTS (SELECT 1 FROM coupons WHERE code = 'TPET5');

INSERT INTO coupons (
    code, discount_type, discount_value, starts_at, ends_at,
    min_order_vnd, max_uses, allow_stackable, is_active
)
SELECT 'SHIP20K', 'shipping_fixed', 20000, NOW(), DATE_ADD(NOW(), INTERVAL 90 DAY),
       200000, 5, 0, 1
WHERE NOT EXISTS (SELECT 1 FROM coupons WHERE code = 'SHIP20K');
