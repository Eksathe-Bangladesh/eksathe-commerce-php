<?php
require_once dirname(__DIR__).'/config.php';
function mp_require_seller(): void { require_login(); if ((current_user()['status']??'')!=='active') app_abort(403, 'আপনার অ্যাকাউন্ট সক্রিয় নয়।'); }
function mp_csrf(): string { return csrf_token(); }
function mp_verify(): void { verify_csrf(); }
function mp_valid_phone(string $phone): bool { return (bool) preg_match('/^(?:\+?88)?01[3-9][0-9]{8}$/', $phone); }
function mp_page_state(int $total, int $perPage = 20, string $parameter = 'page'): array {
 if ($perPage < 1) throw new InvalidArgumentException('Page size must be positive.');
 $pageValue = filter_var($_GET[$parameter] ?? '1', FILTER_VALIDATE_INT);
 $pageCount = max(1, (int) ceil(max(0, $total) / $perPage));
 $page = max(1, $pageValue === false ? 1 : $pageValue);
 $page = min($page, $pageCount);
 return ['page' => $page, 'page_count' => $pageCount, 'per_page' => $perPage, 'offset' => ($page - 1) * $perPage];
}
function mp_pagination_markup(int $page, int $pageCount, string $parameter = 'page'): string {
 if ($pageCount <= 1) return '';
 $query = $_GET;
 unset($query[$parameter]);
 $html = '<nav aria-label="পৃষ্ঠা নির্বাচন"><ul class="pagination justify-content-center flex-wrap">';
 if ($page > 1) {
  $query[$parameter] = $page - 1;
  $html .= '<li class="page-item"><a class="page-link" href="' . e('?' . http_build_query($query)) . '">আগের</a></li>';
 }
 for ($number = max(1, $page - 2); $number <= min($pageCount, $page + 2); $number++) {
  $query[$parameter] = $number;
  $html .= '<li class="page-item' . ($number === $page ? ' active' : '') . '"><a class="page-link" href="' . e('?' . http_build_query($query)) . '"' . ($number === $page ? ' aria-current="page"' : '') . '>' . $number . '</a></li>';
 }
 if ($page < $pageCount) {
  $query[$parameter] = $page + 1;
  $html .= '<li class="page-item"><a class="page-link" href="' . e('?' . http_build_query($query)) . '">পরের</a></li>';
 }
 return $html . '</ul></nav>';
}
function mp_upload(string $field): ?string {
 if (empty($_FILES[$field]) || $_FILES[$field]['error']===UPLOAD_ERR_NO_FILE) return null;
 $f=$_FILES[$field]; if($f['error']!==UPLOAD_ERR_OK || $f['size']<1 || $f['size']>3*1024*1024) throw new RuntimeException('ছবির আকার ৩ এমবির মধ্যে হতে হবে।');
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
 $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;
 if(!$ext) throw new RuntimeException('শুধু JPG, PNG অথবা WEBP ছবি আপলোড করুন।');
 $imageInfo=@getimagesize($f['tmp_name']);
 if(!$imageInfo || ($imageInfo['mime']??'')!==$mime || $imageInfo[0]<1 || $imageInfo[1]<1 || $imageInfo[0]>8000 || $imageInfo[1]>8000 || $imageInfo[0]*$imageInfo[1]>40000000) throw new RuntimeException('সঠিক মাপের JPG, PNG অথবা WEBP ছবি আপলোড করুন।');
 $dir=dirname(__DIR__).'/uploads/marketplace';
 if(!is_dir($dir) && !mkdir($dir,0755,true) && !is_dir($dir)) throw new RuntimeException('ছবি সংরক্ষণের ফোল্ডার তৈরি করা যায়নি।');
 if($mime==='image/webp' && extension_loaded('gd') && function_exists('imagecreatefromstring') && !function_exists('imagewebp')) $ext='jpg';
 $name=bin2hex(random_bytes(16)).'.'.$ext;
 $target=$dir.'/'.$name;
 if(extension_loaded('gd') && function_exists('imagecreatefromstring')) {
  $imageData=file_get_contents($f['tmp_name']);
  $image=$imageData===false ? false : @imagecreatefromstring($imageData);
  if($image===false) throw new RuntimeException('ছবিটি পড়া যাচ্ছে না। অন্য ছবি দিন।');
  $temporary=tempnam($dir,'.upload-');
  if($temporary===false) { imagedestroy($image); throw new RuntimeException('ছবি সংরক্ষণের ফোল্ডার তৈরি করা যায়নি।'); }
  $encoded=false;
  try {
   if($mime==='image/jpeg') $encoded=imagejpeg($image,$temporary,85);
   elseif($mime==='image/png') { imagealphablending($image,false); imagesavealpha($image,true); $encoded=imagepng($image,$temporary,6); }
   elseif($mime==='image/webp' && function_exists('imagewebp')) $encoded=imagewebp($image,$temporary,85);
   elseif($mime==='image/webp') $encoded=imagejpeg($image,$temporary,85);
  } finally { imagedestroy($image); }
  if(!$encoded || !rename($temporary,$target)) { if(is_file($temporary)) unlink($temporary); throw new RuntimeException('ছবি সংরক্ষণ করা যায়নি।'); }
 } elseif(!move_uploaded_file($f['tmp_name'],$target)) {
  throw new RuntimeException('ছবি আপলোড করা যায়নি।');
 }
 return 'uploads/marketplace/'.$name;
}
function mp_remove_upload(?string $relativePath): void {
 if(!$relativePath || !str_starts_with($relativePath, 'uploads/marketplace/')) return;
 $root=realpath(dirname(__DIR__).'/uploads/marketplace');
 $file=realpath(dirname(__DIR__).'/'.$relativePath);
 if($root && $file && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && is_file($file)) unlink($file);
}
function mp_categories(): array {
 $stmt=db()->prepare('SELECT name FROM mp_categories WHERE is_active=1 ORDER BY name');
 $stmt->execute();
 return $stmt->fetchAll(PDO::FETCH_COLUMN);
}
function mp_product_image(array $product): array {
 $storedPath=$product['image_path']??null;
 $projectRoot=realpath(dirname(__DIR__));
 $imageRoot=realpath(dirname(__DIR__).'/uploads/marketplace');
 $isDemoPlaceholder=is_string($storedPath) && preg_match('~^uploads/marketplace/demo-product-p\d{3}\.jpg$~D',$storedPath)===1;
 if($isDemoPlaceholder && preg_match('~demo-product-(p\d{3})\.jpg$~D',$storedPath,$matches)===1) {
  $samplePath='marketplace/assets/product-images/listings/demo-product-'.$matches[1].'.jpg';
  $sampleRoot=realpath(__DIR__.'/assets/product-images/listings');
  $sampleFile=$projectRoot ? realpath($projectRoot.DIRECTORY_SEPARATOR.$samplePath) : false;
  if($sampleRoot && $sampleFile && str_starts_with($sampleFile,$sampleRoot.DIRECTORY_SEPARATOR) && is_file($sampleFile)) {
   return ['path'=>$samplePath,'is_sample'=>true,'label'=>'পণ্যের নমুনা ছবি'];
  }
 }
 $isListingSample=is_string($storedPath) && preg_match('~^marketplace/assets/product-images/listings/(?:demo-product-p\d{3}|sample-[a-z0-9-]+)\.jpg$~D',$storedPath)===1;
 if($isListingSample && $projectRoot) {
  $sampleRoot=realpath(__DIR__.'/assets/product-images/listings');
  $sampleFile=realpath($projectRoot.DIRECTORY_SEPARATOR.$storedPath);
  if($sampleRoot && $sampleFile && str_starts_with($sampleFile,$sampleRoot.DIRECTORY_SEPARATOR) && is_file($sampleFile)) {
   return ['path'=>$storedPath,'is_sample'=>true,'label'=>'পণ্যের নমুনা ছবি'];
  }
 }
 if(!$isDemoPlaceholder && is_string($storedPath) && $storedPath!=='' && $projectRoot && $imageRoot) {
  $file=realpath($projectRoot.DIRECTORY_SEPARATOR.str_replace(['/', '\\'],DIRECTORY_SEPARATOR,$storedPath));
  if($file && str_starts_with($file,$imageRoot.DIRECTORY_SEPARATOR) && is_file($file)) {
   return ['path'=>$storedPath,'is_sample'=>false,'label'=>''];
  }
 }

 $legacyDemoImages=[
  'এলইডি বাল্ব'=>'p001',
  'সার্জ প্রটেকশন মাল্টিপ্লাগ'=>'p003',
  'সৌর চার্জের জরুরি বাতি'=>'p005',
  'ব্লুটুথ স্পিকার'=>'p006',
  'বিশ হাজার এমএএইচ পাওয়ার ব্যাংক'=>'p008',
  'ডুয়াল ব্যান্ড ওয়াই-ফাই রাউটার'=>'p010',
  'তারবিহীন ইয়ারবাড'=>'p011',
  'সুতির পাঞ্জাবি'=>'p013',
  'নকশি সুতির কুর্তি'=>'p014',
  'শিশুদের পোশাক সেট'=>'p016',
  'চামড়ার স্যান্ডেল'=>'p018',
  'কাঠের ডাইনিং চেয়ার'=>'p019',
  'সুতির বিছানার চাদর'=>'p021',
  'রান্নাঘরের স্টিল র‍্যাক'=>'p023',
  'মেলামাইন ডিনার সেট'=>'p024',
  'মৃদু ফেসওয়াশ'=>'p026',
  'এসপিএফ সানস্ক্রিন'=>'p027',
  'প্রাথমিক চিকিৎসা বাক্স'=>'p029',
  'এমএস রড'=>'p031',
  'পিভিসি পানির পাইপ'=>'p032',
  'বৈদ্যুতিক কপার তারের কয়েল'=>'p034',
  'হার্ডকভার নোটবুক'=>'p036',
  'বলপেনের বাক্স'=>'p037',
  'লেজার প্রিন্টার টোনার'=>'p039',
  'নাজিরশাইল চাল'=>'p040',
  'ঘানি ভাঙা সরিষার তেল'=>'p042',
  'খাঁটি ফুলের মধু'=>'p044',
  'রান্নার মসলা মিশ্রণ'=>'p045',
  'বাংলা উপন্যাস সংকলন'=>'p047',
  'বাংলা কবিতার অডিও সংকলন'=>'p050',
  'মোটরসাইকেল টিউবলেস টায়ার'=>'p052',
  'চার-স্ট্রোক ইঞ্জিন অয়েল'=>'p053',
  '১২ ভোল্ট মোটরসাইকেল ব্যাটারি'=>'p055',
  'প্লাস্টিক পানির ড্রাম'=>'p057',
  'মাটির ফুলের টব'=>'p058',
  'বাঁশের মাদুর'=>'p060',
 ];
 $demoImageKey=$legacyDemoImages[$product['title']??'']??null;
 if($demoImageKey!==null && $projectRoot) {
  $samplePath='marketplace/assets/product-images/listings/demo-product-'.$demoImageKey.'.jpg';
  $sampleRoot=realpath(__DIR__.'/assets/product-images/listings');
  $sampleFile=realpath($projectRoot.DIRECTORY_SEPARATOR.$samplePath);
  if($sampleRoot && $sampleFile && str_starts_with($sampleFile,$sampleRoot.DIRECTORY_SEPARATOR) && is_file($sampleFile)) {
   return ['path'=>$samplePath,'is_sample'=>true,'label'=>'পণ্যের নমুনা ছবি'];
  }
 }

 $categoryImages=[
  'ইলেকট্রনিক্স'=>'electronics.jpg',
  'মোবাইল ও কম্পিউটার'=>'mobile-computers.jpg',
  'ফ্যাশন ও পোশাক'=>'fashion.jpg',
  'ঘর ও আসবাবপত্র'=>'home-living.jpg',
  'স্বাস্থ্য ও সৌন্দর্য'=>'health-beauty.jpg',
  'শিল্প ও নির্মাণ সামগ্রী'=>'construction.jpg',
  'অফিস ও স্টেশনারি'=>'office-stationery.jpg',
  'খাদ্য ও পানীয়'=>'food-drink.jpg',
  'বই ও মিডিয়া'=>'books-media.jpg',
  'যানবাহন ও যন্ত্রাংশ'=>'vehicles-parts.jpg',
 ];
 $image=$categoryImages[$product['category']??'']??'other.jpg';
 return ['path'=>'marketplace/assets/product-images/'.$image,'is_sample'=>true,'label'=>'ক্যাটাগরির নমুনা ছবি'];
}

