<?php
require_once __DIR__ . '/communication_helpers.php';
mp_require_seller();
$user = current_user();
$errors = [];
$success = flash('success');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_verify();
    $reviewIdValue = $_POST['review_id'] ?? '';
    $replyValue = $_POST['seller_reply'] ?? '';
    $reviewId = is_string($reviewIdValue) ? filter_var($reviewIdValue, FILTER_VALIDATE_INT) : false;
    if (!$reviewId || $reviewId < 1 || !is_string($replyValue)) {
        $errors[] = 'উত্তরের তথ্য সঠিক নয়।';
    } else {
        try {
            mp_reply_to_product_review((int) $reviewId, (int) $user['id'], $replyValue);
            flash('success', 'আপনার উত্তর সংরক্ষণ হয়েছে।');
            redirect('seller-reviews.php');
        } catch (DomainException $exception) {
            $errors[] = $exception->getMessage();
        }
    }
}

$countStmt = db()->prepare('SELECT COUNT(*) FROM mp_product_reviews r JOIN mp_products p ON p.id=r.product_id WHERE p.seller_id=?');
$countStmt->execute([(int) $user['id']]);
$pagination = mp_page_state((int) $countStmt->fetchColumn(), 20);
$stmt = db()->prepare('SELECT r.*,p.title AS product_title,b.full_name AS buyer_name,o.order_number FROM mp_product_reviews r JOIN mp_products p ON p.id=r.product_id JOIN users b ON b.id=r.buyer_id JOIN orders o ON o.id=r.order_id WHERE p.seller_id=? ORDER BY r.created_at DESC LIMIT ? OFFSET ?');
$stmt->bindValue(1, (int) $user['id'], PDO::PARAM_INT);
$stmt->bindValue(2, $pagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(3, $pagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$reviews = $stmt->fetchAll();
$pageTitle = 'ক্রেতার মতামত';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <h1 class="mp-heading">ক্রেতার যাচাইকৃত মতামত</h1>
 <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <?php if (!$reviews): ?><div class="mp-empty"><div>⭐</div><h2 class="h4">এখনো কোনো মতামত নেই</h2></div><?php else: ?>
  <div class="vstack gap-3">
   <?php foreach ($reviews as $review): ?>
    <article class="wholesale-panel">
     <div class="d-flex flex-wrap justify-content-between gap-2"><div><h2 class="h5 mb-1"><?= e($review['product_title']) ?></h2><p class="small text-muted mb-0"><?= e($review['buyer_name']) ?> · অর্ডার <?= e($review['order_number']) ?> · <?= e(date('d/m/Y', strtotime($review['created_at']))) ?></p></div><strong class="text-warning"><?= str_repeat('★', (int) $review['rating']) ?><?= str_repeat('☆', 5 - (int) $review['rating']) ?></strong></div>
     <p class="mt-3 mb-2"><?= nl2br(e($review['review_text'])) ?></p>
     <form method="post">
      <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
      <input type="hidden" name="review_id" value="<?= (int) $review['id'] ?>">
      <label class="form-label" for="reply<?= (int) $review['id'] ?>">আপনার উত্তর</label>
      <textarea class="form-control mb-2" id="reply<?= (int) $review['id'] ?>" name="seller_reply" rows="3" minlength="2" maxlength="3000" required><?= e($review['seller_reply'] ?? '') ?></textarea>
      <button class="btn btn-sm btn-outline-success" type="submit"><?= $review['seller_reply'] === null ? 'উত্তর দিন' : 'উত্তর হালনাগাদ করুন' ?></button>
     </form>
    </article>
   <?php endforeach; ?>
  </div>
 <?php endif; ?>
 <?= mp_pagination_markup($pagination['page'], $pagination['page_count']) ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
