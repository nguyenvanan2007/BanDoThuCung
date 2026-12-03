<?php
/**
 * @var string[] $errors
 */
?>
<section class="auth-panel account-panel">
    <p class="eyebrow">TPet / Tài khoản</p>
    <h1>Đổi mật khẩu</h1>
    <p>Mật khẩu hiện tại không được hiển thị. Hãy xác minh mật khẩu hiện tại để đặt mật khẩu mới.</p>

    <?php if ($errors !== []): ?>
        <div class="form-errors" role="alert">
            <?php foreach ($errors as $error): ?>
                <p><?= e($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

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

    <a class="account-shortcut" href="/account">
        <span>
            <strong>Thông tin tài khoản</strong>
            <small>Quay lại thông tin giao hàng</small>
        </span>
        <span class="account-shortcut-arrow" aria-hidden="true">→</span>
    </a>
</section>
