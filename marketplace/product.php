<?php
require_once __DIR__ . '/wholesale_helpers.php';
require_once __DIR__ . '/communication_helpers.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$stmt = db()->prepare("SELECT p.*,u.full_name seller_name FROM mp_products p JOIN users u ON u.id=p.seller_id WHERE p.id=? AND p.status='approved'");
$stmt->execute([$id]);
$product = $stmt->fetch();
if (!$product) {
    app_abort(404, 'পণ্যটি পাওয়া যায়নি অথবা প্রকাশিত নেই।');
}
$wholesalePricing = mp_wholesale_pricing((int) $product['id']);

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_verify();
    $action = $_POST['action'] ?? 'inquiry';
    if ($action === 'review') {
        $orderValue = $_POST['order_id'] ?? '';
        $ratingValue = $_POST['rating'] ?? '';
        $textValue = $_POST['review_text'] ?? '';
        $orderId = is_string($orderValue) ? filter_var($orderValue, FILTER_VALIDATE_INT) : false;
        $rating = is_string($ratingValue) ? filter_var($ratingValue, FILTER_VALIDATE_INT) : false;
        $reviewText = is_string($textValue) ? trim($textValue) : '';
        try {
            if (!current_user()) {
                throw new DomainException('যাচাইকৃত মতামত দিতে লগইন করুন।');
            }
            if (!$orderId || $orderId < 1 || $rating === false) {
                throw new DomainException('অর্ডার এবং তারকা মূল্যায়ন সঠিকভাবে নির্বাচন করুন।');
            }
            mp_create_product_review((int) current_user()['id'], (int) $product['id'], (int) $orderId, (int) $rating, $reviewText);
            flash('success', 'আপনার যাচাইকৃত মতামত প্রকাশিত হয়েছে।');
            redirect('product.php?id=' . (int) $product['id']);
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
        }
    } elseif ($action === 'inquiry') {
        require_login();
        $inquiryUser = current_user();
        if ($inquiryUser === null) {
            app_abort(401, 'ইনকোয়ারি পাঠাতে লগইন করুন।');
        }
        if (($inquiryUser['status'] ?? '') !== 'active') {
            app_abort(403, 'সক্রিয় অ্যাকাউন্ট ছাড়া ইনকোয়ারি পাঠানো যাবে না।');
        }
        if ((int) $inquiryUser['id'] === (int) $product['seller_id']) {
            $error = 'নিজের বিজ্ঞাপনে ইনকোয়ারি পাঠানো যাবে না।';
        } else {
            $nameValue = $_POST['buyer_name'] ?? '';
            $phoneValue = $_POST['buyer_phone'] ?? '';
            $quantityValue = $_POST['quantity'] ?? '';
            $messageValue = $_POST['message'] ?? '';
            $name = is_string($nameValue) ? trim($nameValue) : '';
            $phone = is_string($phoneValue) ? trim($phoneValue) : '';
            $quantity = is_string($quantityValue) ? filter_var($quantityValue, FILTER_VALIDATE_INT) : false;
            $message = is_string($messageValue) ? trim($messageValue) : '';

            if (mb_strlen($name) < 2 || mb_strlen($name) > 150 || !mp_valid_phone($phone) || $quantity === false || $quantity < 1 || $quantity > (int) $product['stock'] || mb_strlen($message) > 1000) {
                $error = 'তথ্য সঠিকভাবে দিন এবং মজুতের মধ্যে পরিমাণ নির্বাচন করুন।';
            } else {
                $pdo = db();
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
                    $stmt->execute([$inquiryUser['id']]);
                    $stmt = $pdo->prepare('SELECT COUNT(*) FROM mp_inquiries WHERE buyer_user_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 1 HOUR)');
                    $stmt->execute([$inquiryUser['id']]);
                    if ((int) $stmt->fetchColumn() >= 5) {
                        throw new DomainException('এক ঘণ্টায় সর্বোচ্চ ৫টি ইনকোয়ারি পাঠানো যাবে।');
                    }
                    $stmt = $pdo->prepare('INSERT INTO mp_inquiries(product_id,buyer_user_id,buyer_name,buyer_phone,quantity,message) VALUES(?,?,?,?,?,?)');
                    $stmt->execute([$product['id'], $inquiryUser['id'], $name, $phone, $quantity, $message]);
                    $inquiryId = (int) $pdo->lastInsertId();
                    mp_notify((int) $product['seller_id'], (int) $inquiryUser['id'], 'inquiry', 'নতুন পণ্য ইনকোয়ারি', $name . ' আপনার পণ্য সম্পর্কে জানতে চেয়েছেন।', 'my-listings.php#inquiries', 'inquiry', $inquiryId);
                    $pdo->commit();
                    flash('success', 'আপনার আগ্রহের তথ্য বিক্রেতার কাছে পাঠানো হয়েছে।');
                    redirect('product.php?id=' . (int) $product['id']);
                } catch (DomainException $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $error = $exception->getMessage();
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $exception;
                }
            }
        }
    } else {
        $error = 'অনুরোধটি সঠিক নয়।';
    }
}

