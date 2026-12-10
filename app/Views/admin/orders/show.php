<?php
/**
 * @var array<string,mixed> $order
 * @var string[] $nextStatuses
 */
?>
<section class="page-heading">
    <p class="eyebrow"><a href="/admin">Quản trị</a> / <a href="/admin/orders">Đơn hàng</a></p>
    <h1>Đơn <?= e($order['order_number']) ?></h1>
    <p class="page-description">Xem thông tin và xử lý đơn hàng tại đây.</p>
</section>

<section class="admin-order-action-bar" aria-label="Thao tác nhanh cho đơn hàng">
    <div class="admin-order-action-status">
        <span class="admin-order-action-caption">Trạng thái đơn</span>
        <span class="order-status order-status-<?= e($order['status']) ?>">
            <?= e(order_status_label((string) $order['status'])) ?>
        </span>
        <span class="admin-order-payment-status">
            <?= e(payment_method_label((string) $order['payment_method'])) ?> ·
            <?= e(payment_status_label((string) $order['payment_status'])) ?>
        </span>
    </div>
    <div class="admin-order-action-controls">
        <?php if ($nextStatuses !== []): ?>
            <form class="admin-order-status-update" method="post" action="/admin/orders/<?= e($order['id']) ?>/status"
                  onsubmit="return confirm('Cập nhật trạng thái đơn hàng này?')">
                <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
                <label for="status">Chuyển trạng thái</label>
                <div class="admin-order-action-inputs">
                    <select id="status" name="status" required>
                        <?php foreach ($nextStatuses as $status): ?>
                            <option value="<?= e($status) ?>"><?= e(order_status_label($status)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="button" type="submit">Cập nhật</button>
                </div>
            </form>
        <?php endif; ?>
        <?php if ($order['payment_method'] === 'cod'
            && $order['payment_status'] === 'unpaid'
            && in_array($order['status'], ['shipping', 'delivered', 'completed'], true)): ?>
            <form class="admin-order-payment-action" method="post" action="/admin/orders/<?= e($order['id']) ?>/cod-paid"
                  onsubmit="return confirm('Xác nhận đã thu tiền COD cho đơn hàng này?')">
                <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
                <button class="button secondary-button" type="submit">Ghi nhận đã thu COD</button>
            </form>
        <?php endif; ?>
        <?php if ($nextStatuses === []): ?>
            <span class="admin-terminal-status">Đơn hàng đã kết thúc, không thể đổi trạng thái.</span>
        <?php endif; ?>
        <a class="button secondary-button" href="/admin/orders">Danh sách đơn</a>
    </div>
</section>

<?php $cancellationPending = in_array($order['status'], ['pending', 'confirmed'], true)
    && is_string($order['cancellation_reason'] ?? null)
    && trim($order['cancellation_reason']) !== ''; ?>

<?php if ($cancellationPending): ?>
    <section class="admin-content-card admin-order-cancellation-notice" aria-label="Yêu cầu hủy đơn của khách hàng">
        <h2>Khách hàng yêu cầu hủy đơn</h2>
        <p><strong>Lý do:</strong> <?= e($order['cancellation_reason']) ?></p>
        <div class="admin-order-action-inputs">
            <form method="post" action="/admin/orders/<?= e($order['id']) ?>/cancellation/approve"
                  onsubmit="return confirm('Đồng ý hủy đơn và hoàn lại tồn kho?')">
                <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
                <button class="button danger-button" type="submit">Đồng ý hủy</button>
            </form>
            <form method="post" action="/admin/orders/<?= e($order['id']) ?>/cancellation/reject"
                  onsubmit="return confirm('Từ chối yêu cầu hủy đơn này?')">
                <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
                <label for="cancellation-rejection-reason">Lý do từ chối</label>
                <textarea id="cancellation-rejection-reason" name="rejection_reason" rows="3" minlength="3" maxlength="500" required></textarea>
                <button class="button secondary-button" type="submit">Từ chối hủy</button>
            </form>
        </div>
    </section>
<?php elseif ($order['status'] === 'cancelled'
    && is_string($order['cancellation_reason'] ?? null)
    && trim($order['cancellation_reason']) !== ''): ?>
    <section class="admin-content-card admin-order-cancellation-notice" aria-label="Lý do khách hàng hủy đơn">
        <h2>Khách hàng đã hủy đơn</h2>
        <p><strong>Lý do:</strong> <?= e($order['cancellation_reason']) ?></p>
    </section>
<?php endif; ?>

<section class="admin-order-layout">
    <div class="admin-content-card">
        <h2>Sản phẩm trong đơn</h2>
        <div class="orders-table-wrap">
            <table class="orders-table admin-table">
                <thead>
                    <tr>
                        <th>Sản phẩm</th>
                        <th>Mã sản phẩm</th>
                        <th>Số lượng</th>
                        <th>Đơn giá</th>
                        <th>Tạm tính</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($order['items'] as $item): ?>
                        <tr>
                            <td class="order-product-name">
                                <?php if ($item['product_image_path'] !== ''): ?>
                                    <img src="<?= e($item['product_image_path']) ?>" alt="" loading="lazy" decoding="async">
                                <?php endif; ?>
                                <span><?= e($item['product_name']) ?></span>
                            </td>
                            <td><?= e($item['product_sku']) ?></td>
                            <td><?= e($item['quantity']) ?></td>
                            <td><?= e(format_vnd((int) $item['unit_price_vnd'])) ?></td>
                            <td><?= e(format_vnd((int) $item['subtotal_vnd'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <aside class="admin-content-card admin-order-summary">
        <h2>Thông tin giao hàng</h2>
        <p><strong><?= e($order['recipient_name']) ?></strong></p>
        <p><?= e($order['customer_email']) ?></p>
        <p><?= e($order['phone']) ?></p>
        <p><?= e($order['shipping_address']) ?></p>
        <?php if (is_string($order['customer_note'] ?? null) && trim($order['customer_note']) !== ''): ?>
            <p><strong>Ghi chú của khách hàng:</strong></p>
            <p class="order-customer-note"><?= e($order['customer_note']) ?></p>
        <?php endif; ?>
        <hr>
        <div class="checkout-line">
            <span>Tạm tính</span>
            <strong><?= e(format_vnd((int) $order['subtotal_vnd'])) ?></strong>
        </div>
        <div class="checkout-line">
            <span>Phí giao hàng</span>
            <strong><?= e(format_vnd((int) $order['shipping_fee_vnd'])) ?></strong>
        </div>
        <?php if ((int) $order['discount_vnd'] > 0): ?>
            <div class="checkout-line">
                <span>Giảm giá<?= $order['coupon_code'] !== null ? ' (' . e($order['coupon_code']) . ')' : '' ?></span>
                <strong>-<?= e(format_vnd((int) $order['discount_vnd'])) ?></strong>
            </div>
        <?php endif; ?>
        <div class="checkout-total">
            <span>Tổng cộng</span>
            <strong><?= e(format_vnd((int) $order['total_vnd'])) ?></strong>
        </div>
        <?php if ($order['refund'] !== null): ?>
            <hr>
            <h3>Thông tin hoàn tiền</h3>
            <p><?= e(payment_status_label((string) $order['payment_status'])) ?> ·
                <?= e(format_vnd((int) $order['refund']['amount_vnd'])) ?></p>
            <p><?= e($order['refund']['note']) ?></p>
            <small><?= e($order['refund']['processed_at']) ?> · <?= e($order['refund']['processed_by_name'] ?? 'Quản trị viên') ?></small>
        <?php endif; ?>

        <?php if ($order['payment_status'] === 'paid'
            && in_array($order['status'], ['completed', 'returned', 'cancelled'], true)): ?>
            <form class="admin-status-form" method="post" action="/admin/orders/<?= e($order['id']) ?>/refund"
                  onsubmit="return confirm('Ghi nhận đã hoàn tiền cho đơn hàng này?')">
                <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
                <p>Thực hiện hoàn tiền trên cổng thanh toán trước, sau đó ghi nhận kết quả tại đây.</p>
                <label for="refund-note">Ghi chú / mã giao dịch hoàn tiền</label>
                <input id="refund-note" name="note" type="text" minlength="3" maxlength="500" required>
                <button class="button danger-button" type="submit">Ghi nhận đã hoàn tiền</button>
            </form>
        <?php endif; ?>

        <?php if ($order['returnRequest'] !== null): ?>
            <?php $returnRequest = $order['returnRequest']; ?>
            <section class="admin-return-review">
                <hr>
                <h3>Yêu cầu đổi/trả hàng</h3>
                <p class="admin-return-meta">
                    <?= e(return_request_status_label((string) $returnRequest['status'])) ?>
                    · Khách gửi lúc <?= e($returnRequest['created_at']) ?>
                </p>
                <p><strong>Lý do:</strong> <?= e($returnRequest['reason']) ?></p>
                <?php if ($returnRequest['image_path'] !== ''): ?>
                    <img class="admin-return-image" src="<?= e($returnRequest['image_path']) ?>"
                         alt="Ảnh minh chứng yêu cầu đổi/trả" loading="lazy" decoding="async">
                <?php endif; ?>
                <?php if ($returnRequest['status'] === 'rejected' && $returnRequest['rejection_reason'] !== null): ?>
                    <p><strong>Lý do từ chối:</strong> <?= e($returnRequest['rejection_reason']) ?></p>
                <?php endif; ?>

                <?php if ($returnRequest['status'] === 'pending'): ?>
                    <form class="admin-status-form" method="post"
                          action="/admin/orders/<?= e($order['id']) ?>/return/approve"
                          onsubmit="return confirm('Duyệt yêu cầu đổi/trả hàng này?')">
                        <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
                        <button class="button" type="submit">Duyệt đổi/trả</button>
                    </form>
                    <form class="admin-status-form" method="post"
                          action="/admin/orders/<?= e($order['id']) ?>/return/reject"
                          onsubmit="return confirm('Từ chối yêu cầu đổi/trả hàng này?')">
                        <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
                        <label for="reject-reason">Lý do từ chối (bắt buộc)</label>
                        <textarea id="reject-reason" name="reason" rows="3" minlength="3" maxlength="500" required></textarea>
                        <button class="button danger-button" type="submit">Từ chối yêu cầu</button>
                    </form>
                <?php endif; ?>

                <?php if ($returnRequest['status'] === 'approved' && $order['status'] === 'returning'): ?>
                    <form class="admin-status-form" method="post"
                          action="/admin/orders/<?= e($order['id']) ?>/return/received"
                          onsubmit="return confirm('Xác nhận đã nhận hàng trả cho đơn hàng này?')">
                        <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
                        <label for="received-note">Ghi chú nhận hàng trả</label>
                        <input id="received-note" name="note" type="text" maxlength="500">
                        <button class="button" type="submit">Xác nhận đã nhận hàng trả</button>
                    </form>
                <?php endif; ?>
            </section>
        <?php endif; ?>

    </aside>
</section>

<?php require dirname(__DIR__, 2) . '/partials/order-history.php'; ?>
