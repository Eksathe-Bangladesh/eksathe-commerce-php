<?php
require_once __DIR__ . '/helpers.php';
require_login();
$user = current_user();
if (!$user || ($user['status'] ?? '') !== 'active') {
    app_abort(403, 'সক্রিয় অ্যাকাউন্ট ছাড়া ইনকোয়ারি দেখা যাবে না।');
}
$countStmt = db()->prepare('SELECT COUNT(*) FROM mp_inquiries WHERE buyer_user_id=?');
$countStmt->execute([(int) $user['id']]);
$pagination = mp_page_state((int) $countStmt->fetchColumn(), 20);
$stmt = db()->prepare('SELECT i.id,i.quantity,i.message,i.created_at,p.id AS product_id,p.title,p.unit,p.status AS product_status,u.full_name AS seller_name FROM mp_inquiries i JOIN mp_products p ON p.id=i.product_id JOIN users u ON u.id=p.seller_id WHERE i.buyer_user_id=? ORDER BY i.created_at DESC LIMIT ? OFFSET ?');
$stmt->bindValue(1, (int) $user['id'], PDO::PARAM_INT);
$stmt->bindValue(2, $pagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(3, $pagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$inquiries = $stmt->fetchAll();
$pageTitle = 'আমার ইনকোয়ারি';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><span class="mp-kicker">ক্রেতা হিসাব</span><h1 class="mp-heading mb-0">আমার ইনকোয়ারি</h1></div><a class="btn btn-outline-success" href="index.php">পণ্য খুঁজুন</a></div>
 <?php if ($inquiries): ?>
 <div class="table-responsive admin-table"><table class="table align-middle mb-0">
  <thead><tr><th>পণ্য</th><th>বিক্রেতা</th><th>পরিমাণ</th><th>আপনার বার্তা</th><th>তারিখ</th></tr></thead>
  <tbody><?php foreach ($inquiries as $inquiry): ?><tr>
   <td><?php if ($inquiry['product_status'] === 'approved'): ?><a href="product.php?id=<?= (int) $inquiry['product_id'] ?>"><?= e($inquiry['title']) ?></a><?php else: ?><?= e($inquiry['title']) ?><div class="small text-muted">বিজ্ঞাপনটি বর্তমানে প্রকাশিত নয়</div><?php endif; ?></td>
   <td><?= e($inquiry['seller_name']) ?></td>
   <td><?= number_format((int) $inquiry['quantity']) ?> <?= e($inquiry['unit']) ?></td>
   <td><?= nl2br(e($inquiry['message'])) ?></td>
   <td><?= e(date('d/m/Y H:i', strtotime($inquiry['created_at']))) ?></td>
  </tr><?php endforeach; ?></tbody>
 </table></div>
 <?php else: ?><div class="mp-empty"><div>✉️</div><h2 class="h4">এখনো কোনো ইনকোয়ারি নেই</h2><p>পণ্যের বিস্তারিত পৃষ্ঠা থেকে বিক্রেতার কাছে প্রশ্ন পাঠাতে পারেন।</p><a class="btn btn-success" href="index.php">পণ্য দেখুন</a></div><?php endif; ?>
 <?= mp_pagination_markup($pagination['page'], $pagination['page_count']) ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
