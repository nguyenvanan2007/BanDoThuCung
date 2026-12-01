<?php

declare(strict_types=1);

function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function login_url(string $next = ''): string
{
    $safeNext = $next;
    if ($safeNext === ''
        || !str_starts_with($safeNext, '/')
        || str_starts_with($safeNext, '//')
        || str_contains($safeNext, '\\')
        || preg_match('/[\x00-\x1F\x7F]/', $safeNext) === 1) {
        $safeNext = '/account';
    }

    return '/login?next=' . rawurlencode($safeNext);
}

function format_vnd(int $amount): string
{
    return number_format($amount, 0, ',', '.') . ' ₫';
}

function csrf_token(): string
{
    if (!isset($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['_csrf_token'];
}

function valid_csrf_token(mixed $token): bool
{
    return is_string($token)
        && isset($_SESSION['_csrf_token'])
        && is_string($_SESSION['_csrf_token'])
        && hash_equals($_SESSION['_csrf_token'], $token);
}

function take_flash(): ?array
{
    $flash = $_SESSION['_flash'] ?? null;
    unset($_SESSION['_flash']);

    return is_array($flash) ? $flash : null;
}

function order_status_label(string $status): string
{
    return match ($status) {
        'pending' => 'Chờ xác nhận',
        'confirmed' => 'Đã xác nhận',
        'shipping' => 'Đang giao',
        'delivered' => 'Đã giao thành công',
        'completed' => 'Hoàn thành',
        'returning' => 'Đang trả hàng',
        'returned' => 'Đã nhận hàng trả',
        'cancelled' => 'Đã hủy',
        default => 'Không xác định',
    };
}

function payment_status_label(string $status): string
{
    return match ($status) {
        'unpaid' => 'Chưa ghi nhận thanh toán',
        'pending' => 'Chờ thanh toán',
        'paid' => 'Đã thanh toán',
        'failed' => 'Thanh toán thất bại',
        'refunded' => 'Đã hoàn tiền',
        'cancelled' => 'Đã hủy thanh toán',
        default => 'Không xác định',
    };
}

function payment_method_label(string $method): string
{
    return match ($method) {
        'cod' => 'Tiền mặt khi nhận hàng (COD)',
        'sepay' => 'Chuyển khoản QR qua SePay',
        'legacy_online' => 'Thanh toán trực tuyến (đơn cũ)',
        default => 'Không xác định',
    };
}

function return_request_status_label(string $status): string
{
    return match ($status) {
        'pending' => 'Chờ quản trị duyệt',
        'approved' => 'Đã duyệt, chờ gửi hàng trả',
        'rejected' => 'Đã từ chối',
        'received' => 'Đã nhận hàng trả',
        default => 'Không xác định',
    };
}

function safe_product_image_path(mixed $path): ?string
{
    if (!is_string($path)
        || preg_match('~\A/assets/images/products/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)\z~i', $path) !== 1) {
        return null;
    }

    return $path;
}

function safe_return_image_path(mixed $path): ?string
{
    if (!is_string($path)
        || preg_match('~\A/assets/images/returns/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)\z~i', $path) !== 1) {
        return null;
    }

    return $path;
}
