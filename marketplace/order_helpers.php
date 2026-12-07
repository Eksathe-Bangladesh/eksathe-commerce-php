<?php
require_once __DIR__ . '/helpers.php';

function mp_notify(int $userId, ?int $actorId, string $type, string $title, string $body, string $link, string $entityType, int $entityId): void {
    $stmt = db()->prepare('INSERT INTO mp_notifications (user_id,actor_id,notification_type,title,body,link,entity_type,entity_id) VALUES (?,?,?,?,?,?,?,?)');
    $stmt->execute([$userId, $actorId, $type, $title, $body, $link, $entityType, $entityId]);
}

function mp_order_is_admin(array $user): bool {
    return in_array($user['role'] ?? '', ['super_admin', 'management_admin', 'board_admin', 'compliance_admin', 'documentation_admin', 'system_admin', 'finance_admin'], true);
}

function mp_order_status_labels(): array {
    return [
        'pending' => 'অপেক্ষমাণ',
        'confirmed' => 'নিশ্চিত',
        'packed' => 'প্যাকেট করা হয়েছে',
        'shipped' => 'পাঠানো হয়েছে',
        'delivered' => 'পৌঁছেছে',
        'completed' => 'সম্পন্ন',
        'cancelled' => 'বাতিল',
        'returned' => 'ফেরত',
    ];
}

function mp_payment_labels(): array {
    return ['cod' => 'ক্যাশ অন ডেলিভারি', 'bkash' => 'বিকাশ', 'nagad' => 'নগদ'];
}

function mp_order_transitions(string $status): array {
    return [
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['packed', 'cancelled'],
        'packed' => ['shipped'],
        'shipped' => ['delivered'],
        'delivered' => ['completed', 'returned'],
        'completed' => [],
        'cancelled' => [],
        'returned' => [],
    ][$status] ?? [];
}

function mp_notify_order_status_change(array $order, string $nextStatus, int $actorId): void {
    $statusLabel = mp_order_status_labels()[$nextStatus] ?? $nextStatus;
    $body = 'অর্ডার নম্বর ' . $order['order_number'] . ' — নতুন অবস্থা: ' . $statusLabel . '।';
    if ((int) $order['user_id'] !== $actorId) {
        mp_notify((int) $order['user_id'], $actorId, 'order_status', 'অর্ডারের অবস্থা হালনাগাদ', $body, 'my-orders.php', 'order', (int) $order['id']);
    }
    if ((int) $order['seller_id'] !== $actorId) {
        mp_notify((int) $order['seller_id'], $actorId, 'order_status', 'অর্ডারের অবস্থা হালনাগাদ', $body, 'seller-orders.php', 'order', (int) $order['id']);
    }
}

function mp_coupon_discount(array $coupon, float $subtotal): float {
    if ($subtotal < (float) $coupon['minimum_subtotal']) {
        throw new DomainException('এই coupon ব্যবহার করতে অর্ডারের ন্যূনতম মূল্য পূরণ হয়নি।');
    }
    $discount = $coupon['discount_type'] === 'percentage'
        ? $subtotal * (float) $coupon['discount_value'] / 100
        : (float) $coupon['discount_value'];
    if ($coupon['max_discount'] !== null) {
        $discount = min($discount, (float) $coupon['max_discount']);
    }
    return round(min($subtotal, $discount), 2);
}

function mp_preview_coupon(string $code, float $subtotal): float {
    $stmt = db()->prepare('SELECT * FROM mp_coupons WHERE code=? AND is_active=1');
    $stmt->execute([$code]);
    $coupon = $stmt->fetch();
    if (!$coupon
        || $coupon['starts_at'] !== null && strtotime($coupon['starts_at']) > time()
        || $coupon['expires_at'] !== null && strtotime($coupon['expires_at']) < time()
        || $coupon['usage_limit'] !== null && (int) $coupon['usage_count'] >= (int) $coupon['usage_limit']) {
        throw new DomainException('কুপনটি সঠিক নয়, মেয়াদোত্তীর্ণ অথবা ব্যবহারের সীমা পূর্ণ।');
    }
    return mp_coupon_discount($coupon, $subtotal);
}

