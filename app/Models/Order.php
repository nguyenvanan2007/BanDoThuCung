<?php

declare(strict_types=1);

namespace App\Models;

use DomainException;
use PDO;
use Throwable;

final class Order
{
    public function __construct(private readonly PDO $connection)
    {
    }

    public function createForCustomer(
        string $userId,
        array $cartItems,
        string $recipientName,
        string $phone,
        string $address,
        int $shippingFee,
        string $paymentMethod = 'cod',
        ?string $couponCode = null,
        ?string $paymentReference = null,
        string $customerNote = ''
    ): string {
        $customerNote = trim($customerNote);
        if ($cartItems === []) {
            throw new DomainException('Giỏ hàng đang trống.');
        }
        if (mb_strlen($recipientName) < 2 || mb_strlen($recipientName) > 100
            || preg_match('/\A[0-9+().\-\s]{7,20}\z/', $phone) !== 1
            || mb_strlen($address) < 10 || mb_strlen($address) > 500) {
            throw new DomainException('Thông tin giao hàng không hợp lệ.');
        }
        if ($shippingFee < 0) {
            throw new DomainException('Phí giao hàng không hợp lệ.');
        }
        if (mb_strlen($customerNote) > 1000) {
            throw new DomainException('Ghi chú đơn hàng không được vượt quá 1000 ký tự.');
        }
        if (!in_array($paymentMethod, ['cod', 'sepay'], true)
            || ($paymentMethod === 'sepay'
                && ($paymentReference === null
                    || preg_match('/\ATP[A-F0-9]{16}\z/', $paymentReference) !== 1))
            || ($paymentMethod === 'cod' && $paymentReference !== null)) {
            throw new DomainException('Phương thức thanh toán không hợp lệ.');
        }

        $this->connection->beginTransaction();

        try {
            $customerStatement = $this->connection->prepare(
                'SELECT id FROM users WHERE id = :id AND role = :role AND is_active = :is_active LIMIT 1'
            );
            $customerStatement->execute([
                'id' => $userId,
                'role' => 'customer',
                'is_active' => 1,
            ]);
            if ($customerStatement->fetchColumn() === false) {
                throw new DomainException('Tài khoản khách hàng không còn hoạt động.');
            }

            $products = [];
            $subtotal = 0;
            $cartKeys = array_keys($cartItems);
            usort($cartKeys, static function (string|int $left, string|int $right): int {
                preg_match('/\A([0-9]+)/', (string) $left, $leftMatch);
                preg_match('/\A([0-9]+)/', (string) $right, $rightMatch);

                return (int) ($leftMatch[1] ?? 0) <=> (int) ($rightMatch[1] ?? 0)
                    ?: strcmp((string) $left, (string) $right);
            });

            $lockClause = $this->connection->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                ? ' FOR UPDATE'
                : '';
            $selectProduct = $this->connection->prepare(
                'SELECT p.id, p.sku, p.name, p.image_path, p.price_vnd, p.stock_quantity,'
                . ' p.is_active, p.is_demo, c.is_active AS category_active'
                . ' FROM products p INNER JOIN product_categories c ON c.id = p.category_id'
                . ' WHERE p.id = :id' . $lockClause
            );
            $selectVariant = $this->connection->prepare(
                'SELECT id, sku, name, price_vnd, stock_quantity, is_active FROM product_variants'
                . ' WHERE id = :id AND product_id = :product_id' . $lockClause
            );

            foreach ($cartKeys as $cartKey) {
                $parts = $this->parseCartKey((string) $cartKey);
                if ($parts === null) {
                    throw new DomainException('Một sản phẩm trong giỏ hàng không hợp lệ.');
                }
                [$productId, $variantId] = $parts;
                $quantity = $cartItems[$cartKey] ?? null;
                if (!is_int($quantity) || $quantity < 1) {
                    throw new DomainException('Số lượng trong giỏ hàng không hợp lệ.');
                }

                $selectProduct->execute(['id' => $productId]);
                $product = $selectProduct->fetch();

                if (!is_array($product) || (int) $product['is_active'] !== 1
                    || (int) $product['category_active'] !== 1) {
                    throw new DomainException('Một sản phẩm trong giỏ không còn được bán.');
                }

                if ((int) $product['is_demo'] === 1) {
                    throw new DomainException('Không thể đặt hàng với sản phẩm dữ liệu minh họa.');
                }

                $variant = null;
                if ($variantId !== null) {
                    $selectVariant->execute(['id' => $variantId, 'product_id' => $productId]);
                    $variant = $selectVariant->fetch();
                    if (!is_array($variant) || (int) $variant['is_active'] !== 1) {
                        throw new DomainException('Một biến thể trong giỏ hàng không còn được bán.');
                    }
                } else {
                    $variantCheck = $this->connection->prepare(
                        'SELECT COUNT(*) FROM product_variants WHERE product_id = :product_id AND is_active = 1'
                    );
                    $variantCheck->execute(['product_id' => $productId]);
                    if ((int) $variantCheck->fetchColumn() > 0) {
                        throw new DomainException('Vui lòng chọn biến thể cho sản phẩm "' . $product['name'] . '".');
                    }
                }

                $price = (int) ($variant['price_vnd'] ?? $product['price_vnd']);
                $availableStock = (int) ($variant['stock_quantity'] ?? $product['stock_quantity']);
                if ($availableStock < $quantity || (int) $product['stock_quantity'] < $quantity) {
                    throw new DomainException(
                        sprintf('Sản phẩm "%s" không đủ tồn kho.', (string) $product['name'])
                    );
                }

                if ($price > intdiv(PHP_INT_MAX, $quantity)) {
                    throw new DomainException('Tổng giá trị đơn hàng vượt quá giới hạn.');
                }

                $lineTotal = $price * $quantity;
                if ($subtotal > PHP_INT_MAX - $lineTotal) {
                    throw new DomainException('Tổng giá trị đơn hàng vượt quá giới hạn.');
                }

                $subtotal += $lineTotal;
                $itemSku = (string) ($variant['sku'] ?? $product['sku']);
                $itemName = mb_substr(
                    (string) $product['name'] . ($variant === null ? '' : ' - ' . (string) $variant['name']),
                    0,
                    180
                );
                $products[(string) $cartKey] = [
                    'id' => (string) $product['id'],
                    'variantId' => $variant === null ? null : (string) $variant['id'],
                    'sku' => $itemSku,
                    'name' => $itemName,
                    'imagePath' => safe_product_image_path($product['image_path'] ?? null) ?? '',
                    'price' => $price,
                    'quantity' => $quantity,
                    'subtotal' => $lineTotal,
                    'stockBefore' => $availableStock,
                ];
            }

            $coupon = null;
            $discount = 0;
            $couponCode = $couponCode === null ? '' : strtoupper(trim($couponCode));
            if ($couponCode !== '') {
                if (preg_match('/\A[A-Z0-9_-]{3,40}\z/', $couponCode) !== 1) {
                    throw new DomainException('Mã giảm giá không hợp lệ.');
                }
                $couponStatement = $this->connection->prepare(
                    'SELECT id, code, discount_type, discount_value, min_order_vnd, max_uses, used_count'
                    . ' FROM coupons WHERE code = :code AND is_active = 1'
                    . ' AND starts_at <= NOW() AND ends_at >= NOW() LIMIT 1' . $lockClause
                );
                $couponStatement->execute(['code' => $couponCode]);
                $coupon = $couponStatement->fetch();
                if (!is_array($coupon)) {
                    throw new DomainException('Mã giảm giá không tồn tại, đã hết hạn hoặc đang tạm ngưng.');
                }
                if ($subtotal < (int) $coupon['min_order_vnd']) {
                    throw new DomainException('Đơn hàng chưa đạt giá trị tối thiểu của mã giảm giá.');
                }
                $maxUses = min(5, max(0, (int) ($coupon['max_uses'] ?? 5)));
                if ((int) $coupon['used_count'] >= $maxUses) {
                    throw new DomainException('Mã giảm giá đã hết lượt sử dụng.');
                }
                if ($coupon['discount_type'] === 'shipping_fixed' && $shippingFee < 1) {
                    throw new DomainException('Đơn hàng hiện không có phí vận chuyển để áp dụng mã này.');
                }
                $discount = CouponManager::discountFor($coupon, $subtotal, $shippingFee);
            }

            if ($subtotal > PHP_INT_MAX - $shippingFee) {
                throw new DomainException('Phí giao hàng hoặc tổng giá trị đơn hàng không hợp lệ.');
            }

            $total = max(0, $subtotal + $shippingFee - $discount);
            if ($paymentMethod === 'sepay' && $total < 1) {
                throw new DomainException('Tổng tiền sau giảm giá phải lớn hơn 0 để thanh toán qua SePay.');
            }
            $orderNumber = 'PH-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(4)));
            $insertOrder = $this->connection->prepare(
                'INSERT INTO orders'
                . ' (user_id, order_number, recipient_name, phone, shipping_address, customer_note,'
                . ' subtotal_vnd, shipping_fee_vnd, discount_vnd, coupon_id, coupon_code, total_vnd,'
                . ' payment_method, payment_status, status)'
                . ' VALUES'
                . ' (:user_id, :order_number, :recipient_name, :phone, :shipping_address, :customer_note,'
                . ' :subtotal_vnd, :shipping_fee_vnd, :discount_vnd, :coupon_id, :coupon_code, :total_vnd,'
                . ' :payment_method, :payment_status, :status)'
            );
            $insertOrder->execute([
                'user_id' => $userId,
                'order_number' => $orderNumber,
                'recipient_name' => $recipientName,
                'phone' => $phone,
                'shipping_address' => $address,
                'customer_note' => $customerNote === '' ? null : $customerNote,
                'subtotal_vnd' => $subtotal,
                'shipping_fee_vnd' => $shippingFee,
                'discount_vnd' => $discount,
                'coupon_id' => is_array($coupon) ? (string) $coupon['id'] : null,
                'coupon_code' => is_array($coupon) ? (string) $coupon['code'] : null,
                'total_vnd' => $total,
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentMethod === 'sepay' ? 'pending' : 'unpaid',
                'status' => 'pending',
            ]);
            $orderId = (string) $this->connection->lastInsertId();

            $insertStatusHistory = $this->connection->prepare(
                'INSERT INTO order_status_history (order_id, status, changed_by_user_id)'
                . ' VALUES (:order_id, :status, :changed_by_user_id)'
            );
            $insertStatusHistory->execute([
                'order_id' => $orderId,
                'status' => 'pending',
                'changed_by_user_id' => $userId,
            ]);

            $decreaseStock = $this->connection->prepare(
                'UPDATE products SET stock_quantity = stock_quantity - :quantity'
                . ' WHERE id = :id AND is_active = 1 AND is_demo = 0'
                . ' AND stock_quantity >= :required_quantity'
            );
            $decreaseVariantStock = $this->connection->prepare(
                'UPDATE product_variants SET stock_quantity = stock_quantity - :quantity'
                . ' WHERE id = :id AND product_id = :product_id AND is_active = 1'
                . ' AND stock_quantity >= :required_quantity'
            );
            $insertItem = $this->connection->prepare(
                'INSERT INTO order_items'
                . ' (order_id, product_id, product_variant_id, product_sku, product_name, product_image_path, quantity, unit_price_vnd, subtotal_vnd)'
                . ' VALUES'
                . ' (:order_id, :product_id, :product_variant_id, :product_sku, :product_name, :product_image_path, :quantity, :unit_price_vnd, :subtotal_vnd)'
            );

            foreach ($products as $product) {
                $decreaseStock->execute([
                    'quantity' => $product['quantity'],
                    'id' => $product['id'],
                    'required_quantity' => $product['quantity'],
                ]);
                if ($decreaseStock->rowCount() !== 1) {
                    throw new DomainException(
                        sprintf('Tồn kho sản phẩm "%s" vừa thay đổi. Hãy kiểm tra lại giỏ hàng.', $product['name'])
                    );
                }
                if ($product['variantId'] !== null) {
                    $decreaseVariantStock->execute([
                        'quantity' => $product['quantity'],
                        'id' => $product['variantId'],
                        'product_id' => $product['id'],
                        'required_quantity' => $product['quantity'],
                    ]);
                    if ($decreaseVariantStock->rowCount() !== 1) {
                        throw new DomainException(
                            sprintf('Tồn kho biến thể của "%s" vừa thay đổi. Hãy kiểm tra lại giỏ hàng.', $product['name'])
                        );
                    }
                }
                InventoryMovement::record(
                    $this->connection,
                    $product['id'],
                    $product['variantId'],
                    $orderId,
                    $userId,
                    'order',
                    $product['stockBefore'],
                    $product['stockBefore'] - $product['quantity'],
                    'Đặt hàng ' . $orderNumber
                );

                $insertItem->execute([
                    'order_id' => $orderId,
                    'product_id' => $product['id'],
                    'product_variant_id' => $product['variantId'],
                    'product_sku' => $product['sku'],
                    'product_name' => $product['name'],
                    'product_image_path' => $product['imagePath'],
                    'quantity' => $product['quantity'],
                    'unit_price_vnd' => $product['price'],
                    'subtotal_vnd' => $product['subtotal'],
                ]);
            }

            if (is_array($coupon)) {
                $updateCoupon = $this->connection->prepare(
                    'UPDATE coupons SET used_count = used_count + 1 WHERE id = :id'
                );
                $updateCoupon->execute(['id' => (string) $coupon['id']]);
                $redemption = $this->connection->prepare(
                    'INSERT INTO coupon_redemptions (coupon_id, order_id, user_id, status)'
                    . ' VALUES (:coupon_id, :order_id, :user_id, :status)'
                );
                $redemption->execute([
                    'coupon_id' => (string) $coupon['id'],
                    'order_id' => $orderId,
                    'user_id' => $userId,
                    'status' => $paymentMethod === 'sepay' ? 'reserved' : 'used',
                ]);
            }

            if ($paymentMethod === 'sepay') {
                $transaction = $this->connection->prepare(
                    'INSERT INTO payment_transactions'
                    . ' (order_id, provider, transaction_ref, amount_vnd, status)'
                    . ' VALUES (:order_id, :provider, :reference, :amount, :status)'
                );
                $transaction->execute([
                    'order_id' => $orderId,
                    'provider' => 'SEPAY',
                    'reference' => $paymentReference,
                    'amount' => $total,
                    'status' => 'pending',
                ]);
            }

            $reduceCart = $this->connection->prepare(
                'UPDATE customer_cart_items SET quantity = quantity - :subtract_quantity'
                . ' WHERE user_id = :user_id AND cart_key = :cart_key AND quantity > :comparison_quantity'
            );
            $removeCartItem = $this->connection->prepare(
                'DELETE FROM customer_cart_items'
                . ' WHERE user_id = :user_id AND cart_key = :cart_key AND quantity <= :quantity'
            );
            foreach ($cartItems as $cartKey => $quantity) {
                $removeCartItem->execute([
                    'user_id' => $userId,
                    'cart_key' => (string) $cartKey,
                    'quantity' => $quantity,
                ]);
                $reduceCart->execute([
                    'subtract_quantity' => $quantity,
                    'user_id' => $userId,
                    'cart_key' => (string) $cartKey,
                    'comparison_quantity' => $quantity,
                ]);
            }

            $this->connection->commit();

            return $orderId;
        } catch (Throwable $exception) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }

    public function findAllForCustomer(string $userId, string $orderNumber = ''): array
    {
        $sql =
            'SELECT o.id, o.order_number, o.total_vnd, o.status, o.payment_status, o.created_at,'
            . ' (SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = o.id) AS item_count'
            . ' FROM orders o WHERE o.user_id = :user_id'
            . ($orderNumber !== '' ? ' AND o.order_number LIKE :order_number' : '')
            . ' ORDER BY o.created_at DESC, o.id DESC';
        $statement = $this->connection->prepare($sql);
        $statement->bindValue('user_id', $userId);
        if ($orderNumber !== '') {
            $statement->bindValue('order_number', '%' . $orderNumber . '%');
        }
        $statement->execute();

        return $statement->fetchAll();
    }

    public function findForCustomer(string $userId, string $orderId): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT o.id, o.order_number, o.recipient_name, o.phone, o.shipping_address, o.customer_note, o.subtotal_vnd,'
            . ' o.shipping_fee_vnd, o.discount_vnd, o.coupon_code, o.total_vnd, o.payment_method,'
            . ' o.payment_status, o.status, o.cancellation_reason, o.cancellation_rejection_reason, o.created_at,'
            . ' (SELECT pt.transaction_ref FROM payment_transactions pt'
            . ' WHERE pt.order_id = o.id AND pt.provider = \'SEPAY\''
            . ' ORDER BY pt.id DESC LIMIT 1) AS payment_reference,'
            . ' u.name AS customer_name, u.email AS customer_email'
            . ' FROM orders o INNER JOIN users u ON u.id = o.user_id'
            . ' WHERE o.id = :id AND o.user_id = :user_id LIMIT 1'
        );
        $statement->execute([
            'id' => $orderId,
            'user_id' => $userId,
        ]);
        $order = $statement->fetch();

        if (!is_array($order)) {
            return null;
        }

        $items = $this->connection->prepare(
            'SELECT product_sku, product_name, product_image_path, quantity, unit_price_vnd, subtotal_vnd'
            . ' FROM order_items WHERE order_id = :order_id ORDER BY id ASC'
        );
        $items->execute(['order_id' => $orderId]);
        $order['items'] = array_map(
            static function (array $item): array {
                $item['product_image_path'] = safe_product_image_path($item['product_image_path'] ?? null) ?? '';

                return $item;
            },
            $items->fetchAll()
        );
        $order['statusHistory'] = $this->findStatusHistory($orderId);

        return $order;
    }

    private function findStatusHistory(string $orderId): array
    {
        $statement = $this->connection->prepare(
            'SELECT h.status, h.created_at, u.name AS changed_by_name'
            . ' FROM order_status_history h'
            . ' LEFT JOIN users u ON u.id = h.changed_by_user_id'
            . ' WHERE h.order_id = :order_id'
            . ' ORDER BY h.created_at ASC, h.id ASC'
        );
        $statement->execute(['order_id' => $orderId]);

        return $statement->fetchAll();
    }

    private function parseCartKey(string $cartKey): ?array
    {
        if (preg_match('/\A([1-9][0-9]*)(?::v([1-9][0-9]*))?\z/', $cartKey, $matches) !== 1) {
            return null;
        }

        return [$matches[1], isset($matches[2]) ? $matches[2] : null];
    }
}