$eligibleOrders = [];
$success = flash('success');
$reviewCountStmt = db()->prepare('SELECT COUNT(*) FROM mp_product_reviews WHERE product_id=?');
$reviewCountStmt->execute([(int) $product['id']]);
$reviewPagination = mp_page_state((int) $reviewCountStmt->fetchColumn(), 10, 'review_page');
$productReviewsStmt = db()->prepare('SELECT r.*,u.full_name AS buyer_name FROM mp_product_reviews r JOIN users u ON u.id=r.buyer_id WHERE r.product_id=? ORDER BY r.created_at DESC LIMIT ? OFFSET ?');
$productReviewsStmt->bindValue(1, (int) $product['id'], PDO::PARAM_INT);
$productReviewsStmt->bindValue(2, $reviewPagination['per_page'], PDO::PARAM_INT);
$productReviewsStmt->bindValue(3, $reviewPagination['offset'], PDO::PARAM_INT);
$productReviewsStmt->execute();
$productReviews = $productReviewsStmt->fetchAll();
if (current_user()) {
    $eligibleOrdersStmt = db()->prepare("SELECT o.id,o.order_number,oi.quantity FROM orders o JOIN order_items oi ON oi.order_id=o.id LEFT JOIN mp_product_reviews r ON r.order_id=o.id AND r.product_id=oi.product_id WHERE o.user_id=? AND o.status='completed' AND oi.product_id=? AND r.id IS NULL ORDER BY o.created_at DESC");
    $eligibleOrdersStmt->execute([current_user()['id'], $product['id']]);
    $eligibleOrders = $eligibleOrdersStmt->fetchAll();
}

