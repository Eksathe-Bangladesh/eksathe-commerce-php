<?php
require_once __DIR__ . '/order_helpers.php';
mp_require_seller();
$user = current_user();
$errors = [];
$form = [
    'address_id' => 'new',
    'recipient_name' => $user['full_name'] ?? '',
    'phone' => $user['phone'] ?? '',
    'address_line' => '',
    'district' => '',
    'postal_code' => '',
    'payment_method' => 'cod',
    'transaction_id' => '',
    'coupon_code' => '',
];

$stmt = db()->prepare('SELECT id,label,recipient_name,phone,address_line,district,postal_code FROM addresses WHERE user_id=? ORDER BY updated_at DESC,id DESC');
$stmt->execute([$user['id']]);
$addresses = $stmt->fetchAll();

$stmt = db()->prepare('SELECT ci.product_id,ci.quantity,p.seller_id,p.title,p.unit,p.price,p.stock,p.status FROM mp_cart_items ci JOIN mp_products p ON p.id=ci.product_id WHERE ci.user_id=? ORDER BY p.id');
$stmt->execute([$user['id']]);
$cartItems = $stmt->fetchAll();
if (!$cartItems) {
    redirect('cart.php');
}
$cartTotal = 0.0;
foreach ($cartItems as $item) {
    $cartTotal += (float) $item['price'] * (int) $item['quantity'];
}
$couponDiscountEstimate = 0.0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_verify();
    foreach ($form as $key => $default) {
        if (array_key_exists($key, $_POST) && !is_string($_POST[$key])) {
            $errors[] = 'ফর্মের তথ্য সঠিক নয়।';
            continue;
        }
        $form[$key] = array_key_exists($key, $_POST) ? trim($_POST[$key]) : $default;
    }

    $address = null;
    if ($form['address_id'] !== 'new') {
        $addressId = filter_var($form['address_id'], FILTER_VALIDATE_INT);
        if ($addressId === false || $addressId < 1) {
            $errors[] = 'ডেলিভারির ঠিকানা নির্বাচন করুন।';
        } else {
            $address = ['id' => (int) $addressId];
        }
    } else {
        if (mb_strlen($form['recipient_name']) < 2 || mb_strlen($form['recipient_name']) > 150) $errors[] = 'প্রাপকের নাম ২ থেকে ১৫০ অক্ষরের মধ্যে লিখুন।';
        if (!mp_valid_phone($form['phone'])) $errors[] = 'বাংলাদেশের সঠিক মোবাইল নম্বর লিখুন।';
        if ($form['address_line'] === '' || mb_strlen($form['address_line']) > 255) $errors[] = 'বিস্তারিত ঠিকানা ১ থেকে ২৫৫ অক্ষরের মধ্যে লিখুন।';
        if ($form['district'] === '' || mb_strlen($form['district']) > 120) $errors[] = 'জেলা বা এলাকা ১ থেকে ১২০ অক্ষরের মধ্যে লিখুন।';
        if (mb_strlen($form['postal_code']) > 20) $errors[] = 'পোস্ট কোড ২০ অক্ষরের মধ্যে লিখুন।';
        $address = [
            'label' => 'বাসা',
            'recipient_name' => $form['recipient_name'],
            'phone' => $form['phone'],
            'address_line' => $form['address_line'],
            'district' => $form['district'],
            'postal_code' => $form['postal_code'] === '' ? null : $form['postal_code'],
        ];
    }

    $trxId = $form['payment_method'] === 'cod' || $form['transaction_id'] === '' ? null : $form['transaction_id'];
    $form['coupon_code'] = strtoupper($form['coupon_code']);
    if (!array_key_exists('payment_method', $_POST) || !in_array($form['payment_method'], ['cod', 'bkash', 'nagad'], true)) $errors[] = 'পেমেন্ট পদ্ধতি সঠিকভাবে নির্বাচন করুন।';
    if ($form['payment_method'] !== 'cod' && ($trxId === null || !preg_match('/^[A-Za-z0-9-]{4,100}$/', $trxId))) $errors[] = 'সঠিক TrxID লিখুন।';
    if ($form['payment_method'] === 'bkash' && MP_BKASH_NUMBER === '') $errors[] = 'বিকাশ পেমেন্ট এখন কনফিগার করা নেই।';
    if ($form['payment_method'] === 'nagad' && MP_NAGAD_NUMBER === '') $errors[] = 'নগদ পেমেন্ট এখন কনফিগার করা নেই।';

    if ($form['coupon_code'] !== '') {
        try {
            $couponDiscountEstimate = mp_preview_coupon($form['coupon_code'], $cartTotal);
        } catch (DomainException $exception) {
            $errors[] = $exception->getMessage();
        }
    }

    if (!$errors) {
        try {
            $orderNumbers = mp_place_orders((int) $user['id'], $address, $form['payment_method'], $trxId, $form['coupon_code'] ?: null);
            flash('success', 'অর্ডার জমা হয়েছে: ' . implode(', ', $orderNumbers));
            redirect('my-orders.php');
        } catch (DomainException $exception) {
            $errors[] = $exception->getMessage();
        }
    }
}

