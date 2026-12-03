<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\CustomerCart;
use App\Models\User;
use RuntimeException;

final class AuthController extends Controller
{
    private ?User $users = null;

    public function loginForm(): void
    {
        if ($this->isAuthenticated()) {
            $this->redirect($this->authenticatedHome());
        }

        $this->render('auth/login', [
            'title' => 'Đăng nhập | TPet',
            'errors' => [],
            'email' => '',
            'next' => $this->safeNext($this->queryText('next', 200), 'guest'),
        ]);
    }

    public function login(): void
    {
        $next = $this->safeNext($this->postText('next'), 'guest');
        if (!valid_csrf_token($_POST['_csrf_token'] ?? null)) {
            http_response_code(403);
            $this->render('auth/login', [
                'title' => 'Đăng nhập | TPet',
                'errors' => ['Phiên gửi biểu mẫu không hợp lệ. Hãy tải lại trang và thử lại.'],
                'email' => '',
                'next' => $next,
            ]);
            return;
        }

        $email = $this->postText('email');
        $password = $this->postText('password', false);
        $normalizedEmail = mb_strtolower(trim($email));

        if (filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL) === false
            || $password === ''
            || strlen($password) > 72) {
            $this->render('auth/login', [
                'title' => 'Đăng nhập | TPet',
                'errors' => ['Email hoặc mật khẩu không chính xác.'],
                'email' => $email,
                'next' => $next,
            ]);
            return;
        }

        $user = $this->users()->authenticate($normalizedEmail, $password);

        if ($user === null) {
            if ($this->users()->authenticateSuspended($normalizedEmail, $password)) {
                $this->render('auth/login', [
                    'title' => 'Tài khoản bị đình chỉ | TPet',
                    'errors' => [
                        'Tài khoản của bạn đã bị đình chỉ vì vi phạm. '
                        . 'Vui lòng liên hệ quản trị viên để được hỗ trợ.',
                    ],
                    'email' => $email,
                    'next' => $next,
                ]);
                return;
            }

            $this->render('auth/login', [
                'title' => 'Đăng nhập | TPet',
                'errors' => ['Email hoặc mật khẩu không chính xác.'],
                'email' => $email,
                'next' => $next,
            ]);
            return;
        }

        if ($user['role'] === 'customer') {
            (new CustomerCart(Database::connection()))->mergeForCustomer(
                (string) $user['id'],
                CustomerCart::normalizeSessionItems($_SESSION['cart_items'] ?? [])
            );
            unset($_SESSION['cart_items']);
        }

