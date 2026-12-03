<?php
/**
 * @var array<string,mixed> $user
 * @var array<string,string> $profileValues
 * @var string[] $errors
 */
$roleLabel = match ((string) ($user['role'] ?? '')) {
    'admin' => 'Quản trị viên',
    'customer' => 'Khách hàng',
    default => 'Không xác định',
};
?>
<section class="auth-panel account-panel">
    <p class="eyebrow">TPet / Tài khoản</p>
    <h1>Xin chào, <?= e($user['name']) ?></h1>
    <p class="page-description">Email tài khoản: <?= e($user['email']) ?></p>
    <p>Vai trò: <strong><?= e($roleLabel) ?></strong></p>

    <?php if ($errors !== []): ?>
        <div class="form-errors" role="alert">
            <?php foreach ($errors as $error): ?>
                <p><?= e($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (($user['role'] ?? '') === 'customer'): ?>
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
    <?php endif; ?>

    <h2>Đổi mật khẩu</h2>
    <p>Mật khẩu hiện tại không được hiển thị. Hãy xác minh mật khẩu hiện tại để đặt mật khẩu mới.</p>
    <form class="auth-form" method="post" action="/account/password">
        <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
        <label for="current-password">Mật khẩu hiện tại</label>
        <input id="current-password" name="current_password" type="password"
               autocomplete="current-password" required>

        <label for="new-password">Mật khẩu mới</label>
        <input id="new-password" name="new_password" type="password"
               autocomplete="new-password" minlength="10" maxlength="72" required>

        <label for="new-password-confirmation">Xác nhận mật khẩu mới</label>
        <input id="new-password-confirmation" name="new_password_confirmation" type="password"
               autocomplete="new-password" minlength="10" maxlength="72" required>

        <button class="button" type="submit">Cập nhật mật khẩu</button>
    </form>

    <nav class="account-shortcuts" aria-label="Lối tắt tài khoản">
        <?php if (($user['role'] ?? '') === 'admin'): ?>
            <a class="account-shortcut" href="/admin">
                <span>
                    <strong>Khu vực quản trị</strong>
                    <small>Quản lý cửa hàng</small>
                </span>
                <span class="account-shortcut-arrow" aria-hidden="true">→</span>
            </a>
            <a class="account-shortcut" href="/admin/orders">
                <span>
                    <strong>Quản lý đơn hàng</strong>
                    <small>Xem và cập nhật trạng thái đơn</small>
                </span>
                <span class="account-shortcut-arrow" aria-hidden="true">→</span>
            </a>
        <?php else: ?>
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
        <?php endif; ?>
        <a class="account-shortcut" href="/">
            <span>
                <strong>Tiếp tục mua sắm</strong>
                <small>Quay lại danh sách thức ăn cho thú cưng</small>
            </span>
            <span class="account-shortcut-arrow" aria-hidden="true">→</span>
        </a>
    </nav>
</section>
