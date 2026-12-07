<?php
require_once __DIR__ . '/order_helpers.php';
require_admin();

$pdo = db();
$labels = [];
$salesByDay = [];
$usersByDay = [];
for ($offset = 29; $offset >= 0; $offset--) {
    $day = date('Y-m-d', strtotime('-' . $offset . ' days'));
    $labels[] = $day;
    $salesByDay[$day] = 0.0;
    $usersByDay[$day] = 0;
}

$stmt = $pdo->prepare("SELECT DATE(o.created_at) AS day,COALESCE(SUM(o.subtotal-COALESCE(ocd.discount_amount,0)),0) AS sales FROM orders o LEFT JOIN mp_order_coupon_discounts ocd ON ocd.order_id=o.id WHERE o.status='completed' AND o.created_at>=DATE_SUB(CURDATE(),INTERVAL 29 DAY) GROUP BY DATE(o.created_at)");
$stmt->execute();
foreach ($stmt->fetchAll() as $row) {
    if (isset($salesByDay[$row['day']])) $salesByDay[$row['day']] = (float) $row['sales'];
}
$stmt = $pdo->prepare('SELECT DATE(created_at) AS day,COUNT(*) AS total FROM users WHERE created_at>=DATE_SUB(CURDATE(),INTERVAL 29 DAY) GROUP BY DATE(created_at)');
$stmt->execute();
foreach ($stmt->fetchAll() as $row) {
    if (isset($usersByDay[$row['day']])) $usersByDay[$row['day']] = (int) $row['total'];
}
$stmt = $pdo->prepare("SELECT COALESCE(SUM(o.subtotal-COALESCE(ocd.discount_amount,0)),0) FROM orders o LEFT JOIN mp_order_coupon_discounts ocd ON ocd.order_id=o.id WHERE o.status='completed'");
$stmt->execute();
$completedSales = (float) $stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM orders');
$stmt->execute();
$totalOrders = (int) $stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)');
$stmt->execute();
$newUsers = (int) $stmt->fetchColumn();
$stmt = $pdo->prepare("SELECT p.category,COUNT(DISTINCT oi.order_id) AS orders_count,SUM(oi.quantity) AS units_sold,SUM(oi.unit_price*oi.quantity-(COALESCE(ocd.discount_amount,0)*(oi.unit_price*oi.quantity/NULLIF(o.subtotal,0)))) AS net_sales FROM order_items oi JOIN orders o ON o.id=oi.order_id LEFT JOIN mp_order_coupon_discounts ocd ON ocd.order_id=o.id JOIN mp_products p ON p.id=oi.product_id WHERE o.status='completed' GROUP BY p.category ORDER BY net_sales DESC LIMIT 8");
$stmt->execute();
$topCategories = $stmt->fetchAll();
$stmt = $pdo->prepare('SELECT status,COUNT(*) AS total FROM orders GROUP BY status');
$stmt->execute();
$statusSummary = $stmt->fetchAll();
$statusLabels = mp_order_status_labels();
$pageTitle = 'অ্যাডমিন ড্যাশবোর্ড';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><span class="mp-kicker">প্রশাসনিক নিয়ন্ত্রণ</span><h1 class="mp-heading mb-0">ব্যবসার ড্যাশবোর্ড</h1></div><div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-success" href="admin.php">পণ্য যাচাই</a><a class="btn btn-outline-success" href="admin-orders.php">অর্ডার</a><a class="btn btn-outline-success" href="admin-orders-export.php">CSV রপ্তানি</a></div></div>
 <section class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3"><div class="admin-stat"><div class="muted">সম্পন্ন বিক্রয় (মোট)</div><div class="h3 mb-0">৳<?= number_format($completedSales, 2) ?></div></div></div>
  <div class="col-sm-6 col-xl-3"><div class="admin-stat"><div class="muted">মোট অর্ডার</div><div class="h3 mb-0"><?= number_format($totalOrders) ?></div></div></div>
  <div class="col-sm-6 col-xl-3"><div class="admin-stat"><div class="muted">নতুন ব্যবহারকারী (৩০ দিন)</div><div class="h3 mb-0"><?= number_format($newUsers) ?></div></div></div>
  <div class="col-sm-6 col-xl-3"><div class="admin-stat"><div class="muted">কমিশন</div><div class="h3 mb-0">নির্ধারিত নয়</div><small>কমিশনের হার/ledger কনফিগার করা নেই</small></div></div>
 </section>
 <form class="row g-2 align-items-end mb-4" method="get" action="admin-orders-export.php">
  <div class="col-sm-4 col-lg-3"><label class="form-label" for="exportFrom">অর্ডার শুরু</label><input class="form-control" id="exportFrom" type="date" name="from"></div>
  <div class="col-sm-4 col-lg-3"><label class="form-label" for="exportTo">অর্ডার শেষ</label><input class="form-control" id="exportTo" type="date" name="to"></div>
  <div class="col-sm-4 col-lg-3"><label class="form-label" for="exportStatus">অবস্থা</label><select class="form-select" id="exportStatus" name="status"><option value="">সব অবস্থা</option><?php foreach (mp_order_status_labels() as $status => $label): ?><option value="<?= e($status) ?>"><?= e($label) ?></option><?php endforeach; ?></select></div>
  <div class="col-lg-3"><button class="btn btn-success w-100" type="submit">ফিল্টার করা অর্ডার CSV নিন</button></div>
 </form>
 <div class="row g-4">
  <section class="col-lg-8"><div class="wholesale-panel"><h2 class="h5">দৈনিক বিক্রয় · গত ৩০ দিন</h2><canvas id="salesChart" aria-label="দৈনিক সম্পন্ন বিক্রয়ের চার্ট"></canvas></div></section>
  <section class="col-lg-4"><div class="wholesale-panel"><h2 class="h5">অর্ডারের অবস্থা</h2><canvas id="ordersChart" aria-label="অর্ডারের অবস্থা অনুযায়ী চার্ট"></canvas></div></section>
  <section class="col-lg-6"><div class="wholesale-panel"><h2 class="h5">দৈনিক নতুন ব্যবহারকারী · গত ৩০ দিন</h2><canvas id="usersChart" aria-label="নতুন ব্যবহারকারীর চার্ট"></canvas></div></section>
  <section class="col-lg-6"><div class="wholesale-panel"><h2 class="h5">শীর্ষ ক্যাটাগরি · সম্পন্ন বিক্রয়</h2><?php if (!$topCategories): ?><p class="text-muted">এখনো সম্পন্ন বিক্রয়ের তথ্য নেই।</p><?php else: ?><canvas id="categoriesChart" aria-label="শীর্ষ ক্যাটাগরির চার্ট"></canvas><?php endif; ?></div></section>
  <section class="col-12"><div class="wholesale-panel"><h2 class="h5">কমিশন প্রতিবেদন</h2><p class="mb-0">কমিশনের হার দেওয়া হয়নি; এখানে অনুমানভিত্তিক কমিশন দেখানো হচ্ছে না। সঠিক কমিশন প্রতিবেদনের জন্য ব্যবসার অনুমোদিত হার বা কমিশন-লেজার নির্ধারণ করুন।</p></div></section>
 </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" integrity="sha384-vsrfeLOOY6KuIYKDlmVH5UiBmgIdB1oEf7p01YgWHuqmOHfZr374+odEv96n9tNC" crossorigin="anonymous"></script>
