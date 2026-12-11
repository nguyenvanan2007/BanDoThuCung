# TPet — cửa hàng thức ăn cho chó và mèo

Khung ứng dụng PHP 8.1+, OOP/MVC, Composer PSR-4, PDO và MySQL. Website tập trung bán thức ăn cho chó và mèo.

## Trạng thái hiện tại

Ứng dụng có catalog sản phẩm (demo/MySQL), tìm kiếm và bộ lọc, quản lý danh mục và tài khoản, biến thể với giá/tồn riêng, nhiều ảnh cho sản phẩm, giỏ hàng, COD/SePay, lịch sử trạng thái, lịch sử tồn kho, mã giảm giá và báo cáo admin.

## Chạy cục bộ

1. Cài và khởi động PHP trong Laragon.
2. Tại thư mục dự án, chạy `composer install`.
3. Nếu chưa có `.env`, sao chép `.env.example` thành `.env`.
4. Chạy ứng dụng:

   ```powershell
   php -S 127.0.0.1:8000 -t public server.php
   ```

5. Mở `http://127.0.0.1:8000`.

## Cấu trúc dự án

- `app/Controllers/`, `app/Models/`, `app/Services/`: điều phối request, dữ liệu và nghiệp vụ tích hợp.
- `app/Views/`: giao diện chia theo chức năng; các màn quản trị nằm trong `admin/<module>/`.
- `app/Views/layouts/`: bố cục cửa hàng và khu quản trị được tách riêng.
- `app/Core/` và `app/Helpers/`: thành phần dùng chung.
- `public/`: điểm vào HTTP và tài nguyên CSS, JavaScript, hình ảnh.
- `config/` và `database/`: bootstrap, schema, migration và dữ liệu mẫu.
- `docs/`: tài liệu yêu cầu, use case, database và kiến trúc; sơ đồ Use Case tổng quan ở `use-case-tpet.drawio`, tám sơ đồ phân rã theo nhóm ở `use-case-modules-tpet.drawio`, mô hình database 15 bảng ở `tpet-database.dbml`.
- Sơ đồ chi tiết: [`docs/architecture/directory-structure.md`](docs/architecture/directory-structure.md).

Mặc định `CATALOG_SOURCE=demo` để xem catalog mà không cần database. Để dùng tài khoản, quản trị và đặt hàng, cấu hình MySQL trong `.env` rồi import `database/schema.sql`; tùy chọn import `database/seed_demo.sql` một lần để thêm sản phẩm minh họa. Đặt `CATALOG_SOURCE=database` để catalog đọc dữ liệu MySQL. Sản phẩm demo không thể đặt hàng. Ảnh sản phẩm phải là ảnh cửa hàng có quyền sử dụng; có thể chép ảnh vào `public/assets/images/products/` để chọn tối đa 10 ảnh có sẵn, hoặc tải thêm một ảnh JPG, PNG hay WebP (tối đa 5 MB) trong form quản trị.

`SHIPPING_FEE` phải là số nguyên không âm tính theo VND. Chỉ đặt `SHIPPING_FEE_CONFIGURED=1` sau khi cửa hàng đã chốt chính sách; khi bằng `0`, website ghi rõ chưa cấu hình phí và chặn xác nhận đơn để tránh thu sai. Khi đã cấu hình, `SHIPPING_FEE=0` mới được hiểu là miễn phí giao hàng. Cấu hình liên hệ công khai bằng `STORE_ADDRESS`, `STORE_PHONE`, `STORE_EMAIL`, `SUPPORT_MESSENGER_URL` và `SUPPORT_ZALO_URL`; các giá trị trống sẽ không hiển thị. Phí và mã giảm giá được xác thực, tính lại trên server và lưu cùng đơn; tổng tiền gửi từ trình duyệt không được dùng làm căn cứ. Không có mức giảm tối đa riêng; tổng tiền đơn được làm tròn về 0 nếu mức giảm vượt tiền hàng và phí giao hàng. Số lượng tồn và lượt dùng mã được khóa, xác thực trong transaction trước khi tạo đơn.

