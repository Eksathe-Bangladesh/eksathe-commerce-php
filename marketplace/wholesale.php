<?php
require_once __DIR__ . '/helpers.php';

$user = current_user();
$errors = [];
$units = ['টি', 'কেজি', 'গ্রাম', 'লিটার', 'কার্টন', 'প্যাকেট', 'বস্তা', 'টন', 'ডজন', 'সেট', 'অন্যান্য'];
$statusLabels = [
    'new' => 'নতুন',
    'reviewing' => 'যাচাই চলছে',
    'matched' => 'ক্রেতা-বিক্রেতা যুক্ত',
    'completed' => 'সম্পন্ন',
    'cancelled' => 'বাতিল',
];
$statusClasses = [
    'new' => 'text-bg-primary',
    'reviewing' => 'text-bg-warning',
    'matched' => 'text-bg-info',
    'completed' => 'text-bg-success',
    'cancelled' => 'text-bg-secondary',
];
$form = [
    'request_type' => 'buy',
    'product_name' => '',
    'quantity' => '',
    'unit' => 'টি',
    'target_price' => '',
    'location' => '',
    'delivery_location' => '',
    'phone' => $user['phone'] ?? '',
    'company_name' => '',
    'needed_by' => '',
    'details' => '',
    'is_public' => '0',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_require_seller();
    mp_verify();
    if (($_POST['action'] ?? '') === 'visibility') {
        $requestId = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);
        $visibility = $_POST['is_public'] ?? '';
        if ($requestId && in_array($visibility, ['0', '1'], true)) {
            $stmt = db()->prepare('UPDATE mp_wholesale_requests SET is_public=? WHERE id=? AND user_id=?');
            $stmt->execute([(int) $visibility, $requestId, $user['id']]);
            flash('success', $visibility === '1' ? 'অনুরোধটি প্রকাশিত হয়েছে।' : 'অনুরোধটি ব্যক্তিগত করা হয়েছে।');
        }
        redirect('wholesale.php');
    }
    foreach ($form as $key => $default) {
        if (isset($_POST[$key]) && is_string($_POST[$key])) {
            $form[$key] = trim($_POST[$key]);
        }
    }

    $budget = $form['target_price'] === '' ? null : filter_var($form['target_price'], FILTER_VALIDATE_FLOAT);
    if (!in_array($form['request_type'], ['buy', 'supply'], true)) $errors[] = 'অনুরোধের ধরন নির্বাচন করুন।';
    if (mb_strlen($form['product_name']) < 2 || mb_strlen($form['product_name']) > 180) $errors[] = 'পণ্যের নাম ২ থেকে ১৮০ অক্ষরের মধ্যে লিখুন।';
    if ($form['quantity'] === '' || mb_strlen($form['quantity']) > 100) $errors[] = 'পরিমাণ লিখুন (সর্বোচ্চ ১০০ অক্ষর)।';
    if (!in_array($form['unit'], $units, true)) $errors[] = 'তালিকা থেকে সঠিক একক বেছে নিন।';
    if ($budget !== null && ($budget === false || $budget <= 0 || $budget > 9999999999.99)) $errors[] = 'প্রতি এককের সম্ভাব্য মূল্য শূন্যের বেশি লিখুন।';
    if ($form['location'] === '' || mb_strlen($form['location']) > 120) $errors[] = 'আপনার এলাকা ১২০ অক্ষরের মধ্যে লিখুন।';
    if ($form['delivery_location'] === '' || mb_strlen($form['delivery_location']) > 120) $errors[] = 'পণ্য নেওয়া বা পৌঁছানোর এলাকা ১২০ অক্ষরের মধ্যে লিখুন।';
    if (!mp_valid_phone($form['phone'])) $errors[] = 'বাংলাদেশের সঠিক যোগাযোগ নম্বর লিখুন।';
    if (mb_strlen($form['company_name']) > 150) $errors[] = 'প্রতিষ্ঠানের নাম ১৫০ অক্ষরের মধ্যে লিখুন।';
    if (mb_strlen($form['details']) < 10 || mb_strlen($form['details']) > 5000) $errors[] = 'বিস্তারিত ১০ থেকে ৫০০০ অক্ষরের মধ্যে লিখুন।';
    if (!in_array($form['is_public'], ['0', '1'], true)) $errors[] = 'প্রকাশনার পছন্দটি সঠিক নয়।';

    $neededBy = null;
    if ($form['needed_by'] !== '') {
        $neededBy = DateTimeImmutable::createFromFormat('!Y-m-d', $form['needed_by']);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (!$neededBy || ($dateErrors && ($dateErrors['warning_count'] || $dateErrors['error_count'])) || $neededBy <= new DateTimeImmutable('today')) {
            $errors[] = 'প্রয়োজনের তারিখ আগামীকালের বা তার পরের হতে হবে।';
        }
    }

    if (!$errors) {
        $details = $form['details'];
        if ($form['company_name'] !== '') $details .= "\n\nপ্রতিষ্ঠান: " . $form['company_name'];
        if ($neededBy) $details .= "\nপ্রয়োজনের তারিখ: " . $neededBy->format('d/m/Y');

        $stmt = db()->prepare('INSERT INTO mp_wholesale_requests (user_id,request_type,product_name,quantity,unit,target_price,location,delivery_location,phone,details,is_public) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([
            $user['id'],
            $form['request_type'],
            $form['product_name'],
            $form['quantity'],
            $form['unit'],
            $budget,
            $form['location'],
            $form['delivery_location'],
            $form['phone'],
            $details,
            (int) $form['is_public'],
        ]);
        flash('success', 'আপনার পাইকারি অনুরোধ জমা হয়েছে।');
        redirect('wholesale.php');
    }
}