$pageTitle = $product['title'];
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <div class="row g-5">
  <div class="col-lg-6">
   <?php $image = mp_product_image($product); ?>
   <div class="mp-product-image-wrap">
    <img class="mp-detail-img" src="../<?= e($image['path']) ?>" alt="<?= e($product['title']) ?>">
    <?php if ($image['is_sample']): ?><span class="mp-image-sample-label"><?= e($image['label']) ?></span><?php endif; ?>
   </div>
  </div>
  <div class="col-lg-6">
   <span class="mp-tag"><?= e($product['category']) ?></span>
   <h1 class="mp-heading mt-3"><?= e($product['title']) ?></h1>
   <div class="mp-price fs-3">৳<?= number_format((float) $product['price'], 2) ?> <small>/ <?= e($product['unit']) ?></small></div>
   <p class="text-muted">📍 <?= e($product['location']) ?> · মজুত: <?= (int) $product['stock'] ?> <?= e($product['unit']) ?></p>
   <p><?= nl2br(e($product['description'])) ?></p>
   <p class="text-muted">বিক্রেতা: <?= e($product['seller_name']) ?></p>
   <?php if (!current_user()): ?><a class="btn btn-outline-success mb-3" href="../login.php">বিক্রেতাকে বার্তা দিতে লগইন করুন</a><?php elseif ((int) current_user()['id'] !== (int) $product['seller_id']): ?>
    <form method="post" action="messages.php" class="mb-3"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>"><button class="btn btn-outline-success" type="submit">বিক্রেতাকে বার্তা দিন</button></form>
   <?php endif; ?>
   <section class="wholesale-panel mb-4">
    <h2 class="h5">পাইকারি মূল্য</h2>
    <p class="small mb-2">সর্বনিম্ন অর্ডার: <?= (int) $wholesalePricing['minimum_order_quantity'] ?> <?= e($product['unit']) ?></p>
    <div class="table-responsive"><table class="table table-sm mb-3"><thead><tr><th>পরিমাণ</th><th>একক মূল্য</th></tr></thead><tbody>
     <?php foreach ([1 => 'সাধারণ', 50 => '৫০+', 200 => '২০০+', 500 => '৫০০+'] as $quantityBreak => $label): ?>
      <?php $tierPrice = mp_wholesale_unit_price((float) $product['price'], $wholesalePricing, max($quantityBreak, (int) $wholesalePricing['minimum_order_quantity'])); ?>
      <tr><td><?= e($label) ?></td><td>৳<?= number_format($tierPrice, 2) ?> / <?= e($product['unit']) ?></td></tr>
     <?php endforeach; ?>
    </tbody></table></div>
    <div class="row g-2 align-items-end">
     <div class="col-sm-5"><label class="form-label" for="wholesaleQuantity">পাইকারি পরিমাণ</label><input class="form-control" id="wholesaleQuantity" type="number" min="<?= (int) $wholesalePricing['minimum_order_quantity'] ?>" max="<?= (int) $product['stock'] ?>" value="<?= max((int) $wholesalePricing['minimum_order_quantity'], 1) ?>"></div>
     <div class="col-sm-7"><div>একক মূল্য: <strong id="wholesaleUnitPrice">৳—</strong></div><div>আনুমানিক মোট: <strong id="wholesaleTotal">৳—</strong></div></div>
    </div>
    <a class="btn btn-sm btn-outline-success mt-3" href="wholesale-rfqs.php">RFQ তৈরি করে supplier quotation তুলনা করুন</a>
   </section>

   <div class="d-flex flex-wrap gap-2 mb-4">
    <?php if ((int) $product['stock'] > 0): ?>
     <form method="post" action="cart.php" class="d-flex gap-2">
      <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
      <input type="hidden" name="action" value="add">
      <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
      <label class="visually-hidden" for="cartQuantity">কার্টে যোগ করার পরিমাণ</label>
      <input class="form-control" id="cartQuantity" type="number" name="quantity" min="1" max="<?= (int) $product['stock'] ?>" value="1" required style="width: 100px">
      <button class="btn btn-success" type="submit">কার্টে যোগ করুন</button>
     </form>
    <?php else: ?>
     <button class="btn btn-success" type="button" disabled>মজুত নেই</button>
    <?php endif; ?>
    <form method="post" action="wishlist.php">
     <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
     <input type="hidden" name="action" value="add">
     <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
     <button class="btn btn-outline-secondary" type="submit">পছন্দের তালিকায় রাখুন</button>
    </form>
   </div>

   <hr>
   <h2 class="h4">ক্রয়ের আগ্রহ জানান</h2>
   <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
   <?php if ($error): ?><div class="alert alert-info" role="status"><?= e($error) ?></div><?php endif; ?>
   <?php if (!current_user()): ?>
    <p>ইনকোয়ারি পাঠাতে <a href="../login.php">লগইন করুন</a>।</p>
   <?php elseif ((int) current_user()['id'] === (int) $product['seller_id']): ?>
    <p class="text-muted">নিজের বিজ্ঞাপনে ইনকোয়ারি পাঠানো যাবে না।</p>
   <?php else: ?>
   <form method="post" class="row g-3">
    <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
    <input type="hidden" name="action" value="inquiry">
    <div class="col-md-6"><label class="form-label" for="buyerName">আপনার নাম</label><input class="form-control" id="buyerName" name="buyer_name" maxlength="150" required value="<?= e(current_user()['full_name'] ?? '') ?>"></div>
    <div class="col-md-6"><label class="form-label" for="buyerPhone">মোবাইল</label><input class="form-control" id="buyerPhone" name="buyer_phone" maxlength="14" pattern="(\+?88)?01[3-9][0-9]{8}" required value="<?= e(current_user()['phone'] ?? '') ?>"></div>
    <div class="col-md-4"><label class="form-label" for="inquiryQuantity">পরিমাণ</label><input type="number" min="1" max="<?= (int) $product['stock'] ?>" id="inquiryQuantity" name="quantity" class="form-control" required></div>
    <div class="col-12"><label class="form-label" for="message">বার্তা (ঐচ্ছিক)</label><textarea id="message" name="message" class="form-control" rows="3" maxlength="1000"></textarea></div>
    <div class="col-12"><button class="btn btn-outline-success btn-lg" type="submit">বিক্রেতার সঙ্গে যোগাযোগ করুন</button></div>
   </form>
   <?php endif; ?>
   <small class="text-muted d-block mt-3">এই আগ্রহের ফর্মটি সরাসরি অর্ডার নয়। অর্ডার করতে কার্টে যোগ করে checkout করুন, অথবা বিক্রেতার সঙ্গে বার্তায় বিস্তারিত নিশ্চিত করুন।</small>
   <hr class="my-4">
   <section aria-labelledby="productReviewsHeading">
    <h2 class="h4" id="productReviewsHeading">ক্রেতার মতামত</h2>
    <?php if ($eligibleOrders): ?>
     <form method="post" class="wholesale-panel mb-4">
      <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="action" value="review">
      <h3 class="h6">সম্পন্ন অর্ডারের যাচাইকৃত মতামত দিন</h3>
      <label class="form-label" for="reviewOrder">যে অর্ডার থেকে কিনেছেন</label>
      <select class="form-select mb-2" id="reviewOrder" name="order_id" required><?php foreach ($eligibleOrders as $eligibleOrder): ?><option value="<?= (int) $eligibleOrder['id'] ?>">অর্ডার <?= e($eligibleOrder['order_number']) ?> · <?= (int) $eligibleOrder['quantity'] ?> <?= e($product['unit']) ?></option><?php endforeach; ?></select>
      <label class="form-label" for="reviewRating">তারকা মূল্যায়ন</label>
      <select class="form-select mb-2" id="reviewRating" name="rating" required><option value="">নির্বাচন করুন</option><?php for ($rating = 5; $rating >= 1; $rating--): ?><option value="<?= $rating ?>"><?= $rating ?> / ৫</option><?php endfor; ?></select>
      <label class="form-label" for="reviewText">আপনার অভিজ্ঞতা</label>
      <textarea class="form-control mb-2" id="reviewText" name="review_text" rows="3" minlength="3" maxlength="3000" required></textarea>
      <button class="btn btn-success" type="submit">যাচাইকৃত মতামত প্রকাশ করুন</button>
     </form>
    <?php elseif (current_user()): ?><p class="small text-muted">মতামত দিতে হলে এই পণ্যসহ অর্ডার সম্পন্ন হতে হবে।</p><?php endif; ?>
    <?php if (!$productReviews): ?><p class="text-muted">এখনো কোনো মতামত নেই।</p><?php else: ?>
     <div class="vstack gap-3"><?php foreach ($productReviews as $review): ?><article class="border rounded p-3"><div class="d-flex justify-content-between gap-2"><strong><?= e($review['buyer_name']) ?> <span class="badge text-bg-success">যাচাইকৃত ক্রেতা</span></strong><span class="text-warning"><?= str_repeat('★', (int) $review['rating']) ?><?= str_repeat('☆', 5 - (int) $review['rating']) ?></span></div><p class="mb-1 mt-2"><?= nl2br(e($review['review_text'])) ?></p><small class="text-muted"><?= e(date('d/m/Y', strtotime($review['created_at']))) ?></small><?php if ($review['seller_reply'] !== null): ?><div class="bg-light rounded p-2 mt-3"><strong>বিক্রেতার উত্তর</strong><p class="mb-0"><?= nl2br(e($review['seller_reply'])) ?></p></div><?php endif; ?></article><?php endforeach; ?></div>
    <?php endif; ?>
    <?= mp_pagination_markup($reviewPagination['page'], $reviewPagination['page_count'], 'review_page') ?>
   </section>
  </div>
 </div>
