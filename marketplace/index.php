<?php
require_once __DIR__ . '/wholesale_helpers.php';
$pdo = db();
$qValue = $_GET['q'] ?? '';
$categoryValue = $_GET['category'] ?? '';
$sortValue = $_GET['sort'] ?? 'latest';
$q = is_string($qValue) ? mb_substr(trim($qValue), 0, 100) : '';
$cat = is_string($categoryValue) ? mb_substr(trim($categoryValue), 0, 100) : '';
$sort = is_string($sortValue) && in_array($sortValue, ['latest', 'price_low', 'price_high'], true) ? $sortValue : 'latest';
$pageValue = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT);
$page = max(1, $pageValue === false ? 1 : $pageValue);
$perPage = 12;
$searchPattern = '%' . $q . '%';
$filters = [$q, $searchPattern, $searchPattern, $searchPattern, $cat, $cat];
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM mp_products p WHERE p.status='approved' AND p.stock>0 AND (?='' OR p.title LIKE ? OR p.description LIKE ? OR p.location LIKE ?) AND (?='' OR p.category=?)");
$countStmt->execute($filters);
$productCount = (int) $countStmt->fetchColumn();
$pageCount = max(1, (int) ceil($productCount / $perPage));
$page = min($page, $pageCount);
$stmt = $pdo->prepare("SELECT p.*, u.full_name AS seller_name,w.minimum_order_quantity,w.price_50,w.price_200,w.price_500 FROM mp_products p JOIN users u ON u.id=p.seller_id LEFT JOIN mp_product_wholesale_pricing w ON w.product_id=p.id WHERE p.status='approved' AND p.stock>0 AND (?='' OR p.title LIKE ? OR p.description LIKE ? OR p.location LIKE ?) AND (?='' OR p.category=?) ORDER BY CASE WHEN ?='price_low' THEN p.price END ASC, CASE WHEN ?='price_high' THEN p.price END DESC, p.created_at DESC LIMIT ? OFFSET ?");
foreach (array_slice($filters, 0, 4) as $index => $argument) $stmt->bindValue($index + 1, $argument, PDO::PARAM_STR);
$stmt->bindValue(5, $cat, PDO::PARAM_STR);
$stmt->bindValue(6, $cat, PDO::PARAM_STR);
$stmt->bindValue(7, $sort, PDO::PARAM_STR);
$stmt->bindValue(8, $sort, PDO::PARAM_STR);
$stmt->bindValue(9, $perPage, PDO::PARAM_INT);
$stmt->bindValue(10, ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$products = $stmt->fetchAll();
$paginationQuery = $_GET;
unset($paginationQuery['page']);
$paginationBase = http_build_query($paginationQuery);
$stmt = $pdo->prepare('SELECT name FROM mp_categories WHERE is_active=1 ORDER BY name');
$stmt->execute();
$categories = $stmt->fetchAll(PDO::FETCH_COLUMN);
$pageTitle='কেনাবেচা মার্কেটপ্লেস';
require __DIR__.'/header.php';
?>
<section class="mp-hero"><div class="container py-5"><div class="row align-items-center g-4"><div class="col-lg-7"><span class="mp-kicker">একসাথে বাংলাদেশ • ডিজিটাল বাজার</span><h1 class="display-5 fw-bold mt-3">কেনাবেচা হোক <span>সহজ, নিরাপদ ও স্বচ্ছ</span></h1><p class="lead mt-3">দেশের যেকোনো প্রান্ত থেকে পণ্য খুঁজুন, বিক্রির বিজ্ঞাপন দিন এবং সরাসরি ক্রেতা-বিক্রেতার সঙ্গে যোগাযোগ করুন।</p><div class="d-flex flex-wrap gap-2 mt-4"><a class="btn btn-success btn-lg" href="create.php">＋ পণ্য বিক্রি করুন</a><a class="btn btn-outline-success btn-lg" href="wholesale.php">পাইকারি অর্ডার দিন</a></div></div><div class="col-lg-5"><div class="mp-hero-card"><div class="mp-hero-emoji">🛍️</div><h3>আপনার বাজার, আপনার হাতেই</h3><p class="mb-0">খুচরা থেকে বাল্ক অর্ডার—সবকিছুর জন্য এক প্ল্যাটফর্ম।</p><div class="mp-mini-stats"><div><b><?= number_format(count($products)) ?>+</b><small>দৃশ্যমান পণ্য</small></div><div><b>৬৪</b><small>জেলা জুড়ে</small></div><div><b>২৪/৭</b><small>অনুসন্ধান</small></div></div></div></div></div></div></section>
<div class="container py-5">
 <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><span class="mp-kicker">পণ্য আবিষ্কার</span><h2 class="mp-heading mb-0">সাম্প্রতিক পণ্য</h2></div><a href="my-listings.php" class="text-success fw-semibold">আমার বিজ্ঞাপন →</a></div>
 <form class="mp-filter row g-2 mb-4" method="get"><div class="col-md-6"><input class="form-control form-control-lg" name="q" value="<?= e($q) ?>" placeholder="পণ্যের নাম, বিবরণ বা এলাকা লিখুন"></div><div class="col-md-3"><select class="form-select form-select-lg" name="category"><option value="">সব ক্যাটাগরি</option><?php foreach($categories as $c): ?><option value="<?= e($c) ?>" <?= $cat===$c?'selected':'' ?>><?= e($c) ?></option><?php endforeach; ?></select></div><div class="col-md-2"><select class="form-select form-select-lg" name="sort"><option value="latest">সর্বশেষ</option><option value="price_low" <?= $sort==='price_low'?'selected':'' ?>>কম দাম</option><option value="price_high" <?= $sort==='price_high'?'selected':'' ?>>বেশি দাম</option></select></div><div class="col-md-1 d-grid"><button class="btn btn-success btn-lg">খুঁজুন</button></div></form>
 <div class="row g-4"><?php foreach($products as $p): ?><div class="col-sm-6 col-lg-4 col-xl-3"><article class="mp-product-card h-100"><?php if($p['image_path']): ?><img src="../<?= e($p['image_path']) ?>" alt="<?= e($p['title']) ?>" class="mp-product-img"><?php else: ?><div class="mp-product-placeholder">📦</div><?php endif; ?><div class="p-3"><span class="mp-tag"><?= e($p['category']) ?></span><h3 class="h5 mt-2 mb-1"><?= e($p['title']) ?></h3><div class="mp-price">৳<?= number_format((float)$p['price'],2) ?> <small>/ <?= e($p['unit']) ?></small></div><?php if ($p['minimum_order_quantity'] !== null && ((int) $p['minimum_order_quantity'] > 1 || $p['price_50'] !== null || $p['price_200'] !== null || $p['price_500'] !== null)): ?><p class="small text-success mb-2">পাইকারি MOQ: <?= (int) $p['minimum_order_quantity'] ?> <?= e($p['unit']) ?> · <a href="product.php?id=<?= (int)$p['id'] ?>">দাম দেখুন</a></p><?php endif; ?><p class="text-muted small mb-2">📍 <?= e($p['location']) ?></p><p class="text-muted small mp-clamp"><?= e($p['description']) ?></p><div class="d-grid gap-2"><a class="btn btn-outline-success" href="product.php?id=<?= (int)$p['id'] ?>">বিস্তারিত দেখুন</a><form method="post" action="cart.php"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="action" value="add"><input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="quantity" value="1"><button class="btn btn-success w-100" type="submit">কার্টে যোগ করুন</button></form><form method="post" action="wishlist.php"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="action" value="add"><input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>"><button class="btn btn-outline-secondary w-100" type="submit">পছন্দের তালিকায় রাখুন</button></form></div></div></article></div><?php endforeach; ?><?php if(!$products): ?><div class="col-12"><div class="mp-empty"><div>🔎</div><h3>কোনো পণ্য পাওয়া যায়নি</h3><p>অন্য শব্দ দিয়ে খুঁজুন অথবা পরে আবার দেখুন।</p></div></div><?php endif; ?></div>
 <?php if ($pageCount > 1): ?><nav class="mt-4" aria-label="পণ্য তালিকার পৃষ্ঠা"><ul class="pagination justify-content-center flex-wrap"><?php if ($page > 1): ?><li class="page-item"><a class="page-link" href="?<?= e($paginationBase ? $paginationBase . '&' : '') ?>page=<?= $page - 1 ?>">আগের</a></li><?php endif; ?><?php for ($pageNumber = max(1, $page - 2); $pageNumber <= min($pageCount, $page + 2); $pageNumber++): ?><li class="page-item <?= $pageNumber === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e($paginationBase ? $paginationBase . '&' : '') ?>page=<?= $pageNumber ?>"><?= $pageNumber ?></a></li><?php endfor; ?><?php if ($page < $pageCount): ?><li class="page-item"><a class="page-link" href="?<?= e($paginationBase ? $paginationBase . '&' : '') ?>page=<?= $page + 1 ?>">পরের</a></li><?php endif; ?></ul></nav><?php endif; ?>
</div>
<section class="mp-band py-5"><div class="container"><div class="row align-items-center g-3"><div class="col-lg-8"><span class="mp-kicker">ব্যবসা বড় করার সুযোগ</span><h2 class="mp-heading">বাল্ক অর্ডার ও সরবরাহ চেইন</h2><p class="mb-0 text-muted">দোকান, প্রতিষ্ঠান ও পরিবেশকদের জন্য বড় পরিমাণে পণ্য সংগ্রহ বা সরবরাহের অনুরোধ তৈরি করুন।</p></div><div class="col-lg-4 text-lg-end"><a href="wholesale.php" class="btn btn-success btn-lg">পাইকারি বিভাগে যান →</a></div></div></div></section>
<?php require __DIR__.'/footer.php'; ?>
