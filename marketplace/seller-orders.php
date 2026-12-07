<?php
require_once __DIR__ . '/order_helpers.php';
mp_require_seller();
$user = current_user();
$errors = [];
$success = flash('success');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_verify();
    $orderIdValue = $_POST['order_id'] ?? '';
    $nextStatus = $_POST['status'] ?? '';
    $orderId = is_string($orderIdValue) ? filter_var($orderIdValue, FILTER_VALIDATE_INT) : false;
    if (!$orderId || !is_string($nextStatus)) {
        $errors[] = 'অর্ডারের তথ্য সঠিক নয়।';
    } else {
        try {
            mp_transition_order((int) $orderId, $user, $nextStatus);
            flash('success', 'অর্ডারের অবস্থা হালনাগাদ হয়েছে।');
            redirect('seller-orders.php');
        } catch (DomainException $exception) {
            $errors[] = $exception->getMessage();
        }
    }
}

$countStmt = db()->prepare('SELECT COUNT(*) FROM orders WHERE seller_id=?');
$countStmt->execute([(int) $user['id']]);
$pagination = mp_page_state((int) $countStmt->fetchColumn(), 20);
$stmt = db()->prepare('SELECT o.*,COALESCE(ocd.discount_amount,0) AS coupon_discount,buyer.full_name AS buyer_name,(SELECT COUNT(*) FROM order_items oi WHERE oi.order_id=o.id) AS item_count FROM orders o LEFT JOIN mp_order_coupon_discounts ocd ON ocd.order_id=o.id JOIN users buyer ON buyer.id=o.user_id WHERE o.seller_id=? ORDER BY o.created_at DESC LIMIT ? OFFSET ?');
$stmt->bindValue(1, (int) $user['id'], PDO::PARAM_INT);
$stmt->bindValue(2, $pagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(3, $pagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$orders = $stmt->fetchAll();
$statusLabels = mp_order_status_labels();
$paymentLabels = mp_payment_labels();

$pageTitle = 'বিক্রেতার অর্ডার';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <h1 class="mp-heading">বিক্রেতার অর্ডার</h1>
 <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <?php if (!$orders): ?>
  <div class="mp-empty"><div>📦</div><h2 class="h4">আপনার কোনো অর্ডার নেই</h2></div>
 <?php else: ?>
  <div class="table-responsive admin-table">
   <table class="table align-middle mb-0">
    <thead><tr><th>অর্ডার</th><th>ক্রেতা</th><th>পণ্য</th><th>মোট</th><th>পেমেন্ট</th><th>অবস্থা</th><th>পদক্ষেপ</th></tr></thead>
    <tbody>
     <?php foreach ($orders as $order): ?>
      <?php $transitions = array_values(array_intersect(mp_order_transitions($order['status']), ['packed', 'shipped', 'delivered'])); ?>
      <tr>
       <td><?= e($order['order_number']) ?><div class="small text-muted"><?= e(date('d/m/Y', strtotime($order['created_at']))) ?></div></td>
       <td><?= e($order['buyer_name']) ?><div class="small"><?= e($order['recipient_phone']) ?></div></td>
       <td><?= (int) $order['item_count'] ?>টি পণ্য</td>
       <td>৳<?= number_format(max(0, (float) $order['subtotal'] - (float) ($order['coupon_discount'] ?? 0)), 2) ?><?php if ((float) ($order['coupon_discount'] ?? 0) > 0): ?><div class="small text-muted">Coupon ছাড় ৳<?= number_format((float) $order['coupon_discount'], 2) ?></div><?php endif; ?></td>
       <td><?= e($paymentLabels[$order['payment_method']] ?? $order['payment_method']) ?><div class="small"><?= e(['not_required' => 'COD', 'pending' => 'যাচাই অপেক্ষমাণ', 'verified' => 'যাচাইকৃত', 'rejected' => 'যাচাই হয়নি'][$order['payment_status']] ?? $order['payment_status']) ?></div></td>
       <td><?= e($statusLabels[$order['status']] ?? $order['status']) ?></td>
       <td>
        <div class="d-flex flex-wrap gap-2">
         <a class="btn btn-sm btn-outline-success" href="invoice.php?id=<?= (int) $order['id'] ?>">ইনভয়েস</a>
         <form method="post" action="messages.php"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>"><button class="btn btn-sm btn-outline-primary" type="submit">ক্রেতাকে বার্তা দিন</button></form>
         <?php if ($transitions): ?>
          <form method="post" class="d-flex gap-2">
           <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
           <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
           <label class="visually-hidden" for="status<?= (int) $order['id'] ?>">পরবর্তী অবস্থা</label>
           <select class="form-select form-select-sm" id="status<?= (int) $order['id'] ?>" name="status">
            <?php foreach ($transitions as $transition): ?><option value="<?= e($transition) ?>"><?= e($statusLabels[$transition]) ?></option><?php endforeach; ?>
           </select>
           <button class="btn btn-sm btn-outline-success text-nowrap" type="submit">হালনাগাদ</button>
          </form>
         <?php endif; ?>
        </div>
       </td>
      </tr>
     <?php endforeach; ?>
    </tbody>
   </table>
  </div>
 <?php endif; ?>
 <?= mp_pagination_markup($pagination['page'], $pagination['page_count']) ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
