<?php
require_once __DIR__ . '/wholesale_helpers.php';
mp_require_seller();

$errors = [];
$form = [
    'title' => '',
    'description' => '',
    'category' => '',
    'price' => '',
    'unit' => '',
    'stock' => '',
    'location' => '',
    'contact_phone' => current_user()['phone'] ?? '',
    'minimum_order_quantity' => '1',
    'price_50' => '',
    'price_200' => '',
    'price_500' => '',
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

    if (mb_strlen($form['title']) < 3 || mb_strlen($form['title']) > 180) $errors[] = 'পণ্যের নাম ৩–১৮০ অক্ষরের মধ্যে দিন।';
    if (mb_strlen($form['description']) < 20 || mb_strlen($form['description']) > 5000) $errors[] = 'বিবরণ ২০–৫০০০ অক্ষরের মধ্যে লিখুন।';
    if (!isset($_FILES['image']) || ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) $errors[] = 'প্রকাশের জন্য পণ্যের বাস্তব ছবি আপলোড করুন।';
    if (!in_array($form['category'], mp_categories(), true)) $errors[] = 'সঠিক ক্যাটাগরি নির্বাচন করুন।';
    if ($price === false || $price <= 0 || $price > 9999999999.99) $errors[] = 'সঠিক একক মূল্য লিখুন।';
    if ($stock === false || $stock < 0 || $stock > 1000000000) $errors[] = 'মজুতের পরিমাণ সঠিক নয়।';
    if (mb_strlen($form['unit']) < 1 || mb_strlen($form['unit']) > 40) $errors[] = 'পণ্যের একক ১–৪০ অক্ষরের মধ্যে লিখুন।';
    if (!mp_valid_phone($form['contact_phone'])) $errors[] = 'বাংলাদেশের সঠিক মোবাইল নম্বর দিন।';
    if ($form['location'] === '' || mb_strlen($form['location']) > 120) $errors[] = 'এলাকা ১–১২০ অক্ষরের মধ্যে লিখুন।';
    if ($minimumOrderQuantity === false || $minimumOrderQuantity < 1 || $minimumOrderQuantity > 1000000000 || ($stock !== false && $stock > 0 && $minimumOrderQuantity > $stock)) $errors[] = 'সর্বনিম্ন অর্ডার পরিমাণ সঠিক নয় বা মজুতের চেয়ে বেশি।';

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
        $imagePath = null;
        try {
            $imagePath = mp_upload('image');
            $pdo = db();
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("INSERT INTO mp_products (seller_id,title,description,category,price,unit,stock,location,contact_phone,image_path,status) VALUES (?,?,?,?,?,?,?,?,?,?,'pending')");
            $stmt->execute([current_user()['id'], $form['title'], $form['description'], $form['category'], $price, $form['unit'], $stock, $form['location'], $form['contact_phone'], $imagePath]);
            $productId = (int) $pdo->lastInsertId();
            mp_save_wholesale_pricing($productId, (int) $minimumOrderQuantity, $tierPrices);
            $pdo->commit();
            flash('success', 'আপনার পণ্যের বিজ্ঞাপন জমা হয়েছে। যাচাই শেষে প্রকাশ করা হবে।');
            redirect('my-listings.php');
        } catch (Throwable $exception) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            mp_remove_upload($imagePath);
            if ($exception instanceof PDOException) {
                $errors[] = 'তথ্য সংরক্ষণ করা যায়নি।';
            } elseif ($exception instanceof DomainException || $exception instanceof RuntimeException) {
                $errors[] = $exception->getMessage();
            } else {
                $errors[] = 'তথ্য সংরক্ষণ করা যায়নি।';
            }
        }
    }
}

