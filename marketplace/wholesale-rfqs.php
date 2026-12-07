<?php
require_once __DIR__ . '/wholesale_helpers.php';
$user = current_user();
$errors = [];
$success = flash('success');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_require_seller();
    mp_verify();
    $action = $_POST['action'] ?? '';
    $rfqIdValue = $_POST['rfq_id'] ?? '';
    $rfqId = is_string($rfqIdValue) ? filter_var($rfqIdValue, FILTER_VALIDATE_INT) : false;
    if ($action === 'cancel' && $rfqId && $rfqId > 0) {
        $stmt = db()->prepare("UPDATE mp_wholesale_rfqs SET status='cancelled' WHERE id=? AND buyer_id=? AND status='open'");
        $stmt->execute([$rfqId, $user['id']]);
        if ($stmt->rowCount() === 1) {
            flash('success', 'RFQ বন্ধ করা হয়েছে।');
            redirect('wholesale-rfqs.php');
        }
        $errors[] = 'শুধু নিজের খোলা RFQ বন্ধ করা যাবে।';
    } elseif ($action === 'create') {
        $form = [];
        $fields = ['product_name', 'details', 'quantity', 'unit', 'target_unit_price', 'recipient_name', 'recipient_phone', 'delivery_address', 'delivery_district', 'delivery_postal_code'];
        foreach ($fields as $field) {
            $value = $_POST[$field] ?? '';
            $form[$field] = is_string($value) ? trim($value) : '';
        }
        $quantity = filter_var($form['quantity'], FILTER_VALIDATE_INT);
        $targetPrice = $form['target_unit_price'] === '' ? null : filter_var($form['target_unit_price'], FILTER_VALIDATE_FLOAT);
        if (mb_strlen($form['product_name']) < 2 || mb_strlen($form['product_name']) > 180) $errors[] = 'পণ্যের নাম ২–১৮০ অক্ষরের মধ্যে লিখুন।';
        if (mb_strlen($form['details']) < 10 || mb_strlen($form['details']) > 5000) $errors[] = 'বিস্তারিত বিবরণ ১০–৫০০০ অক্ষরের মধ্যে লিখুন।';
        if ($quantity === false || $quantity < 1 || $quantity > 1000000000) $errors[] = 'সঠিক অর্ডার পরিমাণ লিখুন।';
        if ($form['unit'] === '' || mb_strlen($form['unit']) > 40) $errors[] = 'পণ্যের একক ১–৪০ অক্ষরের মধ্যে লিখুন।';
        if ($targetPrice !== null && ($targetPrice === false || $targetPrice <= 0 || $targetPrice > 9999999999.99)) $errors[] = 'শূন্যের বেশি সঠিক সম্ভাব্য একক মূল্য লিখুন।';
        if (mb_strlen($form['recipient_name']) < 2 || mb_strlen($form['recipient_name']) > 150) $errors[] = 'প্রাপকের নাম ২–১৫০ অক্ষরের মধ্যে লিখুন।';
        if (!mp_valid_phone($form['recipient_phone'])) $errors[] = 'বাংলাদেশের সঠিক যোগাযোগ নম্বর লিখুন।';
        if ($form['delivery_address'] === '' || mb_strlen($form['delivery_address']) > 255) $errors[] = 'বিস্তারিত ডেলিভারি ঠিকানা লিখুন (সর্বোচ্চ ২৫৫ অক্ষর)।';
        if ($form['delivery_district'] === '' || mb_strlen($form['delivery_district']) > 120) $errors[] = 'ডেলিভারির জেলা/এলাকা লিখুন।';
        if (mb_strlen($form['delivery_postal_code']) > 20) $errors[] = 'পোস্ট কোড ২০ অক্ষরের মধ্যে লিখুন।';

        if (!$errors) {
            $stmt = db()->prepare("INSERT INTO mp_wholesale_rfqs (buyer_id,product_name,details,quantity,unit,target_unit_price,recipient_name,recipient_phone,delivery_address,delivery_district,delivery_postal_code,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,'open')");
            $stmt->execute([$user['id'], $form['product_name'], $form['details'], $quantity, $form['unit'], $targetPrice, $form['recipient_name'], $form['recipient_phone'], $form['delivery_address'], $form['delivery_district'], $form['delivery_postal_code'] ?: null]);
            flash('success', 'আপনার RFQ প্রকাশিত হয়েছে। সরবরাহকারীরা এখন দরপত্র দিতে পারবেন।');
            redirect('wholesale-rfqs.php');
        }
    } else {
        $errors[] = 'অনুরোধটি সঠিক নয়।';
    }
}

