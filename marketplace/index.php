<?php
require_once __DIR__ . '/wholesale_helpers.php';
$pdo = db();
$qValue = $_GET['q'] ?? '';
$categoryValue = $_GET['category'] ?? '';
$sortValue = $_GET['sort'] ?? 'latest';
$minPriceValue = $_GET['min_price'] ?? '';
$maxPriceValue = $_GET['max_price'] ?? '';
$q = is_string($qValue) ? mb_substr(trim($qValue), 0, 100) : '';
$cat = is_string($categoryValue) ? mb_substr(trim($categoryValue), 0, 100) : '';
$sort = is_string($sortValue) && in_array($sortValue, ['latest', 'popular', 'price_low', 'price_high'], true) ? $sortValue : 'latest';
$minPriceRaw = is_string($minPriceValue) ? trim($minPriceValue) : '';
$maxPriceRaw = is_string($maxPriceValue) ? trim($maxPriceValue) : '';
$minPrice = null;
$maxPrice = null;
if ($minPriceRaw !== '') {
    $parsedMinPrice = filter_var($minPriceRaw, FILTER_VALIDATE_FLOAT);
    if ($parsedMinPrice === false || $parsedMinPrice < 0 || $parsedMinPrice > 9999999999.99) app_abort(400, 'সর্বনিম্ন দামের filter সঠিক নয়।');
    $minPrice = (float) $parsedMinPrice;
}
if ($maxPriceRaw !== '') {
    $parsedMaxPrice = filter_var($maxPriceRaw, FILTER_VALIDATE_FLOAT);
    if ($parsedMaxPrice === false || $parsedMaxPrice < 0 || $parsedMaxPrice > 9999999999.99) app_abort(400, 'সর্বোচ্চ দামের filter সঠিক নয়।');
    $maxPrice = (float) $parsedMaxPrice;
}
if ($minPrice !== null && $maxPrice !== null && $minPrice > $maxPrice) app_abort(400, 'সর্বনিম্ন দাম সর্বোচ্চ দামের চেয়ে বেশি হতে পারবে না।');
$pageValue = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT);
$page = max(1, $pageValue === false ? 1 : $pageValue);
$perPage = 12;
$searchPattern = '%' . $q . '%';
$filters = [$q, $searchPattern, $searchPattern, $searchPattern, $searchPattern, $cat, $cat, $minPrice, $minPrice, $maxPrice, $maxPrice];
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM mp_products p JOIN users u ON u.id=p.seller_id WHERE p.status='approved' AND p.stock>0 AND (?='' OR p.title LIKE ? OR p.description LIKE ? OR p.location LIKE ? OR u.full_name LIKE ?) AND (?='' OR p.category=?) AND (? IS NULL OR p.price>=?) AND (? IS NULL OR p.price<=?)");
$countStmt->execute($filters);
$productCount = (int) $countStmt->fetchColumn();
$pageCount = max(1, (int) ceil($productCount / $perPage));
$page = min($page, $pageCount);
$showHomeSections = $q === '' && $cat === '' && $minPrice === null && $maxPrice === null && $page === 1;
$popularityJoin = $sort === 'popular'
    ? ' LEFT JOIN (SELECT product_id,COUNT(*) AS inquiry_count FROM mp_inquiries GROUP BY product_id) i ON i.product_id=p.id'
    : '';
