<?php

declare(strict_types=1);

namespace App\Models\Admin;

use App\Models\CouponManager;
use App\Models\InventoryMovement;
use DomainException;
use PDO;
use Throwable;

final class AdminOrderManager
{
    private const STATUS_TRANSITIONS = [
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['shipping', 'cancelled'],
        'shipping' => ['delivered'],
        'delivered' => ['completed', 'returning'],
        'returning' => ['returned'],
        'completed' => [],
        'returned' => [],
        'cancelled' => [],
    ];

    private const ADMIN_STATUS_TRANSITIONS = [
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['shipping', 'cancelled'],
        'shipping' => ['delivered'],
        'delivered' => [],
        'returning' => [],
        'completed' => [],
        'returned' => [],
        'cancelled' => [],
    ];

    private const CUSTOMER_STATUS_TRANSITIONS = [
        'pending' => ['cancelled'],
        'delivered' => ['completed'],
    ];

    public function __construct(private readonly PDO $connection)
    {
    }

    public function dashboardStats(): array
    {
        $orderCount = (int) $this->connection->query('SELECT COUNT(*) FROM orders')->fetchColumn();

        return [
            'orderCount' => $orderCount,
            'pendingCount' => $this->pendingConfirmationCount(),
            'pendingReturnCount' => $this->pendingReturnCount(),
        ];
    }

    public function pendingConfirmationCount(): int
    {
        return (int) $this->connection->query(
            "SELECT COUNT(*) FROM orders WHERE status = 'pending'"
        )->fetchColumn();
    }

    public function pendingReturnCount(): int
    {
        return (int) $this->connection->query(
            "SELECT COUNT(*) FROM order_return_requests WHERE status = 'pending'"
        )->fetchColumn();
    }

    public function findAll(string $orderNumber = ''): array
    {
        $sql =
            'SELECT o.id, o.order_number, o.recipient_name, o.total_vnd, o.status, o.created_at,'
            . ' o.cancellation_reason, o.cancellation_rejection_reason, o.payment_method, o.payment_status, o.discount_vnd, u.name AS customer_name,'
            . ' (SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = o.id) AS item_count,'
            . " (SELECT COUNT(*) FROM order_return_requests r WHERE r.order_id = o.id AND r.status = 'pending')"
            . ' AS pending_return_count'
            . ' FROM orders o INNER JOIN users u ON u.id = o.user_id'
            . ($orderNumber !== '' ? ' WHERE o.order_number LIKE :order_number' : '')
            . ' ORDER BY o.created_at DESC, o.id DESC';
        $statement = $this->connection->prepare($sql);
        if ($orderNumber !== '') {
            $statement->bindValue('order_number', '%' . $orderNumber . '%');
        }
        $statement->execute();

        return $statement->fetchAll();
    }

    public function findActiveAdminEmails(): array
    {
        $statement = $this->connection->query(
            "SELECT email FROM users WHERE role = 'admin' AND is_active = 1 ORDER BY id ASC"
        );

        return array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    public function findById(string $id): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT o.id, o.order_number, o.recipient_name, o.phone, o.shipping_address, o.customer_note,'
            .             ' o.subtotal_vnd, o.shipping_fee_vnd, o.discount_vnd, o.coupon_code, o.total_vnd,'
            . ' o.payment_method, o.payment_status, o.status, o.cancellation_reason, o.cancellation_rejection_reason, o.created_at,'
            . ' u.name AS customer_name, u.email AS customer_email'
            . ' FROM orders o INNER JOIN users u ON u.id = o.user_id'
            . ' WHERE o.id = :id LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $order = $statement->fetch();

        if (!is_array($order)) {
            return null;
        }

        $items = $this->connection->prepare(
            'SELECT product_sku, product_name, product_image_path, quantity, unit_price_vnd, subtotal_vnd'
            . ' FROM order_items WHERE order_id = :order_id ORDER BY id ASC'
        );
        $items->execute(['order_id' => $id]);
        $order['items'] = array_map(
            static function (array $item): array {
                $item['product_image_path'] = safe_product_image_path($item['product_image_path'] ?? null) ?? '';

                return $item;
            },
            $items->fetchAll()
        );
        $history = $this->connection->prepare(
            'SELECT h.status, h.created_at, u.name AS changed_by_name'
            . ' FROM order_status_history h'
            . ' LEFT JOIN users u ON u.id = h.changed_by_user_id'
            . ' WHERE h.order_id = :order_id'
            . ' ORDER BY h.created_at ASC, h.id ASC'
        );
        $history->execute(['order_id' => $id]);
        $order['statusHistory'] = $history->fetchAll();
        $refund = $this->connection->prepare(
            'SELECT r.amount_vnd, r.status, r.note, r.processed_at, u.name AS processed_by_name'
            . ' FROM payment_refunds r LEFT JOIN users u ON u.id = r.processed_by_user_id'
            . ' WHERE r.order_id = :order_id LIMIT 1'
        );
        $refund->execute(['order_id' => $id]);
        $order['refund'] = $refund->fetch() ?: null;
        $order['returnRequest'] = $this->findLatestReturnRequest($id);

        return $order;
    }

