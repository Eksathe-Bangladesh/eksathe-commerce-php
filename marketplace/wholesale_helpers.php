<?php
require_once __DIR__ . '/order_helpers.php';

function mp_wholesale_unit_price(float $basePrice, array $pricing, int $quantity): float {
    foreach ([500, 200, 50] as $breakpoint) {
        $key = 'price_' . $breakpoint;
        if ($quantity >= $breakpoint && isset($pricing[$key]) && $pricing[$key] !== null && $pricing[$key] !== '') {
            return (float) $pricing[$key];
        }
    }
    return $basePrice;
}

function mp_wholesale_pricing(int $productId): array {
    $stmt = db()->prepare('SELECT minimum_order_quantity,price_50,price_200,price_500 FROM mp_product_wholesale_pricing WHERE product_id=?');
    $stmt->execute([$productId]);
    $pricing = $stmt->fetch();
    return $pricing ?: ['minimum_order_quantity' => 1, 'price_50' => null, 'price_200' => null, 'price_500' => null];
}

function mp_save_wholesale_pricing(int $productId, int $minimumOrderQuantity, array $prices): void {
    if ($minimumOrderQuantity < 1 || $minimumOrderQuantity > 1000000000) {
        throw new DomainException('সর্বনিম্ন অর্ডার পরিমাণ সঠিক নয়।');
    }
    $stmt = db()->prepare('SELECT price,stock FROM mp_products WHERE id=?');
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    if (!$product) {
        throw new DomainException('পণ্যটি পাওয়া যায়নি।');
    }
    if ((int) $product['stock'] > 0 && $minimumOrderQuantity > (int) $product['stock']) {
        throw new DomainException('সর্বনিম্ন অর্ডার পরিমাণ বর্তমান মজুতের চেয়ে বেশি হতে পারবে না।');
    }
    mp_validate_wholesale_tier_prices((float) $product['price'], $prices);
    $stmt = db()->prepare('INSERT INTO mp_product_wholesale_pricing (product_id,minimum_order_quantity,price_50,price_200,price_500) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE minimum_order_quantity=VALUES(minimum_order_quantity),price_50=VALUES(price_50),price_200=VALUES(price_200),price_500=VALUES(price_500)');
    $stmt->execute([$productId, $minimumOrderQuantity, $prices['price_50'], $prices['price_200'], $prices['price_500']]);
}

function mp_validate_wholesale_tier_prices(float $basePrice, array $prices): void {
    $previousPrice = $basePrice;
    foreach ([50, 200, 500] as $breakpoint) {
        $price = $prices['price_' . $breakpoint] ?? null;
        if ($price === null) {
            $prices['price_' . $breakpoint] = $previousPrice;
            continue;
        }
        if ($price <= 0 || $price > 9999999999.99 || $price > $previousPrice) {
            throw new DomainException('৫০+, ২০০+ ও ৫০০+ দামের প্রতিটি পরবর্তী স্তর আগের দামের সমান বা কম হতে হবে।');
        }
        $previousPrice = $price;
    }
}