function mp_place_orders(int $userId, array $address, string $paymentMethod, ?string $transactionId, ?string $couponCode = null): array {
    if (!in_array($paymentMethod, ['cod', 'bkash', 'nagad'], true)) {
        throw new DomainException('পেমেন্ট পদ্ধতি সঠিকভাবে নির্বাচন করুন।');
    }
    if ($paymentMethod === 'cod') {
        $transactionId = null;
    } elseif ($transactionId !== null) {
        $transactionId = strtoupper(trim($transactionId));
    }
    if ($paymentMethod === 'bkash' && MP_BKASH_NUMBER === '' || $paymentMethod === 'nagad' && MP_NAGAD_NUMBER === '') {
        throw new DomainException('এই মুহূর্তে নির্বাচিত মোবাইল পেমেন্ট পদ্ধতিটি কনফিগার করা নেই।');
    }
    if ($paymentMethod !== 'cod' && ($transactionId === null || !preg_match('/^[A-Za-z0-9-]{4,100}$/', $transactionId))) {
        throw new DomainException('সঠিক TrxID লিখুন।');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT ci.product_id,ci.quantity,p.seller_id,p.title,p.unit,p.price,p.stock,p.status FROM mp_cart_items ci JOIN mp_products p ON p.id=ci.product_id WHERE ci.user_id=? ORDER BY p.id FOR UPDATE');
        $stmt->execute([$userId]);
        $cartItems = $stmt->fetchAll();
        if (!$cartItems) {
            throw new DomainException('আপনার কার্টে কোনো পণ্য নেই।');
        }

        foreach ($cartItems as $item) {
            if ($item['status'] !== 'approved' || (int) $item['quantity'] < 1 || (int) $item['stock'] < (int) $item['quantity']) {
                throw new DomainException('কার্টের একটি বা একাধিক পণ্য আর উপলভ্য নেই বা পর্যাপ্ত মজুত নেই। কার্ট হালনাগাদ করে আবার চেষ্টা করুন।');
            }
        }
        $checkoutSubtotal = array_reduce($cartItems, static fn(float $sum, array $item): float => $sum + (float) $item['price'] * (int) $item['quantity'], 0.0);
        $coupon = null;
        $couponDiscount = 0.0;
        if ($couponCode !== null && $couponCode !== '') {
            $stmt = $pdo->prepare('SELECT * FROM mp_coupons WHERE code=? AND is_active=1 FOR UPDATE');
            $stmt->execute([$couponCode]);
            $coupon = $stmt->fetch();
            if (!$coupon
                || $coupon['starts_at'] !== null && strtotime($coupon['starts_at']) > time()
                || $coupon['expires_at'] !== null && strtotime($coupon['expires_at']) < time()
                || $coupon['usage_limit'] !== null && (int) $coupon['usage_count'] >= (int) $coupon['usage_limit']) {
                throw new DomainException('কুপনটি সঠিক নয়, মেয়াদোত্তীর্ণ অথবা ব্যবহারের সীমা পূর্ণ।');
            }
            $couponDiscount = mp_coupon_discount($coupon, $checkoutSubtotal);
            if ($couponDiscount <= 0) {
                throw new DomainException('এই coupon-এ ছাড় প্রযোজ্য নয়।');
            }
        }

        if (isset($address['id'])) {
            $stmt = $pdo->prepare('SELECT id,recipient_name,phone,address_line,district,postal_code FROM addresses WHERE id=? AND user_id=? FOR UPDATE');
            $stmt->execute([$address['id'], $userId]);
            $shippingAddress = $stmt->fetch();
            if (!$shippingAddress) {
                throw new DomainException('ডেলিভারির ঠিকানাটি পাওয়া যায়নি।');
            }
            $addressId = (int) $shippingAddress['id'];
        } else {
            $stmt = $pdo->prepare('INSERT INTO addresses (user_id,label,recipient_name,phone,address_line,district,postal_code) VALUES (?,?,?,?,?,?,?)');
            $stmt->execute([$userId, $address['label'], $address['recipient_name'], $address['phone'], $address['address_line'], $address['district'], $address['postal_code']]);
            $addressId = (int) $pdo->lastInsertId();
            $shippingAddress = $address;
        }

        $bySeller = [];
        foreach ($cartItems as $item) {
            $bySeller[(int) $item['seller_id']][] = $item;
        }

        $checkoutGroupId = bin2hex(random_bytes(16));
        if ($transactionId !== null) {
            $stmt = $pdo->prepare('SELECT checkout_group_id FROM orders WHERE transaction_id=? LIMIT 1');
            $stmt->execute([$transactionId]);
            if ($stmt->fetchColumn() !== false) {
                throw new DomainException('এই TrxID আগে ব্যবহার করা হয়েছে। নতুন TrxID দিন।');
            }
            try {
                $stmt = $pdo->prepare('INSERT INTO mp_payment_transactions (transaction_id,checkout_group_id,user_id,payment_method) VALUES (?,?,?,?)');
                $stmt->execute([$transactionId, $checkoutGroupId, $userId, $paymentMethod]);
            } catch (PDOException $exception) {
                if ((string) $exception->getCode() === '23000') {
                    throw new DomainException('এই TrxID আগে ব্যবহার করা হয়েছে। নতুন TrxID দিন।');
                }
                throw $exception;
            }
        }
        $createdOrders = [];
        $discountRemainingCents = (int) round($couponDiscount * 100);
        $sellerCount = count($bySeller);
        $sellerIndex = 0;
        foreach ($bySeller as $sellerId => $sellerItems) {
            $stmt = $pdo->prepare('SELECT COALESCE(SUM(p.price*ci.quantity),0) FROM mp_cart_items ci JOIN mp_products p ON p.id=ci.product_id WHERE ci.user_id=? AND p.seller_id=?');
            $stmt->execute([$userId, $sellerId]);
            $subtotal = $stmt->fetchColumn();
            $sellerIndex++;
            $sellerDiscountCents = $sellerIndex === $sellerCount
                ? $discountRemainingCents
                : min($discountRemainingCents, (int) round($couponDiscount * 100 * (float) $subtotal / $checkoutSubtotal));
            $discountRemainingCents -= $sellerDiscountCents;
            $sellerDiscount = $sellerDiscountCents / 100;
            $orderNumber = 'EKS-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));
            $paymentStatus = $paymentMethod === 'cod' ? 'not_required' : 'pending';
            $stmt = $pdo->prepare('INSERT INTO orders (order_number,checkout_group_id,user_id,seller_id,address_id,recipient_name,recipient_phone,shipping_address,shipping_district,shipping_postal_code,subtotal,status,payment_method,payment_status,transaction_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,\'pending\',?,?,?)');
            $stmt->execute([
                $orderNumber,
                $checkoutGroupId,
                $userId,
                $sellerId,
                $addressId,
                $shippingAddress['recipient_name'],
                $shippingAddress['phone'],
                $shippingAddress['address_line'],
                $shippingAddress['district'],
                $shippingAddress['postal_code'] ?: null,
                $subtotal,
                $paymentMethod,
                $paymentStatus,
                $transactionId,
            ]);
            $orderId = (int) $pdo->lastInsertId();
            if ($coupon) {
                $stmt = $pdo->prepare('INSERT INTO mp_order_coupon_discounts (order_id,coupon_id,discount_amount) VALUES (?,?,?)');
                $stmt->execute([$orderId, (int) $coupon['id'], number_format($sellerDiscount, 2, '.', '')]);
            }

            foreach ($sellerItems as $item) {
                $stmt = $pdo->prepare("UPDATE mp_products SET stock=stock-? WHERE id=? AND status='approved' AND stock>=?");
                $stmt->execute([(int) $item['quantity'], (int) $item['product_id'], (int) $item['quantity']]);
                if ($stmt->rowCount() !== 1) {
                    throw new DomainException('মজুত বদলে গেছে। কার্ট হালনাগাদ করে আবার চেষ্টা করুন।');
                }
                $stmt = $pdo->prepare('INSERT INTO order_items (order_id,product_id,product_title,unit,unit_price,quantity) VALUES (?,?,?,?,?,?)');
                $stmt->execute([$orderId, $item['product_id'], $item['title'], $item['unit'], $item['price'], $item['quantity']]);
            }

            $stmt = $pdo->prepare('INSERT INTO order_status_history (order_id,previous_status,new_status,changed_by,note) VALUES (?,NULL,\'pending\',?,?)');
            $stmt->execute([$orderId, $userId, 'অর্ডার তৈরি হয়েছে।']);
            mp_write_order_audit($pdo, $userId, 'order_created', $orderId, [
                'order_number' => $orderNumber,
                'checkout_group_id' => $checkoutGroupId,
                'subtotal' => $subtotal,
                'payment_method' => $paymentMethod,
            ]);
            mp_notify($sellerId, $userId, 'order_created', 'নতুন অর্ডার এসেছে', 'অর্ডার নম্বর ' . $orderNumber . ' আপনার কাছে এসেছে।', 'seller-orders.php', 'order', $orderId);
            mp_notify($userId, null, 'order_created', 'অর্ডার জমা হয়েছে', 'অর্ডার নম্বর ' . $orderNumber . ' জমা হয়েছে; পরবর্তী অবস্থা আমার অর্ডারে দেখুন।', 'my-orders.php', 'order', $orderId);
            $createdOrders[] = $orderNumber;
        }

        if ($coupon) {
            $stmt = $pdo->prepare('INSERT INTO mp_coupon_redemptions (coupon_id,user_id,checkout_group_id,discount_amount) VALUES (?,?,?,?)');
            $stmt->execute([(int) $coupon['id'], $userId, $checkoutGroupId, number_format($couponDiscount, 2, '.', '')]);
            $stmt = $pdo->prepare('UPDATE mp_coupons SET usage_count=usage_count+1 WHERE id=?');
            $stmt->execute([(int) $coupon['id']]);
        }
        $stmt = $pdo->prepare('DELETE FROM mp_cart_items WHERE user_id=?');
        $stmt->execute([$userId]);
        $pdo->commit();
        return $createdOrders;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function mp_transition_order(int $orderId, array $actor, string $nextStatus): void {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT checkout_group_id FROM orders WHERE id=?');
        $stmt->execute([$orderId]);
        $checkoutGroupId = $stmt->fetchColumn();
        if (!$checkoutGroupId) {
            throw new DomainException('অর্ডারটি পাওয়া যায়নি।');
        }
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE checkout_group_id=? ORDER BY id FOR UPDATE');
        $stmt->execute([$checkoutGroupId]);
        $groupOrders = $stmt->fetchAll();
        $order = null;
        foreach ($groupOrders as $groupOrder) {
            if ((int) $groupOrder['id'] === $orderId) {
                $order = $groupOrder;
                break;
            }
        }
        if (!$order) {
            throw new DomainException('অর্ডারটি পাওয়া যায়নি।');
        }

        $isAdmin = mp_order_is_admin($actor);
        $isBuyer = (int) $order['user_id'] === (int) $actor['id'];
        $isSeller = (int) $order['seller_id'] === (int) $actor['id'];
        if (!$isAdmin && !$isBuyer && !$isSeller) {
            throw new DomainException('এই অর্ডার পরিবর্তনের অনুমতি আপনার নেই।');
        }
        if (!in_array($nextStatus, mp_order_transitions($order['status']), true)) {
            throw new DomainException('এই অর্ডারের জন্য নির্বাচিত অবস্থায় যাওয়া বৈধ নয়।');
        }

        if ($nextStatus === 'confirmed') {
            if (!$isAdmin) {
                throw new DomainException('শুধু অ্যাডমিন অর্ডার নিশ্চিত করতে পারেন।');
            }
            if ($order['payment_method'] !== 'cod' && $order['payment_status'] !== 'verified') {
                throw new DomainException('মোবাইল পেমেন্ট যাচাই না হওয়া পর্যন্ত অর্ডার নিশ্চিত করা যাবে না।');
            }
        } elseif ($nextStatus === 'cancelled') {
            if (!$isAdmin && !($isBuyer && $order['status'] === 'pending')) {
                throw new DomainException('এই পর্যায়ে অর্ডার বাতিল করার অনুমতি নেই।');
            }
            $cancelCheckout = !$isAdmin && $isBuyer;
            if ($isAdmin && $order['status'] === 'pending' && $order['payment_method'] !== 'cod' && $order['payment_status'] !== 'verified') {
                $cancelCheckout = true;
            }
            if ($cancelCheckout) {
                foreach ($groupOrders as $groupOrder) {
                    if ($groupOrder['status'] !== 'pending') {
                        if (!$isAdmin) {
                            throw new DomainException('এই checkout-এর সব অর্ডার অপেক্ষমাণ থাকলেই ক্রেতা সম্পূর্ণ checkout বাতিল করতে পারবেন।');
                        }
                        $cancelCheckout = false;
                        break;
                    }
                    if (!$isAdmin && $groupOrder['payment_status'] === 'verified') {
                        throw new DomainException('যাচাইকৃত প্রিপেইড checkout বাতিল বা ফেরতের জন্য অ্যাডমিনের সঙ্গে যোগাযোগ করুন।');
                    }
                }
            }
            if ($cancelCheckout) {
                foreach ($groupOrders as $groupOrder) {
                    $stmt = $pdo->prepare('SELECT product_id,quantity FROM order_items WHERE order_id=? AND product_id IS NOT NULL');
                    $stmt->execute([$groupOrder['id']]);
                    foreach ($stmt->fetchAll() as $item) {
                        $stmt = $pdo->prepare('UPDATE mp_products SET stock=stock+? WHERE id=?');
                        $stmt->execute([(int) $item['quantity'], (int) $item['product_id']]);
                    }
                    $stmt = $pdo->prepare("UPDATE orders SET status='cancelled' WHERE id=?");
                    $stmt->execute([$groupOrder['id']]);
                    $stmt = $pdo->prepare('INSERT INTO order_status_history (order_id,previous_status,new_status,changed_by,note) VALUES (?,\'pending\',\'cancelled\',?,?)');
                    $note = $isAdmin ? 'অ্যাডমিনের মাধ্যমে checkout বাতিল হয়েছে।' : 'ক্রেতার অনুরোধে সম্পূর্ণ checkout বাতিল হয়েছে।';
                    $stmt->execute([$groupOrder['id'], $actor['id'], $note]);
                    mp_write_order_audit($pdo, (int) $actor['id'], 'order_status_changed', (int) $groupOrder['id'], [
                        'order_number' => $groupOrder['order_number'],
                        'from' => 'pending',
                        'to' => 'cancelled',
                        'checkout_group_id' => $checkoutGroupId,
                        'payment_status' => $groupOrder['payment_status'],
                    ]);
                    mp_notify_order_status_change($groupOrder, 'cancelled', (int) $actor['id']);
                }
                $pdo->commit();
                return;
            }
        } elseif (in_array($nextStatus, ['packed', 'shipped', 'delivered'], true)) {
            if (!$isAdmin && !$isSeller) {
                throw new DomainException('শুধু বিক্রেতা বা অ্যাডমিন অর্ডারের ডেলিভারি অবস্থা হালনাগাদ করতে পারেন।');
            }
        } elseif (in_array($nextStatus, ['completed', 'returned'], true) && !$isAdmin) {
            throw new DomainException('শুধু অ্যাডমিন এই অর্ডারের চূড়ান্ত অবস্থা নির্ধারণ করতে পারেন।');
        }

        if ($nextStatus === 'cancelled') {
            $stmt = $pdo->prepare('SELECT product_id,quantity FROM order_items WHERE order_id=? AND product_id IS NOT NULL');
            $stmt->execute([$orderId]);
            foreach ($stmt->fetchAll() as $item) {
                $stmt = $pdo->prepare('UPDATE mp_products SET stock=stock+? WHERE id=?');
                $stmt->execute([(int) $item['quantity'], (int) $item['product_id']]);
            }
        }

        $stmt = $pdo->prepare('UPDATE orders SET status=? WHERE id=?');
        $stmt->execute([$nextStatus, $orderId]);
        $statusNote = $nextStatus === 'cancelled' && $order['payment_status'] === 'verified'
            ? 'প্রিপেইড অর্থ ফেরত আলাদাভাবে সমন্বয় প্রয়োজন।'
            : null;
        $stmt = $pdo->prepare('INSERT INTO order_status_history (order_id,previous_status,new_status,changed_by,note) VALUES (?,?,?,?,?)');
        $stmt->execute([$orderId, $order['status'], $nextStatus, $actor['id'], $statusNote]);

        mp_write_order_audit($pdo, (int) $actor['id'], 'order_status_changed', $orderId, [
            'order_number' => $order['order_number'],
            'from' => $order['status'],
            'to' => $nextStatus,
            'payment_status' => $order['payment_status'],
        ]);
        $order['id'] = $orderId;
        mp_notify_order_status_change($order, $nextStatus, (int) $actor['id']);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function mp_verify_order_payment(int $orderId, array $actor, string $paymentStatus): void {
    if (!mp_order_is_admin($actor) || !in_array($paymentStatus, ['verified', 'rejected'], true)) {
        throw new DomainException('পেমেন্ট যাচাইয়ের অনুমতি নেই।');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT checkout_group_id FROM orders WHERE id=?');
        $stmt->execute([$orderId]);
        $checkoutGroupId = $stmt->fetchColumn();
        if (!$checkoutGroupId) {
            throw new DomainException('এই অর্ডারের কোনো যাচাই অপেক্ষমাণ মোবাইল পেমেন্ট নেই।');
        }
        $stmt = $pdo->prepare('SELECT id,order_number,checkout_group_id,user_id,seller_id,payment_method,payment_status,transaction_id,status FROM orders WHERE checkout_group_id=? ORDER BY id FOR UPDATE');
        $stmt->execute([$checkoutGroupId]);
        $groupOrders = $stmt->fetchAll();
        $order = null;
        foreach ($groupOrders as $groupOrder) {
            if ((int) $groupOrder['id'] === $orderId) {
                $order = $groupOrder;
                break;
            }
        }
        if (!$order || !in_array($order['payment_method'], ['bkash', 'nagad'], true) || $order['payment_status'] !== 'pending') {
            throw new DomainException('এই অর্ডারের কোনো যাচাই অপেক্ষমাণ মোবাইল পেমেন্ট নেই।');
        }
        foreach ($groupOrders as $groupOrder) {
            if (!in_array($groupOrder['payment_method'], ['bkash', 'nagad'], true) || $groupOrder['payment_status'] !== 'pending') {
                throw new DomainException('এই checkout-এর সব অর্ডারের পেমেন্ট একই সঙ্গে যাচাইযোগ্য অবস্থায় নেই।');
            }
            if ($groupOrder['status'] !== 'pending') {
                throw new DomainException('অর্ডারের অবস্থা বদলে যাওয়ায় এই checkout-এর পেমেন্ট যাচাই করা যাচ্ছে না।');
            }
            if ($groupOrder['transaction_id'] !== $order['transaction_id']) {
                throw new DomainException('এই checkout-এর অর্ডারগুলোর TrxID এক নয়; অ্যাডমিনকে যাচাই করতে বলুন।');
            }
        }
        $stmt = $pdo->prepare('SELECT COALESCE(SUM(subtotal),0) FROM orders WHERE checkout_group_id=?');
        $stmt->execute([$order['checkout_group_id']]);
        $checkoutTotal = $stmt->fetchColumn();
        $stmt = $pdo->prepare('UPDATE orders SET payment_status=?,payment_verified_by=?,payment_verified_at=NOW() WHERE checkout_group_id=?');
        $stmt->execute([$paymentStatus, $actor['id'], $order['checkout_group_id']]);
        mp_write_order_audit($pdo, (int) $actor['id'], 'order_payment_' . $paymentStatus, $orderId, [
            'order_number' => $order['order_number'],
            'checkout_group_id' => $order['checkout_group_id'],
            'orders_in_checkout' => count($groupOrders),
            'checkout_total' => $checkoutTotal,
            'transaction_id' => $order['transaction_id'],
        ]);
        $paymentTitle = $paymentStatus === 'verified' ? 'মোবাইল পেমেন্ট যাচাই হয়েছে' : 'মোবাইল পেমেন্ট যাচাই হয়নি';
        $paymentBody = 'অর্ডার নম্বর ' . $order['order_number'] . ' — ' . ($paymentStatus === 'verified' ? 'অ্যাডমিন পেমেন্ট যাচাই করেছেন।' : 'TrxID মিলেনি; পেমেন্ট তথ্য আবার জমা দিন।');
        mp_notify((int) $order['user_id'], (int) $actor['id'], 'payment_' . $paymentStatus, $paymentTitle, $paymentBody, 'my-orders.php', 'order', $orderId);
        foreach ($groupOrders as $groupOrder) {
            mp_notify((int) $groupOrder['seller_id'], (int) $actor['id'], 'payment_' . $paymentStatus, $paymentTitle, 'অর্ডার নম্বর ' . $groupOrder['order_number'] . ' — ' . ($paymentStatus === 'verified' ? 'ক্রেতার পেমেন্ট যাচাই হয়েছে।' : 'ক্রেতার পেমেন্ট যাচাই হয়নি।'), 'seller-orders.php', 'order', (int) $groupOrder['id']);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function mp_resubmit_order_payment(int $orderId, int $userId, string $paymentMethod, string $transactionId): void {
    $transactionId = strtoupper(trim($transactionId));
    if (!in_array($paymentMethod, ['bkash', 'nagad'], true) || !preg_match('/^[A-Za-z0-9-]{4,100}$/', $transactionId)) {
        throw new DomainException('পেমেন্ট পদ্ধতি অথবা TrxID সঠিক নয়।');
    }
    if ($paymentMethod === 'bkash' && MP_BKASH_NUMBER === '' || $paymentMethod === 'nagad' && MP_NAGAD_NUMBER === '') {
        throw new DomainException('এই মুহূর্তে নির্বাচিত মোবাইল পেমেন্ট পদ্ধতিটি কনফিগার করা নেই।');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT checkout_group_id FROM orders WHERE id=? AND user_id=?');
        $stmt->execute([$orderId, $userId]);
        $checkoutGroupId = $stmt->fetchColumn();
        if (!$checkoutGroupId) {
            throw new DomainException('শুধু বাতিল-চিহ্নিত পেমেন্টসহ অপেক্ষমাণ অর্ডারের তথ্য আবার জমা দেওয়া যাবে।');
        }
        $stmt = $pdo->prepare('SELECT id,status,payment_status FROM orders WHERE checkout_group_id=? ORDER BY id FOR UPDATE');
        $stmt->execute([$checkoutGroupId]);
        $groupOrders = $stmt->fetchAll();
        foreach ($groupOrders as $groupOrder) {
            if ($groupOrder['status'] !== 'pending' || $groupOrder['payment_status'] !== 'rejected') {
                throw new DomainException('শুধু বাতিল-চিহ্নিত পেমেন্টসহ অপেক্ষমাণ checkout-এর তথ্য আবার জমা দেওয়া যাবে।');
            }
            if ($groupOrder['transaction_id'] === $transactionId) {
                throw new DomainException('নতুন TrxID ব্যবহার করে আবার জমা দিন।');
            }
        }
        $stmt = $pdo->prepare('SELECT checkout_group_id FROM orders WHERE transaction_id=? AND checkout_group_id<>? LIMIT 1');
        $stmt->execute([$transactionId, $checkoutGroupId]);
        if ($stmt->fetchColumn() !== false) {
            throw new DomainException('এই TrxID আগে ব্যবহার করা হয়েছে। নতুন TrxID দিন।');
        }
        $stmt = $pdo->prepare('SELECT id FROM mp_payment_transactions WHERE transaction_id=? AND checkout_group_id<>? LIMIT 1 FOR UPDATE');
        $stmt->execute([$transactionId, $checkoutGroupId]);
        if ($stmt->fetchColumn() !== false) {
            throw new DomainException('এই TrxID আগে ব্যবহার করা হয়েছে। নতুন TrxID দিন।');
        }
        try {
            $stmt = $pdo->prepare('INSERT INTO mp_payment_transactions (transaction_id,checkout_group_id,user_id,payment_method) VALUES (?,?,?,?)');
            $stmt->execute([$transactionId, $checkoutGroupId, $userId, $paymentMethod]);
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                throw new DomainException('এই TrxID আগে ব্যবহার করা হয়েছে। নতুন TrxID দিন।');
            }
            throw $exception;
        }
        $stmt = $pdo->prepare("UPDATE orders SET payment_method=?,payment_status='pending',transaction_id=?,payment_verified_by=NULL,payment_verified_at=NULL WHERE checkout_group_id=? AND user_id=? AND status='pending' AND payment_status='rejected'");
        $stmt->execute([$paymentMethod, $transactionId, $checkoutGroupId, $userId]);
        if ($stmt->rowCount() < 1) {
            throw new DomainException('পেমেন্ট তথ্য হালনাগাদ করা যায়নি।');
        }
        mp_write_order_audit($pdo, $userId, 'order_payment_resubmitted', $orderId, [
            'checkout_group_id' => $checkoutGroupId,
            'payment_method' => $paymentMethod,
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function mp_write_order_audit(PDO $pdo, int $actorId, string $action, int $orderId, array $details): void {
    $stmt = $pdo->prepare('INSERT INTO audit_logs (actor_user_id,action,entity_type,entity_id,details) VALUES (?,?,?,?,?)');
    $stmt->execute([$actorId, $action, 'order', $orderId, json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
}

function mp_fetch_order(int $orderId): ?array {
    $stmt = db()->prepare('SELECT o.*,COALESCE(ocd.discount_amount,0) AS coupon_discount,buyer.full_name AS buyer_name,seller.full_name AS seller_name,(SELECT SUM(batch.subtotal-COALESCE(batch_coupon.discount_amount,0)) FROM orders batch LEFT JOIN mp_order_coupon_discounts batch_coupon ON batch_coupon.order_id=batch.id WHERE batch.checkout_group_id=o.checkout_group_id) AS checkout_total FROM orders o LEFT JOIN mp_order_coupon_discounts ocd ON ocd.order_id=o.id JOIN users buyer ON buyer.id=o.user_id JOIN users seller ON seller.id=o.seller_id WHERE o.id=?');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if (!$order) {
        return null;
    }
    $stmt = db()->prepare('SELECT product_title,unit,unit_price,quantity FROM order_items WHERE order_id=? ORDER BY id');
    $stmt->execute([$orderId]);
    $order['items'] = $stmt->fetchAll();
    $stmt = db()->prepare('SELECT previous_status,new_status,note,created_at FROM order_status_history WHERE order_id=? ORDER BY id');
    $stmt->execute([$orderId]);
    $order['history'] = $stmt->fetchAll();
    return $order;
}
