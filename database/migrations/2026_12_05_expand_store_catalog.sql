SET NAMES utf8mb4;

-- Product facts were checked against the sources listed in README.md.
-- Prices and opening stock are project demo values, not market quotations.
START TRANSACTION;

INSERT IGNORE INTO products (
    sku,
    name,
    species,
    food_type,
    category_id,
    description,
    image_path,
    price_vnd,
    stock_quantity,
    is_active,
    is_demo
)
SELECT
    'TPET-DOG-DRY-PUPPY-13KG-001',
    'Pedigree Puppy vị gà, trứng và sữa cho chó con 1.3kg',
    'dog',
    'dry',
    id,
    'Thức ăn khô Pedigree Puppy vị gà, trứng và sữa dành cho chó con, quy cách 1.3kg. Trang hãng công bố kẽm, vitamin A, canxi, phốt pho, DHA và choline. Xem bảng định lượng trên bao bì để cho ăn. Ảnh minh họa, không phải bao bì sản phẩm.',
    '/assets/images/products/pedigree-dry-dog.jpg',
    119000,
    20,
    1,
    0
FROM product_categories
WHERE slug = 'dog-dry';

INSERT IGNORE INTO products (
    sku,
    name,
    species,
    food_type,
    category_id,
    description,
    image_path,
    price_vnd,
    stock_quantity,
    is_active,
    is_demo
)
SELECT
    'TPET-DOG-WET-PUPPY-130G-001',
    'Pate Pedigree cho chó con vị gà nấu sốt 130g',
    'dog',
    'wet',
    id,
    'Pate gói Pedigree vị gà nấu sốt dành cho chó con 2-12 tháng, quy cách 130g. Thành phần được nhà bán lẻ công bố gồm phụ phẩm thịt gà, thịt gà, gan gà, gluten lúa mì và gan bò. Tham khảo lượng ăn theo tuổi và cân nặng trên bao bì. Ảnh minh họa, không phải bao bì sản phẩm.',
    '/assets/images/products/pedigree-wet-dog.jpg',
    19000,
    20,
    1,
    0
FROM product_categories
WHERE slug = 'dog-wet';

INSERT IGNORE INTO products (
    sku,
    name,
    species,
    food_type,
    category_id,
    description,
    image_path,
    price_vnd,
    stock_quantity,
    is_active,
    is_demo
)
SELECT
    'TPET-CAT-DRY-MEO-KITTEN-400G-001',
    'Me-O Kitten Ocean Fish thức ăn hạt cho mèo con 400g',
    'cat',
    'dry',
    id,
    'Me-O Kitten Ocean Fish là thức ăn hạt vị cá biển dành cho mèo con, quy cách 400g. Thành phần công bố gồm bắp, phụ phẩm gà, gạo, bột cá, mỡ gà, váng sữa, taurine, vitamin và khoáng chất. Phân tích ghi đạm tối thiểu 30% và béo tối thiểu 12%. Chia bữa và lượng ăn theo bảng trên bao bì. Ảnh minh họa, không phải bao bì sản phẩm.',
    '/assets/images/products/cat-food-bowl.jpg',
    49000,
    20,
    1,
    0
FROM product_categories
WHERE slug = 'cat-dry';

INSERT IGNORE INTO products (
    sku,
    name,
    species,
    food_type,
    category_id,
    description,
    image_path,
    price_vnd,
    stock_quantity,
    is_active,
    is_demo
)
SELECT
    'TPET-CAT-WET-MEO-DELITE-70G-001',
    'Me-O Delite pate cá ngừ cho mèo 70g',
    'cat',
    'wet',
    id,
    'Me-O Delite là thức ăn ướt dạng pate vị cá ngừ cho mèo, gói 70g. Mô tả sản phẩm nêu taurine, biotin, kẽm và vitamin C. Đối chiếu hương vị và hướng dẫn bảo quản trên bao bì thực tế. Ảnh minh họa, không phải bao bì sản phẩm.',
    '/assets/images/products/cat-wet-food.jpg',
    20000,
    20,
    1,
    0
FROM product_categories
WHERE slug = 'cat-wet';

INSERT IGNORE INTO product_images (product_id, image_path, sort_order)
SELECT id, image_path, 0
FROM products
WHERE sku IN (
    'TPET-DOG-DRY-PUPPY-13KG-001',
    'TPET-DOG-WET-PUPPY-130G-001',
    'TPET-CAT-DRY-MEO-KITTEN-400G-001',
    'TPET-CAT-WET-MEO-DELITE-70G-001'
)
AND image_path IS NOT NULL
AND image_path <> '';

COMMIT;
