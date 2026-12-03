<?php

declare(strict_types=1);

namespace App\Models;

use DomainException;
use PDO;

final class CouponManager
{
    public function __construct(private readonly PDO $connection)
    {
    }

    public function quote(string $code, int $subtotal, int $shippingFee = 0): array
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return ['discount' => 0, 'error' => null];
        }

        $statement = $this->connection->prepare(
            'SELECT id, code, discount_type, discount_value, min_order_vnd, max_uses, used_count'
            . ' FROM coupons WHERE code = :code AND is_active = 1'
            . ' AND starts_at <= NOW() AND ends_at >= NOW() LIMIT 1'
        );
        $statement->execute(['code' => $code]);
        $coupon = $statement->fetch();
        if (!is_array($coupon)) {
            return ['discount' => 0, 'error' => 'Mã giảm giá không tồn tại, đã hết hạn hoặc đang tạm ngưng.'];
        }
        if ($subtotal < (int) $coupon['min_order_vnd']) {
            return ['discount' => 0, 'error' => 'Đơn hàng chưa đạt giá trị tối thiểu của mã giảm giá.'];
        }
        $maxUses = min(5, max(0, (int) ($coupon['max_uses'] ?? 5)));
        if ((int) $coupon['used_count'] >= $maxUses) {
            return ['discount' => 0, 'error' => 'Mã giảm giá đã hết lượt sử dụng.'];
        }
        if ($coupon['discount_type'] === 'shipping_fixed' && $shippingFee < 1) {
            return ['discount' => 0, 'error' => 'Đơn hàng hiện không có phí vận chuyển để áp dụng mã này.'];
        }

        return [
            'discount' => $this->discountFor($coupon, $subtotal, $shippingFee),
            'error' => null,
            'coupon' => $coupon,
        ];
    }

    public function findAll(): array
    {
        return $this->connection->query(
            'SELECT id, code, discount_type, discount_value, starts_at, ends_at, min_order_vnd,'
            . ' max_uses, used_count, allow_stackable, is_active FROM coupons'
            . ' ORDER BY created_at DESC, id DESC'
        )->fetchAll();
    }

    public function availableOffers(int $shippingFee = 0): array
    {
        $coupons = $this->connection->query(
            'SELECT code, discount_type, discount_value, min_order_vnd, max_uses, used_count, ends_at'
            . ' FROM coupons WHERE is_active = 1 AND starts_at <= NOW() AND ends_at >= NOW()'
            . ' ORDER BY ends_at ASC, id ASC'
        )->fetchAll();

        return array_values(array_filter(
            $coupons,
            static function (array $coupon) use ($shippingFee): bool {
                $maxUses = min(5, max(0, (int) ($coupon['max_uses'] ?? 5)));

                return (int) $coupon['used_count'] < $maxUses
                    && ($coupon['discount_type'] !== 'shipping_fixed' || $shippingFee > 0);
            }
        ));
    }

    public function findById(string $id): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT id, code, discount_type, discount_value, starts_at, ends_at, min_order_vnd,'
            . ' max_uses, used_count, allow_stackable, is_active FROM coupons WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $coupon = $statement->fetch();

        return is_array($coupon) ? $coupon : null;
    }

    public function save(?string $id, array $coupon): void
    {
        $maxUses = $coupon['max_uses'] ?? null;
        if (!is_int($maxUses) || $maxUses < 1 || $maxUses > 5) {
            throw new DomainException('Mỗi mã giảm giá phải giới hạn từ 1 đến 5 lượt dùng.');
        }

        if ($id === null) {
            $statement = $this->connection->prepare(
                'INSERT INTO coupons (code, discount_type, discount_value, starts_at, ends_at,'
                . ' min_order_vnd, max_uses, allow_stackable, is_active)'
                . ' VALUES (:code, :type, :value, :starts, :ends, :minimum, :max_uses, :stackable, :active)'
            );
        } else {
            $statement = $this->connection->prepare(
                'UPDATE coupons SET code = :code, discount_type = :type, discount_value = :value,'
                . ' starts_at = :starts, ends_at = :ends, min_order_vnd = :minimum,'
                . ' max_uses = :max_uses, allow_stackable = :stackable, is_active = :active'
                . ' WHERE id = :id'
            );
        }
        $statement->execute([
            'code' => $coupon['code'],
            'type' => $coupon['type'],
            'value' => $coupon['value'],
            'starts' => $coupon['starts'],
            'ends' => $coupon['ends'],
            'minimum' => $coupon['minimum'],
            'max_uses' => $coupon['max_uses'],
            'stackable' => $coupon['stackable'] ? 1 : 0,
            'active' => $coupon['active'] ? 1 : 0,
        ] + ($id === null ? [] : ['id' => $id]));
    }

    public function setActive(string $id, bool $isActive): bool
    {
        $statement = $this->connection->prepare(
            'UPDATE coupons SET is_active = :active WHERE id = :id'
        );
        $statement->execute(['active' => $isActive ? 1 : 0, 'id' => $id]);

        return $statement->rowCount() === 1;
    }

    public static function releaseForOrder(PDO $connection, string $orderId): void
    {
        $lockClause = $connection->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? ' FOR UPDATE'
            : '';
        $statement = $connection->prepare(
            'SELECT coupon_id, status FROM coupon_redemptions WHERE order_id = :order_id' . $lockClause
        );
        $statement->execute(['order_id' => $orderId]);
        $redemption = $statement->fetch();
        if (!is_array($redemption) || $redemption['status'] === 'released') {
            return;
        }

        $decrement = $connection->prepare(
            'UPDATE coupons SET used_count = IF(used_count > 0, used_count - 1, 0) WHERE id = :id'
        );
        $decrement->execute(['id' => (string) $redemption['coupon_id']]);
        $release = $connection->prepare(
            'UPDATE coupon_redemptions SET status = :status WHERE order_id = :order_id'
        );
        $release->execute(['status' => 'released', 'order_id' => $orderId]);
    }

    public static function discountFor(array $coupon, int $subtotal, int $shippingFee = 0): int
    {
        $value = (int) $coupon['discount_value'];
        if ($value < 1) {
            return 0;
        }
        if ($coupon['discount_type'] === 'shipping_fixed') {
            return min(max(0, $shippingFee), $value);
        }
        if ($subtotal < 1) {
            return 0;
        }
        if ($coupon['discount_type'] === 'fixed') {
            return min($subtotal, $value);
        }
        if ($coupon['discount_type'] !== 'percent') {
            throw new DomainException('Kiểu mã giảm giá không hợp lệ.');
        }
        $discount = $value > intdiv(PHP_INT_MAX, $subtotal)
            ? PHP_INT_MAX
            : intdiv($subtotal * $value, 100);

        return min($subtotal, $discount);
    }
}