$orderBy = [
    'latest' => 'p.created_at DESC',
    'popular' => 'COALESCE(i.inquiry_count,0) DESC,p.created_at DESC',
    'price_low' => 'p.price ASC,p.created_at DESC',
    'price_high' => 'p.price DESC,p.created_at DESC',
][$sort];
$stmt = $pdo->prepare("SELECT p.*,u.full_name AS seller_name,w.minimum_order_quantity,w.price_50,w.price_200,w.price_500 FROM mp_products p JOIN users u ON u.id=p.seller_id LEFT JOIN mp_product_wholesale_pricing w ON w.product_id=p.id{$popularityJoin} WHERE p.status='approved' AND p.stock>0 AND (?='' OR p.title LIKE ? OR p.description LIKE ? OR p.location LIKE ? OR u.full_name LIKE ?) AND (?='' OR p.category=?) AND (? IS NULL OR p.price>=?) AND (? IS NULL OR p.price<=?) ORDER BY {$orderBy} LIMIT ? OFFSET ?");
foreach (array_slice($filters, 0, 5) as $index => $argument) $stmt->bindValue($index + 1, $argument, PDO::PARAM_STR);
$stmt->bindValue(6, $cat, PDO::PARAM_STR);
$stmt->bindValue(7, $cat, PDO::PARAM_STR);
$stmt->bindValue(8, $minPrice, $minPrice === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$stmt->bindValue(9, $minPrice, $minPrice === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$stmt->bindValue(10, $maxPrice, $maxPrice === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$stmt->bindValue(11, $maxPrice, $maxPrice === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$stmt->bindValue(12, $perPage, PDO::PARAM_INT);
$stmt->bindValue(13, ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$products = $stmt->fetchAll();
$paginationQuery = $_GET;
unset($paginationQuery['page']);
$paginationBase = http_build_query($paginationQuery);
$stmt = $pdo->prepare("SELECT c.name,COUNT(p.id) AS product_count FROM mp_categories c LEFT JOIN mp_products p ON p.category=c.name AND p.status='approved' AND p.stock>0 WHERE c.is_active=1 GROUP BY c.id,c.name ORDER BY product_count DESC,c.name");
$stmt->execute();
$categoryRows = $stmt->fetchAll();
$categoryNames = array_column($categoryRows, 'name');
$featuredCategories = array_slice($categoryRows, 0, 8);
$user = current_user();
$recommendedProducts = [];
if ($showHomeSections) {
    $stmt = $pdo->prepare("SELECT p.*,u.full_name AS seller_name,w.minimum_order_quantity,w.price_50,w.price_200,w.price_500,COALESCE(i.inquiry_count,0) AS inquiry_count FROM mp_products p JOIN users u ON u.id=p.seller_id LEFT JOIN mp_product_wholesale_pricing w ON w.product_id=p.id LEFT JOIN (SELECT product_id,COUNT(*) AS inquiry_count FROM mp_inquiries GROUP BY product_id) i ON i.product_id=p.id WHERE p.status='approved' AND p.stock>0 ORDER BY inquiry_count DESC,p.created_at DESC LIMIT 4");
    $stmt->execute();
    $trendingProducts = $stmt->fetchAll();
    $stmt = $pdo->prepare("SELECT u.full_name,COUNT(p.id) AS product_count FROM users u JOIN mp_products p ON p.seller_id=u.id WHERE p.status='approved' AND p.stock>0 GROUP BY u.id,u.full_name ORDER BY product_count DESC,u.full_name LIMIT 4");
    $stmt->execute();
    $featuredSellers = $stmt->fetchAll();
    $stmt = $pdo->prepare("SELECT id,request_type,product_name,quantity,unit,target_price,delivery_location,created_at FROM mp_wholesale_requests WHERE is_public=1 AND status IN ('new','reviewing') ORDER BY created_at DESC LIMIT 4");
    $stmt->execute();
    $wholesaleOpportunities = $stmt->fetchAll();
    $stmt = $pdo->prepare("SELECT code,discount_type,discount_value,minimum_subtotal,max_discount,expires_at FROM mp_coupons WHERE is_active=1 AND (starts_at IS NULL OR starts_at<=NOW()) AND (expires_at IS NULL OR expires_at>=NOW()) AND (usage_limit IS NULL OR usage_count<usage_limit) ORDER BY expires_at IS NULL,expires_at,id DESC LIMIT 3");
    $stmt->execute();
    $promotionalOffers = $stmt->fetchAll();
    if ($user) {
        $stmt = $pdo->prepare("SELECT p.*,u.full_name AS seller_name,w.minimum_order_quantity,w.price_50,w.price_200,w.price_500 FROM mp_products p JOIN users u ON u.id=p.seller_id LEFT JOIN mp_product_wholesale_pricing w ON w.product_id=p.id WHERE p.status='approved' AND p.stock>0 AND p.category IN (SELECT p2.category FROM mp_cart_items ci JOIN mp_products p2 ON p2.id=ci.product_id WHERE ci.user_id=? UNION SELECT p3.category FROM mp_wishlist_items wi JOIN mp_products p3 ON p3.id=wi.product_id WHERE wi.user_id=? UNION SELECT p4.category FROM orders o JOIN order_items oi ON oi.order_id=o.id JOIN mp_products p4 ON p4.id=oi.product_id WHERE o.user_id=? AND o.status NOT IN ('cancelled','returned')) AND p.id NOT IN (SELECT product_id FROM mp_wishlist_items WHERE user_id=? UNION SELECT product_id FROM mp_cart_items WHERE user_id=?) ORDER BY p.created_at DESC LIMIT 4");
        $userId = (int) $user['id'];
        $stmt->execute([$userId, $userId, $userId, $userId, $userId]);
        $recommendedProducts = $stmt->fetchAll();
    }
}
$marketplaceStatsStmt = $pdo->prepare("SELECT COUNT(*) AS product_count, COUNT(DISTINCT seller_id) AS seller_count FROM mp_products WHERE status='approved' AND stock>0");
$marketplaceStatsStmt->execute();
$marketplaceStats = $marketplaceStatsStmt->fetch();
$productListTitle = $q !== '' || $cat !== '' || $minPrice !== null || $maxPrice !== null
    ? 'অনুসন্ধানের ফলাফল'
    : ($sort === 'popular' ? 'জনপ্রিয় পণ্য' : ($sort === 'latest' ? 'সাম্প্রতিক পণ্য' : 'পণ্য তালিকা'));
$pageTitle='কেনাবেচা মার্কেটপ্লেস';
require __DIR__.'/header.php';
?>
<section class="mp-hero"><div class="container py-5"><div class="row align-items-center g-4"><div class="col-lg-7"><span class="mp-kicker">একসাথে বাংলাদেশ • ডিজিটাল বাজার</span><h1 class="display-5 fw-bold mt-3">কেনাবেচা হোক <span>সহজ, নিরাপদ ও স্বচ্ছ</span></h1><p class="lead mt-3">দেশের যেকোনো প্রান্ত থেকে পণ্য খুঁজুন, বিক্রির বিজ্ঞাপন দিন এবং সরাসরি ক্রেতা-বিক্রেতার সঙ্গে যোগাযোগ করুন।</p><div class="d-flex flex-wrap gap-2 mt-4"><a class="btn btn-success btn-lg" href="create.php">＋ পণ্য বিক্রি করুন</a><a class="btn btn-outline-success btn-lg" href="wholesale.php">পাইকারি অর্ডার দিন</a></div></div><div class="col-lg-5"><div class="mp-hero-card"><div class="mp-hero-emoji">🛍️</div><h3>বাজারের বর্তমান অবস্থা</h3><p class="mb-0">প্রকাশিত বিজ্ঞাপন ও মজুতের ভিত্তিতে হালনাগাদ তথ্য।</p><div class="mp-mini-stats"><div><b><?= number_format((int) $marketplaceStats['product_count']) ?></b><small>মজুতসহ বিজ্ঞাপন</small></div><div><b><?= number_format((int) $marketplaceStats['seller_count']) ?></b><small>পণ্য থাকা বিক্রেতা</small></div><div><b><?= number_format(count($categoryRows)) ?></b><small>সক্রিয় ক্যাটাগরি</small></div></div></div></div></div></div></section>
<div class="container py-5">
 <?php if ($showHomeSections): ?>
 <section class="mb-5" aria-labelledby="categoryHeading">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3"><div><span class="mp-kicker">বিভাগ অনুযায়ী</span><h2 class="mp-heading mb-0" id="categoryHeading">জনপ্রিয় ক্যাটাগরি</h2></div><span class="text-muted small">প্রকাশিত মজুতসহ পণ্যের সংখ্যা</span></div>
  <div class="row g-3">
   <?php foreach ($featuredCategories as $category): ?><div class="col-6 col-md-4 col-lg-3"><a class="mp-category-card" href="?category=<?= e(rawurlencode($category['name'])) ?>#products"><span class="mp-category-icon" aria-hidden="true">▦</span><span class="mp-category-name"><?= e($category['name']) ?></span><span class="mp-category-count"><?= number_format((int) $category['product_count']) ?>টি পণ্য</span></a></div><?php endforeach; ?>
  </div>
 </section>
  <?php if ($promotionalOffers): ?>
  <section class="mp-offers-band mb-5" aria-labelledby="offersHeading">
   <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3"><div><span class="mp-kicker">সক্রিয় কুপন</span><h2 class="mp-heading mb-0" id="offersHeading">চলমান অফার</h2></div><span class="text-muted small">অর্ডারের সময় শর্ত ও ছাড় checkout-এ যাচাই হবে</span></div>
   <div class="row g-3"><?php foreach ($promotionalOffers as $offer): ?><div class="col-md-4"><article class="mp-offer-card h-100"><span class="mp-offer-code"><?= e($offer['code']) ?></span><strong><?= $offer['discount_type'] === 'percentage' ? number_format((float) $offer['discount_value'], 0) . '% ছাড়' : '৳' . number_format((float) $offer['discount_value'], 2) . ' ছাড়' ?></strong><?php if ((float) $offer['minimum_subtotal'] > 0): ?><small>ন্যূনতম অর্ডার ৳<?= number_format((float) $offer['minimum_subtotal'], 2) ?></small><?php endif; ?><?php if ($offer['max_discount'] !== null && $offer['discount_type'] === 'percentage'): ?><small>সর্বোচ্চ ছাড় ৳<?= number_format((float) $offer['max_discount'], 2) ?></small><?php endif; ?><?php if ($offer['expires_at'] !== null): ?><small>মেয়াদ <?= e(date('d/m/Y', strtotime($offer['expires_at']))) ?> পর্যন্ত</small><?php endif; ?></article></div><?php endforeach; ?></div>
  </section>
  <?php endif; ?>
 <?php if ($trendingProducts): ?>
 <section class="mb-5" aria-labelledby="trendingHeading">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3"><div><span class="mp-kicker">ক্রেতাদের আগ্রহ</span><h2 class="mp-heading mb-0" id="trendingHeading">জনপ্রিয় পণ্য</h2></div><span class="text-muted small">ইনকোয়ারির সংখ্যা ও প্রকাশের সময় অনুযায়ী</span></div>
  <div class="row g-3"><?php foreach ($trendingProducts as $productCard): ?><div class="col-6 col-lg-3"><?php require __DIR__ . '/product-card.php'; ?></div><?php endforeach; ?></div>
 </section>
 <?php endif; ?>
 <?php if ($recommendedProducts): ?>
 <section class="mb-5" aria-labelledby="recommendedHeading">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3"><div><span class="mp-kicker">আপনার আগ্রহ অনুযায়ী</span><h2 class="mp-heading mb-0" id="recommendedHeading">আপনার জন্য বাছাই</h2></div><span class="text-muted small">কার্ট, পছন্দের তালিকা ও অর্ডারের ক্যাটাগরি থেকে</span></div>
  <div class="row g-3"><?php foreach ($recommendedProducts as $productCard): ?><div class="col-6 col-lg-3"><?php require __DIR__ . '/product-card.php'; ?></div><?php endforeach; ?></div>
 </section>
 <?php endif; ?>
 <?php if ($featuredSellers): ?>
 <section class="mb-5" aria-labelledby="sellerHeading">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3"><div><span class="mp-kicker">বাজারের বিক্রেতারা</span><h2 class="mp-heading mb-0" id="sellerHeading">সক্রিয় সরবরাহকারী</h2></div><span class="text-muted small">প্রকাশিত পণ্যের ভিত্তিতে</span></div>
  <div class="row g-3"><?php foreach ($featuredSellers as $seller): ?><div class="col-6 col-md-3"><a class="mp-seller-card" href="?q=<?= e(rawurlencode($seller['full_name'])) ?>#products"><span class="mp-seller-avatar" aria-hidden="true"><?= e(mb_substr($seller['full_name'], 0, 1)) ?></span><span class="mp-seller-name"><?= e($seller['full_name']) ?></span><span class="mp-category-count"><?= number_format((int) $seller['product_count']) ?>টি প্রকাশিত পণ্য</span></a></div><?php endforeach; ?></div>
 </section>
 <?php endif; ?>
 <?php if ($wholesaleOpportunities): ?>
 <section class="mb-5" aria-labelledby="wholesaleHeading">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3"><div><span class="mp-kicker">ব্যবসায়িক সুযোগ</span><h2 class="mp-heading mb-0" id="wholesaleHeading">পাইকারি চাহিদা ও সরবরাহ</h2></div><a href="wholesale.php#publicBoard" class="text-success fw-semibold">সব অনুরোধ দেখুন →</a></div>
  <div class="row g-3"><?php foreach ($wholesaleOpportunities as $opportunity): ?><div class="col-md-6 col-lg-3"><article class="mp-opportunity-card h-100"><span class="mp-tag"><?= $opportunity['request_type'] === 'buy' ? 'ক্রয়ের চাহিদা' : 'সরবরাহ প্রস্তাব' ?></span><h3 class="h6 mt-3 mb-2"><?= e($opportunity['product_name']) ?></h3><p class="small text-muted mb-2"><?= e($opportunity['quantity']) ?> <?= e($opportunity['unit']) ?> · <?= e($opportunity['delivery_location']) ?></p><?php if ($opportunity['target_price'] !== null): ?><strong class="text-success">৳<?= number_format((float) $opportunity['target_price'], 2) ?> / <?= e($opportunity['unit']) ?></strong><?php endif; ?><a class="stretched-link" href="wholesale.php#publicBoard" aria-label="পাইকারি অনুরোধ দেখুন"></a></article></div><?php endforeach; ?></div>
 </section>
 <?php endif; ?>
 <section class="mp-trust-band mb-5" aria-label="নিরাপদ কেনাবেচা">
  <div><span class="mp-trust-icon" aria-hidden="true">✓</span><span><strong>যাচাইকৃত বিজ্ঞাপন</strong><small>প্রকাশের আগে পণ্য প্রশাসনিকভাবে পর্যালোচনা করা হয়</small></span></div>
  <div><span class="mp-trust-icon" aria-hidden="true">৳</span><span><strong>স্বচ্ছ পেমেন্ট অবস্থা</strong><small>ম্যানুয়াল পেমেন্ট অ্যাডমিন যাচাই না করা পর্যন্ত অসম্পন্ন থাকে</small></span></div>
  <div><span class="mp-trust-icon" aria-hidden="true">↔</span><span><strong>সরাসরি যোগাযোগ</strong><small>পণ্য ও অর্ডারভিত্তিক বার্তায় ক্রেতা-বিক্রেতা কথা বলুন</small></span></div>
 </section>
 <section class="mb-5" aria-labelledby="howItWorksHeading">
  <div class="mb-3"><span class="mp-kicker">শুরু করা সহজ</span><h2 class="mp-heading mb-0" id="howItWorksHeading">একসাথে যেভাবে কাজ করে</h2></div>
  <div class="row g-3">
   <div class="col-md-4"><article class="mp-feature"><div aria-hidden="true">১</div><h3>পণ্য খুঁজুন</h3><p>ক্যাটাগরি, দাম ও বিক্রেতা দেখে উপযুক্ত পণ্য বেছে নিন; প্রয়োজন হলে ইনকোয়ারি পাঠান।</p></article></div>
   <div class="col-md-4"><article class="mp-feature"><div aria-hidden="true">২</div><h3>অর্ডার নিশ্চিত করুন</h3><p>কার্ট ও ডেলিভারির তথ্য দিয়ে অর্ডার দিন। bKash পেমেন্টের TrxID অ্যাডমিন যাচাই করেন।</p></article></div>
   <div class="col-md-4"><article class="mp-feature"><div aria-hidden="true">৩</div><h3>অর্ডারের ধাপ দেখুন</h3><p>বিক্রেতা অর্ডারের অবস্থা এগিয়ে নিলে আপনার অর্ডার পাতায় হালনাগাদ তথ্য দেখুন।</p></article></div>
  </div>
 </section>
 <?php endif; ?>
 <div id="products" class="scroll-mt-3">
 <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><span class="mp-kicker">পণ্য আবিষ্কার</span><h2 class="mp-heading mb-0"><?= e($productListTitle) ?></h2></div><a href="my-listings.php" class="text-success fw-semibold">আমার বিজ্ঞাপন →</a></div>
 <form class="mp-filter mb-4" method="get">
  <div class="row g-2">
   <div class="col-12 col-lg-5"><label class="visually-hidden" for="productSearch">পণ্যের নাম, বিক্রেতা বা এলাকা</label><input class="form-control form-control-lg" id="productSearch" name="q" value="<?= e($q) ?>" placeholder="পণ্যের নাম, বিক্রেতা বা এলাকা লিখুন"></div>
   <div class="col-12 col-sm-6 col-lg-3"><label class="visually-hidden" for="productCategory">ক্যাটাগরি</label><select class="form-select form-select-lg" id="productCategory" name="category"><option value="">সব ক্যাটাগরি</option><?php foreach($categoryNames as $c): ?><option value="<?= e($c) ?>" <?= $cat===$c?'selected':'' ?>><?= e($c) ?></option><?php endforeach; ?></select></div>
   <div class="col-12 col-sm-6 col-lg-2"><label class="visually-hidden" for="productSort">সাজানোর ধরন</label><select class="form-select form-select-lg" id="productSort" name="sort"><option value="latest" <?= $sort==='latest'?'selected':'' ?>>সর্বশেষ</option><option value="popular" <?= $sort==='popular'?'selected':'' ?>>জনপ্রিয়</option><option value="price_low" <?= $sort==='price_low'?'selected':'' ?>>কম দাম</option><option value="price_high" <?= $sort==='price_high'?'selected':'' ?>>বেশি দাম</option></select></div>
  </div>
  <div class="row g-2 align-items-end mt-1">
   <div class="col-6 col-md-3 col-lg-2"><label class="form-label small mb-1" for="minimumPrice">সর্বনিম্ন দাম (৳)</label><input class="form-control" id="minimumPrice" name="min_price" type="number" min="0" max="9999999999.99" step="0.01" value="<?= e($minPriceRaw) ?>"></div>
   <div class="col-6 col-md-3 col-lg-2"><label class="form-label small mb-1" for="maximumPrice">সর্বোচ্চ দাম (৳)</label><input class="form-control" id="maximumPrice" name="max_price" type="number" min="0" max="9999999999.99" step="0.01" value="<?= e($maxPriceRaw) ?>"></div>
   <div class="col-12 col-md-3 col-lg-2 d-grid"><button class="btn btn-success" type="submit">খুঁজুন</button></div>
   <?php if ($q !== '' || $cat !== '' || $minPrice !== null || $maxPrice !== null || $sort !== 'latest'): ?><div class="col-12 col-md-3 col-lg-2 d-grid"><a class="btn btn-outline-secondary" href="index.php#products">ফিল্টার মুছুন</a></div><?php endif; ?>
  </div>
 </form>
 <div class="row g-4">
  <?php foreach($products as $productCard): ?><div class="col-sm-6 col-lg-4 col-xl-3"><?php require __DIR__ . '/product-card.php'; ?></div><?php endforeach; ?>
  <?php if(!$products): ?><div class="col-12"><div class="mp-empty"><div>🔎</div><h3>কোনো পণ্য পাওয়া যায়নি</h3><p>অন্য শব্দ দিয়ে খুঁজুন অথবা পরে আবার দেখুন।</p></div></div><?php endif; ?>
 </div>
 <?php if ($pageCount > 1): ?><nav class="mt-4" aria-label="পণ্য তালিকার পৃষ্ঠা"><ul class="pagination justify-content-center flex-wrap"><?php if ($page > 1): ?><li class="page-item"><a class="page-link" href="?<?= e($paginationBase ? $paginationBase . '&' : '') ?>page=<?= $page - 1 ?>">আগের</a></li><?php endif; ?><?php for ($pageNumber = max(1, $page - 2); $pageNumber <= min($pageCount, $page + 2); $pageNumber++): ?><li class="page-item <?= $pageNumber === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e($paginationBase ? $paginationBase . '&' : '') ?>page=<?= $pageNumber ?>"><?= $pageNumber ?></a></li><?php endfor; ?><?php if ($page < $pageCount): ?><li class="page-item"><a class="page-link" href="?<?= e($paginationBase ? $paginationBase . '&' : '') ?>page=<?= $page + 1 ?>">পরের</a></li><?php endif; ?></ul></nav><?php endif; ?>
 </div>
</div>
<section class="mp-band py-5"><div class="container"><div class="row align-items-center g-3"><div class="col-lg-8"><span class="mp-kicker">ব্যবসা বড় করার সুযোগ</span><h2 class="mp-heading">বাল্ক অর্ডার ও সরবরাহ চেইন</h2><p class="mb-0 text-muted">দোকান, প্রতিষ্ঠান ও পরিবেশকদের জন্য বড় পরিমাণে পণ্য সংগ্রহ বা সরবরাহের অনুরোধ তৈরি করুন।</p></div><div class="col-lg-4 text-lg-end"><a href="wholesale.php" class="btn btn-success btn-lg">পাইকারি বিভাগে যান →</a></div></div></div></section>
<?php require __DIR__.'/footer.php'; ?>
