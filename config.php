<?php
declare(strict_types=1);

ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');
error_reporting(E_ALL);
ini_set('log_errors', '1');
if (!headers_sent()) {
    header('Content-Type: text/html; charset=UTF-8');
}

/*
 * একসাথে বাংলাদেশ — সাধারণ PHP ও MySQL প্রকল্প
 * চালুর আগে MySQL সংযোগের তথ্য ঠিক করুন।
 */
function app_config_value(string $key, string $default): string
{
    $environmentValue = getenv($key);
    if ($environmentValue !== false) {
        return $environmentValue;
    }

    static $localConfig = null;
    if ($localConfig === null) {
        $localConfigPath = __DIR__ . DIRECTORY_SEPARATOR . 'config.local.php';
        $loadedConfig = is_file($localConfigPath) ? require $localConfigPath : [];
        if (!is_array($loadedConfig)) {
            throw new RuntimeException('config.local.php must return an array.');
        }
        $localConfig = $loadedConfig;
    }

    $value = $localConfig[$key] ?? $default;
    if (!is_string($value)) {
        throw new RuntimeException('Configuration value must be a string: ' . $key);
    }
    return $value;
}

define('DB_HOST', app_config_value('DB_HOST', 'localhost'));
define('DB_NAME', app_config_value('DB_NAME', 'eksathe_bangladesh'));
define('DB_USER', app_config_value('DB_USER', ''));
define('DB_PASS', app_config_value('DB_PASS', ''));
if (DB_USER === '') {
    throw new RuntimeException('Database credentials are not configured. Set DB_USER in config.local.php or the environment.');
}
define('MP_BKASH_NUMBER', app_config_value('MP_BKASH_NUMBER', ''));
define('MP_NAGAD_NUMBER', app_config_value('MP_NAGAD_NUMBER', ''));
const APP_NAME = 'একসাথে বাংলাদেশ';
define('APP_URL', app_config_value('APP_URL', ''));
define('APP_ENV', app_config_value('APP_ENV', 'production'));
define('SESSION_IDLE_TIMEOUT', max(300, (int) app_config_value('SESSION_IDLE_TIMEOUT', '1800')));
ini_set('display_errors', APP_ENV === 'development' ? '1' : '0');

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $secure,
        'samesite' => 'Lax'
    ]);
    session_start();
}

if (isset($_SESSION['_last_activity']) && time() - (int) $_SESSION['_last_activity'] > SESSION_IDLE_TIMEOUT) {
    $wasAuthenticated = isset($_SESSION['user']);
    $_SESSION = [];
    session_regenerate_id(true);
    if ($wasAuthenticated) {
        $_SESSION['_flash']['error'] = 'নিরাপত্তার জন্য আপনার সেশন শেষ হয়েছে। আবার লগইন করুন।';
    }
}
$_SESSION['_last_activity'] = time();

define('CSP_NONCE', base64_encode(random_bytes(18)));
header('Content-Security-Policy: default-src \'self\'; script-src \'self\' \'nonce-' . CSP_NONCE . '\' https://cdn.jsdelivr.net; style-src \'self\' \'unsafe-inline\'; img-src \'self\' data:; font-src \'self\' data:; connect-src \'self\'; object-src \'none\'; base-uri \'self\'; form-action \'self\'; frame-ancestors \'self\'');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci',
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
    static $checked = false;
    static $validatedUser = null;
    static $checkedUserId = null;
    $sessionUser = $_SESSION['user'] ?? null;
    if (!is_array($sessionUser) || !isset($sessionUser['id'])) {
        return null;
    }
    $userId = (int) $sessionUser['id'];
    if ($checked && $checkedUserId === $userId) {
        return $validatedUser;
    }
    $checked = true;
    $checkedUserId = $userId;
    $stmt = db()->prepare('SELECT id,full_name,email,phone,role,status FROM users WHERE id=? LIMIT 1');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if (!$user || $user['status'] !== 'active') {
        unset($_SESSION['user']);
        session_regenerate_id(true);
        $validatedUser = null;
        return null;
    }
    if (($sessionUser['role'] ?? null) !== $user['role']) {
        session_regenerate_id(true);
    }
    $_SESSION['user'] = $user;
    $validatedUser = $user;
    return $validatedUser;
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
        405 => 'অনুরোধের পদ্ধতি সমর্থিত নয়',
        419 => 'নিরাপত্তা যাচাই ব্যর্থ',
        500 => 'সার্ভারে সমস্যা হয়েছে',
    ];
    $title = $titles[$status] ?? 'অনুরোধ সম্পন্ন হয়নি';
    http_response_code($status);
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
    }
    echo '<!doctype html><html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'
        . e($title) . '</title><style nonce="' . e(CSP_NONCE) . '">body{margin:0;padding:2rem;font:16px/1.6 system-ui,sans-serif;background:#f5f8f4;color:#1d2b22}.error{max-width:640px;margin:10vh auto;padding:2rem;background:#fff;border:1px solid #e1e9df;border-radius:16px}a{color:#126b45}</style></head><body><main class="error"><h1>'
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