function mp_cart_count(int $userId): int {
 $stmt=db()->prepare('SELECT COALESCE(SUM(quantity),0) FROM mp_cart_items WHERE user_id=?');
 $stmt->execute([$userId]);
 return (int)$stmt->fetchColumn();
}

function mp_add_to_cart(int $userId, int $productId, int $quantity): void {
 if ($quantity < 1) throw new DomainException('সঠিক পরিমাণ নির্বাচন করুন।');

 $pdo=db();
 $pdo->beginTransaction();
 try {
  $stmt=$pdo->prepare("SELECT stock FROM mp_products WHERE id=? AND status='approved' FOR UPDATE");
  $stmt->execute([$productId]);
  $product=$stmt->fetch();
  if (!$product || (int)$product['stock'] < 1) throw new DomainException('পণ্যটি এখন মজুত নেই।');

  $stmt=$pdo->prepare('SELECT quantity FROM mp_cart_items WHERE user_id=? AND product_id=? FOR UPDATE');
  $stmt->execute([$userId,$productId]);
  $current=$stmt->fetchColumn();
  $newQuantity=(int)$current+$quantity;
  if ($newQuantity > (int)$product['stock']) throw new DomainException('কার্টের মোট পরিমাণ বর্তমান মজুতের চেয়ে বেশি হতে পারবে না।');

  if ($current === false) {
   $stmt=$pdo->prepare('INSERT INTO mp_cart_items (user_id,product_id,quantity) VALUES (?,?,?)');
   $stmt->execute([$userId,$productId,$quantity]);
  } else {
   $stmt=$pdo->prepare('UPDATE mp_cart_items SET quantity=? WHERE user_id=? AND product_id=?');
   $stmt->execute([$newQuantity,$userId,$productId]);
  }
  $pdo->commit();
 } catch (Throwable $exception) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  throw $exception;
 }
}

