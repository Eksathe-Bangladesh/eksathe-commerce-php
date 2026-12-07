<?php
require_once __DIR__ . '/communication_helpers.php';
require_login();
$user = current_user();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_verify();
    $action = $_POST['action'] ?? '';
    if ($action === 'read_all') {
        $stmt = db()->prepare('UPDATE mp_notifications SET read_at=NOW() WHERE user_id=? AND read_at IS NULL');
        $stmt->execute([$user['id']]);
        redirect('notifications.php');
    }
    $notificationIdValue = $_POST['notification_id'] ?? '';
    $notificationId = is_string($notificationIdValue) ? filter_var($notificationIdValue, FILTER_VALIDATE_INT) : false;
    if ($action !== 'open' || !$notificationId || $notificationId < 1) {
        $errors[] = 'নোটিশটি সঠিকভাবে নির্বাচন করুন।';
    } else {
        $stmt = db()->prepare('SELECT link FROM mp_notifications WHERE id=? AND user_id=?');
        $stmt->execute([$notificationId, $user['id']]);
        $link = $stmt->fetchColumn();
        if (!is_string($link)) {
            $errors[] = 'নোটিশটি পাওয়া যায়নি।';
        } elseif (!preg_match('/^[a-z0-9-]+\\.php(?:\\?[a-zA-Z0-9_=&%-]*)?$/D', $link)) {
            $errors[] = 'নোটিশের গন্তব্য সঠিক নয়।';
        } else {
            $stmt = db()->prepare('UPDATE mp_notifications SET read_at=NOW() WHERE id=? AND user_id=?');
            $stmt->execute([$notificationId, $user['id']]);
            redirect($link);
        }
    }
}

$countStmt = db()->prepare('SELECT COUNT(*) FROM mp_notifications WHERE user_id=?');
$countStmt->execute([(int) $user['id']]);
$pagination = mp_page_state((int) $countStmt->fetchColumn(), 20);
$stmt = db()->prepare('SELECT id,title,body,link,read_at,created_at FROM mp_notifications WHERE user_id=? ORDER BY created_at DESC LIMIT ? OFFSET ?');
$stmt->bindValue(1, (int) $user['id'], PDO::PARAM_INT);
$stmt->bindValue(2, $pagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(3, $pagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$notifications = $stmt->fetchAll();
$pageTitle = 'নোটিশ';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4"><h1 class="mp-heading mb-0">নোটিশ</h1><form method="post"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="action" value="read_all"><button class="btn btn-outline-success" type="submit">সব পড়া হয়েছে</button></form></div>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <?php if (!$notifications): ?><div class="mp-empty"><div>🔔</div><h2 class="h4">এখনো কোনো নোটিশ নেই</h2></div><?php else: ?>
  <div class="vstack gap-2">
   <?php foreach ($notifications as $notification): ?>
    <article class="wholesale-panel <?= $notification['read_at'] === null ? 'border-success' : '' ?>">
     <div class="d-flex justify-content-between gap-3"><div><h2 class="h6 mb-1"><?= e($notification['title']) ?></h2><p class="mb-1"><?= e($notification['body']) ?></p><small class="text-muted"><?= e(date('d/m/Y H:i', strtotime($notification['created_at']))) ?><?= $notification['read_at'] === null ? ' · নতুন' : '' ?></small></div>
      <form method="post" class="align-self-center"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="action" value="open"><input type="hidden" name="notification_id" value="<?= (int) $notification['id'] ?>"><button class="btn btn-sm btn-outline-success" type="submit">খুলুন</button></form>
     </div>
    </article>
   <?php endforeach; ?>
  </div>
 <?php endif; ?>
 <?= mp_pagination_markup($pagination['page'], $pagination['page_count']) ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
