<?php
require_once __DIR__ . '/wholesale_helpers.php';
mp_require_seller();
$user = current_user();
$productId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$productId || $productId < 1) {
    app_abort(404, 'বিজ্ঞাপনটি পাওয়া যায়নি।');
}

$stmt = db()->prepare('SELECT * FROM mp_products WHERE id=? AND seller_id=?');
$stmt->execute([$productId, $user['id']]);
$product = $stmt->fetch();
if (!$product) {
    app_abort(404, 'বিজ্ঞাপনটি পাওয়া যায়নি।');
}
$pricing = mp_wholesale_pricing((int) $product['id']);
$errors = [];
$form = [
    'title' => $product['title'],
    'description' => $product['description'],
    'category' => $product['category'],
    'price' => (string) $product['price'],
    'unit' => $product['unit'],
    'stock' => (string) $product['stock'],
    'location' => $product['location'],
    'contact_phone' => $product['contact_phone'],
    'minimum_order_quantity' => (string) $pricing['minimum_order_quantity'],
    'price_50' => $pricing['price_50'] === null ? '' : (string) $pricing['price_50'],
    'price_200' => $pricing['price_200'] === null ? '' : (string) $pricing['price_200'],
    'price_500' => $pricing['price_500'] === null ? '' : (string) $pricing['price_500'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_verify();
    foreach ($form as $key => $default) {
        $value = $_POST[$key] ?? $default;
        $form[$key] = is_string($value) ? trim($value) : $default;
    }

    $price = filter_var($form['price'], FILTER_VALIDATE_FLOAT);
    $stock = filter_var($form['stock'], FILTER_VALIDATE_INT);
    $minimumOrderQuantity = filter_var($form['minimum_order_quantity'], FILTER_VALIDATE_INT);
    $tierPrices = [];
    $categories = mp_categories();

    if (mb_strlen($form['title']) < 3 || mb_strlen($form['title']) > 180) $errors[] = 'পণ্যের নাম ৩–১৮০ অক্ষরের মধ্যে দিন।';
    if (mb_strlen($form['description']) < 20 || mb_strlen($form['description']) > 5000) $errors[] = 'বিবরণ ২০–৫০০০ অক্ষরের মধ্যে লিখুন।';
    if (!in_array($form['category'], $categories, true) && $form['category'] !== $product['category']) $errors[] = 'সঠিক ক্যাটাগরি নির্বাচন করুন।';
    if ($price === false || $price <= 0 || $price > 9999999999.99) $errors[] = 'সঠিক একক মূল্য লিখুন।';
    if ($stock === false || $stock < 0 || $stock > 1000000000) $errors[] = 'মজুতের পরিমাণ সঠিক নয়।';
    if (mb_strlen($form['unit']) < 1 || mb_strlen($form['unit']) > 40) $errors[] = 'পণ্যের একক ১–৪০ অক্ষরের মধ্যে লিখুন।';
    if (!mp_valid_phone($form['contact_phone'])) $errors[] = 'বাংলাদেশের সঠিক মোবাইল নম্বর দিন।';
    if ($form['location'] === '' || mb_strlen($form['location']) > 120) $errors[] = 'এলাকা ১–১২০ অক্ষরের মধ্যে লিখুন।';
    if ($minimumOrderQuantity === false || $minimumOrderQuantity < 1 || $minimumOrderQuantity > 1000000000 || $stock !== false && $stock > 0 && $minimumOrderQuantity > $stock) $errors[] = 'সর্বনিম্ন অর্ডার পরিমাণ সঠিক নয় বা মজুতের চেয়ে বেশি।';

    foreach ([50, 200, 500] as $breakpoint) {
        $value = $form['price_' . $breakpoint];
        $tierPrice = $value === '' ? null : filter_var($value, FILTER_VALIDATE_FLOAT);
        if ($value !== '' && ($tierPrice === false || $tierPrice <= 0 || $tierPrice > 9999999999.99)) {
            $errors[] = $breakpoint . '+ স্তরের মূল্য সঠিক নয়।';
            $tierPrices['price_' . $breakpoint] = null;
        } else {
            $tierPrices['price_' . $breakpoint] = $tierPrice;
        }
    }
    if ($price !== false && $price > 0) {
        try {
            $pricingForValidation = $tierPrices;
            $pricingForValidation['price_50'] = $pricingForValidation['price_50'] ?? $price;
            $pricingForValidation['price_200'] = $pricingForValidation['price_200'] ?? $pricingForValidation['price_50'];
            $pricingForValidation['price_500'] = $pricingForValidation['price_500'] ?? $pricingForValidation['price_200'];
            mp_validate_wholesale_tier_prices((float) $price, $pricingForValidation);
        } catch (DomainException $exception) {
            $errors[] = $exception->getMessage();
        }
    }

    if (!$errors) {
        $newImagePath = null;
        $oldImagePath = null;
        $pdo = db();
        try {
            $newImagePath = mp_upload('image');
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT * FROM mp_products WHERE id=? AND seller_id=? FOR UPDATE');
            $stmt->execute([$productId, $user['id']]);
            $lockedProduct = $stmt->fetch();
            if (!$lockedProduct) {
                throw new DomainException('বিজ্ঞাপনটি আর পাওয়া যাচ্ছে না।');
            }

            $moderatedFieldsChanged = $form['title'] !== $lockedProduct['title']
                || $form['description'] !== $lockedProduct['description']
                || $form['category'] !== $lockedProduct['category']
                || $form['location'] !== $lockedProduct['location']
                || $form['unit'] !== $lockedProduct['unit']
                || $form['contact_phone'] !== $lockedProduct['contact_phone']
                || $newImagePath !== null;
            $newStatus = $moderatedFieldsChanged || $lockedProduct['status'] !== 'approved' ? 'pending' : 'approved';
            $newImage = $newImagePath ?? $lockedProduct['image_path'];
            $stmt = $pdo->prepare('UPDATE mp_products SET title=?,description=?,category=?,price=?,unit=?,stock=?,location=?,contact_phone=?,image_path=?,status=?,reviewed_by=CASE WHEN ?=1 THEN NULL ELSE reviewed_by END,reviewed_at=CASE WHEN ?=1 THEN NULL ELSE reviewed_at END WHERE id=? AND seller_id=?');
            $stmt->execute([
                $form['title'],
                $form['description'],
                $form['category'],
                $price,
                $form['unit'],
                $stock,
                $form['location'],
                $form['contact_phone'],
                $newImage,
                $newStatus,
                $newStatus === 'pending' ? 1 : 0,
                $newStatus === 'pending' ? 1 : 0,
                $productId,
                $user['id'],
            ]);
            mp_save_wholesale_pricing((int) $productId, (int) $minimumOrderQuantity, $tierPrices);
            $oldImagePath = $newImagePath !== null ? $lockedProduct['image_path'] : null;
            $pdo->commit();
            if ($oldImagePath !== null) mp_remove_upload($oldImagePath);
            flash('success', $newStatus === 'pending'
                ? 'বিজ্ঞাপনটি পরিবর্তিত তথ্য যাচাইয়ের জন্য জমা হয়েছে।'
                : 'বিজ্ঞাপনের তথ্য হালনাগাদ হয়েছে।');
            redirect('my-listings.php');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            mp_remove_upload($newImagePath);
            if ($exception instanceof DomainException || $exception instanceof RuntimeException) {
                $errors[] = $exception->getMessage();
            } elseif ($exception instanceof PDOException) {
                $errors[] = 'তথ্য সংরক্ষণ করা যায়নি।';
            } else {
                throw $exception;
            }
        }
    }
}

$pageTitle = 'বিজ্ঞাপন সম্পাদনা';
require __DIR__ . '/header.php';
?>
<div class="container py-5"><div class="mp-form-wrap mx-auto">
 <span class="mp-kicker">বিক্রেতা কর্নার</span><h1 class="mp-heading">বিজ্ঞাপন সম্পাদনা</h1>
 <p class="text-muted">পণ্যের তথ্য, মজুত ও পাইকারি মূল্য হালনাগাদ করুন। নাম, বিবরণ, ক্যাটাগরি, এলাকা বা ছবি বদলালে পুনরায় যাচাই শেষে বিজ্ঞাপন প্রকাশিত হবে।</p>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <?php if ($product['image_path']): $image = mp_product_image($product); ?><div class="mb-3"><img src="../<?= e($image['path']) ?>" alt="<?= e($product['title']) ?>" class="img-thumbnail" style="max-width:220px;max-height:160px;object-fit:cover"></div><?php endif; ?>
 <form method="post" enctype="multipart/form-data" class="row g-3">
  <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
  <div class="col-md-8"><label class="form-label" for="title">পণ্যের নাম *</label><input class="form-control" id="title" name="title" required maxlength="180" value="<?= e($form['title']) ?>"></div>
  <div class="col-md-4"><label class="form-label" for="category">ক্যাটাগরি *</label><select class="form-select" id="category" name="category" required><?php foreach (array_unique(array_merge(mp_categories(), [$product['category']])) as $category): ?><option value="<?= e($category) ?>" <?= $form['category'] === $category ? 'selected' : '' ?>><?= e($category) ?></option><?php endforeach; ?></select></div>
  <div class="col-12"><label class="form-label" for="description">পণ্যের বিবরণ *</label><textarea class="form-control" id="description" name="description" rows="4" minlength="20" maxlength="5000" required><?= e($form['description']) ?></textarea></div>
  <div class="col-md-4"><label class="form-label" for="price">একক মূল্য (৳) *</label><input type="number" min="0.01" step="0.01" class="form-control" id="price" name="price" required value="<?= e($form['price']) ?>"></div>
  <div class="col-md-4"><label class="form-label" for="unit">একক *</label><input class="form-control" id="unit" name="unit" required maxlength="40" value="<?= e($form['unit']) ?>"></div>
  <div class="col-md-4"><label class="form-label" for="stock">মজুতের পরিমাণ *</label><input type="number" min="0" max="1000000000" class="form-control" id="stock" name="stock" required value="<?= e($form['stock']) ?>"></div>
  <div class="col-md-6"><label class="form-label" for="location">জেলা/এলাকা *</label><input class="form-control" id="location" name="location" required maxlength="120" value="<?= e($form['location']) ?>"></div>
  <div class="col-md-6"><label class="form-label" for="contactPhone">যোগাযোগ নম্বর *</label><input class="form-control" id="contactPhone" name="contact_phone" required maxlength="14" pattern="(\+?88)?01[3-9][0-9]{8}" value="<?= e($form['contact_phone']) ?>"></div>
  <div class="col-12"><hr><h2 class="h5">পাইকারি মূল্য</h2><p class="small text-muted">খালি স্তর আগের প্রযোজ্য মূল্য ব্যবহার করবে। ৫০+, ২০০+, ৫০০+ দামের স্তর ক্রমান্বয়ে সমান বা কম দিন।</p></div>
  <div class="col-md-3"><label class="form-label" for="minimumOrder">সর্বনিম্ন অর্ডার পরিমাণ *</label><input class="form-control" type="number" id="minimumOrder" name="minimum_order_quantity" min="1" max="1000000000" required value="<?= e($form['minimum_order_quantity']) ?>"></div>
  <?php foreach ([50, 200, 500] as $breakpoint): ?><div class="col-md-3"><label class="form-label" for="price<?= $breakpoint ?>"><?= $breakpoint ?>+ একক মূল্য (৳)</label><input class="form-control" type="number" id="price<?= $breakpoint ?>" name="price_<?= $breakpoint ?>" min="0.01" step="0.01" value="<?= e($form['price_' . $breakpoint]) ?>" placeholder="আগের মূল্য"></div><?php endforeach; ?>
  <div class="col-12"><label class="form-label" for="image">নতুন পণ্যের ছবি (ঐচ্ছিক, সর্বোচ্চ ৩ এমবি)</label><input type="file" id="image" class="form-control" name="image" accept="image/jpeg,image/png,image/webp"></div>
  <div class="col-12"><button class="btn btn-success btn-lg" type="submit">পরিবর্তন সংরক্ষণ</button><a class="btn btn-outline-secondary btn-lg ms-2" href="my-listings.php">ফিরে যান</a></div>
 </form>
</div></div>
<?php require __DIR__ . '/footer.php'; ?>