function mp_submit_wholesale_quote(int $rfqId, int $sellerId, int $productId): void {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT * FROM mp_wholesale_rfqs WHERE id=? AND status='open' FOR UPDATE");
        $stmt->execute([$rfqId]);
        $rfq = $stmt->fetch();
        if (!$rfq) {
            throw new DomainException('এই RFQ-তে এখন আর দরপত্র দেওয়া যাবে না।');
        }
        if ((int) $rfq['buyer_id'] === $sellerId) {
            throw new DomainException('নিজের RFQ-তে দরপত্র দেওয়া যাবে না।');
        }

        $stmt = $pdo->prepare("SELECT p.id,p.seller_id,p.title,p.unit,p.price,p.stock,COALESCE(w.minimum_order_quantity,1) AS minimum_order_quantity,w.price_50,w.price_200,w.price_500 FROM mp_products p LEFT JOIN mp_product_wholesale_pricing w ON w.product_id=p.id WHERE p.id=? AND p.status='approved' FOR UPDATE");
        $stmt->execute([$productId]);
        $product = $stmt->fetch();
        if (!$product || (int) $product['seller_id'] !== $sellerId) {
            throw new DomainException('শুধু নিজের প্রকাশিত পণ্য দিয়ে দরপত্র দিতে পারবেন।');
        }
        if ($product['unit'] !== $rfq['unit']) {
            throw new DomainException('আপনার পণ্যের একক RFQ-এর এককের সঙ্গে মিলছে না।');
        }
        if ((int) $rfq['quantity'] < (int) $product['minimum_order_quantity']) {
            throw new DomainException('RFQ-এর পরিমাণ এই পণ্যের সর্বনিম্ন অর্ডার পরিমাণের নিচে।');
        }
        if ((int) $rfq['quantity'] > (int) $product['stock']) {
            throw new DomainException('RFQ-এর পরিমাণের জন্য পর্যাপ্ত মজুত নেই।');
        }

        $unitPrice = mp_wholesale_unit_price((float) $product['price'], $product, (int) $rfq['quantity']);
        $totalPrice = number_format($unitPrice * (int) $rfq['quantity'], 2, '.', '');
        if ((float) $totalPrice > 9999999999.99) {
            throw new DomainException('মোট অর্ডার মূল্য সর্বোচ্চ সীমা অতিক্রম করেছে।');
        }
        $stmt = $pdo->prepare("SELECT id,status FROM mp_wholesale_quotes WHERE rfq_id=? AND seller_id=? FOR UPDATE");
        $stmt->execute([$rfqId, $sellerId]);
        $existing = $stmt->fetch();
        if ($existing) {
            if ($existing['status'] !== 'pending') {
                throw new DomainException('এই RFQ-তে আপনার দরপত্র ইতিমধ্যে চূড়ান্ত হয়েছে।');
            }
            $stmt = $pdo->prepare('UPDATE mp_wholesale_quotes SET product_id=?,product_title=?,quantity=?,unit=?,unit_price=?,total_price=? WHERE id=?');
            $stmt->execute([$productId, $product['title'], $rfq['quantity'], $rfq['unit'], number_format($unitPrice, 2, '.', ''), $totalPrice, $existing['id']]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO mp_wholesale_quotes (rfq_id,seller_id,product_id,product_title,quantity,unit,unit_price,total_price,status) VALUES (?,?,?,?,?,?,?,?,'pending')");
            $stmt->execute([$rfqId, $sellerId, $productId, $product['title'], $rfq['quantity'], $rfq['unit'], number_format($unitPrice, 2, '.', ''), $totalPrice]);
        }
        mp_notify((int) $rfq['buyer_id'], $sellerId, 'wholesale_quote', 'RFQ-তে quotation এসেছে', 'আপনার RFQ-তে একজন সরবরাহকারী quotation জমা দিয়েছেন।', 'wholesale-rfq.php?id=' . $rfqId, 'rfq', $rfqId);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function mp_accept_wholesale_quote(int $rfqId, int $quoteId, int $buyerId): string {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM mp_wholesale_rfqs WHERE id=? FOR UPDATE');
        $stmt->execute([$rfqId]);
        $rfq = $stmt->fetch();
        if (!$rfq || (int) $rfq['buyer_id'] !== $buyerId || $rfq['status'] !== 'open') {
            throw new DomainException('এই RFQ গ্রহণযোগ্য অবস্থায় নেই অথবা এটি আপনার RFQ নয়।');
        }

        $stmt = $pdo->prepare('SELECT * FROM mp_wholesale_quotes WHERE id=? AND rfq_id=? AND status=\'pending\' FOR UPDATE');
        $stmt->execute([$quoteId, $rfqId]);
        $quote = $stmt->fetch();
        if (!$quote) {
            throw new DomainException('দরপত্রটি আর গ্রহণযোগ্য নয়।');
        }

        $stmt = $pdo->prepare("SELECT p.stock,p.status,p.title,p.unit FROM mp_products p WHERE p.id=? AND p.seller_id=? FOR UPDATE");
        $stmt->execute([$quote['product_id'], $quote['seller_id']]);
        $product = $stmt->fetch();
        if (!$product || $product['status'] !== 'approved' || $product['unit'] !== $rfq['unit'] || (int) $product['stock'] < (int) $rfq['quantity']) {
            throw new DomainException('দরপত্রের পণ্য আর প্রকাশিত নয় অথবা পর্যাপ্ত মজুত নেই।');
        }

        $stmt = $pdo->prepare('SELECT COALESCE(minimum_order_quantity,1) FROM mp_product_wholesale_pricing WHERE product_id=?');
        $stmt->execute([$quote['product_id']]);
        $minimumOrderQuantity = $stmt->fetchColumn();
        if ($minimumOrderQuantity === false) {
            $minimumOrderQuantity = 1;
        }
        if ((int) $rfq['quantity'] < (int) $minimumOrderQuantity) {
            throw new DomainException('পণ্যের সর্বনিম্ন অর্ডার পরিমাণ বদলে গেছে; দরপত্র গ্রহণ করা যাচ্ছে না।');
        }

        $stmt = $pdo->prepare("UPDATE mp_products SET stock=stock-? WHERE id=? AND status='approved' AND stock>=?");
        $stmt->execute([(int) $rfq['quantity'], $quote['product_id'], (int) $rfq['quantity']]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('মজুত বদলে গেছে। RFQ-তে নতুন দরপত্র চাইুন।');
        }

        $orderNumber = 'B2B-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));
        $checkoutGroupId = bin2hex(random_bytes(16));
        $stmt = $pdo->prepare('INSERT INTO orders (order_number,checkout_group_id,user_id,seller_id,address_id,recipient_name,recipient_phone,shipping_address,shipping_district,shipping_postal_code,subtotal,status,payment_method,payment_status) VALUES (?,?,?,?,NULL,?,?,?,?,?,?,\'pending\',\'cod\',\'not_required\')');
        $stmt->execute([
            $orderNumber,
            $checkoutGroupId,
            $buyerId,
            $quote['seller_id'],
            $rfq['recipient_name'],
            $rfq['recipient_phone'],
            $rfq['delivery_address'],
            $rfq['delivery_district'],
            $rfq['delivery_postal_code'],
            $quote['total_price'],
        ]);
        $orderId = (int) $pdo->lastInsertId();

        $stmt = $pdo->prepare('INSERT INTO order_items (order_id,product_id,product_title,unit,unit_price,quantity) VALUES (?,?,?,?,?,?)');
        $stmt->execute([$orderId, $quote['product_id'], $quote['product_title'], $quote['unit'], $quote['unit_price'], $quote['quantity']]);
        $stmt = $pdo->prepare('INSERT INTO order_status_history (order_id,previous_status,new_status,changed_by,note) VALUES (?,NULL,\'pending\',?,?)');
        $stmt->execute([$orderId, $buyerId, 'পাইকারি quotation গ্রহণ করে অর্ডার তৈরি হয়েছে।']);
        $stmt = $pdo->prepare("UPDATE mp_wholesale_quotes SET status=CASE WHEN id=? THEN 'accepted' ELSE 'rejected' END,order_id=CASE WHEN id=? THEN ? ELSE order_id END WHERE rfq_id=? AND status='pending'");
        $stmt->execute([$quoteId, $quoteId, $orderId, $rfqId]);
        $stmt = $pdo->prepare("UPDATE mp_wholesale_rfqs SET status='accepted',accepted_quote_id=?,order_id=? WHERE id=? AND status='open'");
        $stmt->execute([$quoteId, $orderId, $rfqId]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('RFQ গ্রহণ সম্পন্ন হয়নি। আবার চেষ্টা করুন।');
        }
        $stmt = $pdo->prepare('INSERT INTO audit_logs (actor_user_id,action,entity_type,entity_id,details) VALUES (?,?,?,?,?)');
        $stmt->execute([$buyerId, 'wholesale_quote_accepted', 'order', $orderId, json_encode(['rfq_id' => $rfqId, 'quote_id' => $quoteId, 'order_number' => $orderNumber], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        mp_notify((int) $quote['seller_id'], $buyerId, 'wholesale_order', 'পাইকারি quotation গৃহীত', 'আপনার quotation গ্রহণ করে অর্ডার ' . $orderNumber . ' তৈরি হয়েছে।', 'seller-orders.php', 'order', $orderId);
        mp_notify($buyerId, null, 'wholesale_order', 'পাইকারি অর্ডার তৈরি হয়েছে', 'quotation গ্রহণ করে অর্ডার ' . $orderNumber . ' তৈরি হয়েছে।', 'my-orders.php', 'order', $orderId);
        $pdo->commit();
        return $orderNumber;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
