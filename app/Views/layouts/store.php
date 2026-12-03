<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= e($description ?? 'TPet - cửa hàng thức ăn dành cho chó và mèo.') ?>">
    <title><?= e($title ?? 'TPet') ?></title>
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body class="storefront">
    <div class="store-snowfall" aria-hidden="true"></div>
    <a class="skip-link" href="#main">Bỏ qua điều hướng</a>
    <?php
    $headerUser = $_SESSION['user'] ?? null;
    $pendingOrderCount = isset($pendingOrderCount) && is_int($pendingOrderCount)
        ? max(0, $pendingOrderCount)
        : 0;
    $cartItemCount = 0;
    $cartItemsForBadge = $_SESSION['cart_items'] ?? [];
    if (is_array($headerUser)
        && ($headerUser['role'] ?? '') === 'customer'
        && (string) ($headerUser['id'] ?? '') !== '') {
        $customerCart = new \App\Models\CustomerCart(\App\Core\Database::connection());
        if (isset($_SESSION['cart_items'])) {
            $customerCart->mergeForCustomer(
                (string) $headerUser['id'],
                \App\Models\CustomerCart::normalizeSessionItems($_SESSION['cart_items'])
            );
            unset($_SESSION['cart_items']);
        }
        $cartItemsForBadge = $customerCart->findForCustomer((string) $headerUser['id']);
    }
    if (is_array($cartItemsForBadge)) {
        foreach ($cartItemsForBadge as $cartKey => $quantity) {
            if (preg_match('/\A[1-9][0-9]*(?::v[1-9][0-9]*)?\z/', (string) $cartKey) === 1
                && is_int($quantity)
                && $quantity > 0) {
                $cartItemCount = $quantity > PHP_INT_MAX - $cartItemCount
                    ? PHP_INT_MAX
                    : $cartItemCount + $quantity;
            }
        }
    }
    $headerAccountName = is_array($headerUser) && is_string($headerUser['name'] ?? null)
        ? trim($headerUser['name'])
        : '';
    $headerAccountEmail = is_array($headerUser) && is_string($headerUser['email'] ?? null)
        ? trim($headerUser['email'])
        : '';
    $headerAccountRole = ($headerUser['role'] ?? '') === 'admin'
        ? 'Quản trị viên'
        : 'Khách hàng';
    $storeAddress = trim((string) ($_ENV['STORE_ADDRESS'] ?? ''));
    $storePhone = trim((string) ($_ENV['STORE_PHONE'] ?? ''));
    $storeEmail = trim((string) ($_ENV['STORE_EMAIL'] ?? ''));
    if ($storePhone !== '' && preg_match('/\A[0-9+().\-\s]{7,30}\z/', $storePhone) !== 1) {
        error_log('STORE_PHONE must contain a valid phone number.');
        $storePhone = '';
    }
    if ($storeEmail !== '' && filter_var($storeEmail, FILTER_VALIDATE_EMAIL) === false) {
        error_log('STORE_EMAIL must contain a valid email address.');
        $storeEmail = '';
    }
    $readSupportUrl = static function (string $name, array $allowedHosts): ?string {
        $url = trim((string) ($_ENV[$name] ?? ''));
        if ($url === '') {
            return null;
        }

        $parts = parse_url($url);
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        if (filter_var($url, FILTER_VALIDATE_URL) === false
            || $scheme !== 'https'
            || !in_array($host, $allowedHosts, true)
            || isset($parts['user'])
            || isset($parts['pass'])
            || (isset($parts['port']) && $parts['port'] !== 443)) {
            error_log($name . ' must be a valid HTTPS URL on an approved support domain.');
            return null;
        }

        return $url;
    };
    $supportMessengerUrl = $readSupportUrl(
        'SUPPORT_MESSENGER_URL',
        ['m.me', 'facebook.com', 'www.facebook.com']
    );
    $supportZaloUrl = $readSupportUrl('SUPPORT_ZALO_URL', ['zalo.me', 'www.zalo.me', 'chat.zalo.me']);
    ?>
    <header class="site-header">
        <a class="brand" href="/" aria-label="TPet - Trang chủ">
            <span class="brand-mark" aria-hidden="true">
                <img src="/assets/images/logo/tpet-logo.png" alt="">
            </span>
            <span>TPet</span>
        </a>
        <nav class="site-nav" aria-label="Điều hướng chính">
            <a href="/">Trang chủ</a>
            <?php if (!is_array($headerUser) || ($headerUser['role'] ?? '') !== 'admin'): ?>
                <a
                    class="nav-cart-link"
                    href="/cart"
                    aria-label="<?= e($cartItemCount > 0
                        ? 'Giỏ hàng, ' . $cartItemCount . ' sản phẩm'
                        : 'Giỏ hàng') ?>"
                >
                    Giỏ hàng
                    <span class="cart-count-badge" data-cart-count aria-hidden="true" <?= $cartItemCount > 0 ? '' : 'hidden' ?>>
                        <?= e($cartItemCount > 99 ? '99+' : (string) $cartItemCount) ?>
                    </span>
                </a>
            <?php endif; ?>
            <?php if (isset($_SESSION['user']) && is_array($_SESSION['user'])): ?>
                <?php if (($_SESSION['user']['role'] ?? '') === 'admin'): ?>
                    <a
                        class="nav-admin-link"
                        href="/admin"
                        aria-label="<?= e($pendingOrderCount > 0
                            ? 'Quản trị, ' . $pendingOrderCount . ' đơn chờ xác nhận'
                            : 'Quản trị') ?>"
                    >
                        Quản trị
                        <?php if ($pendingOrderCount > 0): ?>
                            <span class="nav-notification-badge" aria-hidden="true">
                                <?= e($pendingOrderCount > 99 ? '99+' : (string) $pendingOrderCount) ?>
                            </span>
                        <?php endif; ?>
                    </a>
                <?php else: ?>
                    <a href="/orders">Đơn hàng</a>
                <?php endif; ?>
            <?php else: ?>
                <a href="/login">Đăng nhập</a>
            <?php endif; ?>
        </nav>
        <div class="header-account">
            <?php if (is_array($headerUser)): ?>
                <div class="header-account-menu" data-account-menu>
                    <button class="header-account-button" type="button" data-account-toggle
                            aria-expanded="false" aria-controls="header-account-dropdown">
                        <span class="header-account-avatar" aria-hidden="true">
                            <?= ($headerUser['role'] ?? '') === 'admin'
                                ? 'A'
                                : e(mb_strtoupper(mb_substr($headerAccountName, 0, 1, 'UTF-8'), 'UTF-8')) ?>
                        </span>
                        <span class="header-account-button-copy">
                            <?php if (($headerUser['role'] ?? '') === 'admin'): ?>
                                <strong>Quản trị</strong>
                            <?php else: ?>
                                <strong><?= e($headerAccountName) ?></strong>
                                <small><?= e($headerAccountRole) ?></small>
                            <?php endif; ?>
                        </span>
                        <span class="header-account-chevron" aria-hidden="true">⌄</span>
                    </button>
                    <div class="header-account-dropdown" id="header-account-dropdown" data-account-dropdown hidden>
                        <?php if (($headerUser['role'] ?? '') === 'admin'): ?>
                            <a href="/admin">Khu vực quản trị</a>
                        <?php else: ?>
                            <div class="header-account-details">
                                <strong><?= e($headerAccountName) ?></strong>
                                <span><?= e($headerAccountEmail) ?></span>
                                <small>Vai trò: <?= e($headerAccountRole) ?></small>
                            </div>
                            <a href="/account">Thông tin tài khoản</a>
                            <a href="/account/password">Đổi mật khẩu</a>
                            <a href="/orders">Đơn hàng của tôi</a>
                        <?php endif; ?>
                        <form class="header-logout-form" method="post" action="/logout">
                            <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
                            <button class="header-logout-button" type="submit">Đăng xuất</button>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <p class="site-tagline">Thức ăn cho chó và mèo</p>
            <?php endif; ?>
        </div>
    </header>
    <main id="main">
        <?php $flash = take_flash(); ?>
        <?php if ($flash !== null): ?>
            <div class="flash-message flash-<?= e($flash['type'] ?? 'success') ?>"
                 role="<?= ($flash['type'] ?? 'success') === 'error' ? 'alert' : 'status' ?>">
                <?= e($flash['message'] ?? '') ?>
            </div>
        <?php endif; ?>
        <?= $content ?? '' ?>
    </main>
    <dialog class="quick-cart-dialog" id="quick-cart-dialog" aria-labelledby="quick-cart-title">
        <div class="quick-cart-panel">
            <button class="quick-cart-close" type="button" data-quick-cart-close aria-label="Đóng">×</button>
            <h2 id="quick-cart-title">Thêm vào giỏ hàng</h2>
            <div class="quick-cart-product">
                <div class="quick-cart-image">
                    <img data-quick-cart-image alt="" hidden>
                    <span class="quick-cart-image-icon" data-quick-cart-icon aria-hidden="true" hidden></span>
                </div>
                <div class="quick-cart-product-copy">
                    <strong data-quick-cart-name></strong>
                    <p data-quick-cart-price></p>
                </div>
            </div>
            <p class="quick-cart-error" data-quick-cart-error role="alert" hidden></p>
            <form class="quick-cart-form" data-quick-cart-form method="post" action="/cart/add">
                <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="product_id">
                <div class="quick-cart-quantity-row">
                    <label for="quick-cart-quantity">Số lượng</label>
                    <div class="quick-cart-stepper">
                        <button type="button" data-quantity-decrease aria-label="Giảm số lượng">−</button>
                        <input id="quick-cart-quantity" name="quantity" type="number" min="1" value="1" required>
                        <button type="button" data-quantity-increase aria-label="Tăng số lượng">+</button>
                    </div>
                </div>
                <button class="button quick-cart-submit" type="submit">
                    <svg class="cart-button-icon" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M3 4h2l2.2 11.1a2 2 0 0 0 2 1.6h8.8a2 2 0 0 0 1.9-1.5L22 8H6" />
                        <circle cx="10" cy="20" r="1" />
                        <circle cx="18" cy="20" r="1" />
                    </svg>
                    Thêm vào giỏ hàng
                </button>
            </form>
        </div>
    </dialog>
    <p class="cart-toast" id="cart-toast" role="status" aria-live="polite" hidden></p>
    <footer class="site-footer">
        <section class="footer-highlights" aria-label="Thông tin mua sắm">
            <div class="footer-container footer-highlight-grid">
                <div class="footer-highlight">
                    <span class="footer-highlight-icon" aria-hidden="true">🐾</span>
                    <span>
                        <strong>Thức ăn cho chó mèo</strong>
                        <small>Chọn theo thú cưng</small>
                    </span>
                </div>
                <div class="footer-highlight">
                    <span class="footer-highlight-icon" aria-hidden="true">⌕</span>
                    <span>
                        <strong>Tìm sản phẩm dễ dàng</strong>
                        <small>Lọc theo tên, loại và giá</small>
                    </span>
                </div>
                <div class="footer-highlight">
                    <span class="footer-highlight-icon" aria-hidden="true">💳</span>
                    <span>
                        <strong>Thanh toán linh hoạt</strong>
                        <small>COD hoặc SePay</small>
                    </span>
                </div>
                <div class="footer-highlight">
                    <span class="footer-highlight-icon" aria-hidden="true">📦</span>
                    <span>
                        <strong>Quản lý đơn hàng</strong>
                        <small>Xem đơn trong tài khoản</small>
                    </span>
                </div>
            </div>
        </section>

        <div class="footer-main">
            <div class="footer-container footer-grid">
                <section class="footer-column footer-company">
                    <a class="footer-logo" href="/">TPet</a>
                    <p>Cửa hàng thức ăn cho chó và mèo.</p>
                    <?php if ($storeAddress !== '' || $storePhone !== '' || $storeEmail !== ''): ?>
                        <address class="footer-contact">
                            <?php if ($storeAddress !== ''): ?>
                                <span>Địa chỉ: <?= e($storeAddress) ?></span>
                            <?php endif; ?>
                            <?php if ($storePhone !== ''): ?>
                                <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $storePhone)) ?>">
                                    SĐT: <?= e($storePhone) ?>
                                </a>
                            <?php endif; ?>
                            <?php if ($storeEmail !== ''): ?>
                                <a href="mailto:<?= e($storeEmail) ?>">Email: <?= e($storeEmail) ?></a>
                            <?php endif; ?>
                        </address>
                    <?php endif; ?>
                </section>

                <nav class="footer-column" aria-label="Về TPet">
                    <h2>Về TPet</h2>
                    <a href="/gioi-thieu">Giới thiệu</a>
                    <a href="/gioi-thieu#approach">Cách TPet hoạt động</a>
                    <a href="/gioi-thieu#values">Giá trị của TPet</a>
                </nav>

                <nav class="footer-column" aria-label="Mua sắm">
                    <h2>Mua sắm</h2>
                    <a href="/">Tất cả sản phẩm</a>
                    <a href="/?species=dog#catalog">Thức ăn cho chó</a>
                    <a href="/?species=cat#catalog">Thức ăn cho mèo</a>
                    <a href="/cart">Giỏ hàng</a>
                </nav>

                <nav class="footer-column" aria-label="Hỗ trợ khách hàng">
                    <h2>Hỗ trợ khách hàng</h2>
                    <a href="/account">Tài khoản</a>
                    <a href="/orders">Đơn hàng</a>
                    <a href="/login">Đăng nhập</a>
                    <?php if ($supportZaloUrl !== null): ?>
                        <a class="footer-contact-link" href="<?= e($supportZaloUrl) ?>" target="_blank" rel="noopener noreferrer">
                            <span class="footer-contact-badge footer-contact-zalo" aria-hidden="true">Z</span>
                            Liên hệ qua Zalo
                        </a>
                    <?php endif; ?>
                    <?php if ($supportMessengerUrl !== null): ?>
                        <a class="footer-contact-link" href="<?= e($supportMessengerUrl) ?>" target="_blank" rel="noopener noreferrer">
                            <span class="footer-contact-badge footer-contact-messenger" aria-hidden="true">M</span>
                            Liên hệ qua Messenger
                        </a>
                    <?php endif; ?>
                </nav>

                <section class="footer-column">
                    <h2>Thanh toán</h2>
                    <p>Chọn phương thức thanh toán khi đặt hàng:</p>
                    <div class="footer-payment-options" aria-label="COD và SePay">
                        <span>COD</span>
                        <span>SePay</span>
                    </div>
                </section>
            </div>
        </div>

        <div class="footer-bottom">
            <div class="footer-container footer-bottom-content">
                <span>© <?= date('Y') ?> TPet</span>
                <span>Thức ăn dành cho chó và mèo</span>
            </div>
        </div>
    </footer>
    <?php if ($supportMessengerUrl !== null || $supportZaloUrl !== null): ?>
        <div class="support-widget">
            <nav class="support-chat-buttons" aria-label="Kênh hỗ trợ">
                <?php if ($supportZaloUrl !== null): ?>
                    <a
                        class="support-channel-button support-channel-zalo"
                        href="<?= e($supportZaloUrl) ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label="Liên hệ TPet qua Zalo"
                        title="Zalo"
                    >
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 2.5c-5.3 0-9.5 3.9-9.5 8.8 0 2.7 1.3 5.1 3.5 6.7v3.5l3.3-1.8c.9.3 1.8.4 2.7.4 5.3 0 9.5-3.9 9.5-8.8S17.3 2.5 12 2.5Z" />
                            <path class="support-channel-mark" d="M7.5 8h8.8l-5.5 7h5.7M7.5 15h2.1" />
                        </svg>
                    </a>
                <?php endif; ?>
                <?php if ($supportMessengerUrl !== null): ?>
                    <a
                        class="support-channel-button support-channel-messenger"
                        href="<?= e($supportMessengerUrl) ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label="Liên hệ TPet qua Messenger"
                        title="Messenger"
                    >
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 2.5c-5.3 0-9.5 3.9-9.5 8.8 0 2.7 1.3 5.1 3.5 6.7v3.5l3.3-1.8c.9.3 1.8.4 2.7.4 5.3 0 9.5-3.9 9.5-8.8S17.3 2.5 12 2.5Z" />
                            <path class="support-channel-mark" d="m6.8 14.2 4.1-4.4 2.5 2 3.8-2-4.1 4.4-2.5-2-3.8 2Z" />
                        </svg>
                    </a>
                <?php endif; ?>
            </nav>
        </div>
    <?php endif; ?>
    <script src="/assets/js/cart.js" defer></script>
</body>
</html>
