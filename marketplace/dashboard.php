<?php
require_once __DIR__ . '/communication_helpers.php';
require_login();
$user = current_user();
if (!$user || ($user['status'] ?? '') !== 'active') {
    app_abort(403, 'সক্রিয় অ্যাকাউন্ট ছাড়া ড্যাশবোর্ড দেখা যাবে না।');
}
$pdo = db();
$userId = (int) $user['id'];

$stmt = $pdo->prepare("SELECT COUNT(*) AS order_count,COALESCE(SUM(status='pending'),0) AS pending_count FROM orders WHERE user_id=?");
$stmt->execute([$userId]);
$buyerOrders = $stmt->fetch();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM mp_wishlist_items WHERE user_id=?');
$stmt->execute([$userId]);
$wishlistCount = (int) $stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM mp_inquiries WHERE buyer_user_id=?');
$stmt->execute([$userId]);
$sentInquiryCount = (int) $stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM mp_wholesale_requests WHERE user_id=?');
$stmt->execute([$userId]);
$wholesaleRequestCount = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) AS product_count,COALESCE(SUM(status='pending'),0) AS pending_count,COALESCE(SUM(status='approved' AND stock<=5),0) AS low_stock_count FROM mp_products WHERE seller_id=?");
$stmt->execute([$userId]);
$sellerProducts = $stmt->fetch();
$stmt = $pdo->prepare("SELECT COUNT(*) AS order_count,COALESCE(SUM(o.status IN ('pending','confirmed','packed','shipped')),0) AS active_count,COALESCE(SUM(CASE WHEN o.status='completed' THEN GREATEST(0,o.subtotal-COALESCE(ocd.discount_amount,0)) ELSE 0 END),0) AS completed_sales FROM orders o LEFT JOIN mp_order_coupon_discounts ocd ON ocd.order_id=o.id WHERE o.seller_id=?");
$stmt->execute([$userId]);
$sellerOrders = $stmt->fetch();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM mp_inquiries i JOIN mp_products p ON p.id=i.product_id WHERE p.seller_id=?');
$stmt->execute([$userId]);
$receivedInquiryCount = (int) $stmt->fetchColumn();

