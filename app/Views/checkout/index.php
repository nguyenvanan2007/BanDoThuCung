<?php
/**
 * @var array<int,array<string,mixed>> $items
 * @var int $subtotal
 * @var int $shippingFee
 * @var bool $shippingFeeConfigured
 * @var int|null $total
 * @var int $discount
 * @var string $couponCode
 * @var array<int,array<string,mixed>> $availableCoupons
 * @var string[] $errors
 * @var string|null $couponError
 * @var string $recipientName
 * @var string $phone
 * @var string $address
 * @var string $customerNote
 * @var bool $isDemoMode
 * @var string $paymentMethod
 */
?>
<section class="page-heading">
    <p class="eyebrow">TPet / Thanh toán</p>
    <h1>Thông tin giao hàng</h1>
    <p class="page-description">Chọn phương thức thanh toán khi xác nhận đơn hàng.</p>
</section>

<?php if (!$shippingFeeConfigured): ?>
    <p class="checkout-shipping-warning" role="status">
        Phí giao hàng chưa được cửa hàng cấu hình. Tổng tiền chưa thể xác định và hiện chưa thể xác nhận đơn hàng.
    </p>
<?php endif; ?>

<section class="checkout-layout">
    <div class="checkout-main">
        <?php if ($errors !== []): ?>
            <div class="form-errors" role="alert">
                <?php foreach ($errors as $error): ?>
                    <p><?= e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($items === []): ?>
            <div class="empty-state">
                <h2>Không có sản phẩm để thanh toán</h2>
                <p>Hãy quay lại giỏ hàng và chọn sản phẩm còn bán.</p>
                <a class="button" href="/cart">Quay lại giỏ hàng</a>
            </div>
        <?php elseif ($isDemoMode): ?>
            <a class="button" href="/cart">Quay lại cập nhật giỏ hàng</a>
        <?php else: ?>
            <form class="auth-form checkout-form coupon-apply-form" method="post" action="/checkout/coupon"
                  data-coupon-form>
                <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="recipient_name" data-coupon-field="recipient_name"
                       value="<?= e($recipientName) ?>">
                <input type="hidden" name="phone" data-coupon-field="phone" value="<?= e($phone) ?>">
                <input type="hidden" name="address" data-coupon-field="address" value="<?= e($address) ?>">
                <input type="hidden" name="customer_note" data-coupon-field="customer_note"
                       value="<?= e($customerNote) ?>">
                <input type="hidden" name="payment_method" data-coupon-field="payment_method"
                       value="<?= e($paymentMethod) ?>">
                <label for="coupon-code">Mã giảm giá</label>
                <input id="coupon-code" name="coupon_code" type="text" maxlength="40" value="<?= e($couponCode) ?>">
                <button class="button secondary-button" type="submit">Áp dụng mã</button>
                <?php if ($couponError !== null): ?>
                    <p class="cart-update-error" role="alert"><?= e($couponError) ?></p>
                <?php endif; ?>
                <?php if ($couponCode !== ''): ?>
                    <button class="reset-link" type="submit" formaction="/checkout/coupon/clear">Bỏ mã giảm giá</button>
                <?php endif; ?>
                <?php if ($availableCoupons !== []): ?>
                    <fieldset class="coupon-offers">
                        <legend>Ưu đãi đang có</legend>
                        <?php foreach ($availableCoupons as $offer): ?>
                            <?php
                            $minimumOrder = (int) $offer['min_order_vnd'];
                            $discountType = (string) $offer['discount_type'];
                            $offerDescription = match ($discountType) {
                                'percent' => 'Giảm ' . (int) $offer['discount_value'] . '% cho đơn từ '
                                    . format_vnd($minimumOrder),
                                'shipping_fixed' => 'Giảm tối đa '
                                    . format_vnd((int) $offer['discount_value']) . ' phí giao hàng cho đơn từ '
                                    . format_vnd($minimumOrder),
                                default => 'Giảm ' . format_vnd((int) $offer['discount_value'])
                                    . ' cho đơn từ ' . format_vnd($minimumOrder),
                            };
                            $remainingUses = max(
                                0,
                                min(5, (int) $offer['max_uses']) - (int) $offer['used_count']
                            );
                            $expiryDate = date('d/m/Y', strtotime((string) $offer['ends_at']));
                            ?>
                            <div class="coupon-offer">
                                <div>
                                    <strong><?= e($offer['code']) ?></strong>
                                    <p><?= e($offerDescription) ?></p>
                                    <small>Còn <?= e($remainingUses) ?> lượt · Hạn đến <?= e($expiryDate) ?></small>
                                </div>
                                <button
                                    class="coupon-offer-button"
                                    type="button"
                                    data-coupon-offer="<?= e($offer['code']) ?>"
                                >Dùng mã</button>
                            </div>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endif; ?>
            </form>
            <form class="auth-form checkout-form" method="post" action="/checkout" data-checkout-form>
                <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="coupon_code" value="<?= e($couponCode) ?>">
                <label for="recipient_name">Tên người nhận</label>
                <input id="recipient_name" name="recipient_name" type="text" minlength="2" maxlength="100" required
                    value="<?= e($recipientName) ?>">

                <label for="phone">Số điện thoại</label>
                <input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="20" required
                    value="<?= e($phone) ?>">

                <label for="address">Địa chỉ giao hàng</label>
                <textarea id="address" name="address" rows="4" minlength="10" maxlength="500"
                    required><?= e($address) ?></textarea>

                <label for="customer_note">Ghi chú cho cửa hàng (không bắt buộc)</label>
                <textarea id="customer_note" name="customer_note" rows="3" maxlength="1000"
                    placeholder="Ví dụ: thời gian nhận hàng hoặc lưu ý khi giao hàng"><?= e($customerNote) ?></textarea>

                <fieldset>
                    <legend>Phương thức thanh toán</legend>
                    <label>
                        <input type="radio" name="payment_method" value="cod"
                            <?= $paymentMethod === 'cod' ? 'checked' : '' ?>>
                        Tiền mặt khi nhận hàng (COD)
                    </label>
                    <?php if ($shippingFeeConfigured && $total !== 0): ?>
                        <label>
                            <input type="radio" name="payment_method" value="sepay"
                                <?= $paymentMethod === 'sepay' ? 'checked' : '' ?>>
                            Chuyển khoản ngân hàng bằng QR qua SePay
                        </label>
                    <?php endif; ?>
                </fieldset>
                <p class="form-hint">
                    Nếu chọn chuyển khoản qua SePay, sau khi xác nhận bạn sẽ nhận mã QR để quét bằng ứng dụng ngân hàng.
                    Giữ nguyên nội dung chuyển khoản để hệ thống tự xác nhận thanh toán.
                    Website không lưu thông tin tài khoản ngân hàng, mật khẩu hay OTP của bạn.
                </p>
                <button class="button" type="submit" <?= $shippingFeeConfigured ? '' : 'disabled' ?>>
                    <?= $shippingFeeConfigured ? 'Xác nhận đặt hàng' : 'Chờ cấu hình phí giao hàng' ?>
                </button>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($items !== []): ?>
        <aside class="cart-summary">
            <h2>Tóm tắt đơn hàng</h2>
            <?php foreach ($items as $item): ?>
                <div class="checkout-line">
                    <span>
                        <?= e($item['product']['name']) ?>
                        <?= $item['variant'] !== null ? ' · ' . e($item['variant']['name']) : '' ?>
                        × <?= e($item['quantity']) ?>
                    </span>
                    <strong><?= e(format_vnd($item['subtotal'])) ?></strong>
                </div>
            <?php endforeach; ?>
            <div class="checkout-line">
                <span>Tạm tính</span>
                <strong><?= e(format_vnd($subtotal)) ?></strong>
            </div>
            <div class="checkout-line">
                <span>Phí giao hàng<?= $shippingFeeConfigured ? '' : ' (chưa cấu hình)' ?></span>
                <strong><?= $shippingFeeConfigured ? e(format_vnd($shippingFee)) : 'Chưa xác định' ?></strong>
            </div>
            <?php if ($discount > 0): ?>
                <div class="checkout-line">
                    <span>Giảm giá (<?= e($couponCode) ?>)</span>
                    <strong>-<?= e(format_vnd($discount)) ?></strong>
                </div>
            <?php endif; ?>
            <div class="checkout-total">
                <span>Tổng cộng</span>
                <strong><?= $total === null ? 'Chưa xác định' : e(format_vnd($total)) ?></strong>
            </div>
        </aside>
    <?php endif; ?>
</section>
<script>
    document.addEventListener('submit', function (event) {
        const couponForm = event.target.closest('[data-coupon-form]');
        if (!(couponForm instanceof HTMLFormElement)) {
            return;
        }
        const checkoutForm = document.querySelector('[data-checkout-form]');
        if (!(checkoutForm instanceof HTMLFormElement)) {
            return;
        }
        const values = new FormData(checkoutForm);
        couponForm.querySelectorAll('[data-coupon-field]').forEach(function (input) {
            const value = values.get(input.dataset.couponField);
            if (typeof value === 'string') {
                input.value = value;
            }
        });
    });

    document.querySelectorAll('[data-coupon-offer]').forEach(function (button) {
        button.addEventListener('click', function () {
            const couponForm = document.querySelector('[data-coupon-form]');
            const couponInput = document.getElementById('coupon-code');
            if (!(couponForm instanceof HTMLFormElement) || !(couponInput instanceof HTMLInputElement)) {
                return;
            }
            couponInput.value = button.dataset.couponOffer || '';
            couponForm.requestSubmit();
        });
    });
</script>
