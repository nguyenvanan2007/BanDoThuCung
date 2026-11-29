<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__);
require $projectRoot . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

Dotenv\Dotenv::createImmutable($projectRoot)->safeLoad();

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('pet_house_session');

    $appUrl = (string) ($_ENV['APP_URL'] ?? '');
    $appUrlScheme = strtolower((string) parse_url($appUrl, PHP_URL_SCHEME));
    $forwardedProto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    $isHttps = $appUrlScheme === 'https'
        || $forwardedProto === 'https'
        || (isset($_SERVER['HTTPS'])
            && is_string($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== ''
            && strtolower($_SERVER['HTTPS']) !== 'off');
    $appUrlPath = parse_url($appUrl, PHP_URL_PATH);
    $cookiePath = is_string($appUrlPath) && $appUrlPath !== ''
        ? rtrim($appUrlPath, '/')
        : '/';

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $cookiePath !== '' ? $cookiePath : '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}