        session_regenerate_id(true);
        unset($_SESSION['_csrf_token']);
        $_SESSION['user'] = $user;
        $destination = $user['role'] === 'admin'
            ? '/admin'
            : $this->safeNext($next, (string) $user['role']);
        $this->redirect($destination);
    }

    public function registerForm(): void
    {
        if ($this->isAuthenticated()) {
            $this->redirect($this->authenticatedHome());
        }

        $this->render('auth/register', [
            'title' => 'Tạo tài khoản | TPet',
            'errors' => [],
            'name' => '',
            'email' => '',
            'next' => $this->safeNext($this->queryText('next', 200), 'guest'),
        ]);
    }

    public function register(): void
    {
        $next = $this->safeNext($this->postText('next'), 'guest');
        if (!valid_csrf_token($_POST['_csrf_token'] ?? null)) {
            http_response_code(403);
            $this->render('auth/register', [
                'title' => 'Tạo tài khoản | TPet',
                'errors' => ['Phiên gửi biểu mẫu không hợp lệ. Hãy tải lại trang và thử lại.'],
                'name' => '',
                'email' => '',
                'next' => $next,
            ]);
            return;
        }

        $name = trim($this->postText('name'));
        $email = mb_strtolower(trim($this->postText('email')));
        $password = $this->postText('password', false);
        $passwordConfirmation = $this->postText('password_confirmation', false);
        $errors = [];

        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors[] = 'Tên cần có từ 2 đến 100 ký tự.';
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 190) {
            $errors[] = 'Vui lòng nhập địa chỉ email hợp lệ.';
        }

        if (strlen($password) < 10 || strlen($password) > 72) {
            $errors[] = 'Mật khẩu cần dài từ 10 đến 72 byte.';
        }

        if ($password !== $passwordConfirmation) {
            $errors[] = 'Mật khẩu xác nhận chưa khớp.';
        }

        if ($errors !== []) {
            $this->render('auth/register', [
                'title' => 'Tạo tài khoản | TPet',
                'errors' => $errors,
                'name' => $name,
                'email' => $email,
                'next' => $next,
            ]);
            return;
        }

        if (!$this->users()->createCustomer($name, $email, $password)) {
            $this->render('auth/register', [
                'title' => 'Tạo tài khoản | TPet',
                'errors' => ['Email này đã được đăng ký. Hãy đăng nhập hoặc dùng email khác.'],
                'name' => $name,
                'email' => $email,
                'next' => $next,
            ]);
            return;
        }

        $_SESSION['_flash'] = [
            'type' => 'success',
            'message' => 'Tài khoản đã được tạo. Hãy đăng nhập để tiếp tục.',
        ];
        $this->redirect(login_url($next));
    }

    public function account(): void
    {
        $this->requireAuthentication();
        if (($_SESSION['user']['role'] ?? '') === 'admin') {
            $this->redirect('/admin');
        }

        $this->renderAccount([]);
    }

    public function passwordForm(): void
    {
        $this->requireAuthentication('/account/password');
        if (($_SESSION['user']['role'] ?? '') === 'admin') {
            $this->redirect('/admin');
        }

        $this->renderPassword([]);
    }

    public function updateProfile(): void
    {
        $this->requireAuthentication();
        if (($_SESSION['user']['role'] ?? '') === 'admin') {
            $this->redirect('/admin');
        }

        if (!valid_csrf_token($_POST['_csrf_token'] ?? null)) {
            http_response_code(403);
            $this->renderAccount(['Phiên gửi biểu mẫu không hợp lệ. Hãy tải lại trang và thử lại.']);
            return;
        }

        $phone = trim($this->postText('phone'));
        $address = trim($this->postText('shipping_address'));
        $errors = [];
        if ($phone !== '' && preg_match('/\A[0-9+().\-\s]{7,20}\z/', $phone) !== 1) {
            $errors[] = 'Vui lòng nhập số điện thoại hợp lệ hoặc để trống.';
        }
        if (mb_strlen($address) > 500 || ($address !== '' && mb_strlen($address) < 10)) {
            $errors[] = 'Địa chỉ cần có từ 10 đến 500 ký tự hoặc để trống.';
        }
        if (($_SESSION['user']['role'] ?? '') !== 'customer') {
            $errors[] = 'Thông tin giao hàng chỉ dành cho tài khoản khách hàng.';
        }

        if ($errors !== []) {
            $this->renderAccount($errors, [
                'phone' => $phone,
                'shipping_address' => $address,
            ]);
            return;
        }

        if (!$this->users()->updateCustomerProfile(
            (string) $_SESSION['user']['id'],
            $phone,
            $address
        )) {
            $this->renderAccount(['Không thể cập nhật thông tin giao hàng. Vui lòng thử lại.'], [
                'phone' => $phone,
                'shipping_address' => $address,
            ]);
            return;
        }

        $_SESSION['_flash'] = [
            'type' => 'success',
            'message' => 'Thông tin giao hàng đã được cập nhật.',
        ];
        $this->redirect('/account');
    }

    public function updatePassword(): void
    {
        $this->requireAuthentication('/account/password');
        if (($_SESSION['user']['role'] ?? '') === 'admin') {
            $this->redirect('/admin');
        }

        if (!valid_csrf_token($_POST['_csrf_token'] ?? null)) {
            http_response_code(403);
            $this->renderPassword(['Phiên gửi biểu mẫu không hợp lệ. Hãy tải lại trang và thử lại.']);
            return;
        }

        $currentPassword = $this->postText('current_password', false);
        $newPassword = $this->postText('new_password', false);
        $passwordConfirmation = $this->postText('new_password_confirmation', false);
        $errors = [];

        if ($currentPassword === '') {
            $errors[] = 'Vui lòng nhập mật khẩu hiện tại.';
        }
        if (strlen($newPassword) < 10 || strlen($newPassword) > 72) {
            $errors[] = 'Mật khẩu mới cần dài từ 10 đến 72 byte.';
        }
        if ($newPassword !== $passwordConfirmation) {
            $errors[] = 'Mật khẩu mới xác nhận chưa khớp.';
        }
        if ($newPassword !== '' && $newPassword === $currentPassword) {
            $errors[] = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
        }

        if ($errors !== []) {
            $this->renderPassword($errors);
            return;
        }

        if (!$this->users()->changePassword(
            (string) $_SESSION['user']['id'],
            $currentPassword,
            $newPassword
        )) {
            $this->renderPassword(['Mật khẩu hiện tại không chính xác hoặc tài khoản không còn hoạt động.']);
            return;
        }

        $_SESSION['_flash'] = [
            'type' => 'success',
            'message' => 'Mật khẩu đã được cập nhật.',
        ];
        $this->redirect('/account/password');
    }

    public function logout(): void
    {
        if (!valid_csrf_token($_POST['_csrf_token'] ?? null)) {
            http_response_code(403);
            $this->render('auth/error', [
                'title' => 'Yêu cầu không hợp lệ | TPet',
                'message' => 'Phiên gửi biểu mẫu không hợp lệ. Hãy tải lại trang và thử lại.',
            ]);
            return;
        }

        unset(
            $_SESSION['user'],
            $_SESSION['_csrf_token'],
            $_SESSION['cart_items'],
            $_SESSION['checkout_draft']
        );
        session_regenerate_id(true);
        $_SESSION['_flash'] = [
            'type' => 'success',
            'message' => 'Bạn đã đăng xuất.',
        ];
        $this->redirect('/');
    }

    private function users(): User
    {
        if ($this->users === null) {
            $this->users = new User(Database::connection());
        }

        return $this->users;
    }

    private function renderAccount(array $errors, ?array $profileValues = null): void
    {
        header('Cache-Control: no-store, private');
        $profile = $this->users()->findAccountProfile((string) $_SESSION['user']['id']);
        if ($profile === null) {
            throw new RuntimeException('The active account profile could not be loaded.');
        }

        $this->render('auth/account', [
            'title' => 'Tài khoản | TPet',
            'user' => $profile,
            'profileValues' => $profileValues ?? [
                'phone' => (string) ($profile['phone'] ?? ''),
                'shipping_address' => (string) ($profile['shipping_address'] ?? ''),
            ],
            'errors' => $errors,
        ]);
    }

    private function renderPassword(array $errors): void
    {
        header('Cache-Control: no-store, private');
        $this->render('auth/password', [
            'title' => 'Đổi mật khẩu | TPet',
            'errors' => $errors,
        ]);
    }

    private function requireAuthentication(string $next = '/account'): void
    {
        if ($this->isAuthenticated()) {
            return;
        }

        $_SESSION['_flash'] = [
            'type' => 'error',
            'message' => 'Vui lòng đăng nhập để xem tài khoản.',
        ];
        $this->redirect(login_url($next));
    }

    private function isAuthenticated(): bool
    {
        $user = $_SESSION['user'] ?? null;
        if (!is_array($user)) {
            return false;
        }

        $role = (string) ($user['role'] ?? '');
        $id = (string) ($user['id'] ?? '');
        $isActive = match ($role) {
            'admin' => $id !== '' && $this->users()->isActiveAdministrator($id),
            'customer' => $id !== '' && $this->users()->isActiveCustomer($id),
            default => false,
        };
        if (!$isActive) {
            unset($_SESSION['user']);

            return false;
        }

        return true;
    }

    private function authenticatedHome(): string
    {
        return ($_SESSION['user']['role'] ?? '') === 'admin' ? '/admin' : '/';
    }

    private function safeNext(string $next, string $role): string
    {
        $fallback = $role === 'admin' ? '/admin' : '/';
        if ($next === ''
            || !str_starts_with($next, '/')
            || str_starts_with($next, '//')
            || str_contains($next, '\\')
            || preg_match('/[\x00-\x1F\x7F]/', $next) === 1) {
            return $fallback;
        }

        $path = (string) parse_url($next, PHP_URL_PATH);
        if ($path === ''
            || in_array($path, ['/login', '/register', '/logout', '/account'], true)) {
            return $fallback;
        }
        if (str_starts_with($path, '/admin') && $role !== 'admin') {
            return $fallback;
        }

        return $next;
    }

    private function queryText(string $key, int $limit = 200): string
    {
        $value = $_GET[$key] ?? '';

        return is_string($value) ? mb_substr(trim($value), 0, $limit) : '';
    }

    private function postText(string $key, bool $trim = true): string
    {
        $value = $_POST[$key] ?? '';

        if (!is_string($value)) {
            return '';
        }

        return $trim ? trim($value) : $value;
    }
}