$pageTitle = 'চেকআউট';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <h1 class="mp-heading">চেকআউট</h1>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <div class="row g-4">
  <section class="col-lg-7">
   <div class="wholesale-panel">
    <h2 class="h4 mb-3">ডেলিভারির ঠিকানা</h2>
    <form method="post" class="row g-3" id="checkoutForm">
     <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
     <?php if ($addresses): ?>
      <div class="col-12">
       <label class="form-label" for="addressId">সংরক্ষিত ঠিকানা</label>
       <select class="form-select" id="addressId" name="address_id">
        <option value="new" <?= $form['address_id'] === 'new' ? 'selected' : '' ?>>নতুন ঠিকানা ব্যবহার করুন</option>
        <?php foreach ($addresses as $addressOption): ?>
         <option value="<?= (int) $addressOption['id'] ?>" <?= $form['address_id'] === (string) $addressOption['id'] ? 'selected' : '' ?>><?= e($addressOption['label'] . ' — ' . $addressOption['recipient_name'] . ', ' . $addressOption['district'] . ', ' . $addressOption['address_line']) ?></option>
        <?php endforeach; ?>
       </select>
      </div>
     <?php else: ?>
      <input type="hidden" name="address_id" value="new">
     <?php endif; ?>
     <div class="col-12"><label class="form-label" for="recipientName">প্রাপকের নাম</label><input class="form-control" id="recipientName" name="recipient_name" maxlength="150" value="<?= e($form['recipient_name']) ?>" required></div>
     <div class="col-md-6"><label class="form-label" for="deliveryPhone">মোবাইল নম্বর</label><input class="form-control" id="deliveryPhone" name="phone" maxlength="14" pattern="(\+?88)?01[3-9][0-9]{8}" value="<?= e($form['phone']) ?>" required></div>
     <div class="col-md-6"><label class="form-label" for="district">জেলা/এলাকা</label><input class="form-control" id="district" name="district" maxlength="120" value="<?= e($form['district']) ?>" required></div>
     <div class="col-12"><label class="form-label" for="addressLine">বিস্তারিত ঠিকানা</label><textarea class="form-control" id="addressLine" name="address_line" maxlength="255" rows="3" required><?= e($form['address_line']) ?></textarea></div>
     <div class="col-md-6"><label class="form-label" for="postalCode">পোস্ট কোড (ঐচ্ছিক)</label><input class="form-control" id="postalCode" name="postal_code" maxlength="20" value="<?= e($form['postal_code']) ?>"></div>
     <div class="col-12"><h2 class="h4 mt-3">পেমেন্ট পদ্ধতি</h2><p class="small text-muted">মোবাইল পেমেন্টে একবারে checkout-এর পরিশোধযোগ্য টাকা পাঠিয়ে একই TrxID দিন। অ্যাডমিন লেনদেন যাচাই করে অর্ডার নিশ্চিত করবেন।</p></div>
     <div class="col-12">
      <div class="form-check"><input class="form-check-input" type="radio" name="payment_method" id="paymentCod" value="cod" <?= $form['payment_method'] === 'cod' ? 'checked' : '' ?>><label class="form-check-label" for="paymentCod">ক্যাশ অন ডেলিভারি</label></div>
      <?php if (MP_BKASH_NUMBER !== ''): ?>
       <div class="form-check"><input class="form-check-input" type="radio" name="payment_method" id="paymentBkash" value="bkash" <?= $form['payment_method'] === 'bkash' ? 'checked' : '' ?>><label class="form-check-label" for="paymentBkash">বিকাশ — <?= e(MP_BKASH_NUMBER) ?></label></div>
      <?php else: ?><p class="small text-muted mb-1">বিকাশ পেমেন্ট চালু করতে config.local.php বা environment-এ নম্বর সেট করুন।</p><?php endif; ?>
      <?php if (MP_NAGAD_NUMBER !== ''): ?>
       <div class="form-check"><input class="form-check-input" type="radio" name="payment_method" id="paymentNagad" value="nagad" <?= $form['payment_method'] === 'nagad' ? 'checked' : '' ?>><label class="form-check-label" for="paymentNagad">নগদ — <?= e(MP_NAGAD_NUMBER) ?></label></div>
      <?php else: ?><p class="small text-muted mb-1">নগদ পেমেন্ট চালু করতে config.local.php বা environment-এ নম্বর সেট করুন।</p><?php endif; ?>
     </div>
     <?php if (MP_BKASH_NUMBER !== ''): ?>
      <details class="col-12" id="bkashPaymentInstructions" <?= $form['payment_method'] === 'bkash' ? 'open' : '' ?>>
       <summary class="text-success fw-semibold">বিকাশে পেমেন্টের নির্দেশনা</summary>
       <div class="alert alert-info mt-2 mb-0">
        <p>বিকাশ নম্বর: <strong><?= e(MP_BKASH_NUMBER) ?></strong></p>
        <ol class="mb-2">
         <li>বিকাশ অ্যাপে <strong>Send Money</strong> করে প্রাপকের নম্বর <?= e(MP_BKASH_NUMBER) ?> নিশ্চিত করে পরিশোধযোগ্য ৳<?= number_format(max(0, $cartTotal - $couponDiscountEstimate), 2) ?> পাঠান।</li>
         <li>লেনদেন সফল হলে বিকাশের TrxID নিচের ঘরে লিখে অর্ডার জমা দিন।</li>
         <li>অ্যাডমিন পেমেন্ট যাচাই না করা পর্যন্ত অর্ডার অপেক্ষমাণ থাকবে।</li>
        </ol>
        <p class="small mb-0">এটি ম্যানুয়াল বিকাশ পেমেন্ট; স্বয়ংক্রিয় gateway/API যাচাই চালু নেই।</p>
       </div>
      </details>
     <?php endif; ?>
     <?php if (MP_NAGAD_NUMBER !== ''): ?>
      <details class="col-12" id="nagadPaymentInstructions" <?= $form['payment_method'] === 'nagad' ? 'open' : '' ?>>
       <summary class="text-success fw-semibold">নগদে পেমেন্টের নির্দেশনা</summary>
       <div class="alert alert-info mt-2 mb-0">
        <p>নগদ নম্বর: <strong><?= e(MP_NAGAD_NUMBER) ?></strong></p>
        <ol class="mb-2">
         <li>নগদ অ্যাপে <strong>Send Money</strong> করে প্রাপকের নম্বর <?= e(MP_NAGAD_NUMBER) ?> নিশ্চিত করে পরিশোধযোগ্য ৳<?= number_format(max(0, $cartTotal - $couponDiscountEstimate), 2) ?> পাঠান।</li>
         <li>লেনদেন সফল হলে নগদের TrxID নিচের ঘরে লিখে অর্ডার জমা দিন।</li>
         <li>অ্যাডমিন পেমেন্ট যাচাই না করা পর্যন্ত অর্ডার অপেক্ষমাণ থাকবে।</li>
        </ol>
        <p class="small mb-0">এটি ম্যানুয়াল নগদ পেমেন্ট; স্বয়ংক্রিয় gateway/API যাচাই চালু নেই।</p>
       </div>
      </details>
     <?php endif; ?>
     <?php if (MP_BKASH_NUMBER !== '' || MP_NAGAD_NUMBER !== ''): ?>
      <div class="col-12"><label class="form-label" for="transactionId">মোবাইল পেমেন্টের TrxID (COD হলে ফাঁকা রাখুন)</label><input class="form-control" id="transactionId" name="transaction_id" maxlength="100" value="<?= e($form['transaction_id']) ?>"><div class="form-text">পেমেন্টের TrxID অ্যাডমিন যাচাই করার পর অর্ডার নিশ্চিত হবে।</div></div>
     <?php endif; ?>
     <div class="col-12"><button class="btn btn-success btn-lg" type="submit">অর্ডার নিশ্চিতকরণের জন্য জমা দিন</button></div>
    </form>
   </div>
  </section>
  <aside class="col-lg-5">
   <div class="wholesale-panel">
    <h2 class="h4">অর্ডারের সারাংশ</h2>
    <?php foreach ($cartItems as $item): ?>
     <div class="d-flex justify-content-between gap-3 border-bottom py-2">
      <span><?= e($item['title']) ?> × <?= (int) $item['quantity'] ?></span>
      <span>৳<?= number_format((float) $item['price'] * (int) $item['quantity'], 2) ?></span>
     </div>
     <?php if ($item['status'] !== 'approved' || (int) $item['stock'] < (int) $item['quantity']): ?><div class="small text-danger">এই পণ্যের মজুত যাচাই করে কার্ট হালনাগাদ করুন।</div><?php endif; ?>
    <?php endforeach; ?>
    <div class="d-flex justify-content-between fw-bold fs-5 mt-3"><span>মোট</span><span>৳<?= number_format($cartTotal, 2) ?></span></div>
    <p class="small text-muted mt-3 mb-0">একাধিক বিক্রেতার পণ্য থাকলে প্রতিটি বিক্রেতার জন্য আলাদা অর্ডার তৈরি হবে। অর্ডার জমার সময় মজুত সংরক্ষণের জন্য কমানো হবে।</p>
    <label class="form-label mt-3" for="couponCode">কুপন কোড (ঐচ্ছিক)</label>
    <input class="form-control text-uppercase" id="couponCode" name="coupon_code" form="checkoutForm" maxlength="40" value="<?= e($form['coupon_code']) ?>" placeholder="যেমন: EKSATHESAVE">
    <?php if ($couponDiscountEstimate > 0): ?><div class="d-flex justify-content-between mt-3"><span>Coupon ছাড়</span><strong>− ৳<?= number_format($couponDiscountEstimate, 2) ?></strong></div><?php endif; ?>
    <div class="d-flex justify-content-between fw-bold fs-5 mt-2"><span>পরিশোধযোগ্য</span><span>৳<?= number_format(max(0, $cartTotal - $couponDiscountEstimate), 2) ?></span></div>
   </div>
  </aside>
 </div>