</div>
<script nonce="<?= e(CSP_NONCE) ?>">
const wholesaleQuantity = document.getElementById('wholesaleQuantity');
const wholesaleUnitPrice = document.getElementById('wholesaleUnitPrice');
const wholesaleTotal = document.getElementById('wholesaleTotal');
const wholesalePricing = <?= json_encode([
    'base' => (float) $product['price'],
    'minimum' => (int) $wholesalePricing['minimum_order_quantity'],
    'stock' => (int) $product['stock'],
    'price_50' => $wholesalePricing['price_50'] === null ? null : (float) $wholesalePricing['price_50'],
    'price_200' => $wholesalePricing['price_200'] === null ? null : (float) $wholesalePricing['price_200'],
    'price_500' => $wholesalePricing['price_500'] === null ? null : (float) $wholesalePricing['price_500'],
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const updateWholesalePrice = () => {
    const quantity = Number.parseInt(wholesaleQuantity.value, 10);
    if (!Number.isInteger(quantity) || quantity < wholesalePricing.minimum || quantity > wholesalePricing.stock) {
        wholesaleUnitPrice.textContent = '—';
        wholesaleTotal.textContent = '—';
        return;
    }
    let unitPrice = wholesalePricing.base;
    for (const threshold of [500, 200, 50]) {
        const tierPrice = wholesalePricing['price_' + threshold];
        if (quantity >= threshold && tierPrice !== null) {
            unitPrice = tierPrice;
            break;
        }
    }
    wholesaleUnitPrice.textContent = '৳' + unitPrice.toFixed(2);
    wholesaleTotal.textContent = '৳' + (unitPrice * quantity).toFixed(2);
};
wholesaleQuantity.addEventListener('input', updateWholesalePrice);
updateWholesalePrice();
</script>
<?php require __DIR__ . '/footer.php'; ?>
