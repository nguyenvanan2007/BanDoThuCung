SET NAMES utf8mb4;

START TRANSACTION;

UPDATE products
SET image_path = CASE sku
    WHEN 'TPET-DOG-DRY-PUPPY-13KG-001' THEN '/assets/images/products/pedigree-dry-dog.jpg'
    WHEN 'TPET-DOG-WET-PUPPY-130G-001' THEN '/assets/images/products/pedigree-wet-dog.jpg'
    WHEN 'TPET-CAT-DRY-MEO-KITTEN-400G-001' THEN '/assets/images/products/cat-food-bowl.jpg'
END
WHERE sku IN (
    'TPET-DOG-DRY-PUPPY-13KG-001',
    'TPET-DOG-WET-PUPPY-130G-001',
    'TPET-CAT-DRY-MEO-KITTEN-400G-001'
);

UPDATE product_images AS product_image
INNER JOIN products AS product ON product.id = product_image.product_id
SET product_image.image_path = product.image_path
WHERE product.sku IN (
    'TPET-DOG-DRY-PUPPY-13KG-001',
    'TPET-DOG-WET-PUPPY-130G-001',
    'TPET-CAT-DRY-MEO-KITTEN-400G-001'
);

COMMIT;