$cartCount = mp_cart_count($userId);
$unreadCount = mp_unread_notification_count($userId);
$pageTitle = 'আমার ড্যাশবোর্ড';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <header class="mb-4">
  <span class="mp-kicker">ব্যক্তিগত হিসাব</span>
  <h1 class="mp-heading mb-2">আমার ড্যাশবোর্ড</h1>
  <p class="text-muted mb-0">স্বাগতম, <?= e($user['full_name']) ?>। একই অ্যাকাউন্টে ক্রেতা ও বিক্রেতা—দুইভাবেই কাজ করতে পারবেন।</p>
 </header>
 <?php if ($message = flash('success')): ?><div class="alert alert-success" role="status"><?= e($message) ?></div><?php endif; ?>
 <section class="mb-5" aria-labelledby="buyerDashboardHeading">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3"><div><span class="mp-kicker">কেনাকাটা</span><h2 class="mp-heading mb-0" id="buyerDashboardHeading">ক্রেতা হিসাব</h2></div><a class="btn btn-outline-success" href="index.php">পণ্য খুঁজুন</a></div>
  <div class="row g-3">
   <div class="col-6 col-lg-3"><a class="mp-dashboard-card" href="my-orders.php"><span>মোট অর্ডার</span><strong><?= number_format((int) $buyerOrders['order_count']) ?></strong><small><?= number_format((int) $buyerOrders['pending_count']) ?>টি অপেক্ষমাণ</small></a></div>
   <div class="col-6 col-lg-3"><a class="mp-dashboard-card" href="cart.php"><span>কার্টে পণ্য</span><strong><?= number_format($cartCount) ?></strong><small>কার্ট পর্যালোচনা করুন</small></a></div>
   <div class="col-6 col-lg-3"><a class="mp-dashboard-card" href="wishlist.php"><span>পছন্দের তালিকা</span><strong><?= number_format($wishlistCount) ?></strong><small>সংরক্ষিত পণ্য</small></a></div>
   <div class="col-6 col-lg-3"><a class="mp-dashboard-card" href="wholesale.php"><span>পাইকারি অনুরোধ</span><strong><?= number_format($wholesaleRequestCount) ?></strong><small>চাহিদা ও সরবরাহ</small></a></div>
  </div>
  <div class="d-flex flex-wrap gap-2 mt-3"><a class="btn btn-sm btn-outline-secondary" href="messages.php">বার্তা</a><a class="btn btn-sm btn-outline-secondary" href="notifications.php">নোটিফিকেশন (<?= number_format($unreadCount) ?>)</a><a class="btn btn-sm btn-outline-secondary" href="my-inquiries.php">আমার ইনকোয়ারি (<?= number_format($sentInquiryCount) ?>)</a></div>
 </section>
 <section aria-labelledby="sellerDashboardHeading">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3"><div><span class="mp-kicker">বিক্রয়</span><h2 class="mp-heading mb-0" id="sellerDashboardHeading">বিক্রেতা হিসাব</h2></div><a class="btn btn-success" href="create.php">＋ নতুন পণ্য</a></div>
  <div class="row g-3">
   <div class="col-6 col-lg-3"><a class="mp-dashboard-card" href="my-listings.php"><span>মোট বিজ্ঞাপন</span><strong><?= number_format((int) $sellerProducts['product_count']) ?></strong><small><?= number_format((int) $sellerProducts['pending_count']) ?>টি যাচাইাধীন</small></a></div>
   <div class="col-6 col-lg-3"><a class="mp-dashboard-card" href="seller-orders.php"><span>বিক্রেতার অর্ডার</span><strong><?= number_format((int) $sellerOrders['order_count']) ?></strong><small><?= number_format((int) $sellerOrders['active_count']) ?>টি চলমান</small></a></div>
   <div class="col-6 col-lg-3"><a class="mp-dashboard-card" href="seller-orders.php"><span>সম্পন্ন অর্ডার মূল্য</span><strong>৳<?= number_format((float) $sellerOrders['completed_sales'], 2) ?></strong><small>কুপন ছাড় বাদে, কমিশনের আগে</small></a></div>
   <div class="col-6 col-lg-3"><a class="mp-dashboard-card" href="my-listings.php#inquiries"><span>ক্রেতার ইনকোয়ারি</span><strong><?= number_format($receivedInquiryCount) ?></strong><small>সব ইনকোয়ারি দেখুন</small></a></div>
   <div class="col-6 col-lg-3"><a class="mp-dashboard-card" href="my-listings.php"><span>কম মজুত</span><strong><?= number_format((int) $sellerProducts['low_stock_count']) ?></strong><small>৫ বা তার কম পণ্য</small></a></div>
  </div>
  <div class="d-flex flex-wrap gap-2 mt-3"><a class="btn btn-sm btn-outline-secondary" href="wholesale-pricing.php">MOQ ও পাইকারি মূল্য</a><a class="btn btn-sm btn-outline-secondary" href="wholesale-rfqs.php">RFQ ও quotation</a><a class="btn btn-sm btn-outline-secondary" href="seller-reviews.php">ক্রেতার মতামত</a></div>
 </section>
 <?php if (in_array($user['role'], ['super_admin','management_admin','board_admin','compliance_admin','documentation_admin','system_admin','finance_admin'], true)): ?>
 <section class="mp-dashboard-admin mt-5" aria-label="প্রশাসনিক টুলস"><h2 class="h5">প্রশাসনিক টুলস</h2><a class="btn btn-outline-success" href="admin-dashboard.php">প্রশাসনিক ড্যাশবোর্ড</a><a class="btn btn-outline-secondary ms-2" href="admin.php">প্রশাসন</a></section>
 <?php endif; ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
