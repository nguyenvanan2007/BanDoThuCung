<?php
/**
 * @var array<string,string> $profileValues
 * @var string[] $errors
 */
?>
<section class="auth-panel account-panel">
    <p class="eyebrow">TPet / Tài khoản</p>
    <h1>Quản lý tài khoản</h1>

    <?php if ($errors !== []): ?>
        <div class="form-errors" role="alert">
            <?php foreach ($errors as $error): ?>
                <p><?= e($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <h2>Thông tin giao hàng</h2>
    <p>Thông tin đã lưu sẽ được điền sẵn ở bước thanh toán. Bạn có thể để trống nếu chưa muốn lưu.</p>
    <form class="auth-form" method="post" action="/account/profile">
        <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
        <label for="profile-phone">Số điện thoại</label>
        <input id="profile-phone" name="phone" type="tel" autocomplete="tel" maxlength="20"
               value="<?= e($profileValues['phone']) ?>">

        <label for="profile-address">Địa chỉ giao hàng</label>
        <textarea id="profile-address" name="shipping_address" rows="3" maxlength="500"
                  placeholder="Địa chỉ nhận hàng mặc định"><?= e($profileValues['shipping_address']) ?></textarea>

        <button class="button secondary-button" type="submit">Lưu thông tin giao hàng</button>
    </form>

    <nav class="account-shortcuts" aria-label="Lối tắt tài khoản">
        <a class="account-shortcut" href="/orders">
            <span>
                <strong>Đơn hàng của tôi</strong>
                <small>Xem trạng thái và chi tiết đơn đã đặt</small>
            </span>
            <span class="account-shortcut-arrow" aria-hidden="true">→</span>
        </a>
        <a class="account-shortcut" href="/cart">
            <span>
                <strong>Giỏ hàng</strong>
                <small>Kiểm tra sản phẩm trước khi thanh toán</small>
            </span>
            <span class="account-shortcut-arrow" aria-hidden="true">→</span>
        </a>
        <a class="account-shortcut" href="/">
            <span>
                <strong>Tiếp tục mua sắm</strong>
                <small>Quay lại danh sách thức ăn cho thú cưng</small>
            </span>
            <span class="account-shortcut-arrow" aria-hidden="true">→</span>
        </a>
    </nav>
</section>
