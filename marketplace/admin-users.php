<?php
require_once __DIR__ . '/helpers.php';
require_admin();
$admin = current_user();
$errors = [];
$success = flash('success');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_verify();
    $targetValue = $_POST['user_id'] ?? '';
    $status = $_POST['status'] ?? '';
    $targetId = is_string($targetValue) ? filter_var($targetValue, FILTER_VALIDATE_INT) : false;
    if (!$targetId || $targetId < 1 || !in_array($status, ['active', 'suspended', 'pending'], true)) {
        $errors[] = 'ব্যবহারকারীর তথ্য সঠিক নয়।';
    } elseif ($targetId === (int) $admin['id']) {
        $errors[] = 'নিজের অ্যাকাউন্টের অবস্থা এই পৃষ্ঠা থেকে বদলানো যাবে না।';
    } else {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT role,status FROM users WHERE id=? FOR UPDATE');
            $stmt->execute([$targetId]);
            $target = $stmt->fetch();
            if (!$target || $target['role'] !== 'guest') {
                throw new DomainException('শুধু সাধারণ ব্যবহারকারীর অ্যাকাউন্টের অবস্থা বদলানো যাবে; প্রশাসনিক role অপরিবর্তিত থাকে।');
            }
            $stmt = $pdo->prepare('UPDATE users SET status=? WHERE id=? AND role=\'guest\'');
            $stmt->execute([$status, $targetId]);
            $stmt = $pdo->prepare('INSERT INTO audit_logs (actor_user_id,action,entity_type,entity_id,details) VALUES (?,?,?,?,?)');
            $stmt->execute([(int) $admin['id'], 'user_status_updated', 'user', $targetId, json_encode(['from' => $target['status'], 'to' => $status], JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            flash('success', 'ব্যবহারকারীর অ্যাকাউন্টের অবস্থা হালনাগাদ হয়েছে।');
            redirect('admin-users.php');
        } catch (DomainException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $exception->getMessage();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }
}

$searchValue = $_GET['q'] ?? '';
$search = is_string($searchValue) ? trim($searchValue) : '';
$searchPattern = $search !== '' ? '%' . $search . '%' : null;
$countStmt = db()->prepare('SELECT COUNT(*) FROM users WHERE (? IS NULL OR full_name LIKE ? OR email LIKE ? OR phone LIKE ?)');
$countStmt->execute([$searchPattern, $searchPattern, $searchPattern, $searchPattern]);
$pagination = mp_page_state((int) $countStmt->fetchColumn(), 25);
$stmt = db()->prepare("SELECT id,full_name,email,phone,role,status,created_at FROM users WHERE (? IS NULL OR full_name LIKE ? OR email LIKE ? OR phone LIKE ?) ORDER BY created_at DESC LIMIT ? OFFSET ?");
$stmt->bindValue(1, $searchPattern, $searchPattern === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$stmt->bindValue(2, $searchPattern, $searchPattern === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$stmt->bindValue(3, $searchPattern, $searchPattern === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$stmt->bindValue(4, $searchPattern, $searchPattern === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$stmt->bindValue(5, $pagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(6, $pagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$users = $stmt->fetchAll();
$pageTitle = 'ব্যবহারকারী পরিচালনা';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><span class="mp-kicker">অ্যাডমিন</span><h1 class="mp-heading mb-0">ব্যবহারকারী পরিচালনা</h1></div><a class="btn btn-outline-success" href="admin-dashboard.php">ড্যাশবোর্ড</a></div>
 <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <form method="get" class="row g-2 mb-3"><div class="col-md-6"><label class="visually-hidden" for="userSearch">ব্যবহারকারী খুঁজুন</label><input class="form-control" id="userSearch" name="q" value="<?= e($search) ?>" placeholder="নাম, ইমেইল বা ফোন"></div><div class="col-auto"><button class="btn btn-success">খুঁজুন</button></div></form>
 <div class="table-responsive admin-table"><table class="table align-middle"><thead><tr><th>ব্যবহারকারী</th><th>ফোন</th><th>Role</th><th>অবস্থা</th><th>নিবন্ধন</th><th></th></tr></thead><tbody>
  <?php foreach ($users as $account): ?><tr><td><?= e($account['full_name']) ?><div class="small text-muted"><?= e($account['email']) ?></div></td><td><?= e($account['phone']) ?></td><td><?= e($account['role']) ?></td><td><?= e(['active' => 'সক্রিয়', 'pending' => 'অপেক্ষমাণ', 'suspended' => 'স্থগিত'][$account['status']] ?? $account['status']) ?></td><td><?= e(date('d/m/Y', strtotime($account['created_at']))) ?></td><td>
   <?php if ($account['role'] === 'guest' && (int) $account['id'] !== (int) $admin['id']): ?><form method="post" class="d-flex gap-2"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="user_id" value="<?= (int) $account['id'] ?>"><label class="visually-hidden" for="userStatus<?= (int) $account['id'] ?>">অ্যাকাউন্টের অবস্থা</label><select class="form-select form-select-sm" id="userStatus<?= (int) $account['id'] ?>" name="status"><?php foreach (['active' => 'সক্রিয়', 'pending' => 'অপেক্ষমাণ', 'suspended' => 'স্থগিত'] as $value => $label): ?><option value="<?= e($value) ?>" <?= $account['status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select><button class="btn btn-sm btn-outline-success" type="submit">সংরক্ষণ</button></form>
   <?php else: ?><span class="small text-muted">Role/নিজের অ্যাকাউন্ট সুরক্ষিত</span><?php endif; ?>
  </td></tr><?php endforeach; ?>
  <?php if (!$users): ?><tr><td colspan="6" class="text-center">কোনো ব্যবহারকারী পাওয়া যায়নি।</td></tr><?php endif; ?>
 </tbody></table></div>
 <?= mp_pagination_markup($pagination['page'], $pagination['page_count']) ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