$pdo = db();
$requestPageValue = filter_var($_GET['request_page'] ?? '1', FILTER_VALIDATE_INT);
$requestPage = max(1, $requestPageValue === false ? 1 : $requestPageValue);
$requestPageSize = 10;
$stmt = $pdo->prepare("SELECT COUNT(*) FROM mp_wholesale_requests WHERE is_public=1 AND status IN ('new','reviewing')");
$stmt->execute();
$openRequests = (int) $stmt->fetchColumn();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM mp_wholesale_requests WHERE is_public=1 AND status IN ('new','reviewing') AND request_type='buy'");
$stmt->execute();
$buyRequests = (int) $stmt->fetchColumn();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM mp_wholesale_requests WHERE is_public=1 AND status IN ('new','reviewing') AND request_type='supply'");
$stmt->execute();
$supplyRequests = (int) $stmt->fetchColumn();
$requestPageCount = max(1, (int) ceil($openRequests / $requestPageSize));
$requestPage = min($requestPage, $requestPageCount);
$requestOffset = ($requestPage - 1) * $requestPageSize;
$stmt = $pdo->prepare("SELECT id,request_type,product_name,quantity,unit,target_price,location,delivery_location,status,created_at FROM mp_wholesale_requests WHERE is_public=1 AND status IN ('new','reviewing') ORDER BY created_at DESC LIMIT ? OFFSET ?");
$stmt->bindValue(1, $requestPageSize, PDO::PARAM_INT);
$stmt->bindValue(2, $requestOffset, PDO::PARAM_INT);
$stmt->execute();
$publicRequests = $stmt->fetchAll();
$userRequests = [];
$userRequestPagination = mp_page_state(0, 10, 'my_request_page');
if ($user) {
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM mp_wholesale_requests WHERE user_id=?');
    $countStmt->execute([(int) $user['id']]);
    $userRequestPagination = mp_page_state((int) $countStmt->fetchColumn(), 10, 'my_request_page');
    $stmt = $pdo->prepare('SELECT id,request_type,product_name,quantity,unit,target_price,location,delivery_location,phone,details,status,created_at,is_public FROM mp_wholesale_requests WHERE user_id=? ORDER BY created_at DESC LIMIT ? OFFSET ?');
    $stmt->bindValue(1, (int) $user['id'], PDO::PARAM_INT);
    $stmt->bindValue(2, $userRequestPagination['per_page'], PDO::PARAM_INT);
    $stmt->bindValue(3, $userRequestPagination['offset'], PDO::PARAM_INT);
    $stmt->execute();
    $userRequests = $stmt->fetchAll();
}

$pageTitle = 'পাইকারি ও সরবরাহ চেইন';
$success = flash('success');
require __DIR__ . '/header.php';
?>
<section class="wholesale-hero">
 <div class="container py-5">
  <div class="row align-items-end g-4">
   <div class="col-lg-8">
    <span class="mp-kicker">ব্যবসায়িক বাণিজ্য</span>
    <h1 class="display-5 fw-bold mt-2">পাইকারি ক্রয় <span>ও সরবরাহ</span></h1>
    <p class="lead mb-0">বড় অর্ডার, নিয়মিত সরবরাহ এবং নির্দিষ্ট এলাকার চাহিদা এক জায়গায় পরিচালনা করুন।</p>
   </div>
   <div class="col-lg-4 text-lg-end">
    <a class="btn btn-success btn-lg" href="#newRequest">＋ নতুন অনুরোধ</a>
   </div>
  </div>
 </div>
