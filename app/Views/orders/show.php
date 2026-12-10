<?php
/**
 * @var array<string,mixed> $order
 * @var bool $canCancel
 * @var bool $cancellationPending
 * @var bool $canConfirmReceipt
 * @var bool $canRequestReturn
 * @var array<string,mixed>|null $returnRequest
 */
?>
<section class="page-heading">
    <p class="eyebrow"><a href="/orders">Đơn hàng của tôi</a> / Chi tiết</p>
    <h1>Đơn <?= e($order['order_number']) ?></h1>
    <p class="page-description">
        Trạng thái:
        <span class="order-status order-status-<?= e($order['status']) ?>">
            <?= e(order_status_label((string) $order['status'])) ?>
        </span>
        · <?= e(payment_method_label((string) $order['payment_method'])) ?>
    </p>
    <p>Trạng thái thanh toán: <?= e(payment_status_label((string) $order['payment_status'])) ?></p>
</section>

<?php if ($order['payment_method'] === 'sepay'
    && $order['payment_status'] === 'pending'
    && !in_array($order['status'], ['cancelled', 'completed', 'returned'], true)
    && isset($order['payment_reference'])
    && is_string($order['payment_reference'])
    && $order['payment_reference'] !== ''): ?>
    <section class="order-payment-panel">
        <a class="button" href="/payment/sepay/<?= e($order['payment_reference']) ?>">Tiếp tục thanh toán</a>
    </section>
<?php endif; ?>

<?php if ($order['status'] === 'cancelled' && $order['payment_status'] === 'paid'): ?>
    <div class="form-errors" role="alert">
        Giao dịch được xác nhận sau khi đơn đã hủy. Vui lòng liên hệ CSKH để được hướng dẫn hoàn tiền.
    </div>
<?php endif; ?>

<?php if ($cancellationPending): ?>
    <section class="order-cancel-panel">
        <p><strong>Yêu cầu hủy đang chờ quản trị xác nhận.</strong></p>
        <p><strong>Lý do hủy:</strong> <?= e($order['cancellation_reason']) ?></p>
    </section>
<?php elseif (is_string($order['cancellation_rejection_reason'] ?? null)
    && trim($order['cancellation_rejection_reason']) !== ''): ?>
    <section class="order-cancel-panel">
        <p><strong>Yêu cầu hủy đã bị quản trị từ chối.</strong></p>
        <p><strong>Lý do từ chối:</strong> <?= e($order['cancellation_rejection_reason']) ?></p>
    </section>
<?php elseif ($order['status'] === 'cancelled' && is_string($order['cancellation_reason'] ?? null)): ?>
    <section class="order-cancel-panel">
        <p><strong>Lý do hủy:</strong> <?= e($order['cancellation_reason']) ?></p>
    </section>
<?php endif; ?>

<?php if ($canCancel): ?>
    <section class="order-cancel-panel">
        <form method="post" action="/orders/<?= e($order['id']) ?>/cancel">
            <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
            <label for="cancel-reason">Lý do hủy đơn</label>
            <textarea id="cancel-reason" name="reason" rows="3" minlength="3" maxlength="500" required></textarea>
            <label>
                <input name="confirm_cancel" type="checkbox" value="1" required>
                Tôi xác nhận muốn hủy đơn hàng này
            </label>
            <button class="button danger-button" type="submit">Gửi yêu cầu hủy</button>
        </form>
        <p>Nếu đơn đang chờ xác nhận, khách có thể hủy ngay. Nếu đơn đã được xác nhận, yêu cầu hủy sẽ chờ quản trị duyệt.</p>
    </section>
<?php endif; ?>

<?php if ($canConfirmReceipt): ?>
    <section class="order-delivered-panel">
        <h2>Xác nhận nhận hàng thành công</h2>
        <form method="post" action="/orders/<?= e($order['id']) ?>/confirm-receipt">
            <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
            <label>
                <input name="confirm_receipt" type="checkbox" value="1" required>
                Tôi xác nhận đã nhận đủ hàng và đồng ý hoàn tất đơn hàng
            </label>
            <button class="button" type="submit">Nhận hàng thành công</button>
        </form>
        <p>Chỉ tài khoản khách hàng đã đặt đơn này mới được xác nhận. Nếu chưa bấm, đơn sẽ tự chuyển sang “Hoàn thành” sau 24 giờ kể từ khi chuyển sang “Đã giao thành công”, trừ khi có yêu cầu đổi/trả đang chờ xử lý.</p>
    </section>
<?php endif; ?>

<?php if ($canRequestReturn): ?>
    <section class="order-return-panel">
        <h2>Yêu cầu đổi/trả hàng</h2>
        <form method="post" action="/orders/<?= e($order['id']) ?>/return" enctype="multipart/form-data">
            <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
            <label for="return-reason">Lý do đổi/trả</label>
            <textarea id="return-reason" name="reason" rows="4" minlength="3" maxlength="500" required></textarea>
            <label for="return-image">Ảnh minh chứng (JPG, PNG hoặc WebP, tối đa 5 MB)</label>
            <input id="return-image" name="return_image" type="file"
                   accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required>
            <button class="button danger-button" type="submit">Gửi yêu cầu đổi/trả</button>
        </form>
    </section>
<?php endif; ?>

<?php if ($returnRequest !== null): ?>
    <section class="return-request-card">
        <h2>Yêu cầu đổi/trả của bạn</h2>
        <p class="return-request-meta">
            Trạng thái: <strong><?= e(return_request_status_label((string) $returnRequest['status'])) ?></strong>
            · Gửi lúc <?= e($returnRequest['created_at']) ?>
        </p>
        <p><?= e($returnRequest['reason']) ?></p>
        <?php if ($returnRequest['image_path'] !== ''): ?>
            <img class="return-request-image" src="<?= e($returnRequest['image_path']) ?>"
                 alt="Ảnh minh chứng yêu cầu đổi/trả" loading="lazy" decoding="async">
        <?php endif; ?>
        <?php if ($returnRequest['status'] === 'rejected' && $returnRequest['rejection_reason'] !== null): ?>
            <p><strong>Lý do từ chối:</strong> <?= e($returnRequest['rejection_reason']) ?></p>
        <?php endif; ?>
        <?php if ($returnRequest['received_note'] !== null && $returnRequest['received_note'] !== ''): ?>
            <p><strong>Ghi chú nhận hàng trả:</strong> <?= e($returnRequest['received_note']) ?></p>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="order-detail-page">
    <div class="order-detail-card">
        <h2>Sản phẩm</h2>
        <div class="orders-table-wrap">
            <table class="orders-table">
                <thead>
                    <tr>
                        <th>Sản phẩm</th>
                        <th>Mã hàng</th>
                        <th>Số lượng</th>
                        <th>Đơn giá</th>
                        <th>Tạm tính</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($order['items'] as $item): ?>
                        <tr>
                            <td class="order-product-name">
                                <?php if (!empty($item['product_image_path'])): ?>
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

    <aside class="order-detail-card">
        <h2>Giao hàng</h2>
        <p><strong><?= e($order['recipient_name']) ?></strong></p>
        <p><?= e($order['phone']) ?></p>
        <p><?= e($order['shipping_address']) ?></p>
        <?php if (is_string($order['customer_note'] ?? null) && trim($order['customer_note']) !== ''): ?>
            <p><strong>Ghi chú cho cửa hàng:</strong></p>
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
    </aside>
</section>

<?php require dirname(__DIR__) . '/partials/order-history.php'; ?>
