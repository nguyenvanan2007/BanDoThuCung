<?php
/**
 * @var array<int,array<string,mixed>> $orders
 */
?>
<section class="page-heading">
    <p class="eyebrow"><a href="/admin">Quản trị</a> / Đơn hàng</p>
    <h1>Quản lý đơn hàng</h1>
    <p class="page-description">Theo dõi đơn hàng và xử lý yêu cầu đổi/trả; chỉ khách hàng xác nhận nhận hàng mới hoàn tất đơn.</p>
</section>

<section class="admin-content-card">
    <form class="admin-order-search" method="get" action="/admin/orders" role="search">
        <label for="order-number-search">Tìm theo mã đơn</label>
        <div>
            <input id="order-number-search" name="q" type="search" maxlength="32"
                   value="<?= e($orderNumber ?? '') ?>" placeholder="Nhập mã đơn hàng">
            <button class="button" type="submit">Tìm kiếm</button>
            <?php if (($orderNumber ?? '') !== ''): ?>
                <a class="button secondary-button" href="/admin/orders">Xóa tìm kiếm</a>
            <?php endif; ?>
        </div>
    </form>
    <?php if ($orders === []): ?>
        <div class="empty-state">
            <?php if (($orderNumber ?? '') !== ''): ?>
                <h2>Không tìm thấy đơn hàng</h2>
                <p>Không có đơn nào khớp với mã “<?= e($orderNumber) ?>”.</p>
            <?php else: ?>
                <h2>Chưa có đơn hàng</h2>
                <p>Đơn hàng mới được tạo sẽ xuất hiện tại đây.</p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="orders-table-wrap admin-orders-table-wrap">
            <table class="orders-table admin-table admin-orders-table">
                <thead>
                    <tr>
                        <th>Đơn hàng</th>
                        <th>Khách hàng</th>
                        <th>Sản phẩm</th>
                        <th>Trạng thái</th>
                        <th>Đổi/trả</th>
                        <th>Thanh toán</th>
                        <th>Tổng tiền</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                        <tr>
                            <td class="admin-order-primary-cell">
                                <span>
                                    <strong><?= e($order['order_number']) ?></strong>
                                    <small><?= e(date('d/m/Y H:i', strtotime((string) $order['created_at']))) ?></small>
                                </span>
                                <a class="button secondary-button admin-order-open-button"
                                   href="/admin/orders/<?= e($order['id']) ?>">Mở đơn</a>
                            </td>
                            <td data-label="Khách hàng"><?= e($order['customer_name']) ?></td>
                            <td data-label="Sản phẩm"><?= e($order['item_count']) ?></td>
                            <td data-label="Trạng thái">
                                <span class="order-status order-status-<?= e($order['status']) ?>">
                                    <?= e(order_status_label((string) $order['status'])) ?>
                                </span>
                                <?php if ($order['status'] === 'cancelled'
                                    && is_string($order['cancellation_reason'] ?? null)
                                    && trim($order['cancellation_reason']) !== ''): ?>
                                    <small class="admin-order-cancellation-reason">
                                        Yêu cầu hủy: <?= e($order['cancellation_reason']) ?>
                                    </small>
                                <?php endif; ?>
                            </td>
                            <td data-label="Đổi/trả">
                                <?php if ((int) ($order['pending_return_count'] ?? 0) > 0): ?>
                                    <span class="status-badge status-pending">Có yêu cầu chờ duyệt</span>
                                <?php else: ?>
                                    <span class="admin-order-no-return">—</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Thanh toán"><?= e(payment_method_label((string) $order['payment_method'])) ?><br>
                                <?= e(payment_status_label((string) $order['payment_status'])) ?></td>
                            <td data-label="Tổng tiền"><?= e(format_vnd((int) $order['total_vnd'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
