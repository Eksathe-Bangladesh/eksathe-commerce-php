<?php
require_once __DIR__ . '/communication_helpers.php';
header('Content-Type: application/json; charset=utf-8');

$user = current_user();
if (!$user) {
    http_response_code(401);
    echo json_encode(['error' => 'বার্তা দেখতে লগইন করুন।'], JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = (int) $user['id'];
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $threadId = filter_input(INPUT_GET, 'thread_id', FILTER_VALIDATE_INT);
    $afterId = filter_input(INPUT_GET, 'after_id', FILTER_VALIDATE_INT);
    if (!$threadId || $threadId < 1 || $afterId === false || $afterId === null || $afterId < 0) {
        http_response_code(400);
        echo json_encode(['error' => 'বার্তার অনুরোধটি সঠিক নয়।'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!mp_user_thread((int) $threadId, $userId)) {
        http_response_code(404);
        echo json_encode(['error' => 'বার্তার কথোপকথনটি পাওয়া যায়নি।'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $pdo = db();
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('UPDATE mp_conversation_messages SET read_at=NOW() WHERE thread_id=? AND recipient_id=? AND read_at IS NULL');
    $stmt->execute([(int) $threadId, $userId]);
    $stmt = $pdo->prepare("UPDATE mp_notifications SET read_at=NOW() WHERE user_id=? AND notification_type='message' AND entity_type='thread' AND entity_id=? AND read_at IS NULL");
    $stmt->execute([$userId, (int) $threadId]);
    $stmt = $pdo->prepare('SELECT m.id,m.sender_id,m.message_text,m.created_at,u.full_name AS sender_name FROM mp_conversation_messages m JOIN users u ON u.id=m.sender_id WHERE m.thread_id=? AND m.id>? ORDER BY m.id ASC LIMIT 100');
    $stmt->execute([(int) $threadId, (int) $afterId]);
    $messages = $stmt->fetchAll();
    $pdo->commit();
    echo json_encode(['messages' => $messages], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'এই অনুরোধটি সমর্থিত নয়।'], JSON_UNESCAPED_UNICODE);
    exit;
}

mp_verify();
$threadIdValue = $_POST['thread_id'] ?? '';
$messageValue = $_POST['message'] ?? '';
$threadId = is_string($threadIdValue) ? filter_var($threadIdValue, FILTER_VALIDATE_INT) : false;
$message = is_string($messageValue) ? trim($messageValue) : '';
if (!$threadId || $threadId < 1 || mb_strlen($message) < 1 || mb_strlen($message) > 2000) {
    http_response_code(422);
    echo json_encode(['error' => 'বার্তা ১–২০০০ অক্ষরের মধ্যে লিখুন।'], JSON_UNESCAPED_UNICODE);
    exit;
}

$thread = mp_user_thread((int) $threadId, $userId);
if (!$thread) {
    http_response_code(404);
    echo json_encode(['error' => 'বার্তার কথোপকথনটি পাওয়া যায়নি।'], JSON_UNESCAPED_UNICODE);
    exit;
}
$recipientId = $userId === (int) $thread['buyer_id'] ? (int) $thread['seller_id'] : (int) $thread['buyer_id'];
$pdo = db();
$pdo->beginTransaction();
$stmt = $pdo->prepare('INSERT INTO mp_conversation_messages (thread_id,sender_id,recipient_id,message_text) VALUES (?,?,?,?)');
$stmt->execute([(int) $threadId, $userId, $recipientId, $message]);
$messageId = (int) $pdo->lastInsertId();
$stmt = $pdo->prepare('UPDATE mp_conversation_threads SET updated_at=NOW() WHERE id=?');
$stmt->execute([(int) $threadId]);
mp_notify($recipientId, $userId, 'message', 'নতুন বার্তা', 'আপনার একটি নতুন বার্তা এসেছে।', 'messages.php?thread_id=' . (int) $threadId, 'thread', (int) $threadId);
$pdo->commit();
echo json_encode(['message_id' => $messageId], JSON_UNESCAPED_UNICODE);
