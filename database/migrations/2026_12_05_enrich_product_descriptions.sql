SET NAMES utf8mb4;

-- Product details checked against the linked brand or retailer pages in README.md.
-- These existing prices and stock quantities remain demo values and are not changed.
START TRANSACTION;

UPDATE products
SET name = 'SmartHeart Power Pack Adult cho chó trưởng thành 3kg',
    description = 'SmartHeart Power Pack Adult dành cho chó trưởng thành trên 12 tháng, phù hợp với chó năng động. Thành phần công bố gồm gạo, bột gia cầm, dầu gà, bột đậu nành, gluten bắp, trứng sấy, bột củ cải đường, khoáng chất, men bia và vitamin. Cho ăn theo hướng dẫn trên bao bì, luôn chuẩn bị nước sạch.'
WHERE sku = 'DKLFGKW3323' AND is_demo = 0;

UPDATE products
SET name = 'Hạt khô WHISKAS Adult 1+ vị cá biển cho mèo trưởng thành 1.2kg',
    description = 'Thức ăn khô WHISKAS Adult 1+ vị cá biển dành cho mèo từ 1 tuổi, quy cách 1.2kg. Hãng nêu sản phẩm có protein từ cá, omega 3 và 6, kẽm, vitamin A cùng taurine. Tham khảo định lượng trên bao bì.'
WHERE sku = 'JIODJGIOD32432' AND is_demo = 0;

UPDATE products
SET sku = 'TPET-CAT-DRY-450G-001',
    name = 'Me-O Adult Seafood thức ăn hạt cho mèo trưởng thành 450g',
    description = 'Me-O Adult Seafood là thức ăn hạt vị hải sản dành cho mèo trưởng thành, quy cách 450g. Thành phần công bố gồm ngũ cốc, bột phụ phẩm gia cầm, đạm thực vật, bột cá, bột tôm, bột phụ phẩm mực, taurine, vitamin và khoáng chất. Phân tích dinh dưỡng ghi đạm tối thiểu 30% và béo tối thiểu 9%. Chia khẩu phần theo hướng dẫn trên bao bì, luôn có nước sạch.'
WHERE sku = 'TPET-CAT-DRY-500G-001' AND is_demo = 0;

UPDATE products
SET name = 'Gói thức ăn ướt WHISKAS Adult 1+ vị cá biển cho mèo trưởng thành 85g',
    description = 'Thức ăn ướt WHISKAS Adult 1+ vị cá biển dành cho mèo từ 1 tuổi, gói 85g. Hãng nêu sản phẩm có protein từ cá, omega 3 và 6, kẽm, vitamin A, taurine, vitamin E và selen. Đối chiếu thành phần và hướng dẫn trên bao bì trước khi sử dụng.'
WHERE sku = 'TPET-CAT-WET-85G-001' AND is_demo = 0;

COMMIT;