</section>

<div class="container py-4 py-lg-5">
 <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
 <section class="wholesale-overview" aria-label="পাইকারি অনুরোধের সারাংশ">
    <button class="wholesale-stat wholesale-stat-button" type="button" data-request-filter="open" aria-controls="publicRequestDetails" aria-expanded="false" aria-label="চলমান অনুরোধের বিস্তারিত দেখুন">
     <span class="wholesale-stat-icon">📋</span><span><span class="wholesale-stat-label">চলমান অনুরোধ</span><strong><?= number_format($openRequests) ?></strong></span>
    </button>
    <button class="wholesale-stat wholesale-stat-button" type="button" data-request-filter="buy" aria-controls="publicRequestDetails" aria-expanded="false" aria-label="ক্রয়ের চাহিদার বিস্তারিত দেখুন">
     <span class="wholesale-stat-icon">🛒</span><span><span class="wholesale-stat-label">ক্রয়ের চাহিদা</span><strong><?= number_format($buyRequests) ?></strong></span>
    </button>
    <button class="wholesale-stat wholesale-stat-button" type="button" data-request-filter="supply" aria-controls="publicRequestDetails" aria-expanded="false" aria-label="সরবরাহ প্রস্তাবের বিস্তারিত দেখুন">
     <span class="wholesale-stat-icon">📦</span><span><span class="wholesale-stat-label">সরবরাহ প্রস্তাব</span><strong><?= number_format($supplyRequests) ?></strong></span>
    </button>
 </section>

 <section class="wholesale-panel wholesale-public-board d-none mt-4" id="publicRequestDetails" aria-live="polite" aria-labelledby="publicRequestDetailsTitle">
  <div class="wholesale-section-heading">
   <div><span class="mp-kicker">প্রকাশিত অনুরোধ</span><h2 class="mp-heading mb-0" id="publicRequestDetailsTitle">চলমান অনুরোধ</h2></div>
   <span class="small text-muted">প্রকাশিত বাণিজ্যিক তথ্য</span>
  </div>
  <div class="table-responsive">
   <table class="table align-middle mb-0">
    <thead><tr><th>ধরন</th><th>পণ্য</th><th>পরিমাণ</th><th>সম্ভাব্য মূল্য</th><th>এলাকা</th><th>অবস্থা</th><th>তারিখ</th></tr></thead>
    <tbody>
     <?php foreach ($publicRequests as $request): ?>
      <tr class="public-request-row" data-request-type="<?= e($request['request_type']) ?>">
       <td><span class="badge <?= $request['request_type'] === 'buy' ? 'text-bg-primary' : 'text-bg-success' ?>"><?= $request['request_type'] === 'buy' ? 'ক্রয়' : 'সরবরাহ' ?></span></td>
       <td class="fw-semibold"><?= e($request['product_name']) ?></td>
       <td><?= e($request['quantity'] . ' ' . $request['unit']) ?></td>
       <td><?= $request['target_price'] === null ? 'দর আলোচনা সাপেক্ষে' : '৳' . number_format((float) $request['target_price'], 2) . ' / ' . e($request['unit']) ?></td>
       <td><?= e($request['location'] . ' → ' . $request['delivery_location']) ?></td>
       <td><span class="badge <?= e($statusClasses[$request['status']] ?? 'text-bg-secondary') ?>"><?= e($statusLabels[$request['status']] ?? 'অজানা') ?></span></td>
       <td><?= e(date('d/m/Y', strtotime($request['created_at']))) ?></td>
      </tr>
     <?php endforeach; ?>
    </tbody>
   </table>
  </div>
  <div class="wholesale-empty d-none" id="noMatchingPublicRequests"><span>🗂️</span><p>এই বিভাগে কোনো প্রকাশিত অনুরোধ নেই।</p></div>
  <?php if ($requestPageCount > 1): ?><nav class="mt-3" aria-label="পাইকারি অনুরোধের পৃষ্ঠা"><ul class="pagination justify-content-center flex-wrap"><?php if ($requestPage > 1): ?><li class="page-item"><a class="page-link" href="?request_page=<?= $requestPage - 1 ?>#publicRequestDetails">আগের</a></li><?php endif; ?><?php for ($pageNumber = max(1, $requestPage - 2); $pageNumber <= min($requestPageCount, $requestPage + 2); $pageNumber++): ?><li class="page-item <?= $pageNumber === $requestPage ? 'active' : '' ?>"><a class="page-link" href="?request_page=<?= $pageNumber ?>#publicRequestDetails"><?= $pageNumber ?></a></li><?php endfor; ?><?php if ($requestPage < $requestPageCount): ?><li class="page-item"><a class="page-link" href="?request_page=<?= $requestPage + 1 ?>#publicRequestDetails">পরের</a></li><?php endif; ?></ul></nav><?php endif; ?>
 </section>

 <div class="row g-4 g-xl-5 mt-1">
  <section class="col-lg-7" id="newRequest">
   <div class="wholesale-panel">
    <div class="wholesale-section-heading">
     <div><span class="mp-kicker">নতুন বাণিজ্যিক অনুরোধ</span><h2 class="mp-heading mb-0">চাহিদার তথ্য</h2></div>
     <span class="wholesale-secure">🔒 ব্যক্তিগত তথ্য সুরক্ষিত</span>
    </div>
    <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>

    <?php if (!$user): ?>
     <div class="wholesale-login-state">
      <div class="wholesale-state-icon">🔐</div>
      <h3 class="h5">অনুরোধ জমা দিতে প্রবেশ করুন</h3>
      <p class="text-muted">আপনার যোগাযোগের তথ্য শুধু অনুরোধটি পরিচালনার জন্য ব্যবহার হবে।</p>
      <a class="btn btn-success" href="../login.php">লগইন</a>
      <a class="btn btn-outline-success" href="../register.php">নতুন অ্যাকাউন্ট</a>
     </div>
    <?php elseif (($user['status'] ?? '') !== 'active'): ?>
     <div class="alert alert-warning mb-0">আপনার অ্যাকাউন্ট সক্রিয় হলে অনুরোধ জমা দিতে পারবেন।</div>
    <?php else: ?>
     <form method="post" class="wholesale-form">
      <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
      <fieldset>
       <legend class="form-label">আপনি কী করতে চান? *</legend>
       <div class="wholesale-mode-switch">
        <input class="btn-check" type="radio" name="request_type" id="requestBuy" value="buy" <?= $form['request_type'] === 'buy' ? 'checked' : '' ?>>
        <label for="requestBuy"><span>🛒</span><span><strong>পাইকারি কিনব</strong><small>পণ্যের চাহিদা জানান</small></span></label>
        <input class="btn-check" type="radio" name="request_type" id="requestSupply" value="supply" <?= $form['request_type'] === 'supply' ? 'checked' : '' ?>>
        <label for="requestSupply"><span>📦</span><span><strong>পণ্য সরবরাহ করব</strong><small>সরবরাহের প্রস্তাব দিন</small></span></label>
       </div>
      </fieldset>

      <div class="row g-3">
       <div class="col-md-8"><label class="form-label" for="productName">পণ্য বা উপকরণের নাম *</label><input class="form-control" id="productName" name="product_name" maxlength="180" required value="<?= e($form['product_name']) ?>" placeholder="যেমন: প্যাকেজিং বাক্স"></div>
       <div class="col-md-4"><label class="form-label" for="companyName">প্রতিষ্ঠানের নাম</label><input class="form-control" id="companyName" name="company_name" maxlength="150" value="<?= e($form['company_name']) ?>" placeholder="ঐচ্ছিক"></div>
       <div class="col-md-6"><label class="form-label" for="quantity">পরিমাণ *</label><input class="form-control" id="quantity" name="quantity" maxlength="100" required value="<?= e($form['quantity']) ?>" placeholder="যেমন: ২০০–৩০০"></div>
       <div class="col-md-6"><label class="form-label" for="unit">একক *</label><select class="form-select" id="unit" name="unit" required><?php foreach ($units as $unit): ?><option value="<?= e($unit) ?>" <?= $form['unit'] === $unit ? 'selected' : '' ?>><?= e($unit) ?></option><?php endforeach; ?></select></div>
       <div class="col-md-6"><label class="form-label" for="targetPrice">সম্ভাব্য মূল্য (প্রতি একক)</label><div class="input-group"><span class="input-group-text">৳</span><input class="form-control" id="targetPrice" type="number" name="target_price" min="0.01" step="0.01" value="<?= e($form['target_price']) ?>" placeholder="ঐচ্ছিক"></div></div>
       <div class="col-md-6"><label class="form-label" for="neededBy">প্রয়োজনের তারিখ</label><input class="form-control" id="neededBy" type="date" name="needed_by" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= e($form['needed_by']) ?>"></div>
       <div class="col-md-6"><label class="form-label" for="location">আপনার এলাকা *</label><input class="form-control" id="location" name="location" maxlength="120" required value="<?= e($form['location']) ?>" placeholder="জেলা বা শহর"></div>
       <div class="col-md-6"><label class="form-label" for="deliveryLocation">পণ্য নেওয়া/পৌঁছানোর এলাকা *</label><input class="form-control" id="deliveryLocation" name="delivery_location" maxlength="120" required value="<?= e($form['delivery_location']) ?>" placeholder="জেলা বা শহর"></div>
         <div class="col-12"><label class="form-label" for="phone">যোগাযোগের মোবাইল নম্বর *</label><input class="form-control" id="phone" name="phone" maxlength="14" required pattern="(\+?88)?01[3-9][0-9]{8}" value="<?= e($form['phone']) ?>" inputmode="tel"></div>
       <div class="col-12"><label class="form-label" for="details">পণ্যের মান, প্যাকেজিং ও অন্যান্য শর্ত *</label><textarea class="form-control" id="details" name="details" rows="4" minlength="10" maxlength="5000" required placeholder="যে মান, প্যাকেজিং, সরবরাহের সময় বা অন্যান্য শর্ত প্রয়োজন তা লিখুন।"><?= e($form['details']) ?></textarea><div class="form-text">১০ থেকে ৫০০০ অক্ষরের মধ্যে লিখুন।</div></div>
    <div class="col-12"><div class="wholesale-publish-choice"><div class="form-check"><input class="form-check-input" type="checkbox" id="isPublic" name="is_public" value="1" <?= $form['is_public'] === '1' ? 'checked' : '' ?>><label class="form-check-label fw-semibold" for="isPublic">প্রকাশিত পাইকারি তালিকায় দেখান</label></div><p>পণ্য, পরিমাণ, মূল্য ও এলাকা সবার জন্য দেখা যাবে। ফোন নম্বর, প্রতিষ্ঠানের নাম ও শর্ত ব্যক্তিগত থাকবে।</p></div></div>
       <div class="col-12 d-flex flex-wrap align-items-center gap-3 pt-2"><button class="btn btn-success btn-lg" type="submit">অনুরোধ জমা দিন</button><span class="text-muted small">জমা দেওয়ার পর অবস্থা এই পাতায় দেখতে পাবেন।</span></div>
      </div>
     </form>
    <?php endif; ?>
   </div>
  </section>

  <aside class="col-lg-5">
     <section class="wholesale-panel wholesale-history" id="privateMyRequestHistory">
    <div class="wholesale-section-heading">
         <div><span class="mp-kicker">ব্যক্তিগত হিসাব</span><h2 class="mp-heading mb-0">আমার অনুরোধ</h2></div>
     <?php if ($userRequests): ?><span class="wholesale-count"><?= count($userRequests) ?></span><?php endif; ?>
    </div>
    <?php if (!$user): ?>
     <div class="wholesale-empty"><span>🗂️</span><p>আপনার অনুরোধের ইতিহাস দেখতে লগইন করুন।</p></div>
    <?php elseif (!$userRequests): ?>
     <div class="wholesale-empty"><span>📝</span><p>এখনো কোনো অনুরোধ জমা দেননি।</p></div>
    <?php else: ?>
     <div class="wholesale-request-list">
      <?php foreach ($userRequests as $request): ?>
             <article class="wholesale-request-item" data-request-type="<?= e($request['request_type']) ?>" data-request-open="<?= in_array($request['status'], ['new', 'reviewing'], true) ? '1' : '0' ?>">
        <div class="d-flex justify-content-between align-items-start gap-2">
         <div><span class="wholesale-request-kind"><?= $request['request_type'] === 'buy' ? 'ক্রয়ের চাহিদা' : 'সরবরাহ প্রস্তাব' ?></span><h3><?= e($request['product_name']) ?></h3></div>
         <span class="badge <?= e($statusClasses[$request['status']] ?? 'text-bg-secondary') ?>"><?= e($statusLabels[$request['status']] ?? 'অজানা') ?></span>
        </div>
        <p><?= e($request['quantity'] . ' ' . $request['unit']) ?> · <?= e($request['location']) ?> → <?= e($request['delivery_location']) ?></p>
        <?php if ($request['target_price'] !== null): ?><strong>৳<?= number_format((float) $request['target_price'], 2) ?> <small>প্রতি <?= e($request['unit']) ?></small></strong><?php endif; ?>
        <time datetime="<?= e(date('Y-m-d', strtotime($request['created_at']))) ?>">জমা: <?= e(date('d/m/Y', strtotime($request['created_at']))) ?></time>
                <details class="wholesale-request-details">
                 <summary>সম্পূর্ণ বিবরণ</summary>
                 <dl><div><dt>যোগাযোগের নম্বর</dt><dd><?= e($request['phone']) ?></dd></div><div><dt>পণ্যের শর্ত</dt><dd><?= nl2br(e($request['details'])) ?></dd></div></dl>
                </details>
        <form method="post" class="wholesale-visibility-form">
         <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
         <input type="hidden" name="action" value="visibility">
         <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
         <input type="hidden" name="is_public" value="<?= $request['is_public'] ? '0' : '1' ?>">
         <span class="small text-muted"><?= $request['is_public'] ? 'প্রকাশিত তালিকায় আছে' : 'ব্যক্তিগত অনুরোধ' ?></span>
         <button class="btn btn-sm <?= $request['is_public'] ? 'btn-outline-secondary' : 'btn-outline-success' ?>" type="submit"><?= $request['is_public'] ? 'প্রকাশনা বন্ধ করুন' : 'প্রকাশ করুন' ?></button>
        </form>
       </article>
      <?php endforeach; ?>
            <p class="wholesale-empty d-none" id="noMatchingRequests">এই বিভাগে কোনো অনুরোধ নেই।</p>
     </div>
     <?= mp_pagination_markup($userRequestPagination['page'], $userRequestPagination['page_count'], 'my_request_page') ?>
    <?php endif; ?>
   </section>
   <section class="wholesale-status-guide mt-3">
    <h2 class="h6">অনুরোধের অবস্থা</h2>
    <ol>
     <li><span class="status-dot status-new"></span><span><strong>নতুন</strong><small>অনুরোধ গ্রহণ করা হয়েছে</small></span></li>
     <li><span class="status-dot status-reviewing"></span><span><strong>যাচাই চলছে</strong><small>তথ্য ও চাহিদা পর্যালোচনা হচ্ছে</small></span></li>
     <li><span class="status-dot status-matched"></span><span><strong>ক্রেতা-বিক্রেতা যুক্ত</strong><small>যোগাযোগের ব্যবস্থা করা হয়েছে</small></span></li>
     <li><span class="status-dot status-completed"></span><span><strong>সম্পন্ন</strong><small>অনুরোধের কাজ শেষ হয়েছে</small></span></li>
    </ol>
   </section>
  </aside>
 </div>
