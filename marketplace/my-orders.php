<?php
require_once __DIR__ . '/order_helpers.php';
mp_require_seller();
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
    } elseif ($action === 'cancel') {
        try {
            mp_transition_order((int) $orderId, $user, 'cancelled');
            flash('success', 'অর্ডারটি বাতিল হয়েছে এবং মজুত ফিরিয়ে দেওয়া হয়েছে।');
            redirect('my-orders.php');
        } catch (DomainException $exception) {
            $errors[] = $exception->getMessage();
        }
    } elseif ($action === 'resubmit_payment') {
        $method = $_POST['payment_method'] ?? '';
        $trxId = $_POST['transaction_id'] ?? '';
        if (!is_string($method) || !is_string($trxId)) {
            $errors[] = 'পেমেন্টের তথ্য সঠিক নয়।';
        } else {
            try {
                mp_resubmit_order_payment((int) $orderId, (int) $user['id'], $method, trim($trxId));
                flash('success', 'পেমেন্টের তথ্য পুনরায় যাচাইয়ের জন্য জমা হয়েছে।');
                redirect('my-orders.php');
            } catch (DomainException $exception) {
                $errors[] = $exception->getMessage();
            }
        }
    } else {
        $errors[] = 'অনুরোধটি সঠিক নয়।';
    }
}

$countStmt = db()->prepare('SELECT COUNT(*) FROM orders WHERE user_id=?');
$countStmt->execute([(int) $user['id']]);
$pagination = mp_page_state((int) $countStmt->fetchColumn(), 20);
$stmt = db()->prepare('SELECT o.*,COALESCE(ocd.discount_amount,0) AS coupon_discount,seller.full_name AS seller_name,(SELECT SUM(batch.subtotal-COALESCE(batch_coupon.discount_amount,0)) FROM orders batch LEFT JOIN mp_order_coupon_discounts batch_coupon ON batch_coupon.order_id=batch.id WHERE batch.checkout_group_id=o.checkout_group_id) AS checkout_total FROM orders o LEFT JOIN mp_order_coupon_discounts ocd ON ocd.order_id=o.id JOIN users seller ON seller.id=o.seller_id WHERE o.user_id=? ORDER BY o.created_at DESC LIMIT ? OFFSET ?');
$stmt->bindValue(1, (int) $user['id'], PDO::PARAM_INT);
$stmt->bindValue(2, $pagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(3, $pagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$orders = $stmt->fetchAll();
$statusLabels = mp_order_status_labels();
$paymentLabels = mp_payment_labels();

$pageTitle = 'আমার অর্ডার';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <h1 class="mp-heading">আমার অর্ডার</h1>
 <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <?php if (!$orders): ?>
  <div class="mp-empty"><div>📦</div><h2 class="h4">এখনো কোনো অর্ডার নেই</h2><a class="btn btn-success" href="index.php">পণ্য খুঁজুন</a></div>
 <?php else: ?>
  <div class="vstack gap-3">
   <?php foreach ($orders as $order): ?>
    <article class="wholesale-panel">
     <div class="d-flex flex-wrap justify-content-between gap-3">
      <div><h2 class="h5 mb-1">অর্ডার <?= e($order['order_number']) ?></h2><p class="small text-muted mb-0"><?= e(date('d/m/Y H:i', strtotime($order['created_at']))) ?> · বিক্রেতা: <?= e($order['seller_name']) ?></p></div>
      <div class="text-end"><span class="badge text-bg-success"><?= e($statusLabels[$order['status']] ?? $order['status']) ?></span><div class="fw-bold mt-1">৳<?= number_format(max(0, (float) $order['subtotal'] - (float) ($order['coupon_discount'] ?? 0)), 2) ?></div><?php if ((float) ($order['coupon_discount'] ?? 0) > 0): ?><small class="text-muted">Coupon ছাড় ৳<?= number_format((float) $order['coupon_discount'], 2) ?></small><?php endif; ?></div>
     </div>
     <p class="mt-3 mb-2">পেমেন্ট: <?= e($paymentLabels[$order['payment_method']] ?? $order['payment_method']) ?> · <?= e(['not_required' => 'COD', 'pending' => 'যাচাই অপেক্ষমাণ', 'verified' => 'যাচাইকৃত', 'rejected' => 'যাচাই হয়নি'][$order['payment_status']] ?? $order['payment_status']) ?><?php if ($order['payment_method'] !== 'cod'): ?> · সব বিক্রেতার অর্ডারসহ checkout মোট ৳<?= number_format((float) $order['checkout_total'], 2) ?><?php endif; ?></p>
     <?php if ($order['payment_method'] === 'bkash' && in_array($order['payment_status'], ['pending', 'rejected'], true)): ?><p class="small text-muted">বিকাশ Send Money নম্বর: <?= e(MP_BKASH_NUMBER) ?> · checkout-এ পরিশোধযোগ্য ৳<?= number_format((float) $order['checkout_total'], 2) ?>। TrxID যাচাইয়ের পর অর্ডার নিশ্চিত হবে।</p><?php endif; ?>
     <?php if ($order['transaction_id']): ?><p class="small">TrxID: <?= e($order['transaction_id']) ?></p><?php endif; ?>
     <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-sm btn-outline-success" href="invoice.php?id=<?= (int) $order['id'] ?>">ইনভয়েস দেখুন/প্রিন্ট</a>
      <form method="post" action="messages.php"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>"><button class="btn btn-sm btn-outline-primary" type="submit">বিক্রেতাকে বার্তা দিন</button></form>
      <?php if ($order['status'] === 'pending' && $order['payment_status'] !== 'verified'): ?>
       <form method="post">
        <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
        <button class="btn btn-sm btn-outline-danger" type="submit">সম্পূর্ণ checkout বাতিল</button>
       </form>
      <?php elseif ($order['status'] === 'pending' && $order['payment_status'] === 'verified'): ?>
        <span class="small text-muted">যাচাইকৃত প্রিপেইড অর্ডার বাতিল/ফেরতের জন্য অ্যাডমিনের সঙ্গে যোগাযোগ করুন।</span>
      <?php endif; ?>
     </div>
     <?php if ($order['status'] === 'pending' && $order['payment_status'] === 'rejected'): ?>
      <form method="post" class="row g-2 mt-3">
       <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
       <input type="hidden" name="action" value="resubmit_payment">
       <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
       <div class="col-md-3"><label class="form-label" for="method<?= (int) $order['id'] ?>">পেমেন্ট পদ্ধতি</label><select class="form-select" id="method<?= (int) $order['id'] ?>" name="payment_method" required><?php if (MP_BKASH_NUMBER !== ''): ?><option value="bkash">বিকাশ</option><?php endif; ?></select></div>
       <div class="col-md-5"><label class="form-label" for="trx<?= (int) $order['id'] ?>">নতুন TrxID</label><input class="form-control" id="trx<?= (int) $order['id'] ?>" name="transaction_id" maxlength="100" required></div>
       <div class="col-md-4 d-flex align-items-end"><button class="btn btn-outline-success" type="submit">পেমেন্ট তথ্য আবার পাঠান</button></div>
      </form>
     <?php endif; ?>
    </article>
   <?php endforeach; ?>
  </div>
 <?php endif; ?>
 <?= mp_pagination_markup($pagination['page'], $pagination['page_count']) ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
