<?php
require_once __DIR__ . '/helpers.php';
require_admin();
$admin = current_user();
$errors = [];
$success = flash('success');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mp_verify();
    $action = $_POST['action'] ?? '';
    $idValue = $_POST['category_id'] ?? '';
    $id = is_string($idValue) ? filter_var($idValue, FILTER_VALIDATE_INT) : false;
    if ($action === 'toggle' && $id && $id > 0) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT name,is_active FROM mp_categories WHERE id=? FOR UPDATE');
            $stmt->execute([$id]);
            $category = $stmt->fetch();
            if (!$category) throw new DomainException('ক্যাটাগরিটি পাওয়া যায়নি।');
            $active = (int) $category['is_active'] === 1 ? 0 : 1;
            $stmt = $pdo->prepare('UPDATE mp_categories SET is_active=? WHERE id=?');
            $stmt->execute([$active, $id]);
            $stmt = $pdo->prepare('INSERT INTO audit_logs (actor_user_id,action,entity_type,entity_id,details) VALUES (?,?,?,?,?)');
            $stmt->execute([(int) $admin['id'], 'category_status_updated', 'category', $id, json_encode(['name' => $category['name'], 'is_active' => $active], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            flash('success', $active ? 'ক্যাটাগরি চালু হয়েছে।' : 'ক্যাটাগরি বন্ধ হয়েছে; পুরোনো পণ্যের তথ্য অক্ষত আছে।');
            redirect('admin-categories.php');
        } catch (DomainException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $exception->getMessage();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    } elseif ($action === 'save') {
        $nameValue = $_POST['name'] ?? '';
        $name = is_string($nameValue) ? trim($nameValue) : '';
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors[] = 'ক্যাটাগরির নাম ২–১০০ অক্ষরের মধ্যে লিখুন।';
        } elseif ($idValue !== '' && (!$id || $id < 1)) {
            $errors[] = 'ক্যাটাগরিটি সঠিকভাবে নির্বাচন করুন।';
        } else {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                if ($id) {
                    $stmt = $pdo->prepare('SELECT name FROM mp_categories WHERE id=? FOR UPDATE');
                    $stmt->execute([$id]);
                    $oldName = $stmt->fetchColumn();
                    if (!is_string($oldName)) throw new DomainException('ক্যাটাগরিটি পাওয়া যায়নি।');
                    $stmt = $pdo->prepare('UPDATE mp_categories SET name=? WHERE id=?');
                    $stmt->execute([$name, $id]);
                    if ($oldName !== $name) {
                        $stmt = $pdo->prepare('UPDATE mp_products SET category=? WHERE category=?');
                        $stmt->execute([$name, $oldName]);
                    }
                    $entityId = (int) $id;
                    $actionName = 'category_renamed';
                } else {
                    $stmt = $pdo->prepare('INSERT INTO mp_categories (name) VALUES (?)');
                    $stmt->execute([$name]);
                    $entityId = (int) $pdo->lastInsertId();
                    $actionName = 'category_created';
                }
                $stmt = $pdo->prepare('INSERT INTO audit_logs (actor_user_id,action,entity_type,entity_id,details) VALUES (?,?,?,?,?)');
                $stmt->execute([(int) $admin['id'], $actionName, 'category', $entityId, json_encode(['name' => $name], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
                $pdo->commit();
                flash('success', 'ক্যাটাগরি সংরক্ষণ হয়েছে।');
                redirect('admin-categories.php');
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if ((string) $exception->getCode() === '23000') {
                    $errors[] = 'এই নামে ক্যাটাগরি আগে থেকেই আছে।';
                } else {
                    throw $exception;
                }
            } catch (DomainException $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errors[] = $exception->getMessage();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $exception;
            }
        }
    } else {
        $errors[] = 'অনুরোধটি সঠিক নয়।';
    }
}

$stmt = db()->prepare('SELECT c.id,c.name,c.is_active,COUNT(p.id) AS product_count FROM mp_categories c LEFT JOIN mp_products p ON p.category=c.name GROUP BY c.id ORDER BY c.name');
$stmt->execute();
$categories = $stmt->fetchAll();
$pageTitle = 'ক্যাটাগরি পরিচালনা';
require __DIR__ . '/header.php';
?>
<div class="container py-5">
 <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><span class="mp-kicker">অ্যাডমিন</span><h1 class="mp-heading mb-0">ক্যাটাগরি পরিচালনা</h1></div><a class="btn btn-outline-success" href="admin-dashboard.php">ড্যাশবোর্ড</a></div>
 <?php if ($success): ?><div class="alert alert-success" role="status"><?= e($success) ?></div><?php endif; ?>
 <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endforeach; ?>
 <section class="wholesale-panel mb-4"><h2 class="h5">নতুন ক্যাটাগরি</h2><form method="post" class="d-flex gap-2"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="action" value="save"><label class="visually-hidden" for="categoryName">ক্যাটাগরির নাম</label><input class="form-control" id="categoryName" name="name" maxlength="100" required><button class="btn btn-success text-nowrap" type="submit">যোগ করুন</button></form></section>
 <div class="vstack gap-2"><?php foreach ($categories as $category): ?><article class="wholesale-panel"><div class="row g-2 align-items-center"><form method="post" class="col-md-8 d-flex gap-2"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="category_id" value="<?= (int) $category['id'] ?>"><label class="visually-hidden" for="cat<?= (int) $category['id'] ?>">নাম</label><input class="form-control" id="cat<?= (int) $category['id'] ?>" name="name" maxlength="100" required value="<?= e($category['name']) ?>"><button class="btn btn-sm btn-outline-success text-nowrap" type="submit">নাম বদলান</button></form><div class="col-md-2"><?= (int) $category['product_count'] ?>টি পণ্য · <?= (int) $category['is_active'] ? 'চালু' : 'বন্ধ' ?></div><form method="post" class="col-md-2"><input type="hidden" name="_csrf" value="<?= e(mp_csrf()) ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="category_id" value="<?= (int) $category['id'] ?>"><button class="btn btn-sm <?= (int) $category['is_active'] ? 'btn-outline-danger' : 'btn-outline-primary' ?>" type="submit"><?= (int) $category['is_active'] ? 'বন্ধ' : 'চালু' ?></button></form></div></article><?php endforeach; ?></div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
