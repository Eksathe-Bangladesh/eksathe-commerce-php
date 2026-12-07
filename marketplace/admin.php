<?php
require_once __DIR__ . '/helpers.php';
require_admin();

$pdo = db();
$pageSize = 20;
$productPageValue = filter_var($_GET['product_page'] ?? '1', FILTER_VALIDATE_INT);
$requestPageValue = filter_var($_GET['request_page'] ?? '1', FILTER_VALIDATE_INT);
$productPage = max(1, $productPageValue === false ? 1 : $productPageValue);
$requestPage = max(1, $requestPageValue === false ? 1 : $requestPageValue);
$productStatuses = ['approved', 'rejected'];
$requestStatuses = ['new', 'reviewing', 'matched', 'completed', 'cancelled'];
$statusLabels = [
    'pending' => 'যাচাইাধীন',
    'approved' => 'প্রকাশিত',
    'rejected' => 'বাতিল',
    'new' => 'নতুন',
    'reviewing' => 'যাচাই চলছে',
    'matched' => 'ক্রেতা-বিক্রেতা যুক্ত',
    'completed' => 'সম্পন্ন',
    'cancelled' => 'বাতিল',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_verify();
    $action = $_POST['action'] ?? '';
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $status = $_POST['status'] ?? '';

    if ($id && $action === 'product_status' && in_array($status, $productStatuses, true)) {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT status FROM mp_products WHERE id=? FOR UPDATE');
            $stmt->execute([$id]);
            $previousStatus = $stmt->fetchColumn();
            if ($previousStatus !== 'pending') {
                throw new DomainException('শুধু যাচাইাধীন বিজ্ঞাপনের অবস্থা বদলানো যাবে।');
            }
            $stmt = $pdo->prepare("UPDATE mp_products SET status=?,reviewed_by=?,reviewed_at=NOW() WHERE id=? AND status='pending'");
            $stmt->execute([$status, current_user()['id'], $id]);
            $stmt = $pdo->prepare('INSERT INTO audit_logs (actor_user_id,action,entity_type,entity_id,details) VALUES (?,?,?,?,?)');
            $stmt->execute([current_user()['id'], 'product_status_changed', 'mp_products', $id, $previousStatus . ' → ' . $status]);
            $pdo->commit();
            flash('success', 'পণ্যের বিজ্ঞাপনের অবস্থা হালনাগাদ হয়েছে।');
        } catch (DomainException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', $exception->getMessage());
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    } elseif ($id && $action === 'wholesale_status' && in_array($status, $requestStatuses, true)) {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT status FROM mp_wholesale_requests WHERE id=? FOR UPDATE');
            $stmt->execute([$id]);
            $previousStatus = $stmt->fetchColumn();
            if (!is_string($previousStatus)) {
                throw new DomainException('পাইকারি অনুরোধটি পাওয়া যায়নি।');
            }
            $stmt = $pdo->prepare('UPDATE mp_wholesale_requests SET status=? WHERE id=?');
            $stmt->execute([$status, $id]);
            $stmt = $pdo->prepare('INSERT INTO audit_logs (actor_user_id,action,entity_type,entity_id,details) VALUES (?,?,?,?,?)');
            $stmt->execute([current_user()['id'], 'wholesale_status_changed', 'mp_wholesale_requests', $id, $previousStatus . ' → ' . $status]);
            $pdo->commit();
            flash('success', 'পাইকারি অনুরোধের অবস্থা হালনাগাদ হয়েছে।');
        } catch (DomainException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', $exception->getMessage());
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }

    redirect('admin.php');
}