function mp_update_cart_quantity(int $userId, int $productId, int $quantity): void {
 if ($quantity < 1) throw new DomainException('সঠিক পরিমাণ নির্বাচন করুন।');

 $pdo=db();
 $pdo->beginTransaction();
 try {
  $stmt=$pdo->prepare("SELECT stock FROM mp_products WHERE id=? AND status='approved' FOR UPDATE");
  $stmt->execute([$productId]);
  $product=$stmt->fetch();
  if (!$product || $quantity > (int)$product['stock']) throw new DomainException('পণ্যটি আর পাওয়া যাচ্ছে না অথবা মজুতের চেয়ে বেশি পরিমাণ দেওয়া হয়েছে।');

  $stmt=$pdo->prepare('UPDATE mp_cart_items SET quantity=? WHERE user_id=? AND product_id=?');
  $stmt->execute([$quantity,$userId,$productId]);
  if ($stmt->rowCount() === 0) {
   $stmt=$pdo->prepare('SELECT 1 FROM mp_cart_items WHERE user_id=? AND product_id=?');
   $stmt->execute([$userId,$productId]);
   if (!$stmt->fetchColumn()) throw new DomainException('কার্টের পণ্যটি পাওয়া যায়নি।');
  }
  $pdo->commit();
 } catch (Throwable $exception) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  throw $exception;
 }
}

function mp_add_to_wishlist(int $userId, int $productId): void {
 $pdo=db();
 $stmt=$pdo->prepare("SELECT id FROM mp_products WHERE id=? AND status='approved'");
 $stmt->execute([$productId]);
 if (!$stmt->fetchColumn()) throw new DomainException('পণ্যটি পাওয়া যায়নি।');

 $stmt=$pdo->prepare('INSERT IGNORE INTO mp_wishlist_items (user_id,product_id) VALUES (?,?)');
 $stmt->execute([$userId,$productId]);
}
