<?php
require_once __DIR__ . '/wholesale_helpers.php';
mp_require_seller();
$user = current_user();
$errors = [];
$success = flash('success');
$productIdValue = $_GET['product_id'] ?? $_POST['product_id'] ?? '';
$productId = is_string($productIdValue) ? filter_var($productIdValue, FILTER_VALIDATE_INT) : false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_verify();
    $minimumValue = $_POST['minimum_order_quantity'] ?? '';
    $minimumOrderQuantity = is_string($minimumValue) ? filter_var($minimumValue, FILTER_VALIDATE_INT) : false;
    $prices = [];
    foreach ([50, 200, 500] as $breakpoint) {
        $value = $_POST['price_' . $breakpoint] ?? '';
        if (!is_string($value)) {
            $errors[] = 'পাইকারি দামের তথ্য সঠিক নয়।';
            $prices['price_' . $breakpoint] = null;
            continue;
        }
        $value = trim($value);
        $parsed = $value === '' ? null : filter_var($value, FILTER_VALIDATE_FLOAT);
        if ($value !== '' && $parsed === false) {
            $errors[] = $breakpoint . '+ স্তরের মূল্য সঠিক নয়।';
            $prices['price_' . $breakpoint] = null;
        } else {
            $prices['price_' . $breakpoint] = $parsed;
        }
    }

    $stmt = db()->prepare('SELECT id FROM mp_products WHERE id=? AND seller_id=?');
    $stmt->execute([$productId, $user['id']]);
    if (!$productId || !$stmt->fetchColumn()) {
        $errors[] = 'নিজের পণ্যটি নির্বাচন করুন।';
    }
    if ($minimumOrderQuantity === false || $minimumOrderQuantity < 1 || $minimumOrderQuantity > 1000000000) {
        $errors[] = 'সর্বনিম্ন অর্ডার পরিমাণ সঠিক নয়।';
    }
    if (!$errors) {
        try {
            mp_save_wholesale_pricing((int) $productId, (int) $minimumOrderQuantity, $prices);
            flash('success', 'পাইকারি সর্বনিম্ন পরিমাণ ও দাম সংরক্ষণ হয়েছে।');
            redirect('wholesale-pricing.php?product_id=' . (int) $productId);
        } catch (DomainException $exception) {
            $errors[] = $exception->getMessage();
        }
    }
}

$pageTitle = 'পাইকারি মূল্য';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div><span class="mp-kicker">বিক্রেতা কর্নার</span><h1 class="mp-heading mb-0">পাইকারি MOQ ও মূল্য</h1></div>
  <a class="btn btn-outline-success" href="my-listings.php">আমার পণ্য</a>
 </div>
 <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <?php if (!$productId): ?>
  <?php
  $countStmt = db()->prepare('SELECT COUNT(*) FROM mp_products WHERE seller_id=?');
  $countStmt->execute([(int) $user['id']]);
  $pagination = mp_page_state((int) $countStmt->fetchColumn(), 20);
  $stmt = db()->prepare('SELECT id,title,status,price,unit FROM mp_products WHERE seller_id=? ORDER BY created_at DESC LIMIT ? OFFSET ?');
  $stmt->bindValue(1, (int) $user['id'], PDO::PARAM_INT);
  $stmt->bindValue(2, $pagination['per_page'], PDO::PARAM_INT);
  $stmt->bindValue(3, $pagination['offset'], PDO::PARAM_INT);
  $stmt->execute();
  $products = $stmt->fetchAll();
  ?>
  <div class="table-responsive admin-table"><table class="table align-middle"><thead><tr><th>পণ্য</th><th>একক মূল্য</th><th>অবস্থা</th><th></th></tr></thead><tbody>
   <?php foreach ($products as $product): ?><tr><td><?= e($product['title']) ?></td><td>৳<?= number_format((float) $product['price'], 2) ?> / <?= e($product['unit']) ?></td><td><?= e(['pending' => 'যাচাইাধীন', 'approved' => 'প্রকাশিত', 'rejected' => 'বাতিল'][$product['status']] ?? $product['status']) ?></td><td><a class="btn btn-sm btn-outline-success" href="wholesale-pricing.php?product_id=<?= (int) $product['id'] ?>">MOQ ও দাম নির্ধারণ</a></td></tr><?php endforeach; ?>
   <?php if (!$products): ?><tr><td colspan="4" class="text-center">এখনো কোনো পণ্য নেই।</td></tr><?php endif; ?>
  </tbody></table></div>
  <?= mp_pagination_markup($pagination['page'], $pagination['page_count']) ?>
 <?php else: ?>
  <?php
  $stmt = db()->prepare('SELECT id,title,price,unit,status FROM mp_products WHERE id=? AND seller_id=?');
  $stmt->execute([$productId, $user['id']]);
  $product = $stmt->fetch();
  if (!$product) {
    app_abort(404, 'পণ্যটি পাওয়া যায়নি।');
  }
  $pricing = mp_wholesale_pricing((int) $productId);
  ?>
  <section class="wholesale-panel mx-auto" style="max-width: 760px">
   <h2 class="h4"><?= e($product['title']) ?></h2>
   <p class="text-muted">সাধারণ একক মূল্য: ৳<?= number_format((float) $product['price'], 2) ?> / <?= e($product['unit']) ?> · <?= e(['pending' => 'যাচাইাধীন', 'approved' => 'প্রকাশিত', 'rejected' => 'বাতিল'][$product['status']] ?? $product['status']) ?></p>
   <form method="post" class="row g-3">
    <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
    <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
    <div class="col-md-4"><label class="form-label" for="minimumOrder">সর্বনিম্ন অর্ডার পরিমাণ (MOQ)</label><input class="form-control" id="minimumOrder" name="minimum_order_quantity" type="number" min="1" value="<?= e((string) $pricing['minimum_order_quantity']) ?>" required></div>
    <?php foreach ([50, 200, 500] as $breakpoint): ?>
     <div class="col-md-4"><label class="form-label" for="price<?= $breakpoint ?>"><?= $breakpoint ?>+ একক মূল্য (৳)</label><input class="form-control" id="price<?= $breakpoint ?>" name="price_<?= $breakpoint ?>" type="number" min="0.01" step="0.01" value="<?= e((string) ($pricing['price_' . $breakpoint] ?? '')) ?>" placeholder="আগের মূল্য চলবে"></div>
    <?php endforeach; ?>
    <div class="col-12"><p class="small text-muted">খালি মূল্য আগের স্তরের মূল্য ব্যবহার করবে। পাইকারি দামের স্তরগুলো সাধারণ একক মূল্যের বেশি হতে পারবে না এবং পরের স্তর আগেরটির বেশি হতে পারবে না।</p><button class="btn btn-success" type="submit">সংরক্ষণ করুন</button></div>
   </form>
  </section>
 <?php endif; ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
