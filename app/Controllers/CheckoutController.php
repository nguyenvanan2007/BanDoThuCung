<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\CustomerCart;
use App\Models\CouponManager;
use App\Models\Order;
use App\Models\PaymentManager;
use App\Models\ProductCatalogInterface;
use App\Models\User;
use App\Services\Notification\OrderNotificationMailer;
use App\Services\Payment\SePayBankTransfer;
use DomainException;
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

        $draft = $this->checkoutDraft();
        $queryCoupon = $this->queryText('coupon_code');
        if ($queryCoupon !== '') {
            $draft['coupon_code'] = strtoupper($queryCoupon);
            $_SESSION['checkout_draft'] = $draft;
        }
        $couponCode = $draft['coupon_code'];
        $checkout = $this->checkoutItems($couponCode);
        $availableCoupons = (new CouponManager(Database::connection()))->availableOffers(
            $checkout['shippingFeeConfigured'] ? $checkout['shippingFee'] : 0
        );
        if ($this->cartQuantities() === []) {
            $_SESSION['_flash'] = [
                'type' => 'error',
                'message' => 'Giỏ hàng đang trống.',
            ];
            $this->redirect('/cart');
        }

        $profile = (new User(Database::connection()))->findAccountProfile((string) $_SESSION['user']['id']);
        if ($profile === null) {
            throw new RuntimeException('The active customer profile could not be loaded.');
        }
        $recipientName = $draft['recipient_name'] !== '' ? $draft['recipient_name'] : (string) $profile['name'];
        $this->render('checkout/index', [
            'title' => 'Thanh toán | TPet',
            'items' => $checkout['items'],
            'subtotal' => $checkout['subtotal'],
            'shippingFee' => $checkout['shippingFee'],
            'shippingFeeConfigured' => $checkout['shippingFeeConfigured'],
            'total' => $checkout['total'],
            'discount' => $checkout['discount'],
            'couponCode' => $couponCode,
            'availableCoupons' => $availableCoupons,
            'errors' => $checkout['errors'],
            'couponError' => $checkout['couponError'],
            'recipientName' => $recipientName,
            'phone' => $draft['phone'] !== '' ? $draft['phone'] : (string) ($profile['phone'] ?? ''),
            'address' => $draft['address'] !== ''
                ? $draft['address']
                : (string) ($profile['shipping_address'] ?? ''),
            'customerNote' => $draft['customer_note'],
            'isDemoMode' => $this->catalog->isDemoMode(),
            'paymentMethod' => $draft['payment_method'],
        ]);
    }

    public function applyCoupon(): void
    {
        if (!$this->requireCustomer()) {
            return;
        }
        if (!valid_csrf_token($_POST['_csrf_token'] ?? null)) {
            $_SESSION['_flash'] = [
                'type' => 'error',
                'message' => 'Phiên gửi biểu mẫu không hợp lệ. Hãy tải lại trang và thử lại.',
            ];
            $this->redirect('/checkout');
        }
        if ($this->cartQuantities() === []) {
            $_SESSION['_flash'] = [
                'type' => 'error',
                'message' => 'Giỏ hàng đang trống.',
            ];
            $this->redirect('/cart');
        }

        $draft = $this->postCheckoutDraft();
        $_SESSION['checkout_draft'] = $draft;
        $checkout = $this->checkoutItems($draft['coupon_code']);
        if ($checkout['couponError'] !== null) {
            $_SESSION['_flash'] = [
                'type' => 'error',
                'message' => $checkout['couponError'],
            ];
        } elseif ($draft['coupon_code'] === '') {
            $_SESSION['_flash'] = [
                'type' => 'success',
                'message' => 'Đã bỏ mã giảm giá.',
            ];
        } else {
            $_SESSION['_flash'] = [
                'type' => 'success',
                'message' => 'Mã giảm giá đã được áp dụng.',
            ];
        }
        $this->redirect('/checkout');
    }

    public function clearCoupon(): void
    {
        if (!$this->requireCustomer()) {
            return;
        }
        if (!valid_csrf_token($_POST['_csrf_token'] ?? null)) {
            $_SESSION['_flash'] = [
                'type' => 'error',
                'message' => 'Phiên gửi biểu mẫu không hợp lệ. Hãy tải lại trang và thử lại.',
            ];
            $this->redirect('/checkout');
        }

        $draft = $this->postCheckoutDraft();
        $draft['coupon_code'] = '';
        $_SESSION['checkout_draft'] = $draft;
        $_SESSION['_flash'] = [
            'type' => 'success',
            'message' => 'Đã bỏ mã giảm giá.',
        ];
        $this->redirect('/checkout');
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

        $draft = $this->postCheckoutDraft();
        $_SESSION['checkout_draft'] = $draft;
        $recipientName = $draft['recipient_name'];
        $phone = $draft['phone'];
        $address = $draft['address'];
        $customerNote = $draft['customer_note'];
        $paymentMethod = $draft['payment_method'];
        $couponCode = $draft['coupon_code'];
        $errors = $this->validateShippingDetails($recipientName, $phone, $address);
        $checkout = $this->checkoutItems($couponCode);
        $errors = array_merge($errors, $checkout['errors']);
        if (!$checkout['shippingFeeConfigured']) {
            $errors[] = 'Phí giao hàng chưa được cấu hình; đơn hàng chưa thể xác nhận.';
        }
        if ($checkout['couponError'] !== null) {
            $errors[] = $checkout['couponError'];
        }

        if (in_array($paymentMethod, ['', 'sepay'], true) && $checkout['total'] === 0) {
            $errors[] = 'Tổng tiền thanh toán là 0 ₫; vui lòng chọn thanh toán khi nhận hàng.';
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
            $availableCoupons = (new CouponManager(Database::connection()))->availableOffers(
                $checkout['shippingFeeConfigured'] ? $checkout['shippingFee'] : 0
            );
            $this->render('checkout/index', [
                'title' => 'Thanh toán | TPet',
                'items' => $checkout['items'],
                'subtotal' => $checkout['subtotal'],
                'shippingFee' => $checkout['shippingFee'],
                'shippingFeeConfigured' => $checkout['shippingFeeConfigured'],
                'total' => $checkout['total'],
                'discount' => $checkout['discount'],
                'couponCode' => $couponCode,
                'availableCoupons' => $availableCoupons,
                'errors' => array_values(array_unique($errors)),
                'couponError' => $checkout['couponError'],
                'recipientName' => $recipientName,
                'phone' => $phone,
                'address' => $address,
                'customerNote' => $customerNote,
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
                $paymentReference,
                $customerNote
            );
        } catch (DomainException $exception) {
            $checkout = $this->checkoutItems($couponCode);
            $checkout['errors'][] = $exception->getMessage();
            $availableCoupons = (new CouponManager(Database::connection()))->availableOffers(
                $checkout['shippingFeeConfigured'] ? $checkout['shippingFee'] : 0
            );
            $this->render('checkout/index', [
                'title' => 'Thanh toán | TPet',
                'items' => $checkout['items'],
                'subtotal' => $checkout['subtotal'],
                'shippingFee' => $checkout['shippingFee'],
                'shippingFeeConfigured' => $checkout['shippingFeeConfigured'],
                'total' => $checkout['total'],
                'discount' => $checkout['discount'],
                'couponCode' => $couponCode,
                'availableCoupons' => $availableCoupons,
                'errors' => array_values(array_unique($checkout['errors'])),
                'couponError' => $checkout['couponError'],
                'recipientName' => $recipientName,
                'phone' => $phone,
                'address' => $address,
                'customerNote' => $customerNote,
                'isDemoMode' => $this->catalog->isDemoMode(),
                'paymentMethod' => $paymentMethod,
            ]);
            return;
        }

        unset($_SESSION['checkout_draft']);
        unset($_SESSION['cart_items']);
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
            OrderNotificationMailer::attempt(
                static fn () => (new OrderNotificationMailer())->sendOrderConfirmation($order),
                'order confirmation ' . $orderId
            );
            $this->redirect('/payment/sepay/' . rawurlencode($paymentReference));
        }

        $order = $orderModel->findForCustomer($userId, $orderId);
        if ($order !== null) {
            OrderNotificationMailer::attempt(
                static fn () => (new OrderNotificationMailer())->sendOrderConfirmation($order),
                'order confirmation ' . $orderId
            );
        }
        $_SESSION['_flash'] = [
            'type' => 'success',
            'message' => 'Đặt hàng thành công. Đơn hàng sẽ được xử lý sớm.',
        ];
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
        $this->redirect(login_url('/checkout'));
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
        $shippingFeeConfigured = $this->shippingFeeConfigured();
        $couponQuote = (new CouponManager(Database::connection()))->quote($couponCode, $subtotal, $shippingFee);
        $couponError = $couponQuote['error'];
        $discount = (int) $couponQuote['discount'];
        $total = null;
        if (!$shippingFeeConfigured) {
            $total = null;
        } elseif ($subtotal > PHP_INT_MAX - $shippingFee) {
            $errors[] = 'Tổng tiền sau phí giao hàng vượt quá giới hạn.';
        } else {
            $total = max(0, $subtotal + $shippingFee - $discount);
        }

        return [
            'items' => $items,
            'subtotal' => $subtotal,
            'shippingFee' => $shippingFee,
            'shippingFeeConfigured' => $shippingFeeConfigured,
            'discount' => $discount,
            'total' => $total,
            'errors' => array_values(array_unique($errors)),
            'couponError' => $couponError,
        ];
    }

    private function checkoutDraft(): array
    {
        $draft = $_SESSION['checkout_draft'] ?? [];
        if (!is_array($draft)) {
            $draft = [];
        }

        $paymentMethod = $this->draftText($draft, 'payment_method');

        return [
            'recipient_name' => mb_substr($this->draftText($draft, 'recipient_name'), 0, 100),
            'phone' => mb_substr($this->draftText($draft, 'phone'), 0, 20),
            'address' => mb_substr($this->draftText($draft, 'address'), 0, 500),
            'customer_note' => mb_substr($this->draftText($draft, 'customer_note'), 0, 1000),
            'payment_method' => in_array($paymentMethod, ['cod', 'sepay'], true) ? $paymentMethod : 'cod',
            'coupon_code' => strtoupper(mb_substr($this->draftText($draft, 'coupon_code'), 0, 40)),
        ];
    }

    private function postCheckoutDraft(): array
    {
        $paymentMethod = trim($this->postText('payment_method'));

        return [
            'recipient_name' => mb_substr(trim($this->postText('recipient_name')), 0, 100),
            'phone' => mb_substr(trim($this->postText('phone')), 0, 20),
            'address' => mb_substr(trim($this->postText('address')), 0, 500),
            'customer_note' => mb_substr(trim($this->postText('customer_note')), 0, 1000),
            'payment_method' => in_array($paymentMethod, ['cod', 'sepay'], true) ? $paymentMethod : 'cod',
            'coupon_code' => strtoupper(mb_substr(trim($this->postText('coupon_code')), 0, 40)),
        ];
    }

    private function draftText(array $draft, string $key): string
    {
        $value = $draft[$key] ?? '';

        return is_string($value) ? trim($value) : '';
    }

    private function cartQuantities(): array
    {
        $customerCart = new CustomerCart(Database::connection());
        if (isset($_SESSION['cart_items'])) {
            $customerCart->mergeForCustomer(
                (string) $_SESSION['user']['id'],
                CustomerCart::normalizeSessionItems($_SESSION['cart_items'])
            );
            unset($_SESSION['cart_items']);
        }

        return $customerCart->findForCustomer((string) $_SESSION['user']['id']);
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

    private function shippingFeeConfigured(): bool
    {
        $value = $_ENV['SHIPPING_FEE_CONFIGURED'] ?? '0';
        if (!is_string($value) || !in_array($value, ['0', '1'], true)) {
            throw new RuntimeException('SHIPPING_FEE_CONFIGURED must be 0 or 1.');
        }

        return $value === '1';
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