$pageTitle = 'পণ্য বিক্রির বিজ্ঞাপন';
require __DIR__ . '/header.php';
?>
<div class="container py-5"><div class="mp-form-wrap mx-auto">
 <span class="mp-kicker">বিক্রেতা কর্নার</span><h1 class="mp-heading">নতুন পণ্য তালিকাভুক্ত করুন</h1>
 <p class="text-muted">সঠিক তথ্য ও বাস্তব ছবি দিন। প্রকাশের আগে বিজ্ঞাপন যাচাই করা হবে।</p>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <form method="post" enctype="multipart/form-data" class="row g-3">
  <input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>">
  <div class="col-md-8"><label class="form-label" for="title">পণ্যের নাম *</label><input class="form-control" id="title" name="title" required maxlength="180" value="<?= e($form['title']) ?>"></div>
  <div class="col-md-4"><label class="form-label" for="category">ক্যাটাগরি *</label><select class="form-select" id="category" name="category" required><option value="">নির্বাচন করুন</option><?php foreach (mp_categories() as $category): ?><option value="<?= e($category) ?>" <?= $form['category'] === $category ? 'selected' : '' ?>><?= e($category) ?></option><?php endforeach; ?></select></div>
  <div class="col-12"><label class="form-label" for="description">পণ্যের বিবরণ *</label><textarea class="form-control" id="description" name="description" rows="4" minlength="20" maxlength="5000" required><?= e($form['description']) ?></textarea></div>
  <div class="col-md-4"><label class="form-label" for="price">একক মূল্য (৳) *</label><input type="number" min="0.01" step="0.01" class="form-control" id="price" name="price" required value="<?= e($form['price']) ?>"></div>
  <div class="col-md-4"><label class="form-label" for="unit">একক (পিস/কেজি/বস্তা) *</label><input class="form-control" id="unit" name="unit" required maxlength="40" value="<?= e($form['unit']) ?>" placeholder="যেমন: পিস"></div>
  <div class="col-md-4"><label class="form-label" for="stock">মজুতের পরিমাণ *</label><input type="number" min="0" class="form-control" id="stock" name="stock" required value="<?= e($form['stock']) ?>"></div>
  <div class="col-md-6"><label class="form-label" for="location">জেলা/এলাকা *</label><input class="form-control" id="location" name="location" required maxlength="120" value="<?= e($form['location']) ?>"></div>
  <div class="col-md-6"><label class="form-label" for="contactPhone">যোগাযোগ নম্বর *</label><input class="form-control" id="contactPhone" name="contact_phone" required maxlength="14" pattern="(\+?88)?01[3-9][0-9]{8}" value="<?= e($form['contact_phone']) ?>"></div>
  <div class="col-12"><hr><h2 class="h5">পাইকারি মূল্য</h2><p class="small text-muted">খালি স্তর আগের প্রযোজ্য মূল্য ব্যবহার করবে। ৫০+, ২০০+, ৫০০+ দামের স্তর ক্রমান্বয়ে সমান বা কম দিন।</p></div>
  <div class="col-md-3"><label class="form-label" for="minimumOrder">সর্বনিম্ন অর্ডার পরিমাণ *</label><input class="form-control" type="number" id="minimumOrder" name="minimum_order_quantity" min="1" required value="<?= e($form['minimum_order_quantity']) ?>"></div>
  <?php foreach ([50, 200, 500] as $breakpoint): ?>
   <div class="col-md-3"><label class="form-label" for="price<?= $breakpoint ?>"><?= $breakpoint ?>+ একক মূল্য (৳)</label><input class="form-control" type="number" id="price<?= $breakpoint ?>" name="price_<?= $breakpoint ?>" min="0.01" step="0.01" value="<?= e($form['price_' . $breakpoint]) ?>" placeholder="আগের মূল্য"></div>
  <?php endforeach; ?>
  <div class="col-12"><label class="form-label" for="image">পণ্যের বাস্তব ছবি * (সর্বোচ্চ ৩ এমবি)</label><input type="file" id="image" class="form-control" name="image" accept="image/jpeg,image/png,image/webp" required></div>
  <div class="col-12"><button class="btn btn-success btn-lg" type="submit">যাচাইয়ের জন্য জমা দিন</button><a class="btn btn-outline-secondary btn-lg ms-2" href="index.php">বাতিল</a></div>
 </form>
</div></div>
<?php require __DIR__ . '/footer.php'; ?>
