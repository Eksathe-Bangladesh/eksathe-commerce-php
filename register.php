<?php
require_once __DIR__ . '/config.php';
if (current_user()) redirect('index.php');

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim((string)($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if (mb_strlen($name) < 2 || mb_strlen($name) > 150) $errors[] = 'নাম সঠিকভাবে লিখুন।';
    if (mb_strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'সঠিক ইমেইল (সর্বোচ্চ ১৯০ অক্ষর) দিন।';
    if (!preg_match('/^(?:\+?88)?01[3-9][0-9]{8}$/', $phone)) $errors[] = 'বাংলাদেশের সঠিক মোবাইল নম্বর দিন।';
    if (strlen($password) < 10 || strlen($password) > 128) $errors[] = 'পাসওয়ার্ড ১০ থেকে ১২৮ অক্ষরের মধ্যে হতে হবে।';

    if (!$errors) {
        try {
            $stmt = db()->prepare("INSERT INTO users (full_name,email,phone,password_hash,role,status) VALUES (?,?,?,?, 'guest','active')");
            $stmt->execute([$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT)]);
            flash('success', 'অ্যাকাউন্ট তৈরি হয়েছে। এখন লগইন করে ব্যবহার শুরু করুন।');
            redirect('login.php');
        } catch (PDOException $ex) {
            $errors[] = 'এই ইমেইলটি আগে ব্যবহার করা হয়েছে অথবা অ্যাকাউন্ট তৈরি করা যায়নি।';
        }
    }
}

$pageTitle = 'অ্যাকাউন্ট খুলুন';
require __DIR__ . '/includes/header.php';
?>
<div class="container py-5">
 <div class="auth-card mx-auto">
  <h1 class="h3 mb-3">অ্যাকাউন্ট খুলুন</h1>
  <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endforeach; ?>
  <form method="post" class="vstack gap-3">
   <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
   <div><label class="form-label" for="fullName">পূর্ণ নাম</label><input class="form-control" id="fullName" name="full_name" required maxlength="150" value="<?= e($_POST['full_name'] ?? '') ?>"></div>
   <div><label class="form-label" for="email">ইমেইল</label><input class="form-control" id="email" type="email" name="email" required maxlength="190" value="<?= e($_POST['email'] ?? '') ?>"></div>
   <div><label class="form-label" for="phone">মোবাইল</label><input class="form-control" id="phone" name="phone" required maxlength="14" pattern="(\+?88)?01[3-9][0-9]{8}" value="<?= e($_POST['phone'] ?? '') ?>"></div>
   <div><label class="form-label" for="password">পাসওয়ার্ড (১০–১২৮ অক্ষর)</label><input class="form-control" id="password" type="password" name="password" required minlength="10" maxlength="128"></div>
   <button class="btn btn-primary btn-lg" type="submit">রেজিস্ট্রেশন</button>
  </form>
  <p class="mt-3 mb-0">অ্যাকাউন্ট আছে? <a href="login.php">লগইন করুন</a></p>
 </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
