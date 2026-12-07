<?php
require_once __DIR__ . '/helpers.php';
mp_require_seller();

$user = current_user();
$errors = [];
$success = flash('success');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_verify();
    $action = $_POST['action'] ?? '';
    $productIdValue = $_POST['product_id'] ?? '';
    $productId = is_string($productIdValue) ? filter_var($productIdValue, FILTER_VALIDATE_INT) : false;

    if (!$productId || $productId < 1) {
        $errors[] = 'পণ্যটি সঠিকভাবে নির্বাচন করুন।';
    } elseif ($action === 'add') {
        try {
            mp_add_to_wishlist((int) $user['id'], (int) $productId);
            flash('success', 'পণ্যটি পছন্দের তালিকায় যোগ হয়েছে।');
            redirect('wishlist.php');
        } catch (DomainException $exception) {
            $errors[] = $exception->getMessage();
        }
    } elseif ($action === 'remove') {
        $stmt = db()->prepare('DELETE FROM mp_wishlist_items WHERE user_id=? AND product_id=?');
        $stmt->execute([$user['id'], $productId]);
        flash('success', 'পণ্যটি পছন্দের তালিকা থেকে সরানো হয়েছে।');
        redirect('wishlist.php');
    } else {
        $errors[] = 'অনুরোধটি সঠিক নয়।';
    }
}

$countStmt = db()->prepare('SELECT COUNT(*) FROM mp_wishlist_items WHERE user_id=?');
$countStmt->execute([(int) $user['id']]);
$pagination = mp_page_state((int) $countStmt->fetchColumn(), 20);
$stmt = db()->prepare('SELECT wi.product_id,p.title,p.price,p.unit,p.stock,p.status,p.image_path FROM mp_wishlist_items wi LEFT JOIN mp_products p ON p.id=wi.product_id WHERE wi.user_id=? ORDER BY wi.created_at DESC LIMIT ? OFFSET ?');
$stmt->bindValue(1, (int) $user['id'], PDO::PARAM_INT);
$stmt->bindValue(2, $pagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(3, $pagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$items = $stmt->fetchAll();

$pageTitle = 'পছন্দের তালিকা';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div><span class="mp-kicker">পরে দেখার জন্য</span><h1 class="mp-heading mb-0">পছন্দের তালিকা</h1></div>
  <a class="btn btn-outline-success" href="index.php">আরও পণ্য দেখুন</a>
 </div>
 <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <?php if (!$items): ?>
  <div class="mp-empty"><div>♡</div><h2 class="h4">এখনো কোনো পণ্য সংরক্ষণ করেননি</h2><p>পছন্দের পণ্য পরে দেখার জন্য তালিকায় রাখুন।</p><a class="btn btn-success" href="index.php">পণ্য খুঁজুন</a></div>
 <?php else: ?>
  <div class="row g-4">
   <?php foreach ($items as $item): ?>
    <div class="col-sm-6 col-lg-4 col-xl-3">
     <article class="mp-product-card h-100">
      <?php if ($item['status'] === 'approved'): ?>
       <?php $image = mp_product_image($item); ?>
       <div class="mp-product-image-wrap">
        <img src="../<?= e($image['path']) ?>" alt="<?= e($item['title']) ?>" class="mp-product-img">
        <?php if ($image['is_sample']): ?><span class="mp-image-sample-label"><?= e($image['label']) ?></span><?php endif; ?>
       </div>
      <?php else: ?><div class="mp-product-placeholder">📦</div><?php endif; ?>
      <div class="p-3">
       <?php if ($item['status'] === 'approved'): ?>
        <h2 class="h5"><?= e($item['title']) ?></h2>
        <div class="mp-price">৳<?= number_format((float) $item['price'], 2) ?> <small>/ <?= e($item['unit']) ?></small></div>
       <?php else: ?>
        <h2 class="h5">পণ্যটি আর উপলভ্য নয়</h2>
       <?php endif; ?>
       <?php if ($item['status'] === 'approved' && (int) $item['stock'] > 0): ?>
        <p class="small text-success">মজুত: <?= (int) $item['stock'] ?> <?= e($item['unit']) ?></p>
        <div class="d-grid gap-2">
         <form method="post" action="cart.php">
          <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
          <input type="hidden" name="action" value="add">
          <input type="hidden" name="product_id" value="<?= (int) $item['product_id'] ?>">
          <input type="hidden" name="quantity" value="1">
          <button class="btn btn-success w-100" type="submit">কার্টে যোগ করুন</button>
         </form>
         <a class="btn btn-outline-success" href="product.php?id=<?= (int) $item['product_id'] ?>">বিস্তারিত দেখুন</a>
        </div>
       <?php elseif ($item['status'] === 'approved'): ?>
        <p class="small text-danger">এখন মজুত নেই</p>
       <?php endif; ?>
       <form method="post" class="mt-2">
        <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
        <input type="hidden" name="action" value="remove">
        <input type="hidden" name="product_id" value="<?= (int) $item['product_id'] ?>">
        <button class="btn btn-outline-secondary w-100" type="submit">তালিকা থেকে সরান</button>
       </form>
      </div>
     </article>
    </div>
   <?php endforeach; ?>
  </div>
 <?php endif; ?>
 <?= mp_pagination_markup($pagination['page'], $pagination['page_count']) ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
