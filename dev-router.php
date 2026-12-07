<?php
declare(strict_types=1);

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = is_string($requestPath) ? str_replace('\\', '/', rawurldecode($requestPath)) : '/';
$normalizedPath = strtolower($path);

if ($normalizedPath === '/backup.sql' || $normalizedPath === '/storage' || str_starts_with($normalizedPath, '/storage/')) {
    http_response_code(404);
    exit;
}

if (str_starts_with($normalizedPath, '/uploads/') && preg_match('/\.(?:php[0-9]?|phtml|phar)$/', $normalizedPath)) {
    http_response_code(404);
    exit;
}

return false;
