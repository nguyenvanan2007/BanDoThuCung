<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\CouponManager;
use App\Models\Order;
use App\Models\PaymentManager;
use App\Models\ProductCatalogInterface;
use App\Models\User;
use App\Services\Notification\OrderNotificationMailer;
use App\Services\Payment\SePayBankTransfer;
use DomainException;
use PHPMailer\PHPMailer\Exception as MailException;
use PDOException;
use RuntimeException;

final class CheckoutController extends Controller
{
    public function __construct(private readonly ProductCatalogInterface $catalog)
    {
    }

    public function show(): void
    {
        if (!$this->requireCustomer()) {
            return;
        }

        $couponCode = $this->queryText('coupon_code');
        $checkout = $this->checkoutItems($couponCode);
        if ($this->cartQuantities() === []) {
            $_SESSION['_flash'] = [
                'type' => 'error',
                'message' => 'Giỏ hàng đang trống.',
            ];
            $this->redirect('/cart');
        }

        $paymentMethod = $this->queryText('payment_method');
        $this->render('checkout/index', [
            'title' => 'Thanh toán | TPet',
            'items' => $checkout['items'],
            'subtotal' => $checkout['subtotal'],
            'shippingFee' => $checkout['shippingFee'],
            'total' => $checkout['total'],
            'discount' => $checkout['discount'],
            'couponCode' => $couponCode,
            'errors' => $checkout['errors'],
            'recipientName' => $this->queryText('recipient_name', 100) !== ''
                ? $this->queryText('recipient_name', 100)
                : (string) ($_SESSION['user']['name'] ?? ''),
            'phone' => $this->queryText('phone', 20),
            'address' => $this->queryText('address', 500),
            'isDemoMode' => $this->catalog->isDemoMode(),
            'paymentMethod' => in_array($paymentMethod, ['cod', 'sepay'], true) ? $paymentMethod : 'cod',
        ]);
    }

