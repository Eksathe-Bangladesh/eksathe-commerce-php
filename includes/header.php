<?php
$pageTitle = $pageTitle ?? APP_NAME;
$user = current_user();
?><!doctype html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="কেনাবেচা মার্কেটপ্লেস এবং পাইকারি ও সরবরাহ চেইন">
<title><?= e($pageTitle) ?></title>
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<link href="assets/vendor/bootstrap.min.css" rel="stylesheet">
<link href="assets/vendor/fonts.css" rel="stylesheet">
<link href="assets/style.css" rel="stylesheet">
<link href="marketplace/assets/marketplace.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark site-nav">
 <div class="container">
  <a class="navbar-brand fw-bold" href="marketplace/index.php">🛍️ কেনাবেচা মার্কেটপ্লেস</a>
  <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="নেভিগেশন মেনু খুলুন"><span class="navbar-toggler-icon"></span></button>
  <div class="navbar-user-area d-flex align-items-center gap-2 ms-auto order-lg-last">
    <?php if ($user): ?>
      <span class="navbar-text d-none d-md-inline"><?= e($user['full_name']) ?></span>
      <form method="post" action="logout.php" class="m-0">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <button class="btn btn-sm btn-light" type="submit">🚪 লগআউট</button>
      </form>
    <?php else: ?>
      <a class="btn btn-sm btn-outline-light" href="login.php">লগইন</a>
      <a class="btn btn-sm btn-light" href="register.php">অ্যাকাউন্ট খুলুন</a>
    <?php endif; ?>
  </div>
  <div class="collapse navbar-collapse" id="mainNav">
   <ul class="navbar-nav me-auto align-items-lg-center gap-lg-2">
    <li class="nav-item"><a class="nav-link" href="marketplace/index.php">🛍️ কেনাবেচা</a></li>
    <li class="nav-item"><a class="nav-link" href="marketplace/wholesale.php">📦 পাইকারি ও সরবরাহ চেইন</a></li>
    <li class="nav-item"><button class="btn btn-sm btn-outline-light" id="themeToggle" type="button">☾ থিম</button></li>
    <?php if ($user): ?>
      <?php if (in_array($user['role'], ['super_admin','management_admin','board_admin','compliance_admin','documentation_admin','system_admin','finance_admin'], true)): ?>
      <li class="nav-item"><a class="nav-link" href="marketplace/admin.php">মার্কেটপ্লেস নিয়ন্ত্রণ</a></li>
      <?php endif; ?>
    <?php endif; ?>
   </ul>
  </div>
 </div>
</nav>
<main>
