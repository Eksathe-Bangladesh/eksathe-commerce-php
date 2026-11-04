<?php
require_once dirname(__DIR__).'/config.php';
function mp_require_seller(): void { require_login(); if ((current_user()['status']??'')!=='active') app_abort(403, 'আপনার অ্যাকাউন্ট সক্রিয় নয়।'); }
function mp_csrf(): string { return csrf_token(); }
function mp_verify(): void { verify_csrf(); }
function mp_valid_phone(string $phone): bool { return (bool) preg_match('/^(?:\+?88)?01[3-9][0-9]{8}$/', $phone); }
function mp_upload(string $field): ?string {
 if (empty($_FILES[$field]) || $_FILES[$field]['error']===UPLOAD_ERR_NO_FILE) return null;
 $f=$_FILES[$field]; if($f['error']!==UPLOAD_ERR_OK || $f['size']>3*1024*1024) throw new RuntimeException('ছবির আকার ৩ এমবির মধ্যে হতে হবে।');
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
 $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;
 if(!$ext) throw new RuntimeException('শুধু JPG, PNG অথবা WEBP ছবি আপলোড করুন।');
 $dir=dirname(__DIR__).'/uploads/marketplace';
 if(!is_dir($dir) && !mkdir($dir,0755,true) && !is_dir($dir)) throw new RuntimeException('ছবি সংরক্ষণের ফোল্ডার তৈরি করা যায়নি।');
 $name=bin2hex(random_bytes(16)).'.'.$ext;
 if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$name)) throw new RuntimeException('ছবি আপলোড করা যায়নি।');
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
