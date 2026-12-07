<?php
require_once __DIR__ . '/helpers.php';
require_admin();
$admin = current_user();
$errors = [];
$success = flash('success');

$parseDate = static function (string $value): ?string {
    if ($value === '') return null;
    $date = DateTime::createFromFormat('Y-m-d\TH:i', $value);
    if (!$date || $date->format('Y-m-d\TH:i') !== $value) {
        throw new DomainException('Coupon-এর তারিখ সঠিকভাবে দিন।');
    }
    return $date->format('Y-m-d H:i:s');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_verify();
    $action = $_POST['action'] ?? '';
    $idValue = $_POST['coupon_id'] ?? '';
    $id = is_string($idValue) && $idValue !== '' ? filter_var($idValue, FILTER_VALIDATE_INT) : false;
    if ($action === 'toggle' && $id && $id > 0) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT is_active FROM mp_coupons WHERE id=? FOR UPDATE');
            $stmt->execute([$id]);
            $currentState = $stmt->fetchColumn();
            if ($currentState === false) throw new DomainException('কুপনটি পাওয়া যায়নি।');
            $active = (int) $currentState === 1 ? 0 : 1;
            $stmt = $pdo->prepare('UPDATE mp_coupons SET is_active=? WHERE id=?');
            $stmt->execute([$active, $id]);
            $stmt = $pdo->prepare('INSERT INTO audit_logs (actor_user_id,action,entity_type,entity_id,details) VALUES (?,?,?,?,?)');
            $stmt->execute([(int) $admin['id'], 'coupon_status_updated', 'coupon', $id, json_encode(['is_active' => $active], JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            flash('success', $active ? 'কুপন চালু হয়েছে।' : 'কুপন বন্ধ হয়েছে।');
            redirect('admin-coupons.php');
        } catch (DomainException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $exception->getMessage();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    } elseif ($action === 'save') {
        $fields = ['code', 'discount_type', 'discount_value', 'minimum_subtotal', 'max_discount', 'usage_limit', 'starts_at', 'expires_at'];
        $form = [];
        foreach ($fields as $field) {
            $value = $_POST[$field] ?? '';
            $form[$field] = is_string($value) ? trim($value) : '';
        }
        $form['code'] = strtoupper($form['code']);
        $discountValue = filter_var($form['discount_value'], FILTER_VALIDATE_FLOAT);
        $minimumSubtotal = $form['minimum_subtotal'] === '' ? 0.0 : filter_var($form['minimum_subtotal'], FILTER_VALIDATE_FLOAT);
        $maxDiscount = $form['max_discount'] === '' ? null : filter_var($form['max_discount'], FILTER_VALIDATE_FLOAT);
        $usageLimit = $form['usage_limit'] === '' ? null : filter_var($form['usage_limit'], FILTER_VALIDATE_INT);
        if ($discountValue !== false) $discountValue = round($discountValue, 2);
        if ($minimumSubtotal !== false) $minimumSubtotal = round($minimumSubtotal, 2);
        if ($maxDiscount !== null && $maxDiscount !== false) $maxDiscount = round($maxDiscount, 2);
        if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{2,39}$/', $form['code'])) $errors[] = 'কুপন কোড ৩–৪০টি ইংরেজি অক্ষর, সংখ্যা, _ অথবা - দিয়ে লিখুন।';
        if (!in_array($form['discount_type'], ['percentage', 'fixed'], true)) $errors[] = 'ছাড়ের ধরন নির্বাচন করুন।';
        $invalidDiscount = $discountValue === false;
        if ($discountValue !== false) $invalidDiscount = $discountValue < 0.01 || $form['discount_type'] === 'percentage' && $discountValue > 100 || $discountValue > 9999999999.99;
        if ($invalidDiscount) $errors[] = 'ছাড়ের পরিমাণ সঠিক নয়।';
        if ($minimumSubtotal === false || $minimumSubtotal < 0 || $minimumSubtotal > 9999999999.99) $errors[] = 'ন্যূনতম অর্ডার মূল্য সঠিক নয়।';
        $invalidMaxDiscount = $maxDiscount === false;
        if ($maxDiscount !== null && $maxDiscount !== false) $invalidMaxDiscount = $maxDiscount < 0.01 || $maxDiscount > 9999999999.99;
        if ($invalidMaxDiscount) $errors[] = 'সর্বোচ্চ ছাড়ের সীমা সঠিক নয়।';
        if ($usageLimit === false || ($usageLimit !== null && $usageLimit < 1)) $errors[] = 'ব্যবহারের সীমা একটি ধনাত্মক পূর্ণসংখ্যা হতে হবে।';
        if ($idValue !== '' && (!$id || $id < 1)) $errors[] = 'কুপনটি সঠিকভাবে নির্বাচন করুন।';
        try {
            $startsAt = $parseDate($form['starts_at']);
            $expiresAt = $parseDate($form['expires_at']);
            if ($startsAt !== null && $expiresAt !== null && $expiresAt <= $startsAt) $errors[] = 'শেষের সময় শুরুর সময়ের পরে হতে হবে।';
        } catch (DomainException $exception) {
            $errors[] = $exception->getMessage();
            $startsAt = $expiresAt = null;
        }

        if (!$errors) {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                if ($id) {
                    $stmt = $pdo->prepare('UPDATE mp_coupons SET code=?,discount_type=?,discount_value=?,minimum_subtotal=?,max_discount=?,usage_limit=?,starts_at=?,expires_at=? WHERE id=?');
                    $stmt->execute([$form['code'], $form['discount_type'], $discountValue, $minimumSubtotal, $maxDiscount, $usageLimit, $startsAt, $expiresAt, $id]);
                    $couponId = (int) $id;
                    $auditAction = 'coupon_updated';
                } else {
                    $stmt = $pdo->prepare('INSERT INTO mp_coupons (code,discount_type,discount_value,minimum_subtotal,max_discount,usage_limit,starts_at,expires_at,created_by) VALUES (?,?,?,?,?,?,?,?,?)');
                    $stmt->execute([$form['code'], $form['discount_type'], $discountValue, $minimumSubtotal, $maxDiscount, $usageLimit, $startsAt, $expiresAt, $admin['id']]);
                    $couponId = (int) $pdo->lastInsertId();
                    $auditAction = 'coupon_created';
                }
                $stmt = $pdo->prepare('INSERT INTO audit_logs (actor_user_id,action,entity_type,entity_id,details) VALUES (?,?,?,?,?)');
                $stmt->execute([(int) $admin['id'], $auditAction, 'coupon', $couponId, json_encode(['code' => $form['code'], 'type' => $form['discount_type'], 'value' => $discountValue], JSON_THROW_ON_ERROR)]);
                $pdo->commit();
                flash('success', 'Coupon সংরক্ষণ হয়েছে।');
                redirect('admin-coupons.php');
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if ((string) $exception->getCode() === '23000') {
                    $errors[] = 'এই কুপন কোড আগে থেকেই ব্যবহৃত হয়েছে।';
                } else {
                    throw $exception;
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $exception;
            }
        }
    } else {
        $errors[] = 'অনুরোধটি সঠিক নয়।';
    }
}

$countStmt = db()->prepare('SELECT COUNT(*) FROM mp_coupons');
$countStmt->execute();
$pagination = mp_page_state((int) $countStmt->fetchColumn(), 20);
$stmt = db()->prepare('SELECT * FROM mp_coupons ORDER BY created_at DESC LIMIT ? OFFSET ?');
$stmt->bindValue(1, $pagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(2, $pagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$coupons = $stmt->fetchAll();
$pageTitle = 'কুপন পরিচালনা';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><span class="mp-kicker">অ্যাডমিন</span><h1 class="mp-heading mb-0">কুপন পরিচালনা</h1></div><a class="btn btn-outline-success" href="admin-dashboard.php">ড্যাশবোর্ড</a></div>
 <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <section class="wholesale-panel mb-4"><h2 class="h5">নতুন কুপন তৈরি</h2><?php $coupon = ['id' => '', 'code' => '', 'discount_type' => 'percentage', 'discount_value' => '', 'minimum_subtotal' => '0', 'max_discount' => '', 'usage_limit' => '', 'starts_at' => '', 'expires_at' => '']; require __DIR__ . '/coupon-form.php'; ?></section>
 <div class="vstack gap-3"><?php foreach ($coupons as $coupon): ?><article class="wholesale-panel"><div class="d-flex flex-wrap justify-content-between gap-2 mb-3"><h2 class="h5 mb-0"><?= e($coupon['code']) ?> <span class="badge <?= (int) $coupon['is_active'] ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= (int) $coupon['is_active'] ? 'চালু' : 'বন্ধ' ?></span></h2><span class="small text-muted">ব্যবহার: <?= (int) $coupon['usage_count'] ?><?= $coupon['usage_limit'] === null ? '' : ' / ' . (int) $coupon['usage_limit'] ?></span></div><?php require __DIR__ . '/coupon-form.php'; ?><form method="post" class="mt-2"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="coupon_id" value="<?= (int) $coupon['id'] ?>"><button class="btn btn-sm <?= (int) $coupon['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>" type="submit"><?= (int) $coupon['is_active'] ? 'বন্ধ করুন' : 'চালু করুন' ?></button></form></article><?php endforeach; ?></div>
 <?= mp_pagination_markup($pagination['page'], $pagination['page_count']) ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