    public function submit(): void
    {
        if (!$this->requireCustomer()) {
            return;
        }

        if (!valid_csrf_token($_POST['_csrf_token'] ?? null)) {
            http_response_code(403);
            $this->render('checkout/error', [
                'title' => 'Yêu cầu không hợp lệ | TPet',
                'message' => 'Phiên gửi biểu mẫu không hợp lệ. Hãy tải lại trang và thử lại.',
            ]);
            return;
        }

        $recipientName = trim($this->postText('recipient_name'));
        $phone = trim($this->postText('phone'));
        $address = trim($this->postText('address'));
        $paymentMethod = $this->postText('payment_method');
        $paymentMethod = in_array($paymentMethod, ['cod', 'sepay'], true) ? $paymentMethod : '';
        $couponCode = strtoupper(trim($this->postText('coupon_code')));
        $errors = $this->validateShippingDetails($recipientName, $phone, $address);
        $checkout = $this->checkoutItems($couponCode);
        $errors = array_merge($errors, $checkout['errors']);

        if ($paymentMethod === '') {
            $errors[] = 'Vui lòng chọn phương thức thanh toán hợp lệ.';
        }
        if ($this->catalog->isDemoMode()) {
            $errors[] = 'Chế độ dữ liệu minh họa không thể tạo đơn hàng thật.';
        }

        $gateway = new SePayBankTransfer();
        if ($paymentMethod === 'sepay') {
            try {
                $gateway->assertConfigured();
            } catch (RuntimeException $exception) {
                $errors[] = 'Thanh toán SePay chưa sẵn sàng: ' . $exception->getMessage();
            }
        }

        if ($errors !== []) {
            $this->render('checkout/index', [
                'title' => 'Thanh toán | TPet',
                'items' => $checkout['items'],
                'subtotal' => $checkout['subtotal'],
                'shippingFee' => $checkout['shippingFee'],
                'total' => $checkout['total'],
                'discount' => $checkout['discount'],
                'couponCode' => $couponCode,
                'errors' => $errors,
                'recipientName' => $recipientName,
                'phone' => $phone,
                'address' => $address,
                'isDemoMode' => $this->catalog->isDemoMode(),
                'paymentMethod' => $paymentMethod === '' ? 'cod' : $paymentMethod,
            ]);
            return;
        }

        $paymentReference = $paymentMethod === 'sepay'
            ? SePayBankTransfer::newPaymentReference()
            : null;
        try {
            $orderModel = new Order(Database::connection());
            $userId = (string) $_SESSION['user']['id'];
            $orderId = $orderModel->createForCustomer(
                $userId,
                $this->cartQuantities(),
                $recipientName,
                $phone,
                $address,
                $checkout['shippingFee'],
                $paymentMethod,
                $couponCode === '' ? null : $couponCode,
                $paymentReference
            );
        } catch (DomainException $exception) {
            $checkout = $this->checkoutItems($couponCode);
            $checkout['errors'][] = $exception->getMessage();
            $this->render('checkout/index', [
                'title' => 'Thanh toán | TPet',
                'items' => $checkout['items'],
                'subtotal' => $checkout['subtotal'],
                'shippingFee' => $checkout['shippingFee'],
                'total' => null,
                'discount' => $checkout['discount'],
                'couponCode' => $couponCode,
                'errors' => array_values(array_unique($checkout['errors'])),
                'recipientName' => $recipientName,
                'phone' => $phone,
                'address' => $address,
                'isDemoMode' => $this->catalog->isDemoMode(),
                'paymentMethod' => $paymentMethod,
            ]);
            return;
        }

        $_SESSION['cart_items'] = [];
        if ($paymentMethod === 'sepay' && $paymentReference !== null) {
            $paymentManager = new PaymentManager(Database::connection(), $gateway);
            $paymentRequest = $paymentManager->findSePayPaymentForCustomer(
                $paymentReference,
                (string) $_SESSION['user']['id']
            );
            $orderModel = new Order(Database::connection());
            $order = $orderModel->findForCustomer((string) $_SESSION['user']['id'], $orderId);
            if ($paymentRequest === null || $order === null) {
                throw new RuntimeException('Không thể tải thông tin thanh toán SePay vừa tạo.');
            }
            try {
                (new OrderNotificationMailer())->sendOrderConfirmation($order);
            } catch (MailException | RuntimeException | PDOException $exception) {
                error_log(sprintf(
                    'Order confirmation email failed for order %s (%s).',
                    $orderId,
                    get_class($exception)
                ));
                $_SESSION['_flash'] = [
                    'type' => 'error',
                    'message' => 'Đơn hàng đã được tạo nhưng email xác nhận chưa gửi được.',
                ];
            }
            $this->redirect('/payment/sepay/' . rawurlencode($paymentReference));
        }

        try {
            $order = $orderModel->findForCustomer($userId, $orderId);
            if ($order === null) {
                throw new RuntimeException('Không thể tải đơn hàng vừa tạo để gửi email.');
            }
            (new OrderNotificationMailer())->sendOrderConfirmation($order);
            $_SESSION['_flash'] = [
                'type' => 'success',
                'message' => 'Đặt hàng thành công. Email xác nhận đã được gửi; đơn hàng sẽ thanh toán khi nhận hàng (COD).',
            ];
        } catch (MailException | RuntimeException | PDOException $exception) {
            error_log(sprintf(
                'Order confirmation email failed for order %s (%s).',
                $orderId,
                get_class($exception)
            ));
            $_SESSION['_flash'] = [
                'type' => 'error',
                'message' => 'Đơn hàng đã được tạo nhưng email xác nhận chưa gửi được. Vui lòng kiểm tra cấu hình email hoặc liên hệ CSKH.',
            ];
        }
        $this->redirect('/orders/' . $orderId);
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
            'message' => 'Vui lòng đăng nhập tài khoản khách hàng để thanh toán.',
        ];
        $this->redirect('/login');
    }

    private function checkoutItems(string $couponCode = ''): array
    {
        $items = [];
        $errors = [];
        $subtotal = 0;
        $cart = $this->cartQuantities();

        if ($cart === []) {
            $errors[] = 'Giỏ hàng đang trống.';
        }

        foreach ($cart as $productId => $quantity) {
            $parts = $this->parseCartKey((string) $productId);
            $product = $parts === null ? null : $this->catalog->findById($parts[0]);
            if ($product === null) {
                $errors[] = 'Một sản phẩm trong giỏ hàng không còn được bán. Hãy xóa sản phẩm đó khỏi giỏ.';
                continue;
            }
            $variant = $parts[1] === null ? null : $this->catalog->findVariant($parts[0], $parts[1]);
            if (($parts[1] !== null && $variant === null)
                || ($product['variants'] !== [] && $variant === null)) {
                $errors[] = sprintf('Biến thể của sản phẩm "%s" không còn được bán.', $product['name']);
                continue;
            }

            if ($product['isDemo']) {
                $errors[] = 'Giỏ hàng có sản phẩm minh họa; không thể dùng sản phẩm này để đặt hàng.';
            }

            $price = $variant['price'] ?? $product['price'];
            $stockQuantity = $variant['stockQuantity'] ?? $product['stockQuantity'];
            if ($quantity > $stockQuantity) {
                $errors[] = sprintf('Sản phẩm "%s" không đủ tồn kho.', $product['name']);
            }

            if ($price > intdiv(PHP_INT_MAX, $quantity)) {
                $errors[] = 'Tổng giá trị giỏ hàng vượt quá giới hạn.';
                continue;
            }

            $lineTotal = $price * $quantity;
            if ($subtotal > PHP_INT_MAX - $lineTotal) {
                $errors[] = 'Tổng giá trị giỏ hàng vượt quá giới hạn.';
                continue;
            }

            $subtotal += $lineTotal;
            $items[] = [
                'product' => $product,
                'variant' => $variant,
                'quantity' => $quantity,
                'price' => $price,
                'subtotal' => $lineTotal,
            ];
        }

        $shippingFee = $this->shippingFee();
        $couponQuote = (new CouponManager(Database::connection()))->quote($couponCode, $subtotal);
        if ($couponQuote['error'] !== null) {
            $errors[] = $couponQuote['error'];
        }
        $discount = (int) $couponQuote['discount'];
        $total = null;
        if ($subtotal > PHP_INT_MAX - $shippingFee) {
            $errors[] = 'Tổng tiền sau phí giao hàng vượt quá giới hạn.';
        } elseif ($errors === []) {
            $total = max(0, $subtotal + $shippingFee - $discount);
        }

        return [
            'items' => $items,
            'subtotal' => $subtotal,
            'shippingFee' => $shippingFee,
            'discount' => $discount,
            'total' => $total,
            'errors' => array_values(array_unique($errors)),
        ];
    }

    private function cartQuantities(): array
    {
        $cart = $_SESSION['cart_items'] ?? [];
        if (!is_array($cart)) {
            return [];
        }

        $quantities = [];
        foreach ($cart as $productId => $quantity) {
            $cartKey = (string) $productId;
            if ($this->parseCartKey($cartKey) !== null
                && is_int($quantity)
                && $quantity > 0) {
                $quantities[$cartKey] = $quantity;
            }
        }

        return $quantities;
    }

    private function parseCartKey(string $cartKey): ?array
    {
        if (preg_match('/\A([1-9][0-9]*)(?::v([1-9][0-9]*))?\z/', $cartKey, $matches) !== 1) {
            return null;
        }

        return [$matches[1], isset($matches[2]) ? $matches[2] : null];
    }

    private function validateShippingDetails(string $name, string $phone, string $address): array
    {
        $errors = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors[] = 'Tên người nhận cần có từ 2 đến 100 ký tự.';
        }

        if (preg_match('/\A[0-9+().\-\s]{7,20}\z/', $phone) !== 1) {
            $errors[] = 'Vui lòng nhập số điện thoại hợp lệ.';
        }

        if (mb_strlen($address) < 10 || mb_strlen($address) > 500) {
            $errors[] = 'Địa chỉ giao hàng cần có từ 10 đến 500 ký tự.';
        }

        return $errors;
    }

    private function shippingFee(): int
    {
        $value = $_ENV['SHIPPING_FEE'] ?? '';
        if (!is_string($value) || preg_match('/\A[0-9]+\z/', $value) !== 1) {
            throw new RuntimeException('SHIPPING_FEE must be a non-negative integer in VND.');
        }

        $fee = filter_var($value, FILTER_VALIDATE_INT);
        if ($fee === false) {
            throw new RuntimeException('SHIPPING_FEE is outside the supported integer range.');
        }

        return $fee;
    }

    private function postText(string $key): string
    {
        $value = $_POST[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    private function queryText(string $key, int $limit = 40): string
    {
        $value = $_GET[$key] ?? '';

        return is_string($value) ? mb_substr(trim($value), 0, $limit) : '';
    }
}
