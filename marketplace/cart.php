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
        $quantityValue = $_POST['quantity'] ?? '1';
        $quantity = is_string($quantityValue) ? filter_var($quantityValue, FILTER_VALIDATE_INT) : false;
        if ($quantity === false) {
            $errors[] = 'সঠিক পরিমাণ নির্বাচন করুন।';
        } else {
            try {
                mp_add_to_cart((int) $user['id'], (int) $productId, (int) $quantity);
                flash('success', 'পণ্যটি কার্টে যোগ হয়েছে।');
                redirect('cart.php');
            } catch (DomainException $exception) {
                $errors[] = $exception->getMessage();
            }
        }
    } elseif ($action === 'update') {
        $quantityValue = $_POST['quantity'] ?? '';
        $quantity = is_string($quantityValue) ? filter_var($quantityValue, FILTER_VALIDATE_INT) : false;
        if ($quantity === false) {
            $errors[] = 'সঠিক পরিমাণ নির্বাচন করুন।';
        } else {
            try {
                mp_update_cart_quantity((int) $user['id'], (int) $productId, (int) $quantity);
                flash('success', 'কার্টের পরিমাণ হালনাগাদ হয়েছে।');
                redirect('cart.php');
            } catch (DomainException $exception) {
                $errors[] = $exception->getMessage();
            }
        }
    } elseif ($action === 'remove') {
        $stmt = db()->prepare('DELETE FROM mp_cart_items WHERE user_id=? AND product_id=?');
        $stmt->execute([$user['id'], $productId]);
        flash('success', 'পণ্যটি কার্ট থেকে সরানো হয়েছে।');
        redirect('cart.php');
    } else {
        $errors[] = 'অনুরোধটি সঠিক নয়।';
    }
}

$summaryStmt = db()->prepare("SELECT COUNT(*) AS item_count,COALESCE(SUM(CASE WHEN p.status='approved' AND p.stock>=ci.quantity THEN p.price*ci.quantity ELSE 0 END),0) AS subtotal,COALESCE(SUM(CASE WHEN p.status='approved' AND p.stock>=ci.quantity THEN 0 ELSE 1 END),0) AS invalid_count FROM mp_cart_items ci JOIN mp_products p ON p.id=ci.product_id WHERE ci.user_id=?");
$summaryStmt->execute([(int) $user['id']]);
$cartSummary = $summaryStmt->fetch();
$pagination = mp_page_state((int) $cartSummary['item_count'], 20);
$stmt = db()->prepare('SELECT ci.product_id,ci.quantity,p.title,p.price,p.unit,p.stock,p.status,p.image_path FROM mp_cart_items ci JOIN mp_products p ON p.id=ci.product_id WHERE ci.user_id=? ORDER BY ci.created_at DESC LIMIT ? OFFSET ?');
$stmt->bindValue(1, (int) $user['id'], PDO::PARAM_INT);
$stmt->bindValue(2, $pagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(3, $pagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$items = $stmt->fetchAll();
$subtotal = (float) $cartSummary['subtotal'];
$canCheckout = (int) $cartSummary['invalid_count'] === 0;

$pageTitle = 'আমার কার্ট';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div><span class="mp-kicker">আপনার কেনাকাটা</span><h1 class="mp-heading mb-0">আমার কার্ট</h1></div>
  <a class="btn btn-outline-success" href="index.php">আরও পণ্য দেখুন</a>
 </div>
 <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <?php if (!$items): ?>
  <div class="mp-empty"><div>🛒</div><h2 class="h4">আপনার কার্ট খালি</h2><p>পছন্দের পণ্য কার্টে যোগ করে এখানে দেখতে পাবেন।</p><a class="btn btn-success" href="index.php">পণ্য খুঁজুন</a></div>
 <?php else: ?>
  <div class="table-responsive admin-table">
   <table class="table align-middle mb-0">
    <thead><tr><th>পণ্য</th><th>একক মূল্য</th><th>পরিমাণ</th><th>মোট</th><th>পদক্ষেপ</th></tr></thead>
    <tbody>
     <?php foreach ($items as $item): ?>
      <?php $available = $item['status'] === 'approved' && (int) $item['stock'] > 0; ?>
      <tr>
       <td>
        <?php if ($available): ?><a class="fw-semibold text-success" href="product.php?id=<?= (int) $item['product_id'] ?>"><?= e($item['title']) ?></a><?php else: ?><span class="fw-semibold"><?= e($item['title']) ?></span><div class="small text-danger">পণ্যটি এখন উপলভ্য নয়</div><?php endif; ?>
       </td>
       <td>৳<?= number_format((float) $item['price'], 2) ?> / <?= e($item['unit']) ?></td>
       <td>
        <?php if ($available): ?>
         <form method="post" class="d-flex gap-2">
          <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
          <input type="hidden" name="action" value="update">
          <input type="hidden" name="product_id" value="<?= (int) $item['product_id'] ?>">
          <label class="visually-hidden" for="quantity<?= (int) $item['product_id'] ?>">পরিমাণ</label>
          <input class="form-control form-control-sm" id="quantity<?= (int) $item['product_id'] ?>" type="number" name="quantity" min="1" max="<?= (int) $item['stock'] ?>" value="<?= (int) $item['quantity'] ?>" required style="max-width: 90px">
          <button class="btn btn-sm btn-outline-success" type="submit">হালনাগাদ</button>
         </form>
         <?php if ((int) $item['quantity'] > (int) $item['stock']): ?><div class="small text-danger mt-1">মজুতের মধ্যে পরিমাণ কমিয়ে হালনাগাদ করুন।</div><?php endif; ?>
        <?php else: ?>
         <?= (int) $item['quantity'] ?> <?= e($item['unit']) ?>
        <?php endif; ?>
       </td>
       <td><?php if ($item['status'] === 'approved' && (int) $item['stock'] >= (int) $item['quantity']): ?>৳<?= number_format((float) $item['price'] * (int) $item['quantity'], 2) ?><?php else: ?><span class="text-danger small">মজুত যাচাই করুন</span><?php endif; ?></td>
       <td>
        <form method="post">
         <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
         <input type="hidden" name="action" value="remove">
         <input type="hidden" name="product_id" value="<?= (int) $item['product_id'] ?>">
         <button class="btn btn-sm btn-outline-danger" type="submit">সরান</button>
        </form>
       </td>
      </tr>
     <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th colspan="3" class="text-end">উপলভ্য পণ্যের আনুমানিক মোট</th><th colspan="2">৳<?= number_format($subtotal, 2) ?></th></tr></tfoot>
   </table>
  </div>
  <?= mp_pagination_markup($pagination['page'], $pagination['page_count']) ?>
  <div class="d-flex flex-wrap justify-content-end align-items-center gap-3 mt-3">
   <p class="text-muted small mb-0">এটি আনুমানিক হিসাব; মোবাইল পেমেন্ট হাতে যাচাই করা হয়।</p>
   <?php if ($canCheckout): ?><a class="btn btn-success btn-lg" href="checkout.php">চেকআউট করুন</a><?php else: ?><span class="text-danger small">চেকআউটের আগে অনুপলভ্য পণ্য বা পরিমাণ ঠিক করুন।</span><?php endif; ?>
  </div>
 <?php endif; ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
