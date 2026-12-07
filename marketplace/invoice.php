<?php
require_once __DIR__ . '/order_helpers.php';
require_login();
$user = current_user();
$orderId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$order = $orderId ? mp_fetch_order((int) $orderId) : null;
if (!$order) {
    app_abort(404, 'ইনভয়েসটি পাওয়া যায়নি।');
}
if ((int) $order['user_id'] !== (int) $user['id'] && (int) $order['seller_id'] !== (int) $user['id'] && !mp_order_is_admin($user)) {
    app_abort(403, 'এই ইনভয়েস দেখার অনুমতি আপনার নেই।');
}

$statusLabels = mp_order_status_labels();
$paymentLabels = mp_payment_labels();
$pageTitle = 'ইনভয়েস ' . $order['order_number'];
require __DIR__ . '/header.php';
?>
<style nonce="<?= e(CSP_NONCE) ?>">
@media print {
 body { background: #fff !important; color: #000 !important; }
 .site-nav, .site-footer, .invoice-actions { display: none !important; }
 .invoice-sheet { border: 0 !important; box-shadow: none !important; }
}
</style>
<div class="container py-5">
 <div class="d-flex justify-content-end gap-2 invoice-actions mb-3">
  <button class="btn btn-success" type="button" onclick="window.print()">ইনভয়েস প্রিন্ট করুন</button>
  <a class="btn btn-outline-secondary" href="my-orders.php">আমার অর্ডার</a>
 </div>
 <article class="wholesale-panel invoice-sheet mx-auto" style="max-width: 900px">
  <div class="d-flex justify-content-between flex-wrap gap-3 border-bottom pb-3">
   <div><h1 class="h3">একসাথে বাংলাদেশ</h1><p class="mb-0">কেনাবেচা মার্কেটপ্লেস — অর্ডার ইনভয়েস</p></div>
   <div class="text-end"><div class="fw-bold"><?= e($order['order_number']) ?></div><div><?= e(date('d/m/Y H:i', strtotime($order['created_at']))) ?></div></div>
  </div>
  <div class="row g-4 py-4">
   <section class="col-md-6"><h2 class="h6">ক্রেতা</h2><p><?= e($order['buyer_name']) ?><br><?= e($order['recipient_name']) ?><br><?= e($order['recipient_phone']) ?></p></section>
   <section class="col-md-6"><h2 class="h6">ডেলিভারির ঠিকানা</h2><p><?= e($order['shipping_address']) ?><br><?= e($order['shipping_district']) ?><?= $order['shipping_postal_code'] ? ' — ' . e($order['shipping_postal_code']) : '' ?></p></section>
   <section class="col-md-6"><h2 class="h6">বিক্রেতা</h2><p><?= e($order['seller_name']) ?></p></section>
   <section class="col-md-6"><h2 class="h6">অর্ডার ও পেমেন্ট</h2><p><?= e($statusLabels[$order['status']] ?? $order['status']) ?><br><?= e($paymentLabels[$order['payment_method']] ?? $order['payment_method']) ?> · <?= e(['not_required' => 'ক্যাশ অন ডেলিভারি', 'pending' => 'পেমেন্ট যাচাই অপেক্ষমাণ', 'verified' => 'পেমেন্ট যাচাইকৃত', 'rejected' => 'পেমেন্ট যাচাই হয়নি'][$order['payment_status']] ?? $order['payment_status']) ?></p><?php if ($order['transaction_id']): ?><p>TrxID: <?= e($order['transaction_id']) ?><br>একই checkout-এর সব বিক্রেতার অর্ডারসহ পরিশোধ: ৳<?= number_format((float) $order['checkout_total'], 2) ?></p><?php endif; ?></section>
  </div>
  <div class="table-responsive">
   <table class="table table-bordered align-middle">
    <thead><tr><th>পণ্যের নাম</th><th>একক</th><th>পরিমাণ</th><th>একক মূল্য</th><th>মোট</th></tr></thead>
    <tbody>
     <?php foreach ($order['items'] as $item): ?>
      <tr><td><?= e($item['product_title']) ?></td><td><?= e($item['unit']) ?></td><td><?= (int) $item['quantity'] ?></td><td>৳<?= number_format((float) $item['unit_price'], 2) ?></td><td>৳<?= number_format((float) $item['unit_price'] * (int) $item['quantity'], 2) ?></td></tr>
     <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th colspan="4" class="text-end">পণ্যের মূল্য</th><th>৳<?= number_format((float) $order['subtotal'], 2) ?></th></tr><?php if ((float) ($order['coupon_discount'] ?? 0) > 0): ?><tr><th colspan="4" class="text-end">Coupon ছাড়</th><th>− ৳<?= number_format((float) $order['coupon_discount'], 2) ?></th></tr><?php endif; ?><tr><th colspan="4" class="text-end">পরিশোধযোগ্য</th><th>৳<?= number_format(max(0, (float) $order['subtotal'] - (float) ($order['coupon_discount'] ?? 0)), 2) ?></th></tr></tfoot>
   </table>
  </div>
  <p class="small text-muted mb-0">এটি একটি অর্ডার সারাংশ; অনলাইন পেমেন্ট বা কর-চালান নয়।</p>
  <section class="mt-4">
   <h2 class="h6">অর্ডারের অবস্থা-ইতিহাস</h2>
   <ol class="mb-0">
    <?php foreach ($order['history'] as $entry): ?>
     <li><?= e($statusLabels[$entry['new_status']] ?? $entry['new_status']) ?> · <?= e(date('d/m/Y H:i', strtotime($entry['created_at']))) ?><?= $entry['note'] ? ' — ' . e($entry['note']) : '' ?></li>
    <?php endforeach; ?>
   </ol>
  </section>
 </article>
</div>
<?php require __DIR__ . '/footer.php'; ?>
