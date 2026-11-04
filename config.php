<?php
declare(strict_types=1);

/*
 * একসাথে বাংলাদেশ — সাধারণ PHP ও MySQL প্রকল্প
 * চালুর আগে MySQL সংযোগের তথ্য ঠিক করুন।
 */
const DB_HOST = 'localhost';
const DB_NAME = 'eksathe_bangladesh';
const DB_USER = 'root';
const DB_PASS = '';
const MP_BKASH_NUMBER = '';
const MP_NAGAD_NUMBER = '';
const APP_NAME = 'একসাথে বাংলাদেশ';
const APP_URL = ''; // উদাহরণ: https://example.com; আপেক্ষিক পথের জন্য ফাঁকা রাখুন

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $secure,
        'samesite' => 'Lax'
    ]);
    session_start();
}

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function redirect(string $path): never {
    header('Location: ' . $path);
    exit;
}
function csrf_token(): string {
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['_csrf'];
}
function verify_csrf(): void {
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        app_abort(419, 'ফর্মের নিরাপত্তা টোকেনটি মেয়াদোত্তীর্ণ বা সঠিক নয়। আবার চেষ্টা করুন।');
    }
}
function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}
function require_login(): void {
    if (!current_user()) {
        $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        redirect(str_contains($scriptName, '/marketplace/') ? '../login.php' : 'login.php');
    }
}
function require_admin(): void {
    require_login();
    $role = current_user()['role'] ?? 'guest';
    if (!in_array($role, ['super_admin','management_admin','board_admin','compliance_admin','documentation_admin','system_admin','finance_admin'], true)) {
        app_abort(403, 'এই পৃষ্ঠা দেখার অনুমতি আপনার নেই।');
    }
}

function app_abort(int $status, string $message): never {
    $titles = [
        400 => 'অনুরোধটি সঠিক নয়',
        403 => 'প্রবেশাধিকার নেই',
        404 => 'পৃষ্ঠা পাওয়া যায়নি',
        419 => 'নিরাপত্তা যাচাই ব্যর্থ',
        500 => 'সার্ভারে সমস্যা হয়েছে',
    ];
    $title = $titles[$status] ?? 'অনুরোধ সম্পন্ন হয়নি';
    http_response_code($status);
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
    }
    echo '<!doctype html><html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'
        . e($title) . '</title><style>body{margin:0;padding:2rem;font:16px/1.6 system-ui,sans-serif;background:#f5f8f4;color:#1d2b22}.error{max-width:640px;margin:10vh auto;padding:2rem;background:#fff;border:1px solid #e1e9df;border-radius:16px}a{color:#126b45}</style></head><body><main class="error"><h1>'
        . e($title) . '</h1><p>' . e($message) . '</p><a href="index.php">হোমে ফিরে যান</a></main></body></html>';
    exit;
}

set_exception_handler(static function (Throwable $exception): void {
    error_log((string) $exception);
    app_abort(500, 'দুঃখিত, অনুরোধটি সম্পন্ন করা যায়নি। কিছুক্ষণ পরে আবার চেষ্টা করুন।');
});

function flash(string $key, ?string $message = null): ?string {
    if ($message !== null) { $_SESSION['_flash'][$key] = $message; return null; }
    $value = $_SESSION['_flash'][$key] ?? null;
    unset($_SESSION['_flash'][$key]);
    return $value;
}