Để bật thanh toán QR SePay, cấu hình `SEPAY_BANK_ACCOUNT`, `SEPAY_BANK`, `SEPAY_WEBHOOK_SECRET` trong `.env`; có thể đặt thêm `SEPAY_ACCOUNT_NAME` và `SEPAY_TRANSFER_DESCRIPTION_PREFIX` nếu ngân hàng yêu cầu nội dung chuyển khoản cố định. Trong SePay, cấu hình nhận diện mã thanh toán với tiền tố `TP` và hậu tố 16 ký tự chữ/số; tạo webhook cho giao dịch tiền vào, chọn xác thực HMAC-SHA256 và dùng cùng secret với `SEPAY_WEBHOOK_SECRET`. URL webhook là `APP_URL/payment/sepay/webhook`; `APP_URL` phải là địa chỉ HTTPS công khai để SePay gọi được. Khách chuyển khoản bằng QR trên trang thanh toán; hệ thống chỉ xác nhận khi webhook hợp lệ khớp mã đơn, tài khoản nhận và chính xác số tiền. Callback có thể gửi lặp mà không ghi nhận thanh toán hai lần. Hoàn tiền được thực hiện ngoài website, sau đó admin ghi nhận kết quả và ghi chú giao dịch tại chi tiết đơn. Tham khảo [tài liệu webhook SePay](https://developer.sepay.vn/vi/sepay-webhooks/tich-hop-webhook) và [tạo mã QR](https://developer.sepay.vn/vi/tien-ich-khac/tao-qr-code).

Để gửi email xác nhận đơn và thông báo khi trạng thái/thanh toán/hoàn tiền thay đổi, cấu hình `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION` và `MAIL_FROM_ADDRESS` trong `.env` theo nhà cung cấp SMTP. `MAIL_USERNAME` và `MAIL_PASSWORD` phải được cấu hình cùng nhau. Khách tự hủy đơn còn chờ xác nhận; đơn đã xác nhận cần khách gửi lý do và admin duyệt. Nếu admin từ chối, lý do bắt buộc được lưu để khách xem. Khi có yêu cầu duyệt, email báo admin được gửi; hủy ngay đơn đang chờ xác nhận không gửi email yêu cầu duyệt.

Với database cũ, sao lưu trước và chạy các migration theo thứ tự, chỉ chạy mỗi migration một lần: `2026_11_14_add_product_images.sql` nếu chưa có cột ảnh; `2026_11_17_add_store_products.sql` nếu cần thêm dữ liệu sản phẩm mẫu của cửa hàng; `2026_11_17_add_order_status_history.sql` nếu chưa có bảng lịch sử trạng thái; `2026_11_19_add_product_catalog_features.sql` để thêm danh mục, thư viện ảnh, biến thể và liên kết biến thể với chi tiết đơn; `2026_11_24_add_payments_inventory_coupons.sql` để thêm tồn kho có lịch sử, mã giảm giá và báo cáo; tiếp theo chạy `2026_11_27_add_sepay_payments.sql` để bật SePay; `2026_11_29_add_order_delivery_returns.sql` để thêm trạng thái đã giao/đổi trả, cột `completed_at` và bảng yêu cầu đổi trả; `2026_12_02_add_customer_order_note.sql` để thêm ghi chú đơn hàng của khách; `2026_12_02_add_discount_code_offers.sql` để giới hạn mỗi mã tối đa 5 lượt và thêm ưu đãi phí vận chuyển; `2026_12_02_repair_catalog_text.sql` để sửa nội dung 6 sản phẩm hiện có (không đổi giá/tồn); `2026_12_03_add_customer_cart_profile.sql` để lưu giỏ theo tài khoản và hồ sơ giao hàng; `2026_12_03_add_order_cancellation_reason.sql` để lưu lý do khách hủy đơn; `2026_12_10_add_cancellation_rejection_reason.sql` để lưu lý do admin từ chối yêu cầu hủy; `2026_12_05_enrich_product_descriptions.sql` để thay tên/mô tả bốn sản phẩm cũ; cuối cùng chạy `2026_12_05_expand_store_catalog.sql` để thêm bốn sản phẩm mới. Migration này thêm 2 sản phẩm chó con và 2 sản phẩm mèo con/ướt, sử dụng giá demo và tồn khởi tạo 20 sản phẩm; không khẳng định các giá này là giá thị trường. Đơn `completed` cũ trước migration được chuyển về `delivered` và để trống `completed_at` để khách xác nhận lại theo luồng mới. Đơn thanh toán trực tuyến cũ được gắn nhãn `legacy_online` để giữ đúng lịch sử; giao dịch đã lưu không bị đổi nhà cung cấp.

Mô tả sản phẩm cũ được đối chiếu với [SmartHeart Power Pack Adult](https://paddy.vn/products/hat-cho-cho-truong-thanh-smartheart-power-pack-adult-3kg), [WHISKAS thức ăn khô vị cá biển](https://www.whiskas.com.vn/thuc-an-cho-meo-san-pham/thuc-an-kho/thuc-an-kho-whiskas-adult-1-vi-ca-bien-cho-meo-truong-thanh), [Me-O Adult Seafood](https://petthings.vn/products/me-o-adult-seafood) và [WHISKAS thức ăn ướt vị cá biển](https://www.whiskas.com.vn/thuc-an-cho-meo-san-pham/thuc-an-uot/goi-thuc-an-uot-whiskas-adult-1-vi-ca-bien-cho-meo-truong-thanh). Bốn sản phẩm mới được đối chiếu với [Pedigree Puppy khô](https://www.pedigree.com.vn/san-pham/kho/thuc-cho-cho-con-dang-hat-kho-pedigree-vi-ga-trung-sua-13kg), [Pedigree Puppy pate](https://paddy.vn/products/pate-pedigree-cho-cho-con-ga-nau-sot-130g), [Me-O Kitten Ocean Fish](https://petthings.vn/products/me-o-kitten-ocean-fish) và [Me-O Delite 70g](https://petthings.vn/products/me-o-delite-70g). Giá demo cho bốn sản phẩm lần lượt là 119.000 ₫, 19.000 ₫, 49.000 ₫ và 20.000 ₫; tồn khởi tạo 20 sản phẩm mỗi SKU. Đây không phải báo giá thị trường và cần được kiểm tra/cập nhật trước khi kinh doanh.

Sau khi chạy `2026_12_05_expand_store_catalog.sql`, có thể chạy `2026_12_05_distinguish_catalog_photos.sql` để thay ảnh lặp của ba sản phẩm mới bằng ảnh khác đã có trong dự án, rồi chạy `2026_12_05_use_distinct_package_photos.sql` để gán ảnh bao bì minh họa riêng cho cả bốn sản phẩm mới. Tiếp theo, chạy `2026_12_06_distinguish_catalog_cat_photos.sql` để thay ảnh trùng của Me-O Adult 450g và WHISKAS 85g bằng hai ảnh bao bì khác nhau; sau đó chạy `2026_12_06_replace_handheld_cat_package_photos.sql` để thay ảnh có tay cầm, cập nhật ảnh chính và ảnh đầu trong thư viện, đồng thời giữ nguyên các ảnh phụ còn lại. Ảnh bao bì không nhất thiết cùng nhãn hàng/quy cách với SKU bán trong catalog; không dùng làm bằng chứng về bao bì thực tế.

Ảnh bao bì minh họa được tải về dự án từ Wikimedia Commons: [CHAMPS dry dog food pack](https://commons.wikimedia.org/wiki/File:CHAMPS_dry_dog_food_pack_by_PENTA_GROUP.jpg) của Penta Group theo [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/); [Dog food for sale](https://commons.wikimedia.org/wiki/File:Dog_food_for_sale.jpg) của Mateus S. Figueiredo theo [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/); [KEDY CAT dry cat food pack](https://commons.wikimedia.org/wiki/File:KEDY_CAT_dry_cat_food_pack_by_PENTA_GROUP.jpg) của Penta Group theo [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/); [Fancy Feast can](https://commons.wikimedia.org/wiki/File:2021-10-22_11_26_59_A_can_of_Fancy_Feast_Gravy_Lovers_Chicken_Feast_in_Grilled_Chicken_Flavor_Gravy_Cat_Food_in_the_Franklin_Farm_section_of_Oak_Hill,_Fairfax_County,_Virginia.jpg) của Famartin theo [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/). Tệp được lưu cục bộ trong `public/assets/images/products`; ghi công và giấy phép ở đây áp dụng cho các ảnh minh họa này.

Ảnh bao bì mèo được lấy từ Open Pet Food Facts: [Me-O Adult Seafood](https://world.openpetfoodfacts.org/cgi/product_image.pl?code=8994125000507&id=front_id) và [WHISKAS tuna & fish 85g](https://world.openpetfoodfacts.org/cgi/product_image.pl?code=0112215703451&id=front_id), ảnh do foodless tải lên, theo [CC BY-SA 3.0](https://creativecommons.org/licenses/by-sa/3.0/). Ảnh Me-O trong nguồn là gói 1.1kg, không phải quy cách 450g đang bán; chỉ dùng minh họa. Xem [điều khoản sử dụng Open Pet Food Facts](https://world.openpetfoodfacts.org/terms-of-use) khi tái sử dụng.

Ảnh thay thế không có tay cầm cũng lấy từ Open Pet Food Facts: [Friskies Seafood Sensations 2.5kg](https://world.openpetfoodfacts.org/cgi/product_image.pl?code=10505454&id=front_en), ảnh do foodless tải lên; và [WHISKAS Tuna in Jelly 85g](https://world.openpetfoodfacts.org/cgi/product_image.pl?code=8853301006330&id=front_en), ảnh do foodless tải lên, có chỉnh sửa thêm bởi fgouget. Cả hai theo CC BY-SA 3.0. Ảnh Friskies minh họa sản phẩm Me-O Adult, không phải đúng nhãn hàng/quy cách đang bán.

Migration mã giảm giá tạo `TPET10` (giảm 10% cho đơn từ 500.000 ₫), `TPET5` (giảm 5% cho đơn từ 250.000 ₫) và `SHIP20K` (giảm tối đa 20.000 ₫ phí vận chuyển cho đơn từ 200.000 ₫). Mỗi mã có tối đa 5 lượt dùng và hiệu lực 90 ngày từ lúc áp dụng migration; `SHIP20K` không áp dụng khi đơn được miễn phí vận chuyển.

Sau khi đã có cột `image_path` (chạy migration `2026_11_14_add_product_images.sql` trước nếu cần), có thể áp dụng `database/migrations/2026_11_17_add_store_products.sql` để cập nhật giá khởi tạo cho hai SKU hiện có và thêm bốn sản phẩm (hai chó, hai mèo). Migration dùng SKU để tránh thêm trùng khi chạy lại. Giá là mức tham khảo; hãy đối chiếu với giá nhập và giá bán thực tế trước khi kinh doanh.

## Quản trị

Đăng ký tài khoản thường trước, sau đó dùng phpMyAdmin/MySQL cục bộ để cấp quyền quản trị cho đúng email của bạn:

```sql
UPDATE users
SET role = 'admin'
WHERE email = 'your-admin@email.example' AND is_active = 1;
```

Không có tài khoản hoặc mật khẩu admin mặc định. Đăng nhập bằng tài khoản vừa được cấp quyền sẽ chuyển tới `/admin`. Quản trị viên có thể quản lý tài khoản, danh mục, sản phẩm, ảnh, biến thể, đơn hàng, kho, mã giảm giá và báo cáo, nhưng không được tự hoàn tất đơn: sau khi giao xong admin chỉ chuyển đơn sang "Đã giao thành công". Khách có thể xác nhận đã nhận hàng ngay trên chi tiết đơn; nếu không xác nhận, hệ thống tự chuyển sang "Hoàn thành" sau 24 giờ kể từ lúc đơn được giao, trừ khi có yêu cầu đổi/trả đang chờ xử lý. Cần cấu hình tác vụ định kỳ để chạy lệnh `php bin/auto_complete_delivered_orders.php` (ví dụ mỗi 5 phút bằng Windows Task Scheduler trên Laragon hoặc cron trên máy chủ); nếu không cấu hình tác vụ này, trạng thái tự động sẽ không được cập nhật. Đơn hoàn thành được tính vào doanh thu theo `completed_at`.

Trang `/account` cho cả khách hàng và admin hiển thị thông tin tài khoản/vai trò, đồng thời cho phép đổi mật khẩu sau khi xác minh mật khẩu hiện tại. Mật khẩu đang dùng không bao giờ được hiển thị vì database chỉ lưu giá trị băm. Khách hàng có thể lưu số điện thoại/địa chỉ để điền sẵn khi thanh toán; giỏ hàng được lưu theo tài khoản, gộp giỏ khách khi đăng nhập và không còn xem được sau khi đăng xuất. Trang `/cart` yêu cầu tài khoản khách hàng đang hoạt động.

Khách cũng có thể gửi yêu cầu đổi/trả kèm ảnh minh chứng và lý do. Admin xem thông tin này rồi duyệt (đơn sang "Đang trả hàng", sau đó admin xác nhận đã nhận hàng trả để hoàn kho) hoặc từ chối kèm lý do bắt buộc. Lịch sử tồn kho ghi nhận tồn đầu kỳ, điều chỉnh thủ công, đặt hàng, hoàn kho khi hủy đơn và khi nhận hàng trả. Số lượng cảnh báo mặc định là 5. Đơn SePay chỉ được xác nhận thanh toán qua webhook hợp lệ; COD được admin ghi nhận đã thu khi đơn đang giao, đã giao hoặc hoàn thành. Admin chỉ ghi nhận hoàn tiền sau khi đã xử lý hoàn tiền bên ngoài. Khách hàng chỉ tự hủy đơn khi còn chờ xác nhận; hủy đơn sẽ hoàn kho trong cùng transaction. Sản phẩm đã có trong đơn không thể xóa để bảo toàn lịch sử; hãy ẩn sản phẩm thay thế. Sản phẩm DEMO không xuất hiện trong quản trị.

Ảnh Pedigree trong bản xem thử do chủ dự án cung cấp. Các ảnh minh họa bổ sung trong catalog được lấy từ Wikimedia Commons: [Catfood.jpg](https://commons.wikimedia.org/wiki/File:Catfood.jpg) và [Cat_Food.jpg](https://commons.wikimedia.org/wiki/File:Cat_Food.jpg) thuộc phạm vi công cộng; [Cat eating wet plant-based cat food](https://commons.wikimedia.org/wiki/File:Cat_eating_wet_plant-based_cat_food.jpg) của Jay KapLon theo [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/); [Dog Food](https://commons.wikimedia.org/wiki/File:Dog_Food_(208810939).jpg) của chrismetcalfTV theo [CC BY 2.0](https://creativecommons.org/licenses/by/2.0/). Ảnh Commons chỉ mang tính minh họa, không xác nhận bao bì hay SKU đang bán.

Không đưa `.env` hoặc thông tin kết nối lên Git.

## Khắc phục lỗi kết nối database

Nếu gửi form tài khoản hiện trang “Dịch vụ tạm thời không khả dụng”, kiểm tra MySQL đang chạy trong Laragon, thông tin `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` trong `.env`, và đã import `database/schema.sql`. Mã MySQL `1045` nghĩa là MySQL từ chối xác thực user; dùng đúng tài khoản MySQL cục bộ và cấp quyền cần thiết trên database `pet_shop`. Không gửi mật khẩu qua chat. Chi tiết lỗi phía ứng dụng chỉ ghi SQLSTATE và mã driver, không ghi thông tin đăng nhập.

## Kiểm tra cú pháp PHP

```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
```
& 'E:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe' -S 127.0.0.1:8000 -t public server.php