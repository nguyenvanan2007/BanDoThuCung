SET NAMES utf8mb4;

START TRANSACTION;

UPDATE products
SET image_path = CASE sku
    WHEN 'TPET-DOG-DRY-PUPPY-13KG-001' THEN '/assets/images/products/puppy-dry-package.jpg'
    WHEN 'TPET-DOG-WET-PUPPY-130G-001' THEN '/assets/images/products/puppy-wet-package.jpg'
    WHEN 'TPET-CAT-DRY-MEO-KITTEN-400G-001' THEN '/assets/images/products/kitten-dry-package.jpg'
    WHEN 'TPET-CAT-WET-MEO-DELITE-70G-001' THEN '/assets/images/products/cat-wet-package.jpg'
END
WHERE sku IN (
    'TPET-DOG-DRY-PUPPY-13KG-001',
    'TPET-DOG-WET-PUPPY-130G-001',
    'TPET-CAT-DRY-MEO-KITTEN-400G-001',
    'TPET-CAT-WET-MEO-DELITE-70G-001'
);

UPDATE product_images AS product_image
INNER JOIN products AS product ON product.id = product_image.product_id
SET product_image.image_path = product.image_path
WHERE product.sku IN (
    'TPET-DOG-DRY-PUPPY-13KG-001',
    'TPET-DOG-WET-PUPPY-130G-001',
    'TPET-CAT-DRY-MEO-KITTEN-400G-001',
    'TPET-CAT-WET-MEO-DELITE-70G-001'
);

COMMIT;
