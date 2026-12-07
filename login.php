<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth.php';
if (current_user()) redirect('index.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $rateLimited = auth_login_is_limited($email);
    $user = null;
    if (!$rateLimited) {
        $stmt = db()->prepare('SELECT id,full_name,email,phone,password_hash,role,status FROM users WHERE email=? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
    }

    if ($rateLimited || !$user || !password_verify($password, $user['password_hash']) || $user['status'] !== 'active') {
        if (!$rateLimited) {
            auth_record_login_failure($email);
        }
        $error = 'ইমেইল অথবা পাসওয়ার্ড সঠিক নয়।';
    } else {
        auth_clear_login_failures($email);
        session_regenerate_id(true);
        unset($user['password_hash']);
        $_SESSION['user'] = $user;
        redirect('index.php');
    }
}

$pageTitle = 'লগইন';
$success = flash('success');
$sessionError = flash('error');
require __DIR__ . '/includes/header.php';
?>
<div class="container py-5">
 <div class="auth-card mx-auto">
  <h1 class="h3 mb-3">লগইন</h1>
  <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>
  <?php if ($sessionError): ?><div class="alert alert-warning"><?= e($sessionError) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="vstack gap-3">
   <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
   <div><label class="form-label" for="email">ইমেইল</label><input class="form-control" id="email" type="email" name="email" required autocomplete="username"></div>
   <div><label class="form-label" for="password">পাসওয়ার্ড</label><input class="form-control" id="password" type="password" name="password" required autocomplete="current-password"></div>
   <button class="btn btn-primary btn-lg" type="submit">লগইন</button>
  </form>
  <p class="mt-3 mb-0">অ্যাকাউন্ট নেই? <a href="register.php">রেজিস্ট্রেশন করুন</a></p>
 </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