</div>
<script nonce="<?= e(CSP_NONCE) ?>">
const requestButtons = [...document.querySelectorAll('.wholesale-stat-button')];
const requestDetails = document.getElementById('publicRequestDetails');
const requestRows = [...document.querySelectorAll('.public-request-row')];
const noMatchingRequests = document.getElementById('noMatchingPublicRequests');
const requestDetailsTitle = document.getElementById('publicRequestDetailsTitle');
const requestFilterNames = {open: 'চলমান অনুরোধ', buy: 'ক্রয়ের চাহিদা', supply: 'সরবরাহ প্রস্তাব'};

requestButtons.forEach(button => button.addEventListener('click', () => {
    const alreadyOpen = button.getAttribute('aria-expanded') === 'true';
    requestButtons.forEach(item => item.setAttribute('aria-expanded', 'false'));
    if (alreadyOpen) {
        requestDetails.classList.add('d-none');
        return;
    }

    const filter = button.dataset.requestFilter;
    let visibleRows = 0;
    requestRows.forEach(row => {
        const matches = filter === 'open' || row.dataset.requestType === filter;
        row.classList.toggle('d-none', !matches);
        if (matches) visibleRows++;
    });
    if (noMatchingRequests) noMatchingRequests.classList.toggle('d-none', visibleRows > 0);
    requestDetailsTitle.textContent = requestFilterNames[filter];
    requestDetails.classList.remove('d-none');
    button.setAttribute('aria-expanded', 'true');
    requestDetails.scrollIntoView({behavior: 'smooth', block: 'nearest'});
}));
</script>
<?php require __DIR__ . '/footer.php'; ?>