<script nonce="<?= e(CSP_NONCE) ?>">
const chartLabels = <?= json_encode($labels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const salesData = <?= json_encode(array_values($salesByDay), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const ordersData = <?= json_encode($statusSummary, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const usersData = <?= json_encode(array_values($usersByDay), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const categoryData = <?= json_encode($topCategories, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const statusLabels = <?= json_encode($statusLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
new Chart(document.getElementById('salesChart'), {type: 'line', data: {labels: chartLabels, datasets: [{label: 'বিক্রয় (৳)', data: salesData, borderColor: '#16834b', backgroundColor: 'rgba(22,131,75,.12)', fill: true, tension: .25}]}, options: {responsive: true, interaction: {intersect: false, mode: 'index'}}});
new Chart(document.getElementById('ordersChart'), {type: 'doughnut', data: {labels: ordersData.map(row => statusLabels[row.status] || row.status), datasets: [{data: ordersData.map(row => Number(row.total)), backgroundColor: ['#f0ad4e','#198754','#20c997','#0d6efd','#6f42c1','#6c757d','#dc3545','#fd7e14']}]}, options: {responsive: true}});
new Chart(document.getElementById('usersChart'), {type: 'bar', data: {labels: chartLabels, datasets: [{label: 'নতুন অ্যাকাউন্ট', data: usersData, backgroundColor: '#4389d1'}]}, options: {responsive: true}});
if (document.getElementById('categoriesChart')) new Chart(document.getElementById('categoriesChart'), {type: 'bar', data: {labels: categoryData.map(row => row.category), datasets: [{label: 'নিট বিক্রয় (৳)', data: categoryData.map(row => Number(row.net_sales)), backgroundColor: '#20a47a'}]}, options: {indexAxis: 'y', responsive: true}});
</script>
<?php require __DIR__ . '/footer.php'; ?>
