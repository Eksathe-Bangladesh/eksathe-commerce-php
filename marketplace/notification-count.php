<?php
require_once __DIR__ . '/communication_helpers.php';
header('Content-Type: application/json; charset=utf-8');
$user = current_user();
if (!$user) {
    http_response_code(401);
    echo json_encode(['error' => 'নোটিশ দেখতে লগইন করুন।'], JSON_UNESCAPED_UNICODE);
    exit;
}
echo json_encode(['unread_count' => mp_unread_notification_count((int) $user['id'])], JSON_UNESCAPED_UNICODE);
