<?php
require_once __DIR__ . '/wholesale_helpers.php';
mp_require_seller();
$user = current_user();
$productCountStmt = db()->prepare('SELECT COUNT(*) FROM mp_products WHERE seller_id=?');
$productCountStmt->execute([(int) $user['id']]);
$productPagination = mp_page_state((int) $productCountStmt->fetchColumn(), 20, 'product_page');
$stmt = db()->prepare('SELECT p.*,COALESCE(w.minimum_order_quantity,1) AS minimum_order_quantity,w.price_50,w.price_200,w.price_500 FROM mp_products p LEFT JOIN mp_product_wholesale_pricing w ON w.product_id=p.id WHERE p.seller_id=? ORDER BY p.created_at DESC LIMIT ? OFFSET ?');
$stmt->bindValue(1, (int) $user['id'], PDO::PARAM_INT);
$stmt->bindValue(2, $productPagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(3, $productPagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$products = $stmt->fetchAll();
$inquiryCountStmt = db()->prepare('SELECT COUNT(*) FROM mp_inquiries i JOIN mp_products p ON p.id=i.product_id WHERE p.seller_id=?');
$inquiryCountStmt->execute([(int) $user['id']]);
$inquiryPagination = mp_page_state((int) $inquiryCountStmt->fetchColumn(), 20, 'inquiry_page');
$stmt = db()->prepare('SELECT i.*,p.title FROM mp_inquiries i JOIN mp_products p ON p.id=i.product_id WHERE p.seller_id=? ORDER BY i.created_at DESC LIMIT ? OFFSET ?');
$stmt->bindValue(1, (int) $user['id'], PDO::PARAM_INT);
$stmt->bindValue(2, $inquiryPagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(3, $inquiryPagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$inquiries = $stmt->fetchAll();
$pageTitle = 'আমার বিজ্ঞাপন';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
  <div><span class="mp-kicker">বিক্রেতা ড্যাশবোর্ড</span><h1 class="mp-heading">আমার বিজ্ঞাপন</h1></div>
  <div class="d-flex flex-wrap gap-2"><a href="wholesale-pricing.php" class="btn btn-outline-success">MOQ ও পাইকারি মূল্য</a><a href="create.php" class="btn btn-success">＋ নতুন পণ্য</a></div>
 </div>
 <?php if ($message = flash('success')): ?><div class="alert alert-success" role="status"><?= e($message) ?></div><?php endif; ?>
 <div class="table-responsive admin-table mt-4">
  <table class="table align-middle mb-0">
   <thead><tr><th>পণ্য</th><th>মূল্য</th><th>MOQ / tiers</th><th>মজুত</th><th>অবস্থা</th><th>তারিখ</th><th></th></tr></thead>
   <tbody>
    <?php foreach ($products as $product): ?>
     <tr>
      <td><?= e($product['title']) ?></td>
      <td>৳<?= number_format((float) $product['price'], 2) ?> / <?= e($product['unit']) ?></td>
      <td>MOQ <?= (int) $product['minimum_order_quantity'] ?><div class="small text-muted"><?php foreach ([50, 200, 500] as $breakpoint): ?><?= $breakpoint ?>+: <?= $product['price_' . $breakpoint] === null ? '—' : '৳' . number_format((float) $product['price_' . $breakpoint], 2) ?><?= $breakpoint < 500 ? ' · ' : '' ?><?php endforeach; ?></div></td>
      <td><?= (int) $product['stock'] ?> <?= e($product['unit']) ?></td>
      <td><span class="badge <?= $product['status'] === 'approved' ? 'text-bg-success' : ($product['status'] === 'rejected' ? 'text-bg-danger' : 'text-bg-warning') ?>"><?= e(['pending' => 'যাচাইাধীন', 'approved' => 'প্রকাশিত', 'rejected' => 'বাতিল'][$product['status']] ?? $product['status']) ?></span></td>
      <td><?= e($product['created_at']) ?></td>
      <td><div class="d-flex flex-wrap gap-2"><a class="btn btn-sm btn-outline-success" href="edit-listing.php?id=<?= (int) $product['id'] ?>">সম্পাদনা</a><a class="btn btn-sm btn-outline-secondary" href="wholesale-pricing.php?product_id=<?= (int) $product['id'] ?>">MOQ/দাম বদলান</a></div></td>
     </tr>
    <?php endforeach; ?>
    <?php if (!$products): ?><tr><td colspan="7" class="text-center py-4">এখনো কোনো বিজ্ঞাপন নেই।</td></tr><?php endif; ?>
   </tbody>
  </table>
 </div>
 <?= mp_pagination_markup($productPagination['page'], $productPagination['page_count'], 'product_page') ?>
 <h2 class="h4 mt-5" id="inquiries">ক্রেতার আগ্রহ</h2>
 <div class="table-responsive admin-table mt-3">
  <table class="table align-middle mb-0">
   <thead><tr><th>পণ্য</th><th>ক্রেতা</th><th>ফোন</th><th>পরিমাণ</th><th>বার্তা</th><th>তারিখ</th></tr></thead>
   <tbody>
    <?php foreach ($inquiries as $inquiry): ?><tr><td><?= e($inquiry['title']) ?></td><td><?= e($inquiry['buyer_name']) ?></td><td><?= e($inquiry['buyer_phone']) ?></td><td><?= (int) $inquiry['quantity'] ?></td><td><?= nl2br(e($inquiry['message'])) ?></td><td><?= e(date('d/m/Y H:i', strtotime($inquiry['created_at']))) ?></td></tr><?php endforeach; ?>
    <?php if (!$inquiries): ?><tr><td colspan="6" class="text-center py-4">এখনো কোনো আগ্রহের অনুরোধ নেই।</td></tr><?php endif; ?>
   </tbody>
  </table>
 </div>
  <?= mp_pagination_markup($inquiryPagination['page'], $inquiryPagination['page_count'], 'inquiry_page') ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