</div>
<script nonce="<?= e(CSP_NONCE) ?>">
const addressSelect = document.getElementById('addressId');
if (addressSelect) {
    const addressFields = ['recipientName', 'deliveryPhone', 'district', 'addressLine', 'postalCode'];
    const toggleAddressFields = () => {
        const isNew = addressSelect.value === 'new';
        addressFields.forEach(id => {
            const field = document.getElementById(id);
            if (field) {
                field.disabled = !isNew;
                field.required = isNew && id !== 'postalCode';
            }
        });
    };
    addressSelect.addEventListener('change', toggleAddressFields);
    toggleAddressFields();
}
const bkashPaymentInstructions = document.getElementById('bkashPaymentInstructions');
const nagadPaymentInstructions = document.getElementById('nagadPaymentInstructions');
if (bkashPaymentInstructions || nagadPaymentInstructions) {
    const updateMobilePaymentInstructions = () => {
        const bkashOption = document.getElementById('paymentBkash');
        const nagadOption = document.getElementById('paymentNagad');
        if (bkashPaymentInstructions) {
            bkashPaymentInstructions.open = !!(bkashOption && bkashOption.checked);
        }
        if (nagadPaymentInstructions) {
            nagadPaymentInstructions.open = !!(nagadOption && nagadOption.checked);
        }
    };
    document.querySelectorAll('input[name="payment_method"]').forEach(option => option.addEventListener('change', updateMobilePaymentInstructions));
    updateMobilePaymentInstructions();
}
</script>
<?php require __DIR__ . '/footer.php'; ?>
