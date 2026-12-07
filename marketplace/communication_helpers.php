<?php
require_once __DIR__ . '/order_helpers.php';

function mp_unread_notification_count(int $userId): int {
    $stmt = db()->prepare('SELECT COUNT(*) FROM mp_notifications WHERE user_id=? AND read_at IS NULL');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

function mp_create_product_review(int $buyerId, int $productId, int $orderId, int $rating, string $reviewText): void {
    if ($rating < 1 || $rating > 5 || mb_strlen($reviewText) < 3 || mb_strlen($reviewText) > 3000) {
        throw new DomainException('১–৫ তারকা নির্বাচন করে ৩–৩০০০ অক্ষরের মধ্যে মতামত লিখুন।');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT o.seller_id,oi.product_id FROM orders o JOIN order_items oi ON oi.order_id=o.id WHERE o.id=? AND o.user_id=? AND o.status='completed' AND oi.product_id=? FOR UPDATE");
        $stmt->execute([$orderId, $buyerId, $productId]);
        $purchase = $stmt->fetch();
        if (!$purchase) {
            throw new DomainException('শুধু সম্পন্ন অর্ডারের কেনা পণ্যে যাচাইকৃত মতামত দেওয়া যাবে।');
        }

        $stmt = $pdo->prepare('SELECT id FROM mp_product_reviews WHERE order_id=? AND product_id=?');
        $stmt->execute([$orderId, $productId]);
        if ($stmt->fetchColumn()) {
            throw new DomainException('এই কেনাকাটার জন্য আপনি আগেই মতামত দিয়েছেন।');
        }

        $stmt = $pdo->prepare('INSERT INTO mp_product_reviews (product_id,order_id,buyer_id,rating,review_text) VALUES (?,?,?,?,?)');
        $stmt->execute([$productId, $orderId, $buyerId, $rating, $reviewText]);
        $reviewId = (int) $pdo->lastInsertId();
        mp_notify((int) $purchase['seller_id'], $buyerId, 'review', 'নতুন যাচাইকৃত পণ্য-মতামত', 'আপনার পণ্যে একজন ক্রেতা মতামত দিয়েছেন।', 'seller-reviews.php', 'review', $reviewId);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function mp_reply_to_product_review(int $reviewId, int $sellerId, string $reply): void {
    $reply = trim($reply);
    if (mb_strlen($reply) < 2 || mb_strlen($reply) > 3000) {
        throw new DomainException('বিক্রেতার উত্তর ২–৩০০০ অক্ষরের মধ্যে লিখুন।');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT r.buyer_id,r.seller_reply,r.product_id FROM mp_product_reviews r JOIN mp_products p ON p.id=r.product_id WHERE r.id=? AND p.seller_id=? FOR UPDATE');
        $stmt->execute([$reviewId, $sellerId]);
        $review = $stmt->fetch();
        if (!$review) {
            throw new DomainException('মতামতটি পাওয়া যায়নি অথবা এটি আপনার পণ্যের নয়।');
        }
        $stmt = $pdo->prepare('UPDATE mp_product_reviews SET seller_reply=?,replied_at=NOW() WHERE id=?');
        $stmt->execute([$reply, $reviewId]);
        if ($review['seller_reply'] === null) {
            mp_notify((int) $review['buyer_id'], $sellerId, 'review_reply', 'আপনার মতামতের উত্তর এসেছে', 'বিক্রেতা আপনার পণ্য-মতামতের উত্তর দিয়েছেন।', 'product.php?id=' . (int) $review['product_id'], 'review', $reviewId);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function mp_create_conversation(int $userId, string $contextType, int $contextId): int {
    if (!in_array($contextType, ['product', 'order'], true) || $contextId < 1) {
        throw new DomainException('বার্তার প্রসঙ্গটি সঠিক নয়।');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($contextType === 'product') {
            $stmt = $pdo->prepare("SELECT id,seller_id FROM mp_products WHERE id=? AND status='approved' FOR UPDATE");
            $stmt->execute([$contextId]);
            $product = $stmt->fetch();
            if (!$product) {
                throw new DomainException('পণ্যটি পাওয়া যায়নি।');
            }
            $sellerId = (int) $product['seller_id'];
            if ($sellerId === $userId) {
                throw new DomainException('নিজের পণ্যে বার্তা পাঠানো যাবে না।');
            }
            $buyerId = $userId;
            $productId = $contextId;
            $orderId = null;
            $scopeKey = 'product:' . $contextId;
        } else {
            $stmt = $pdo->prepare('SELECT id,user_id,seller_id FROM orders WHERE id=? FOR UPDATE');
            $stmt->execute([$contextId]);
            $order = $stmt->fetch();
            if (!$order || !in_array($userId, [(int) $order['user_id'], (int) $order['seller_id']], true)) {
                throw new DomainException('অর্ডারটি পাওয়া যায়নি অথবা এটি আপনার অর্ডার নয়।');
            }
            $buyerId = (int) $order['user_id'];
            $sellerId = (int) $order['seller_id'];
            $productId = null;
            $orderId = $contextId;
            $scopeKey = 'order:' . $contextId;
        }

        $stmt = $pdo->prepare('INSERT INTO mp_conversation_threads (context_type,scope_key,product_id,order_id,buyer_id,seller_id) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
        $stmt->execute([$contextType, $scopeKey, $productId, $orderId, $buyerId, $sellerId]);
        $threadId = (int) $pdo->lastInsertId();
        if ($threadId < 1) {
            $stmt = $pdo->prepare('SELECT id FROM mp_conversation_threads WHERE buyer_id=? AND seller_id=? AND scope_key=?');
            $stmt->execute([$buyerId, $sellerId, $scopeKey]);
            $threadId = (int) $stmt->fetchColumn();
        }
        $pdo->commit();
        return $threadId;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function mp_user_thread(int $threadId, int $userId): ?array {
    $stmt = db()->prepare('SELECT t.*,p.title AS product_title,o.order_number,b.full_name AS buyer_name,s.full_name AS seller_name FROM mp_conversation_threads t LEFT JOIN mp_products p ON p.id=t.product_id LEFT JOIN orders o ON o.id=t.order_id JOIN users b ON b.id=t.buyer_id JOIN users s ON s.id=t.seller_id WHERE t.id=? AND (t.buyer_id=? OR t.seller_id=?)');
    $stmt->execute([$threadId, $userId, $userId]);
    return $stmt->fetch() ?: null;
}

function mp_user_conversations(int $userId, int $limit = 20, int $offset = 0): array {
    if ($limit < 1 || $offset < 0) {
        throw new InvalidArgumentException('Conversation pagination values are invalid.');
    }
    $stmt = db()->prepare('SELECT t.id,t.context_type,t.product_id,t.order_id,t.updated_at,p.title AS product_title,o.order_number,CASE WHEN t.buyer_id=? THEN s.full_name ELSE b.full_name END AS other_name,(SELECT m.message_text FROM mp_conversation_messages m WHERE m.thread_id=t.id ORDER BY m.id DESC LIMIT 1) AS last_message,(SELECT COUNT(*) FROM mp_conversation_messages unread WHERE unread.thread_id=t.id AND unread.recipient_id=? AND unread.read_at IS NULL) AS unread_count FROM mp_conversation_threads t LEFT JOIN mp_products p ON p.id=t.product_id LEFT JOIN orders o ON o.id=t.order_id JOIN users b ON b.id=t.buyer_id JOIN users s ON s.id=t.seller_id WHERE t.buyer_id=? OR t.seller_id=? ORDER BY t.updated_at DESC LIMIT ? OFFSET ?');
    $stmt->bindValue(1, $userId, PDO::PARAM_INT);
    $stmt->bindValue(2, $userId, PDO::PARAM_INT);
    $stmt->bindValue(3, $userId, PDO::PARAM_INT);
    $stmt->bindValue(4, $userId, PDO::PARAM_INT);
    $stmt->bindValue(5, $limit, PDO::PARAM_INT);
    $stmt->bindValue(6, $offset, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}
