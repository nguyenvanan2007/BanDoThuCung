<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Admin\AdminOrderManager;
use App\Models\Order;
use App\Models\User;
use App\Services\Notification\OrderNotificationMailer;
use DomainException;

final class OrderController extends Controller
{
    public function index(): void
    {
        if (!$this->requireCustomer()) {
            return;
        }

        $orderNumber = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
        $orders = (new Order(Database::connection()))
            ->findAllForCustomer((string) $_SESSION['user']['id'], $orderNumber);

        $this->render('orders/index', [
            'title' => 'Đơn hàng của tôi | TPet',
            'orders' => $orders,
            'orderNumber' => $orderNumber,
        ]);
    }

    public function show(string $orderId): void
    {
        if (!$this->requireCustomer()) {
            return;
        }

        $userId = (string) $_SESSION['user']['id'];
        $orderModel = new Order(Database::connection());
        $order = $orderModel->findForCustomer($userId, $orderId);

        if ($order === null) {
            (new NotFoundController())->show();
            return;
        }

        $returnRequest = (new AdminOrderManager(Database::connection()))
            ->findLatestReturnRequest($orderId);

        $this->render('orders/show', [
            'title' => 'Chi tiết đơn hàng ' . $order['order_number'] . ' | TPet',
            'order' => $order,
            'canCancel' => in_array($order['status'], ['pending', 'confirmed'], true)
                && $order['payment_status'] !== 'paid'
                && (!is_string($order['cancellation_reason'] ?? null)
                    || trim($order['cancellation_reason']) === ''),
            'cancellationPending' => in_array($order['status'], ['pending', 'confirmed'], true)
                && is_string($order['cancellation_reason'] ?? null)
                && trim($order['cancellation_reason']) !== '',
            'canConfirmReceipt' => $order['status'] === 'delivered'
                && ($returnRequest === null || $returnRequest['status'] !== 'pending'),
            'canRequestReturn' => $order['status'] === 'delivered'
                && ($returnRequest === null || $returnRequest['status'] !== 'pending'),
            'returnRequest' => $returnRequest,
        ]);
    }

    public function cancel(string $orderId): void
    {
        if (!$this->requireCustomer()) {
            return;
        }
        if (!valid_csrf_token($_POST['_csrf_token'] ?? null)) {
            http_response_code(403);
            $this->render('cart/error', [
                'title' => 'Yêu cầu không hợp lệ | TPet',
                'message' => 'Phiên gửi biểu mẫu không hợp lệ. Hãy tải lại trang và thử lại.',
            ]);
            return;
        }
        if (($_POST['confirm_cancel'] ?? null) !== '1') {
            $this->flashError('Vui lòng xác nhận trước khi hủy đơn hàng.');
            $this->redirect('/orders/' . rawurlencode($orderId));
        }
        $reason = isset($_POST['reason']) && is_string($_POST['reason'])
            ? trim($_POST['reason'])
            : '';
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            $this->flashError('Lý do hủy đơn cần có từ 3 đến 500 ký tự.');
            $this->redirect('/orders/' . rawurlencode($orderId));
        }

        $userId = (string) $_SESSION['user']['id'];
        $orderModel = new Order(Database::connection());
        $order = $orderModel->findForCustomer($userId, $orderId);
        if ($order === null) {
            (new NotFoundController())->show();
            return;
        }

        $manager = new AdminOrderManager(Database::connection());
        try {
            $changed = $manager->cancelForCustomer($orderId, $userId, $reason);
        } catch (DomainException $exception) {
            $this->flashError($exception->getMessage());
            $this->redirect('/orders/' . rawurlencode($orderId));
        }

        if (!$changed) {
            $this->flashSuccess('Đơn hàng đã được hủy trước đó.');
            $this->redirect('/orders/' . rawurlencode($orderId));
        }

