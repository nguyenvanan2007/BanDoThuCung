SET NAMES utf8mb4;

START TRANSACTION;

UPDATE products
SET image_path = CASE sku
    WHEN 'TPET-CAT-DRY-450G-001' THEN '/assets/images/products/friskies-seafood-sensations-package.jpg'
    WHEN 'TPET-CAT-WET-85G-001' THEN '/assets/images/products/whiskas-tuna-jelly-85g-package.jpg'
END
WHERE sku IN (
    'TPET-CAT-DRY-450G-001',
    'TPET-CAT-WET-85G-001'
);

DELETE product_image
FROM product_images AS product_image
INNER JOIN products AS product ON product.id = product_image.product_id
WHERE product.sku IN (
    'TPET-CAT-DRY-450G-001',
    'TPET-CAT-WET-85G-001'
)
AND product_image.sort_order = 0;

INSERT INTO product_images (product_id, image_path, sort_order)
SELECT id, image_path, 0
FROM products
WHERE sku IN (
    'TPET-CAT-DRY-450G-001',
    'TPET-CAT-WET-85G-001'
)
AND image_path IS NOT NULL
AND image_path <> '';

COMMIT;
