<?php
require_once __DIR__ . '/order_helpers.php';
require_admin();
$user = current_user();
$errors = [];
$success = flash('success');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_verify();
    $action = $_POST['action'] ?? '';
    $orderIdValue = $_POST['order_id'] ?? '';
    $orderId = is_string($orderIdValue) ? filter_var($orderIdValue, FILTER_VALIDATE_INT) : false;
    if (!$orderId || $orderId < 1) {
        $errors[] = 'অর্ডারটি সঠিকভাবে নির্বাচন করুন।';
    } elseif ($action === 'transition') {
        $nextStatus = $_POST['status'] ?? '';
        if (!is_string($nextStatus)) {
            $errors[] = 'অর্ডারের অবস্থা সঠিক নয়।';
        } else {
            try {
                mp_transition_order((int) $orderId, $user, $nextStatus);
                flash('success', 'অর্ডারের অবস্থা হালনাগাদ হয়েছে।');
                redirect('admin-orders.php');
            } catch (DomainException $exception) {
                $errors[] = $exception->getMessage();
            }
        }
    } elseif ($action === 'payment') {
        $paymentStatus = $_POST['payment_status'] ?? '';
        if (!is_string($paymentStatus)) {
            $errors[] = 'পেমেন্টের অবস্থা সঠিক নয়।';
        } else {
            try {
                mp_verify_order_payment((int) $orderId, $user, $paymentStatus);
                flash('success', $paymentStatus === 'verified' ? 'পেমেন্ট যাচাই করে অনুমোদন দেওয়া হয়েছে।' : 'পেমেন্ট যাচাই হয়নি হিসেবে চিহ্নিত হয়েছে।');
                redirect('admin-orders.php');
            } catch (DomainException $exception) {
                $errors[] = $exception->getMessage();
            }
        }
    } else {
        $errors[] = 'অনুরোধটি সঠিক নয়।';
    }
}

$countStmt = db()->prepare('SELECT COUNT(*) FROM orders');
$countStmt->execute();
$pagination = mp_page_state((int) $countStmt->fetchColumn(), 20);
$stmt = db()->prepare('SELECT o.*,COALESCE(ocd.discount_amount,0) AS coupon_discount,buyer.full_name AS buyer_name,seller.full_name AS seller_name,(SELECT SUM(batch.subtotal-COALESCE(batch_coupon.discount_amount,0)) FROM orders batch LEFT JOIN mp_order_coupon_discounts batch_coupon ON batch_coupon.order_id=batch.id WHERE batch.checkout_group_id=o.checkout_group_id) AS checkout_total FROM orders o LEFT JOIN mp_order_coupon_discounts ocd ON ocd.order_id=o.id JOIN users buyer ON buyer.id=o.user_id JOIN users seller ON seller.id=o.seller_id ORDER BY o.created_at DESC LIMIT ? OFFSET ?');
$stmt->bindValue(1, $pagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(2, $pagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$orders = $stmt->fetchAll();
$statusLabels = mp_order_status_labels();
$paymentLabels = mp_payment_labels();

$pageTitle = 'অর্ডার ব্যবস্থাপনা';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4"><h1 class="mp-heading mb-0">অর্ডার ও পেমেন্ট ব্যবস্থাপনা</h1><div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-success" href="admin-dashboard.php">ড্যাশবোর্ড</a><a class="btn btn-outline-success" href="admin-orders-export.php">CSV রপ্তানি</a></div></div>
 <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <?php if (!$orders): ?>
  <div class="mp-empty"><div>📦</div><h2 class="h4">এখনো কোনো অর্ডার নেই</h2></div>
 <?php else: ?>
  <div class="vstack gap-3">
   <?php foreach ($orders as $order): ?>
    <?php
    $transitions = mp_order_transitions($order['status']);
    if ($order['payment_method'] !== 'cod' && $order['payment_status'] !== 'verified') {
        $transitions = array_values(array_filter($transitions, static fn(string $status): bool => $status !== 'confirmed'));
    }
    ?>
    <article class="wholesale-panel">
     <div class="d-flex flex-wrap justify-content-between gap-3">
      <div>
       <h2 class="h5 mb-1">অর্ডার <?= e($order['order_number']) ?></h2>
       <p class="small text-muted mb-0">ক্রেতা: <?= e($order['buyer_name']) ?> · বিক্রেতা: <?= e($order['seller_name']) ?> · <?= e(date('d/m/Y H:i', strtotime($order['created_at']))) ?></p>
       <p class="small mb-0"><?= e($order['recipient_name']) ?>, <?= e($order['recipient_phone']) ?> · <?= e($order['shipping_district']) ?>, <?= e($order['shipping_address']) ?></p>
      </div>
      <div class="text-end"><span class="badge text-bg-success"><?= e($statusLabels[$order['status']] ?? $order['status']) ?></span><div class="fw-bold mt-1">৳<?= number_format(max(0, (float) $order['subtotal'] - (float) ($order['coupon_discount'] ?? 0)), 2) ?></div><?php if ((float) ($order['coupon_discount'] ?? 0) > 0): ?><small class="text-muted">Coupon ছাড় ৳<?= number_format((float) $order['coupon_discount'], 2) ?></small><?php endif; ?></div>
     </div>
     <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mt-3">
      <div>
       <div>পেমেন্ট: <?= e($paymentLabels[$order['payment_method']] ?? $order['payment_method']) ?> · <?= e(['not_required' => 'প্রযোজ্য নয় (COD)', 'pending' => 'যাচাই অপেক্ষমাণ', 'verified' => 'যাচাইকৃত', 'rejected' => 'যাচাই হয়নি'][$order['payment_status']] ?? $order['payment_status']) ?></div>
       <?php if ($order['transaction_id']): ?><div class="small">TrxID: <strong><?= e($order['transaction_id']) ?></strong> · checkout মোট ৳<?= number_format((float) $order['checkout_total'], 2) ?></div><?php endif; ?>
       <a class="btn btn-sm btn-outline-success mt-2" href="invoice.php?id=<?= (int) $order['id'] ?>">ইনভয়েস</a>
      </div>
      <div class="d-flex flex-wrap gap-2">
       <?php if ($order['payment_status'] === 'pending'): ?>
        <form method="post" class="d-flex gap-2">
         <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
         <input type="hidden" name="action" value="payment">
         <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
         <button class="btn btn-sm btn-success" name="payment_status" value="verified" type="submit">পেমেন্ট যাচাই ও অনুমোদন</button>
         <button class="btn btn-sm btn-outline-danger" name="payment_status" value="rejected" type="submit">যাচাই হয়নি</button>
        </form>
       <?php endif; ?>
       <?php if ($transitions): ?>
        <form method="post" class="d-flex gap-2">
         <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
         <input type="hidden" name="action" value="transition">
         <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
         <label class="visually-hidden" for="nextStatus<?= (int) $order['id'] ?>">পরবর্তী অবস্থা</label>
         <select class="form-select form-select-sm" id="nextStatus<?= (int) $order['id'] ?>" name="status">
          <?php foreach ($transitions as $transition): ?><option value="<?= e($transition) ?>"><?= e($statusLabels[$transition]) ?></option><?php endforeach; ?>
         </select>
         <button class="btn btn-sm btn-outline-success text-nowrap" type="submit">অবস্থা হালনাগাদ</button>
        </form>
       <?php endif; ?>
      </div>
     </div>
    </article>
   <?php endforeach; ?>
  </div>
 <?php endif; ?>
 <?= mp_pagination_markup($pagination['page'], $pagination['page_count']) ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