        $updatedOrder = $orderModel->findForCustomer($userId, $orderId);
        if ($updatedOrder !== null) {
            $mailer = new OrderNotificationMailer();
            OrderNotificationMailer::attempt(
                static fn () => $mailer->sendStatusUpdate($updatedOrder),
                'customer cancellation ' . $orderId
            );
            if ($updatedOrder['status'] !== 'cancelled') {
                foreach ($manager->findActiveAdminEmails() as $adminEmail) {
                    OrderNotificationMailer::attempt(
                        static fn () => $mailer->sendAdminCancellationNotice($updatedOrder, $adminEmail),
                        'admin cancellation ' . $orderId
                    );
                }
            }
        }
        $this->flashSuccess($updatedOrder !== null && $updatedOrder['status'] === 'cancelled'
            ? 'Đơn hàng chưa được xác nhận nên đã được hủy ngay.'
            : 'Đơn hàng đã được xác nhận. Yêu cầu hủy đã được gửi và đang chờ quản trị duyệt.');

        $this->redirect('/orders/' . rawurlencode($orderId));
    }

    public function confirmReceipt(string $orderId): void
    {
        if (!$this->requireCustomer()) {
            return;
        }
        if (!valid_csrf_token($_POST['_csrf_token'] ?? null)) {
            http_response_code(403);
            $this->render('cart/error', [
                'title' => 'Yêu cầu không hợp lệ | TPet',
                'message' => 'Phiên gửi biểu mẫu không hợp lệ. Hãy tải lại trang và thử lại.',
            ]);
            return;
        }
        if (($_POST['confirm_receipt'] ?? null) !== '1') {
            $this->flashError('Vui lòng xác nhận đã nhận đủ hàng.');
            $this->redirect('/orders/' . rawurlencode($orderId));
        }

        $userId = (string) $_SESSION['user']['id'];
        $orderModel = new Order(Database::connection());
        if ($orderModel->findForCustomer($userId, $orderId) === null) {
            (new NotFoundController())->show();
            return;
        }

        try {
            $changed = (new AdminOrderManager(Database::connection()))
                ->customerConfirmReceipt($orderId, $userId);
        } catch (DomainException $exception) {
            $this->flashError($exception->getMessage());
            $this->redirect('/orders/' . rawurlencode($orderId));
        }

        if (!$changed) {
            $this->flashSuccess('Đơn hàng đã được xác nhận trước đó.');
            $this->redirect('/orders/' . rawurlencode($orderId));
        }

        $this->notifyAfterAction($orderModel, $userId, $orderId, 'Đã xác nhận nhận hàng. Đơn hàng đã hoàn tất và được tính vào doanh thu.');
        $this->redirect('/orders/' . rawurlencode($orderId));
    }

    public function requestReturn(string $orderId): void
    {
        if (!$this->requireCustomer()) {
            return;
        }
        if (!valid_csrf_token($_POST['_csrf_token'] ?? null)) {
            http_response_code(403);
            $this->render('cart/error', [
                'title' => 'Yêu cầu không hợp lệ | TPet',
                'message' => 'Phiên gửi biểu mẫu không hợp lệ. Hãy tải lại trang và thử lại.',
            ]);
            return;
        }

        $userId = (string) $_SESSION['user']['id'];
        $orderModel = new Order(Database::connection());
        if ($orderModel->findForCustomer($userId, $orderId) === null) {
            (new NotFoundController())->show();
            return;
        }

        $reason = is_string($_POST['reason'] ?? null) ? trim($_POST['reason']) : '';
        [$imagePath, $imageError] = $this->storeUploadedReturnImage();
        $error = null;
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            $error = 'Lý do đổi/trả hàng cần có từ 3 đến 500 ký tự.';
        } elseif ($imageError !== null) {
            $error = $imageError;
        } elseif ($imagePath === null) {
            $error = 'Vui lòng chọn ảnh minh chứng cho yêu cầu đổi/trả hàng.';
        }

        if ($error !== null || $imagePath === null) {
            $this->removeUploadedReturnImage($imagePath);
            $this->flashError($error ?? 'Không nhận được ảnh minh chứng.');
            $this->redirect('/orders/' . rawurlencode($orderId));
        }

        try {
            (new AdminOrderManager(Database::connection()))
                ->createReturnRequest($orderId, $userId, $reason, $imagePath);
        } catch (DomainException $exception) {
            $this->removeUploadedReturnImage($imagePath);
            $this->flashError($exception->getMessage());
            $this->redirect('/orders/' . rawurlencode($orderId));
        }

        $this->notifyAfterAction(
            $orderModel,
            $userId,
            $orderId,
            'Đã gửi yêu cầu đổi/trả hàng kèm ảnh và lý do. Quản trị sẽ xem xét và phản hồi.',
            'return_request'
        );
        $this->redirect('/orders/' . rawurlencode($orderId));
    }

    private function notifyAfterAction(
        Order $orderModel,
        string $userId,
        string $orderId,
        string $successMessage,
        string $notification = 'status'
    ): void {
        $order = $orderModel->findForCustomer($userId, $orderId);
        if ($order !== null) {
            $mailer = new OrderNotificationMailer();
            OrderNotificationMailer::attempt(
                static fn () => match ($notification) {
                    'return_request' => $mailer->sendReturnRequestNotice($order),
                    default => $mailer->sendStatusUpdate($order),
                },
                'customer order action ' . $orderId
            );
        }
        $this->flashSuccess($successMessage);
    }

    private function storeUploadedReturnImage(): array
    {
        $file = $_FILES['return_image'] ?? null;
        if (!is_array($file)) {
            return [null, 'Không nhận được tệp ảnh tải lên.'];
        }

        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            return [null, 'Vui lòng chọn ảnh minh chứng.'];
        }
        if ($error !== UPLOAD_ERR_OK) {
            return [null, match ($error) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ảnh vượt quá dung lượng máy chủ cho phép.',
                UPLOAD_ERR_PARTIAL => 'Ảnh tải lên chưa hoàn tất. Vui lòng thử lại.',
                default => 'Không thể tải ảnh lên. Vui lòng thử lại.',
            }];
        }

        $temporaryPath = $file['tmp_name'] ?? null;
        $fileSize = $file['size'] ?? null;
        if (!is_string($temporaryPath)
            || !is_int($fileSize)
            || $fileSize < 1
            || $fileSize > 5 * 1024 * 1024
            || !is_uploaded_file($temporaryPath)) {
            return [null, 'Ảnh phải hợp lệ và không lớn hơn 5 MB.'];
        }

        $image = @getimagesize($temporaryPath);
        $extension = is_array($image) ? match ($image['mime'] ?? '') {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        } : null;
        if ($extension === null) {
            return [null, 'Định dạng ảnh không hợp lệ. Chỉ chấp nhận JPG, PNG hoặc WebP.'];
        }

        $directory = $this->returnImageDirectory();
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            return [null, 'Không thể tạo thư mục lưu ảnh minh chứng.'];
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $destination = $directory . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($temporaryPath, $destination)) {
            return [null, 'Không thể lưu ảnh minh chứng. Vui lòng thử lại.'];
        }

        return ['/assets/images/returns/' . $filename, null];
    }

    private function returnImageDirectory(): string
    {
        return dirname(__DIR__, 2)
            . DIRECTORY_SEPARATOR . 'public'
            . DIRECTORY_SEPARATOR . 'assets'
            . DIRECTORY_SEPARATOR . 'images'
            . DIRECTORY_SEPARATOR . 'returns';
    }

    private function removeUploadedReturnImage(?string $imagePath): void
    {
        if ($imagePath === null || safe_return_image_path($imagePath) === null) {
            return;
        }

        $imageFile = $this->returnImageDirectory() . DIRECTORY_SEPARATOR . basename($imagePath);
        if (is_file($imageFile)) {
            unlink($imageFile);
        }
    }

    private function requireCustomer(): bool
    {
        $user = $_SESSION['user'] ?? null;
        if (is_array($user)
            && ($user['role'] ?? '') === 'customer'
            && (string) ($user['id'] ?? '') !== ''
            && (new User(Database::connection()))->isActiveCustomer((string) $user['id'])) {
            return true;
        }

        unset($_SESSION['user']);
        $_SESSION['_flash'] = [
            'type' => 'error',
            'message' => 'Vui lòng đăng nhập để xem đơn hàng.',
        ];
        $next = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/orders';
        $this->redirect(login_url($next));
    }

    private function flashSuccess(string $message): void
    {
        $_SESSION['_flash'] = [
            'type' => 'success',
            'message' => $message,
        ];
    }

    private function flashError(string $message): void
    {
        $_SESSION['_flash'] = [
            'type' => 'error',
            'message' => $message,
        ];
    }
}
