<?php
$adminUser = $_SESSION['user'] ?? null;
$adminName = is_array($adminUser) && is_string($adminUser['name'] ?? null)
    ? trim($adminUser['name'])
    : 'Quản trị viên';
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/admin', PHP_URL_PATH);
$currentPath = is_string($currentPath) ? $currentPath : '/admin';
$pendingOrderCount = isset($pendingOrderCount) && is_int($pendingOrderCount)
    ? max(0, $pendingOrderCount)
    : 0;
$adminNavigation = [
    ['href' => '/admin', 'label' => 'Tổng quan'],
    ['href' => '/admin/orders', 'label' => 'Đơn hàng'],
    ['href' => '/admin/products', 'label' => 'Sản phẩm'],
    ['href' => '/admin/categories', 'label' => 'Danh mục'],
    ['href' => '/admin/inventory', 'label' => 'Kho hàng'],
    ['href' => '/admin/coupons', 'label' => 'Mã giảm giá'],
    ['href' => '/admin/users', 'label' => 'Tài khoản'],
    ['href' => '/admin/reports', 'label' => 'Báo cáo'],
];
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Khu vực quản trị cửa hàng TPet.">
    <title><?= e($title ?? 'Quản trị TPet') ?></title>
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/admin.css">
</head>
<body class="admin-body">
    <a class="admin-skip-link" href="#admin-main">Bỏ qua điều hướng</a>
    <div class="admin-shell">
        <aside class="admin-sidebar">
            <a class="admin-brand" href="/admin" aria-label="TPet - Khu vực quản trị">
                <span class="admin-brand-mark" aria-hidden="true">
                    <img src="/assets/images/logo/tpet-logo.png" alt="">
                </span>
                <span class="admin-brand-copy">
                    <strong>TPet</strong>
                    <small>QUẢN TRỊ</small>
                </span>
            </a>

            <p class="admin-sidebar-caption">Quản lý cửa hàng</p>
            <nav class="admin-nav" aria-label="Điều hướng quản trị">
                <?php foreach ($adminNavigation as $item): ?>
                    <?php
                    $isActive = $item['href'] === '/admin'
                        ? $currentPath === '/admin'
                        : ($currentPath === $item['href']
                            || str_starts_with($currentPath, $item['href'] . '/'));
                    ?>
                    <a
                        class="admin-nav-link<?= $isActive ? ' is-active' : '' ?>"
                        href="<?= e($item['href']) ?>"
                        <?= $isActive ? 'aria-current="page"' : '' ?>
                    >
                        <span><?= e($item['label']) ?></span>
                        <?php if ($item['href'] === '/admin/orders' && $pendingOrderCount > 0): ?>
                            <span class="admin-nav-count" aria-label="<?= e($pendingOrderCount) ?> đơn chờ xử lý">
                                <?= e($pendingOrderCount > 99 ? '99+' : (string) $pendingOrderCount) ?>
                            </span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="admin-sidebar-footer">
                <a href="/">Quay lại cửa hàng</a>
            </div>
        </aside>

        <div class="admin-workspace">
            <header class="admin-topbar">
                <div class="admin-topbar-copy">
                    <span>KHU VỰC QUẢN TRỊ</span>
                    <strong>Xin chào, <?= e($adminName) ?></strong>
                </div>
                <form class="admin-logout-form" method="post" action="/logout">
                    <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
                    <button class="admin-logout-button" type="submit">Đăng xuất</button>
                </form>
            </header>

            <main class="admin-main" id="admin-main">
                <?php $flash = take_flash(); ?>
                <?php if ($flash !== null): ?>
                    <div class="flash-message flash-<?= e($flash['type'] ?? 'success') ?>"
                         role="<?= ($flash['type'] ?? 'success') === 'error' ? 'alert' : 'status' ?>">
                        <?= e($flash['message'] ?? '') ?>
                    </div>
                <?php endif; ?>
                <?= $content ?? '' ?>
            </main>

            <footer class="admin-footer">
                <span>© <?= date('Y') ?> TPet</span>
                <a href="/">Mở cửa hàng</a>
            </footer>
        </div>
    </div>
</body>
</html>