    public function findLatestReturnRequest(string $orderId): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT r.id, r.order_id, r.reason, r.image_path, r.status, r.rejection_reason,'
            . ' r.created_at, r.reviewed_at, r.received_at, r.received_note,'
            . ' requester.name AS requested_by_name, reviewer.name AS reviewed_by_name,'
            . ' receiver.name AS received_by_name'
            . ' FROM order_return_requests r'
            . ' LEFT JOIN users requester ON requester.id = r.requested_by_user_id'
            . ' LEFT JOIN users reviewer ON reviewer.id = r.reviewed_by_user_id'
            . ' LEFT JOIN users receiver ON receiver.id = r.received_by_user_id'
            . ' WHERE r.order_id = :order_id ORDER BY r.id DESC LIMIT 1'
        );
        $statement->execute(['order_id' => $orderId]);
        $request = $statement->fetch();
        if (!is_array($request)) {
            return null;
        }
        $request['image_path'] = safe_return_image_path($request['image_path'] ?? null) ?? '';

        return $request;
    }

    public function allowedAdminTransitions(string $status): array
    {
        return self::ADMIN_STATUS_TRANSITIONS[$status] ?? [];
    }

    public function allowedCustomerTransitions(string $status): array
    {
        return self::CUSTOMER_STATUS_TRANSITIONS[$status] ?? [];
    }

    public function cancelForCustomer(string $orderId, string $customerUserId, string $reason): bool
    {
        if (mb_strlen(trim($reason)) < 3 || mb_strlen(trim($reason)) > 500) {
            throw new DomainException('Lý do hủy đơn cần có từ 3 đến 500 ký tự.');
        }

        $this->connection->beginTransaction();

        try {
            $statement = $this->connection->prepare(
                'SELECT status, payment_status, user_id, cancellation_reason FROM orders'
                . ' WHERE id = :id' . $this->lockClause()
            );
            $statement->execute(['id' => $orderId]);
            $order = $statement->fetch();

            if (!is_array($order) || (string) $order['user_id'] !== $customerUserId) {
                throw new DomainException('Không tìm thấy đơn hàng.');
            }
            $status = (string) $order['status'];
            if (!in_array($status, ['pending', 'confirmed'], true)) {
                throw new DomainException('Đơn hàng đã ở trạng thái không thể hủy.');
            }
            if ((string) $order['payment_status'] === 'paid') {
                throw new DomainException('Đơn đã thanh toán; cần liên hệ quản trị để xử lý hoàn tiền.');
            }
            if (is_string($order['cancellation_reason'] ?? null)
                && trim($order['cancellation_reason']) !== '') {
                throw new DomainException('Yêu cầu hủy đơn đang chờ quản trị xác nhận.');
            }

            if ($status === 'pending') {
                $this->restoreOrderStock($orderId, $customerUserId, 'cancellation', 'Khách hủy đơn');
                $this->setOrderStatus($orderId, 'cancelled', $customerUserId, trim($reason));
            } else {
                $update = $this->connection->prepare(
                    'UPDATE orders SET cancellation_reason = :reason, cancellation_rejection_reason = NULL WHERE id = :id'
                );
                $update->execute(['reason' => trim($reason), 'id' => $orderId]);
            }
            $this->connection->commit();

            return true;
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
    }

    public function rejectCustomerCancellation(string $orderId, string $rejectionReason): bool
    {
        if (mb_strlen(trim($rejectionReason)) < 3 || mb_strlen(trim($rejectionReason)) > 500) {
            throw new DomainException('Lý do từ chối hủy đơn cần có từ 3 đến 500 ký tự.');
        }

        $this->connection->beginTransaction();

        try {
            $statement = $this->connection->prepare(
                'SELECT status, cancellation_reason FROM orders WHERE id = :id' . $this->lockClause()
            );
            $statement->execute(['id' => $orderId]);
            $order = $statement->fetch();

            if (!is_array($order) || !in_array((string) $order['status'], ['pending', 'confirmed'], true)
                || !is_string($order['cancellation_reason'] ?? null)
                || trim($order['cancellation_reason']) === '') {
                throw new DomainException('Không có yêu cầu hủy đơn đang chờ duyệt.');
            }

            $update = $this->connection->prepare(
                'UPDATE orders SET cancellation_reason = NULL, cancellation_rejection_reason = :reason WHERE id = :id'
            );
            $update->execute(['reason' => trim($rejectionReason), 'id' => $orderId]);
            $this->connection->commit();

            return true;
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
    }

    public function customerConfirmReceipt(string $orderId, string $customerUserId): bool
    {
        return $this->updateStatus($orderId, 'completed', $customerUserId, $customerUserId);
    }

    public function autoCompleteDeliveredOrders(): int
    {
        $statement = $this->connection->query(
            "SELECT o.id FROM orders o"
            . " INNER JOIN order_status_history h ON h.order_id = o.id"
            . " WHERE o.status = 'delivered' AND NOT EXISTS ("
            . " SELECT 1 FROM order_return_requests r WHERE r.order_id = o.id AND r.status = 'pending'"
            . ' )'
            . ' GROUP BY o.id'
            . ' HAVING MAX(h.id) = MAX(CASE'
            . " WHEN h.status = 'delivered' AND h.created_at <= DATE_SUB(NOW(), INTERVAL 1 DAY)"
            . ' THEN h.id ELSE 0 END)'
            . ' ORDER BY o.id ASC LIMIT 100'
        );
        $orderIds = $statement->fetchAll(PDO::FETCH_COLUMN);
        $completedCount = 0;

        foreach ($orderIds as $orderId) {
            if ($this->autoCompleteDeliveredOrder((string) $orderId)) {
                $completedCount++;
            }
        }

        return $completedCount;
    }

    public function createReturnRequest(
        string $orderId,
        string $customerUserId,
        string $reason,
        string $imagePath
    ): bool {
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw new DomainException('Lý do đổi/trả hàng cần có từ 3 đến 500 ký tự.');
        }
        if (safe_return_image_path($imagePath) === null) {
            throw new DomainException('Ảnh minh chứng không hợp lệ.');
        }

        $this->connection->beginTransaction();
        try {
            $lockClause = $this->lockClause();
            $orderStatement = $this->connection->prepare(
                'SELECT status, user_id FROM orders WHERE id = :id' . $lockClause
            );
            $orderStatement->execute(['id' => $orderId]);
            $order = $orderStatement->fetch();
            if (!is_array($order) || (string) $order['user_id'] !== $customerUserId) {
                throw new DomainException('Không tìm thấy đơn hàng.');
            }
            if ($order['status'] !== 'delivered') {
                throw new DomainException('Chỉ có thể gửi yêu cầu đổi/trả khi đơn đã giao thành công.');
            }

            $pendingStatement = $this->connection->prepare(
                "SELECT id FROM order_return_requests WHERE order_id = :order_id AND status = 'pending'"
                . ' LIMIT 1' . $lockClause
            );
            $pendingStatement->execute(['order_id' => $orderId]);
            if ($pendingStatement->fetchColumn() !== false) {
                throw new DomainException('Đơn hàng đã có yêu cầu đổi/trả đang chờ quản trị duyệt.');
            }

            $insert = $this->connection->prepare(
                'INSERT INTO order_return_requests'
                . ' (order_id, requested_by_user_id, reason, image_path, status)'
                . " VALUES (:order_id, :user_id, :reason, :image_path, 'pending')"
            );
            $insert->execute([
                'order_id' => $orderId,
                'user_id' => $customerUserId,
                'reason' => $reason,
                'image_path' => $imagePath,
            ]);
            $this->connection->commit();

            return true;
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
    }

    public function approveReturnRequest(string $orderId, string $adminUserId): bool
    {
        $this->connection->beginTransaction();
        try {
            $lockClause = $this->lockClause();
            $orderStatement = $this->connection->prepare(
                'SELECT status FROM orders WHERE id = :id' . $lockClause
            );
            $orderStatement->execute(['id' => $orderId]);
            $order = $orderStatement->fetch();
            if (!is_array($order)) {
                throw new DomainException('Không tìm thấy đơn hàng.');
            }
            if ($order['status'] !== 'delivered') {
                throw new DomainException('Chỉ có thể duyệt yêu cầu khi đơn đang ở trạng thái đã giao.');
            }

            $requestStatement = $this->connection->prepare(
                'SELECT id, status FROM order_return_requests WHERE order_id = :order_id'
                . ' ORDER BY id DESC LIMIT 1' . $lockClause
            );
            $requestStatement->execute(['order_id' => $orderId]);
            $request = $requestStatement->fetch();
            if (!is_array($request) || $request['status'] !== 'pending') {
                throw new DomainException('Không tìm thấy yêu cầu đổi/trả đang chờ duyệt.');
            }

            $updateRequest = $this->connection->prepare(
                "UPDATE order_return_requests SET status = 'approved', reviewed_by_user_id = :user_id,"
                . ' reviewed_at = NOW() WHERE id = :id'
            );
            $updateRequest->execute(['user_id' => $adminUserId, 'id' => (string) $request['id']]);
            $this->setOrderStatus($orderId, 'returning', $adminUserId);
            $this->connection->commit();

            return true;
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
    }

    public function rejectReturnRequest(string $orderId, string $adminUserId, string $reason): bool
    {
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw new DomainException('Lý do từ chối cần có từ 3 đến 500 ký tự.');
        }

        $this->connection->beginTransaction();
        try {
            $lockClause = $this->lockClause();
            $requestStatement = $this->connection->prepare(
                'SELECT id, status FROM order_return_requests WHERE order_id = :order_id'
                . ' ORDER BY id DESC LIMIT 1' . $lockClause
            );
            $requestStatement->execute(['order_id' => $orderId]);
            $request = $requestStatement->fetch();
            if (!is_array($request) || $request['status'] !== 'pending') {
                throw new DomainException('Không tìm thấy yêu cầu đổi/trả đang chờ duyệt.');
            }

            $update = $this->connection->prepare(
                "UPDATE order_return_requests SET status = 'rejected', rejection_reason = :reason,"
                . ' reviewed_by_user_id = :user_id, reviewed_at = NOW() WHERE id = :id'
            );
            $update->execute([
                'reason' => $reason,
                'user_id' => $adminUserId,
                'id' => (string) $request['id'],
            ]);
            $this->connection->commit();

            return true;
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
    }

    public function confirmReturnReceived(string $orderId, string $adminUserId, string $note): bool
    {
        if (mb_strlen($note) > 500) {
            throw new DomainException('Ghi chú nhận hàng trả không được vượt quá 500 ký tự.');
        }

        $this->connection->beginTransaction();
        try {
            $lockClause = $this->lockClause();
            $orderStatement = $this->connection->prepare(
                'SELECT status FROM orders WHERE id = :id' . $lockClause
            );
            $orderStatement->execute(['id' => $orderId]);
            $order = $orderStatement->fetch();
            if (!is_array($order)) {
                throw new DomainException('Không tìm thấy đơn hàng.');
            }
            if ($order['status'] !== 'returning') {
                throw new DomainException('Đơn hàng không ở trạng thái đang trả hàng.');
            }

            $requestStatement = $this->connection->prepare(
                'SELECT id, status FROM order_return_requests WHERE order_id = :order_id'
                . ' ORDER BY id DESC LIMIT 1' . $lockClause
            );
            $requestStatement->execute(['order_id' => $orderId]);
            $request = $requestStatement->fetch();
            if (!is_array($request) || $request['status'] !== 'approved') {
                throw new DomainException('Yêu cầu đổi/trả chưa được quản trị duyệt.');
            }

            $this->restoreOrderStock($orderId, $adminUserId, 'return', 'Khách trả hàng');
            $updateRequest = $this->connection->prepare(
                "UPDATE order_return_requests SET status = 'received', received_by_user_id = :user_id,"
                . ' received_at = NOW(), received_note = :note WHERE id = :id'
            );
            $updateRequest->execute([
                'user_id' => $adminUserId,
                'note' => $note,
                'id' => (string) $request['id'],
            ]);
            $this->setOrderStatus($orderId, 'returned', $adminUserId);
            $this->connection->commit();

            return true;
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
    }

    public function recordCodPayment(string $orderId): void
    {
        $this->connection->beginTransaction();
        try {
            $statement = $this->connection->prepare(
                'SELECT payment_method, payment_status, status FROM orders WHERE id = :id' . $this->lockClause()
            );
            $statement->execute(['id' => $orderId]);
            $order = $statement->fetch();
            if (!is_array($order)) {
                throw new DomainException('Không tìm thấy đơn hàng.');
            }
            if ($order['payment_method'] !== 'cod' || $order['payment_status'] !== 'unpaid'
                || !in_array($order['status'], ['shipping', 'delivered', 'completed'], true)) {
                throw new DomainException('Chỉ ghi nhận COD đã thu khi đơn đang giao, đã giao hoặc đã hoàn thành.');
            }

            $update = $this->connection->prepare(
                'UPDATE orders SET payment_status = :payment_status WHERE id = :id'
            );
            $update->execute(['payment_status' => 'paid', 'id' => $orderId]);
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
    }

    public function recordRefundComplete(string $orderId, string $adminUserId, string $note): void
    {
        if (mb_strlen($note) < 3 || mb_strlen($note) > 500) {
            throw new DomainException('Ghi chú hoàn tiền cần có từ 3 đến 500 ký tự.');
        }

        $this->connection->beginTransaction();
        try {
            $statement = $this->connection->prepare(
                'SELECT total_vnd, status, payment_status FROM orders WHERE id = :id' . $this->lockClause()
            );
            $statement->execute(['id' => $orderId]);
            $order = $statement->fetch();
            if (!is_array($order) || $order['payment_status'] !== 'paid'
                || !in_array($order['status'], ['completed', 'returned', 'cancelled'], true)) {
                throw new DomainException('Chỉ có thể ghi nhận hoàn tiền cho đơn đã thanh toán ở trạng thái hoàn thành, đã trả hàng hoặc đã hủy.');
            }

            $refund = $this->connection->prepare(
                'INSERT INTO payment_refunds'
                . ' (order_id, amount_vnd, status, note, processed_by_user_id, processed_at)'
                . ' VALUES (:order_id, :amount, :status, :note, :user_id, NOW())'
            );
            $refund->execute([
                'order_id' => $orderId,
                'amount' => (int) $order['total_vnd'],
                'status' => 'completed',
                'note' => $note,
                'user_id' => $adminUserId,
            ]);
            $transaction = $this->connection->prepare(
                'UPDATE payment_transactions SET status = :status WHERE order_id = :order_id AND status = :paid'
            );
            $transaction->execute([
                'status' => 'refunded',
                'order_id' => $orderId,
                'paid' => 'paid',
            ]);
            $update = $this->connection->prepare(
                'UPDATE orders SET payment_status = :status WHERE id = :id'
            );
            $update->execute(['status' => 'refunded', 'id' => $orderId]);
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
    }

    public function updateStatus(
        string $orderId,
        string $nextStatus,
        string $changedByUserId,
        ?string $customerUserId = null,
        ?string $cancellationReason = null
    ): bool {
        if (!in_array($nextStatus, array_keys(self::STATUS_TRANSITIONS), true)) {
            throw new DomainException('Trạng thái đơn hàng không hợp lệ.');
        }
        if ($customerUserId === null && $nextStatus === 'completed') {
            throw new DomainException('Chỉ khách hàng xác nhận nhận hàng mới được hoàn tất đơn.');
        }
        if ($customerUserId !== null && $nextStatus === 'cancelled'
            && (mb_strlen(trim((string) $cancellationReason)) < 3
                || mb_strlen(trim((string) $cancellationReason)) > 500)) {
            throw new DomainException('Lý do hủy đơn cần có từ 3 đến 500 ký tự.');
        }

        $this->connection->beginTransaction();

        try {
            $currentStatement = $this->connection->prepare(
                'SELECT status, payment_method, payment_status, user_id FROM orders WHERE id = :id'
                . $this->lockClause()
            );
            $currentStatement->execute(['id' => $orderId]);
            $currentOrder = $currentStatement->fetch();

            if (!is_array($currentOrder)) {
                throw new DomainException('Không tìm thấy đơn hàng.');
            }
            if ($customerUserId !== null && (string) $currentOrder['user_id'] !== $customerUserId) {
                throw new DomainException('Không tìm thấy đơn hàng.');
            }
            $currentStatus = (string) $currentOrder['status'];
            $currentPaymentMethod = (string) $currentOrder['payment_method'];
            $currentPaymentStatus = (string) $currentOrder['payment_status'];

            if ($nextStatus === 'completed' && $customerUserId !== null) {
                $pendingReturnStatement = $this->connection->prepare(
                    "SELECT id FROM order_return_requests WHERE order_id = :order_id AND status = 'pending'"
                    . ' LIMIT 1' . $this->lockClause()
                );
                $pendingReturnStatement->execute(['order_id' => $orderId]);
                if ($pendingReturnStatement->fetchColumn() !== false) {
                    throw new DomainException('Yêu cầu đổi/trả đang chờ duyệt; vui lòng đợi quản trị phản hồi.');
                }
            }

            if ($currentStatus === $nextStatus) {
                $this->connection->commit();
                return false;
            }

            $transitions = $customerUserId !== null
                ? self::CUSTOMER_STATUS_TRANSITIONS[$currentStatus] ?? []
                : self::ADMIN_STATUS_TRANSITIONS[$currentStatus] ?? [];
            if (!in_array($nextStatus, $transitions, true)) {
                throw new DomainException('Không thể chuyển đơn hàng sang trạng thái đã chọn.');
            }
            if ($nextStatus === 'cancelled' && $currentPaymentStatus === 'paid') {
                throw new DomainException('Đơn đã thanh toán; cần hoàn tiền trước khi hủy đơn.');
            }
            if ($nextStatus !== 'cancelled' && in_array($currentPaymentMethod, ['sepay', 'legacy_online'], true)
                && $currentPaymentStatus !== 'paid') {
                throw new DomainException('Chỉ xác nhận đơn thanh toán trực tuyến sau khi đã nhận xác nhận thanh toán.');
            }
            if ($nextStatus !== 'cancelled' && $currentPaymentStatus === 'refunded') {
                throw new DomainException('Không thể tiếp tục xử lý đơn đã hoàn tiền.');
            }

            if ($nextStatus === 'cancelled') {
                $this->restoreOrderStock($orderId, $changedByUserId, 'cancellation', 'Hủy đơn hàng');
            }

            $this->setOrderStatus($orderId, $nextStatus, $changedByUserId, $cancellationReason);
            $this->connection->commit();

            return true;
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
    }

    private function autoCompleteDeliveredOrder(string $orderId): bool
    {
        $this->connection->beginTransaction();

        try {
            $lockClause = $this->lockClause();
            $orderStatement = $this->connection->prepare(
                'SELECT status, payment_method, payment_status FROM orders WHERE id = :id' . $lockClause
            );
            $orderStatement->execute(['id' => $orderId]);
            $order = $orderStatement->fetch();
            if (!\is_array($order) || $order['status'] !== 'delivered'
                || $order['payment_status'] === 'refunded'
                || (\in_array($order['payment_method'], ['sepay', 'legacy_online'], true)
                    && $order['payment_status'] !== 'paid')) {
                $this->connection->commit();
                return false;
            }

            $historyStatement = $this->connection->prepare(
                'SELECT status, created_at <= DATE_SUB(NOW(), INTERVAL 1 DAY) AS is_due'
                . ' FROM order_status_history WHERE order_id = :order_id'
                . ' ORDER BY id DESC LIMIT 1' . $lockClause
            );
            $historyStatement->execute(['order_id' => $orderId]);
            $latestHistory = $historyStatement->fetch();
            if (!\is_array($latestHistory) || $latestHistory['status'] !== 'delivered'
                || (int) $latestHistory['is_due'] !== 1) {
                $this->connection->commit();
                return false;
            }

            $returnStatement = $this->connection->prepare(
                "SELECT id FROM order_return_requests WHERE order_id = :order_id AND status = 'pending'"
                . ' LIMIT 1' . $lockClause
            );
            $returnStatement->execute(['order_id' => $orderId]);
            if ($returnStatement->fetchColumn() !== false) {
                $this->connection->commit();
                return false;
            }

            $this->setOrderStatus($orderId, 'completed', null);
            $this->connection->commit();

            return true;
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
    }

    private function setOrderStatus(
        string $orderId,
        string $nextStatus,
        ?string $changedByUserId,
        ?string $cancellationReason = null
    ): void
    {
        $update = $this->connection->prepare(
            'UPDATE orders SET status = :status,'
            . ' cancellation_reason = CASE WHEN :cancellation_reason_status = \'cancelled\''
            . ' THEN :cancellation_reason ELSE cancellation_reason END,'
            . " completed_at = CASE WHEN :completed_status = 'completed' THEN NOW() ELSE completed_at END,"
            . ' payment_status = CASE'
            . " WHEN :cancel_status = 'cancelled' AND payment_status IN ('unpaid', 'pending')"
            . " THEN 'cancelled' ELSE payment_status END WHERE id = :id"
        );
        $update->execute([
            'status' => $nextStatus,
            'cancellation_reason_status' => $nextStatus,
            'cancellation_reason' => $cancellationReason,
            'completed_status' => $nextStatus,
            'cancel_status' => $nextStatus,
            'id' => $orderId,
        ]);
        $history = $this->connection->prepare(
            'INSERT INTO order_status_history (order_id, status, changed_by_user_id)'
            . ' VALUES (:order_id, :status, :changed_by_user_id)'
        );
        $history->execute([
            'order_id' => $orderId,
            'status' => $nextStatus,
            'changed_by_user_id' => $changedByUserId,
        ]);
    }

    private function restoreOrderStock(
        string $orderId,
        string $changedByUserId,
        string $movementType,
        string $reason
    ): void {
        $lockClause = $this->lockClause();
        $items = $this->connection->prepare(
            'SELECT product_id, product_variant_id, quantity FROM order_items WHERE order_id = :order_id'
        );
        $items->execute(['order_id' => $orderId]);
        $restoreStock = $this->connection->prepare(
            'UPDATE products SET stock_quantity = stock_quantity + :quantity WHERE id = :id'
        );
        $restoreVariantStock = $this->connection->prepare(
            'UPDATE product_variants SET stock_quantity = stock_quantity + :quantity'
            . ' WHERE id = :id AND product_id = :product_id'
        );
        $lockProductStock = $this->connection->prepare(
            'SELECT stock_quantity FROM products WHERE id = :id' . $lockClause
        );
        $lockVariantStock = $this->connection->prepare(
            'SELECT stock_quantity FROM product_variants'
            . ' WHERE id = :id AND product_id = :product_id' . $lockClause
        );

        foreach ($items->fetchAll() as $item) {
            $productId = (string) $item['product_id'];
            $quantity = (int) $item['quantity'];
            $lockProductStock->execute(['id' => $productId]);
            $productStock = $lockProductStock->fetchColumn();
            if ($productStock === false || (int) $productStock + $quantity > 1000000000) {
                throw new DomainException('Không thể hoàn lại tồn kho cho đơn hàng này.');
            }
            $restoreStock->execute([
                'quantity' => $quantity,
                'id' => $productId,
            ]);
            if ($restoreStock->rowCount() !== 1) {
                throw new DomainException('Không thể hoàn lại tồn kho cho đơn hàng này.');
            }
            $variantId = null;
            $before = (int) $productStock;
            if ($item['product_variant_id'] !== null) {
                $variantId = (string) $item['product_variant_id'];
                $lockVariantStock->execute(['id' => $variantId, 'product_id' => $productId]);
                $variantStock = $lockVariantStock->fetchColumn();
                if ($variantStock === false) {
                    $variantId = null;
                } else {
                    if ((int) $variantStock + $quantity > 1000000000) {
                        throw new DomainException('Không thể hoàn lại tồn kho biến thể cho đơn hàng này.');
                    }
                    $before = (int) $variantStock;
                }
            }
            if ($variantId !== null) {
                $restoreVariantStock->execute([
                    'quantity' => $quantity,
                    'id' => $variantId,
                    'product_id' => $productId,
                ]);
                if ($restoreVariantStock->rowCount() !== 1) {
                    throw new DomainException('Không thể hoàn lại tồn kho biến thể cho đơn hàng này.');
                }
            }
            InventoryMovement::record(
                $this->connection,
                $productId,
                $variantId,
                $orderId,
                $changedByUserId,
                $movementType,
                $before,
                $before + $quantity,
                $reason
            );
        }
        CouponManager::releaseForOrder($this->connection, $orderId);
    }

    private function lockClause(): string
    {
        return $this->connection->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? ' FOR UPDATE'
            : '';
    }

    private function rollBack(): void
    {
        if ($this->connection->inTransaction()) {
            $this->connection->rollBack();
        }
    }
}