$stmt = $pdo->prepare('SELECT COUNT(*) FROM mp_products');
$stmt->execute();
$totalProducts = (int) $stmt->fetchColumn();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM mp_products WHERE status='pending'");
$stmt->execute();
$pendingProducts = (int) $stmt->fetchColumn();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM mp_wholesale_requests WHERE status IN ('new','reviewing')");
$stmt->execute();
$openRequests = (int) $stmt->fetchColumn();
$productPageCount = max(1, (int) ceil($totalProducts / $pageSize));
$productPage = min($productPage, $productPageCount);
$stmt = $pdo->prepare('SELECT COUNT(*) FROM mp_wholesale_requests');
$stmt->execute();
$requestCount = (int) $stmt->fetchColumn();
$requestPageCount = max(1, (int) ceil($requestCount / $pageSize));
$requestPage = min($requestPage, $requestPageCount);
$productOffset = ($productPage - 1) * $pageSize;
$stmt = $pdo->prepare("SELECT p.*,u.full_name AS seller FROM mp_products p JOIN users u ON u.id=p.seller_id ORDER BY FIELD(p.status,'pending','approved','rejected'),p.created_at DESC LIMIT ? OFFSET ?");
$stmt->bindValue(1, $pageSize, PDO::PARAM_INT);
$stmt->bindValue(2, $productOffset, PDO::PARAM_INT);
$stmt->execute();
$productRows = $stmt->fetchAll();
$requestOffset = ($requestPage - 1) * $pageSize;
$stmt = $pdo->prepare("SELECT w.*,u.full_name FROM mp_wholesale_requests w JOIN users u ON u.id=w.user_id ORDER BY w.created_at DESC LIMIT ? OFFSET ?");
$stmt->bindValue(1, $pageSize, PDO::PARAM_INT);
$stmt->bindValue(2, $requestOffset, PDO::PARAM_INT);
$stmt->execute();
$requestRows = $stmt->fetchAll();
$pageTitle = 'মার্কেটপ্লেস প্রশাসন';
$success = flash('success');
$error = flash('error');
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div><span class="mp-kicker">প্রশাসনিক নিয়ন্ত্রণ</span><h1 class="mp-heading mb-0">মার্কেটপ্লেস ব্যবস্থাপনা</h1></div>
  <div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-success" href="admin-dashboard.php">ড্যাশবোর্ড</a><a class="btn btn-outline-success" href="admin-users.php">ব্যবহারকারী</a><a class="btn btn-outline-success" href="admin-categories.php">ক্যাটাগরি</a><a class="btn btn-outline-success" href="admin-coupons.php">Coupon</a><a class="btn btn-outline-success" href="admin-orders-export.php">অর্ডার CSV</a><a class="btn btn-outline-success" href="wholesale.php">পাইকারি পাতা দেখুন</a><form method="post" action="../logout.php" class="m-0"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><button class="btn btn-sm btn-outline-danger" type="submit">🚪 লগআউট</button></form></div>
 </div>
 <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
 <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>

 <section class="row g-3 mb-5" aria-label="প্রশাসনিক সারাংশ">
  <div class="col-md-4"><div class="admin-stat"><div class="muted">মোট পণ্যের বিজ্ঞাপন</div><div class="h2 mb-0"><?= number_format($totalProducts) ?></div></div></div>
  <div class="col-md-4"><div class="admin-stat"><div class="muted">যাচাই অপেক্ষমাণ</div><div class="h2 mb-0"><?= number_format($pendingProducts) ?></div></div></div>
  <div class="col-md-4"><div class="admin-stat"><div class="muted">চলমান পাইকারি অনুরোধ</div><div class="h2 mb-0"><?= number_format($openRequests) ?></div></div></div>
 </section>

 <section>
  <h2 class="h4 mb-3">পণ্যের বিজ্ঞাপন যাচাই</h2>
  <div class="table-responsive admin-table">
   <table class="table align-middle mb-0">
    <thead><tr><th>পণ্য</th><th>বিক্রেতা</th><th>মূল্য</th><th>অবস্থা</th><th>পদক্ষেপ</th></tr></thead>
    <tbody>
     <?php foreach ($productRows as $product): ?>
      <tr>
       <td><?= e($product['title']) ?><div class="small text-muted"><?= e($product['category']) ?></div></td>
       <td><?= e($product['seller']) ?></td>
       <td>৳<?= number_format((float) $product['price'], 2) ?></td>
       <td><?= e($statusLabels[$product['status']] ?? 'অজানা') ?></td>
       <td>
        <?php if ($product['status'] === 'pending'): ?>
         <form method="post" class="d-flex flex-wrap gap-2">
          <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
          <input type="hidden" name="id" value="<?= (int) $product['id'] ?>">
          <input type="hidden" name="action" value="product_status">
          <button class="btn btn-sm btn-success" name="status" value="approved" type="submit">অনুমোদন</button>
          <button class="btn btn-sm btn-outline-danger" name="status" value="rejected" type="submit">বাতিল</button>
         </form>
        <?php endif; ?>
       </td>
      </tr>
     <?php endforeach; ?>
     <?php if (!$productRows): ?><tr><td colspan="5" class="text-center text-muted py-4">এখনো কোনো পণ্যের বিজ্ঞাপন নেই।</td></tr><?php endif; ?>
    </tbody>
   </table>
  </div>
  <?php if ($productPageCount > 1): ?><nav class="mt-3" aria-label="পণ্য যাচাইয়ের পৃষ্ঠা"><ul class="pagination flex-wrap"><?php if ($productPage > 1): ?><li class="page-item"><a class="page-link" href="?product_page=<?= $productPage - 1 ?>&request_page=<?= $requestPage ?>">আগের</a></li><?php endif; ?><?php for ($pageNumber = max(1, $productPage - 2); $pageNumber <= min($productPageCount, $productPage + 2); $pageNumber++): ?><li class="page-item <?= $pageNumber === $productPage ? 'active' : '' ?>"><a class="page-link" href="?product_page=<?= $pageNumber ?>&request_page=<?= $requestPage ?>"><?= $pageNumber ?></a></li><?php endfor; ?><?php if ($productPage < $productPageCount): ?><li class="page-item"><a class="page-link" href="?product_page=<?= $productPage + 1 ?>&request_page=<?= $requestPage ?>">পরের</a></li><?php endif; ?></ul></nav><?php endif; ?>
 </section>

 <section class="mt-5">
  <div class="d-flex justify-content-between align-items-end gap-3 mb-3"><div><span class="mp-kicker">ক্রেতা ও সরবরাহকারী</span><h2 class="h4 mb-0">পাইকারি অনুরোধ</h2></div><span class="small text-muted">মোট <?= number_format($requestCount) ?>টি</span></div>
  <div class="table-responsive admin-table">
   <table class="table align-middle mb-0">
    <thead><tr><th>ধরন ও পণ্য</th><th>ব্যবহারকারী</th><th>পরিমাণ</th><th>এলাকা</th><th>যোগাযোগ</th><th>বিস্তারিত</th><th>অবস্থা</th><th>হালনাগাদ</th></tr></thead>
    <tbody>
     <?php foreach ($requestRows as $request): ?>
      <tr>
       <td><span class="badge <?= $request['request_type'] === 'buy' ? 'text-bg-primary' : 'text-bg-success' ?>"><?= $request['request_type'] === 'buy' ? 'ক্রয়' : 'সরবরাহ' ?></span><div class="fw-semibold mt-1"><?= e($request['product_name']) ?></div></td>
       <td><?= e($request['full_name']) ?></td>
       <td><?= e($request['quantity'] . ' ' . $request['unit']) ?><?php if ($request['target_price'] !== null): ?><div class="small text-muted">৳<?= number_format((float) $request['target_price'], 2) ?> প্রতি একক</div><?php endif; ?></td>
       <td><?= e($request['location'] . ' → ' . $request['delivery_location']) ?></td>
       <td><?= e($request['phone']) ?></td>
       <td><details><summary>দেখুন</summary><div class="small mt-2"><?= nl2br(e($request['details'])) ?></div></details></td>
       <td><?= e($statusLabels[$request['status']] ?? 'অজানা') ?></td>
       <td>
        <form method="post" class="d-flex gap-2">
         <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
         <input type="hidden" name="id" value="<?= (int) $request['id'] ?>">
         <input type="hidden" name="action" value="wholesale_status">
         <label class="visually-hidden" for="requestStatus<?= (int) $request['id'] ?>">অনুরোধের অবস্থা</label>
         <select class="form-select form-select-sm" id="requestStatus<?= (int) $request['id'] ?>" name="status">
          <?php foreach ($requestStatuses as $requestStatus): ?><option value="<?= e($requestStatus) ?>" <?= $request['status'] === $requestStatus ? 'selected' : '' ?>><?= e($statusLabels[$requestStatus]) ?></option><?php endforeach; ?>
         </select>
         <button class="btn btn-sm btn-outline-success text-nowrap" type="submit">সংরক্ষণ</button>
        </form>
       </td>
      </tr>
     <?php endforeach; ?>
     <?php if (!$requestRows): ?><tr><td colspan="8" class="text-center text-muted py-4">এখনো কোনো পাইকারি অনুরোধ নেই।</td></tr><?php endif; ?>
    </tbody>
   </table>
  </div>
  <?php if ($requestPageCount > 1): ?><nav class="mt-3" aria-label="পাইকারি অনুরোধের পৃষ্ঠা"><ul class="pagination flex-wrap"><?php if ($requestPage > 1): ?><li class="page-item"><a class="page-link" href="?product_page=<?= $productPage ?>&request_page=<?= $requestPage - 1 ?>">আগের</a></li><?php endif; ?><?php for ($pageNumber = max(1, $requestPage - 2); $pageNumber <= min($requestPageCount, $requestPage + 2); $pageNumber++): ?><li class="page-item <?= $pageNumber === $requestPage ? 'active' : '' ?>"><a class="page-link" href="?product_page=<?= $productPage ?>&request_page=<?= $pageNumber ?>"><?= $pageNumber ?></a></li><?php endfor; ?><?php if ($requestPage < $requestPageCount): ?><li class="page-item"><a class="page-link" href="?product_page=<?= $productPage ?>&request_page=<?= $requestPage + 1 ?>">পরের</a></li><?php endif; ?></ul></nav><?php endif; ?>
 </section>
</div>
<?php require __DIR__ . '/footer.php'; ?>