$openCountStmt = db()->prepare("SELECT COUNT(*) FROM mp_wholesale_rfqs WHERE status='open'");
$openCountStmt->execute();
$openPagination = mp_page_state((int) $openCountStmt->fetchColumn(), 20, 'rfq_page');
$stmt = db()->prepare("SELECT r.id,r.product_name,r.details,r.quantity,r.unit,r.target_unit_price,r.delivery_district,r.created_at,u.full_name AS buyer_name,(SELECT COUNT(*) FROM mp_wholesale_quotes q WHERE q.rfq_id=r.id AND q.status='pending') AS quote_count FROM mp_wholesale_rfqs r JOIN users u ON u.id=r.buyer_id WHERE r.status='open' ORDER BY r.created_at DESC LIMIT ? OFFSET ?");
$stmt->bindValue(1, $openPagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(2, $openPagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$openRfqs = $stmt->fetchAll();
$myRfqs = [];
$myRfqPagination = mp_page_state(0, 20, 'my_rfq_page');
if ($user) {
    $myRfqCountStmt = db()->prepare('SELECT COUNT(*) FROM mp_wholesale_rfqs WHERE buyer_id=?');
    $myRfqCountStmt->execute([(int) $user['id']]);
    $myRfqPagination = mp_page_state((int) $myRfqCountStmt->fetchColumn(), 20, 'my_rfq_page');
    $stmt = db()->prepare('SELECT r.id,r.product_name,r.quantity,r.unit,r.status,r.created_at,(SELECT COUNT(*) FROM mp_wholesale_quotes q WHERE q.rfq_id=r.id AND q.status=\'pending\') AS quote_count FROM mp_wholesale_rfqs r WHERE r.buyer_id=? ORDER BY r.created_at DESC LIMIT ? OFFSET ?');
    $stmt->bindValue(1, (int) $user['id'], PDO::PARAM_INT);
    $stmt->bindValue(2, $myRfqPagination['per_page'], PDO::PARAM_INT);
    $stmt->bindValue(3, $myRfqPagination['offset'], PDO::PARAM_INT);
    $stmt->execute();
    $myRfqs = $stmt->fetchAll();
}

$pageTitle = 'পাইকারি RFQ ও দরপত্র';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4"><div><span class="mp-kicker">ব্যবসায়িক ক্রয়</span><h1 class="mp-heading mb-0">RFQ ও সরবরাহকারীর দরপত্র</h1></div><a class="btn btn-outline-success" href="wholesale.php">আগের পাইকারি পাতা</a></div>
 <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <div class="row g-4">
  <section class="col-lg-7">
   <div class="wholesale-panel">
    <h2 class="h4">খোলা RFQ</h2>
    <?php if (!$openRfqs): ?><div class="wholesale-empty"><span>📋</span><p>এখনো কোনো খোলা RFQ নেই।</p></div><?php endif; ?>
    <?php foreach ($openRfqs as $rfq): ?>
     <article class="wholesale-request-item">
      <div class="d-flex justify-content-between gap-3"><div><h3><?= e($rfq['product_name']) ?></h3><p><?= (int) $rfq['quantity'] ?> <?= e($rfq['unit']) ?> · <?= e($rfq['delivery_district']) ?></p></div><span class="wholesale-count"><?= (int) $rfq['quote_count'] ?></span></div>
      <p class="small"><?= e(mb_substr($rfq['details'], 0, 180)) ?><?= mb_strlen($rfq['details']) > 180 ? '…' : '' ?></p>
      <p class="small text-muted mb-2">ক্রেতা: <?= e($rfq['buyer_name']) ?> · <?= e(date('d/m/Y', strtotime($rfq['created_at']))) ?><?php if ($rfq['target_unit_price'] !== null): ?> · লক্ষ্য মূল্য ৳<?= number_format((float) $rfq['target_unit_price'], 2) ?>/<?= e($rfq['unit']) ?><?php endif; ?></p>
      <a class="btn btn-sm btn-outline-success" href="wholesale-rfq.php?id=<?= (int) $rfq['id'] ?>">বিবরণ ও দরপত্র</a>
     </article>
    <?php endforeach; ?>
    <?= mp_pagination_markup($openPagination['page'], $openPagination['page_count'], 'rfq_page') ?>
   </div>
  </section>
  <aside class="col-lg-5">
   <div class="wholesale-panel">
    <h2 class="h4">নতুন RFQ তৈরি</h2>
    <?php if (!$user): ?>
     <p>RFQ জমা দিতে লগইন করুন।</p><a class="btn btn-success" href="../login.php">লগইন</a>
    <?php elseif (($user['status'] ?? '') !== 'active'): ?>
     <p>RFQ তৈরি করতে সক্রিয় অ্যাকাউন্ট প্রয়োজন।</p>
    <?php else: ?>
     <form method="post" class="row g-3">
      <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="action" value="create">
      <div class="col-12"><label class="form-label" for="rfqProduct">পণ্য/উপকরণ *</label><input class="form-control" id="rfqProduct" name="product_name" maxlength="180" required value="<?= e(is_string($_POST['product_name'] ?? null) ? $_POST['product_name'] : '') ?>"></div>
      <div class="col-md-6"><label class="form-label" for="rfqQuantity">পরিমাণ *</label><input class="form-control" id="rfqQuantity" type="number" name="quantity" min="1" required value="<?= e(is_string($_POST['quantity'] ?? null) ? $_POST['quantity'] : '') ?>"></div>
      <div class="col-md-6"><label class="form-label" for="rfqUnit">একক *</label><input class="form-control" id="rfqUnit" name="unit" maxlength="40" required value="<?= e(is_string($_POST['unit'] ?? null) ? $_POST['unit'] : '') ?>" placeholder="যেমন: পিস"></div>
      <div class="col-md-6"><label class="form-label" for="rfqTargetPrice">লক্ষ্য একক মূল্য (৳)</label><input class="form-control" id="rfqTargetPrice" type="number" name="target_unit_price" min="0" step="0.01" value="<?= e(is_string($_POST['target_unit_price'] ?? null) ? $_POST['target_unit_price'] : '') ?>"></div>
      <div class="col-12"><label class="form-label" for="rfqDetails">পণ্যের specification/শর্ত *</label><textarea class="form-control" id="rfqDetails" name="details" minlength="10" maxlength="5000" rows="3" required><?= e(is_string($_POST['details'] ?? null) ? $_POST['details'] : '') ?></textarea></div>
      <div class="col-md-6"><label class="form-label" for="rfqRecipient">প্রাপকের নাম *</label><input class="form-control" id="rfqRecipient" name="recipient_name" maxlength="150" required value="<?= e(is_string($_POST['recipient_name'] ?? null) ? $_POST['recipient_name'] : $user['full_name']) ?>"></div>
      <div class="col-md-6"><label class="form-label" for="rfqPhone">মোবাইল *</label><input class="form-control" id="rfqPhone" name="recipient_phone" maxlength="14" pattern="(\+?88)?01[3-9][0-9]{8}" required value="<?= e(is_string($_POST['recipient_phone'] ?? null) ? $_POST['recipient_phone'] : $user['phone']) ?>"></div>
      <div class="col-12"><label class="form-label" for="rfqAddress">ডেলিভারি ঠিকানা *</label><textarea class="form-control" id="rfqAddress" name="delivery_address" maxlength="255" rows="2" required><?= e(is_string($_POST['delivery_address'] ?? null) ? $_POST['delivery_address'] : '') ?></textarea></div>
      <div class="col-md-8"><label class="form-label" for="rfqDistrict">জেলা/এলাকা *</label><input class="form-control" id="rfqDistrict" name="delivery_district" maxlength="120" required value="<?= e(is_string($_POST['delivery_district'] ?? null) ? $_POST['delivery_district'] : '') ?>"></div>
      <div class="col-md-4"><label class="form-label" for="rfqPostal">পোস্ট কোড</label><input class="form-control" id="rfqPostal" name="delivery_postal_code" maxlength="20" value="<?= e(is_string($_POST['delivery_postal_code'] ?? null) ? $_POST['delivery_postal_code'] : '') ?>"></div>
      <div class="col-12"><button class="btn btn-success" type="submit">RFQ প্রকাশ করুন</button></div>
     </form>
    <?php endif; ?>
   </div>
  </aside>
 </div>
 <?php if ($user): ?>
  <section class="wholesale-panel mt-4">
   <h2 class="h4">আমার RFQ</h2>
   <?php if (!$myRfqs): ?><p>আপনি এখনো কোনো RFQ জমা দেননি।</p><?php else: ?>
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>পণ্য</th><th>পরিমাণ</th><th>দরপত্র</th><th>অবস্থা</th><th>তারিখ</th><th></th></tr></thead><tbody>
     <?php foreach ($myRfqs as $rfq): ?><tr><td><?= e($rfq['product_name']) ?></td><td><?= (int) $rfq['quantity'] ?> <?= e($rfq['unit']) ?></td><td><?= (int) $rfq['quote_count'] ?></td><td><?= e(['open' => 'দরপত্র অপেক্ষমাণ', 'accepted' => 'অর্ডার তৈরি', 'cancelled' => 'বন্ধ'][$rfq['status']] ?? $rfq['status']) ?></td><td><?= e(date('d/m/Y', strtotime($rfq['created_at']))) ?></td><td><a class="btn btn-sm btn-outline-success" href="wholesale-rfq.php?id=<?= (int) $rfq['id'] ?>">দেখুন/তুলনা</a><?php if ($rfq['status'] === 'open'): ?><form method="post" class="d-inline"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="action" value="cancel"><input type="hidden" name="rfq_id" value="<?= (int) $rfq['id'] ?>"><button class="btn btn-sm btn-outline-danger" type="submit">বন্ধ</button></form><?php endif; ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?= mp_pagination_markup($myRfqPagination['page'], $myRfqPagination['page_count'], 'my_rfq_page') ?>
   <?php endif; ?>
  </section>
 <?php endif; ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
