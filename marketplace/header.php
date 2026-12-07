<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/communication_helpers.php';
$pageTitle = $pageTitle ?? 'কেনাবেচা মার্কেটপ্লেস';
$user = current_user();
$isAdmin = $user && in_array($user['role'], ['super_admin', 'management_admin', 'board_admin', 'compliance_admin', 'documentation_admin', 'system_admin', 'finance_admin'], true);
?>
<!doctype html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="description" content="কেনাবেচা মার্কেটপ্লেস এবং পাইকারি ও সরবরাহ চেইন">
<title><?= e($pageTitle) ?> | একসাথে বাংলাদেশ</title>
<link rel="icon" href="../assets/favicon.svg" type="image/svg+xml">
<link href="../assets/vendor/bootstrap.min.css" rel="stylesheet">
<link href="../assets/vendor/fonts.css" rel="stylesheet">
<link href="../assets/style.css" rel="stylesheet">
<link href="assets/marketplace.css?v=<?= (int) filemtime(__DIR__ . '/assets/marketplace.css') ?>" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark site-nav">
 <div class="container">
	<a class="navbar-brand fw-bold" href="index.php">🛍️ কেনাবেচা মার্কেটপ্লেস</a>
	<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mpNav" aria-controls="mpNav" aria-expanded="false" aria-label="নেভিগেশন মেনু খুলুন"><span class="navbar-toggler-icon"></span></button>
  <div class="navbar-user-area d-flex align-items-center gap-2 ms-auto order-lg-last">
	<?php if ($user): ?>
	 <span class="navbar-text d-none d-md-inline"><?= e($user['full_name']) ?></span>
	 <form method="post" action="../logout.php" class="m-0">
	  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
	  <button class="btn btn-sm btn-light" type="submit">🚪 লগআউট</button>
	 </form>
	<?php else: ?>
	 <a class="btn btn-sm btn-outline-light" href="../login.php">লগইন</a>
	 <a class="btn btn-sm btn-light" href="../register.php">অ্যাকাউন্ট খুলুন</a>
	<?php endif; ?>
  </div>
  <div class="collapse navbar-collapse" id="mpNav">
   <ul class="navbar-nav me-auto align-items-lg-center gap-lg-2">
	<li class="nav-item"><a class="nav-link" href="index.php">🛍️ কেনাবেচা</a></li>
	<li class="nav-item"><a class="nav-link" href="wholesale.php">📦 পাইকারি ও সরবরাহ চেইন</a></li>
	<li class="nav-item"><a class="nav-link" href="wholesale-rfqs.php">RFQ ও quotation</a></li>
	<li class="nav-item"><a class="nav-link" href="create.php">পণ্য বিক্রি করুন</a></li>
	<li class="nav-item"><button class="btn btn-sm btn-outline-light" id="themeToggle" type="button">☾ থিম</button></li>
	<?php if ($user): ?>
	 <li class="nav-item"><a class="nav-link" href="my-listings.php">আমার বিজ্ঞাপন</a></li>
	 <li class="nav-item"><a class="nav-link" href="dashboard.php">আমার ড্যাশবোর্ড</a></li>
	 <li class="nav-item"><a class="nav-link" href="cart.php">কার্ট <span class="badge text-bg-light"><?= mp_cart_count((int)$user['id']) ?></span></a></li>
	 <li class="nav-item"><a class="nav-link" href="wishlist.php">পছন্দের তালিকা</a></li>
	 <li class="nav-item"><a class="nav-link" href="my-orders.php">আমার অর্ডার</a></li>
	 <li class="nav-item"><a class="nav-link" href="seller-orders.php">বিক্রেতার অর্ডার</a></li>
	 <li class="nav-item"><a class="nav-link" href="messages.php">বার্তা</a></li>
	 <li class="nav-item"><a class="nav-link" href="notifications.php">🔔 <span class="badge text-bg-light" id="notificationCount"><?= mp_unread_notification_count((int)$user['id']) ?></span></a></li>
	 <li class="nav-item"><a class="nav-link" href="seller-reviews.php">ক্রেতার মতামত</a></li>
	 <li class="nav-item"><a class="nav-link" href="wholesale-pricing.php">পাইকারি মূল্য</a></li>
	 <?php if ($isAdmin): ?><li class="nav-item"><a class="nav-link" href="admin-dashboard.php">প্রশাসনিক ড্যাশবোর্ড</a></li><li class="nav-item"><a class="nav-link" href="admin.php">প্রশাসন</a></li><li class="nav-item"><a class="nav-link" href="admin-orders.php">অর্ডার পরিচালনা</a></li><?php endif; ?>
	<?php endif; ?>
   </ul>
  </div>
 </div>
</nav>
<main>
<?php if ($user): ?>
<script nonce="<?= e(CSP_NONCE) ?>">
const notificationCount = document.getElementById('notificationCount');
const refreshNotificationCount = async () => {
    try {
        const response = await fetch('notification-count.php', {headers: {'Accept': 'application/json'}});
        if (!response.ok) return;
        const result = await response.json();
        notificationCount.textContent = String(result.unread_count);
    } catch (error) {
        console.error('নোটিশের সংখ্যা হালনাগাদ করা যায়নি।', error);
    }
};
window.setInterval(refreshNotificationCount, 15000);
</script>
<?php endif; ?>
