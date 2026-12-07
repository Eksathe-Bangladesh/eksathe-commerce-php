<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit;
}

$apply = in_array('--apply', $argv, true);
if (count($argv) !== ($apply ? 2 : 1)) {
    fwrite(STDERR, "ব্যবহার: php seed/reset_sample_data.php [--apply]\n");
    exit(2);
}

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/encoding.php';

const SAMPLE_SELLER_EMAIL = 'marketplace-sample@demo.invalid';
const SAMPLE_SELLER_NAME = 'নমুনা বিক্রেতা';
const SAMPLE_PRODUCT_NAMES = [
    'ওয়্যারলেস হেডফোন',
    'ক্যানভাস কাঁধের ব্যাগ',
    'কাঠের পড়ার টেবিল',
    'অফিস নোটবুকের সেট',
    'বাংলা গল্পের বইয়ের সংকলন',
    'স্টিলের পানির বোতল',
];
const SAMPLE_REQUEST_NAMES = ['অফিস নোটবুক', 'ক্যানভাস ব্যাগ'];
const SAMPLE_CATEGORY_NAMES = [
    'ইলেকট্রনিক্স',
    'মোবাইল ও কম্পিউটার',
    'ফ্যাশন ও পোশাক',
    'ঘর ও আসবাবপত্র',
    'স্বাস্থ্য ও সৌন্দর্য',
    'শিল্প ও নির্মাণ সামগ্রী',
    'অফিস ও স্টেশনারি',
    'খাদ্য ও পানীয়',
    'বই ও মিডিয়া',
    'যানবাহন ও যন্ত্রাংশ',
    'অন্যান্য',
];

function reset_table_exists(PDO $pdo, string $table): bool
{
    $statement = $pdo->prepare(
        'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $statement->execute([$table]);
    return (bool) $statement->fetchColumn();
}

function reset_has_registry_reference(PDO $pdo, string $type, int $id): bool
{
    if (!reset_table_exists($pdo, 'seed_demo_records')) {
        return false;
    }

    $statement = $pdo->prepare(
        'SELECT 1 FROM seed_demo_records WHERE entity_type = ? AND entity_id = ? LIMIT 1'
    );
    $statement->execute([$type, $id]);
    return (bool) $statement->fetchColumn();
}

function reset_foreign_key_references(PDO $pdo, string $table, int $id, array $scheduledDeletes = []): array
{
    $statement = $pdo->prepare(
        'SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
         WHERE REFERENCED_TABLE_SCHEMA = DATABASE()
           AND REFERENCED_TABLE_NAME = ?
           AND REFERENCED_COLUMN_NAME = ?'
    );
    $statement->execute([$table, 'id']);
    $references = [];
    foreach ($statement->fetchAll() as $reference) {
        $childTable = '`' . str_replace('`', '``', $reference['TABLE_NAME']) . '`';
        $childColumn = '`' . str_replace('`', '``', $reference['COLUMN_NAME']) . '`';
        $excludedIds = $scheduledDeletes[$reference['TABLE_NAME']] ?? [];
        if ($excludedIds && $reference['COLUMN_NAME'] !== 'id') {
            $placeholders = implode(',', array_fill(0, count($excludedIds), '?'));
            $count = $pdo->prepare(
                "SELECT 1 FROM {$childTable} WHERE {$childColumn} = ? AND `id` NOT IN ({$placeholders}) LIMIT 1"
            );
            $count->execute(array_merge([$id], $excludedIds));
        } else {
            $count = $pdo->prepare("SELECT 1 FROM {$childTable} WHERE {$childColumn} = ? LIMIT 1");
            $count->execute([$id]);
        }
        if ($count->fetchColumn()) {
            $references[] = $reference['TABLE_NAME'] . '.' . $reference['COLUMN_NAME'];
        }
    }
    return $references;
}

function reset_sql_statements(string $sql): array
{
    $statements = preg_split('/;\s*(?:\r?\n|$)/', $sql);
    if ($statements === false) {
        throw new RuntimeException('নমুনা SQL ফাইল পড়া যায়নি।');
    }
    return array_values(array_filter(array_map('trim', $statements), static function (string $statement): bool {
        return $statement !== '' && !preg_match('/^\s*--/', $statement);
    }));
}

function reset_category_repairs(PDO $pdo): array
{
    $knownNames = array_fill_keys(SAMPLE_CATEGORY_NAMES, true);
    $repairs = [];
    foreach ($pdo->query('SELECT id, name FROM mp_categories')->fetchAll() as $category) {
        $candidate = app_repair_encoding_candidate($category['name']);
        if ($candidate !== null && isset($knownNames[$candidate['value']])) {
            $repairs[] = [
                'id' => (int) $category['id'],
                'before' => $category['name'],
                'after' => $candidate['value'],
            ];
        }
    }
    return $repairs;
}

function reset_sample_data(PDO $pdo, bool $apply): void
{
    $sellerQuery = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $sellerQuery->execute([SAMPLE_SELLER_EMAIL]);
    $sellerId = $sellerQuery->fetchColumn();
    $sellerId = $sellerId === false ? null : (int) $sellerId;

    $products = [];
    $requests = [];
    $blocked = [];
    $categoryRepairs = reset_category_repairs($pdo);
    if ($sellerId !== null) {
        $placeholders = implode(',', array_fill(0, count(SAMPLE_PRODUCT_NAMES), '?'));
        $query = $pdo->prepare(
            "SELECT id, title FROM mp_products WHERE seller_id = ? AND title IN ({$placeholders})"
        );
        $query->execute(array_merge([$sellerId], SAMPLE_PRODUCT_NAMES));
        foreach ($query->fetchAll() as $product) {
            $references = reset_foreign_key_references($pdo, 'mp_products', (int) $product['id']);
            if ($references || reset_has_registry_reference($pdo, 'product', (int) $product['id'])) {
                $blocked[] = 'পণ্য রাখা হয়েছে: ' . $product['title'] . ' (' . implode(', ', $references ?: ['seed_demo_records']) . ')';
            } else {
                $products[] = ['id' => (int) $product['id'], 'title' => $product['title']];
            }
        }

        $requestPlaceholders = implode(',', array_fill(0, count(SAMPLE_REQUEST_NAMES), '?'));
        $query = $pdo->prepare(
            "SELECT id, product_name FROM mp_wholesale_requests
             WHERE user_id = ? AND product_name IN ({$requestPlaceholders})"
        );
        $query->execute(array_merge([$sellerId], SAMPLE_REQUEST_NAMES));
        foreach ($query->fetchAll() as $request) {
            $references = reset_foreign_key_references($pdo, 'mp_wholesale_requests', (int) $request['id']);
            if ($references || reset_has_registry_reference($pdo, 'wholesale_request', (int) $request['id'])) {
                $blocked[] = 'পাইকারি অনুরোধ রাখা হয়েছে: ' . $request['product_name'] . ' (' . implode(', ', $references ?: ['seed_demo_records']) . ')';
            } else {
                $requests[] = ['id' => (int) $request['id'], 'product_name' => $request['product_name']];
            }
        }
    }

    $deleteSeller = false;
    if ($sellerId !== null) {
        $references = reset_foreign_key_references($pdo, 'users', $sellerId, [
            'mp_products' => array_column($products, 'id'),
            'mp_wholesale_requests' => array_column($requests, 'id'),
        ]);
        $deleteSeller = !$references && !reset_has_registry_reference($pdo, 'user', $sellerId);
        if (!$deleteSeller) {
            $blocked[] = 'নমুনা বিক্রেতা রাখা হয়েছে (' . implode(', ', $references ?: ['seed_demo_records']) . ')';
        }
    }

    echo 'পরিকল্পিত অপসারণ: products=' . count($products)
        . ', wholesale_requests=' . count($requests)
        . ', sample_seller=' . ($deleteSeller ? '1' : '0') . PHP_EOL;
    echo 'পরিকল্পিত category পুনরুদ্ধার: ' . count($categoryRepairs) . PHP_EOL;
    foreach ($categoryRepairs as $category) {
        echo 'ক্যাটাগরি: ' . $category['before'] . ' -> ' . $category['after'] . PHP_EOL;
    }
    foreach ($blocked as $message) {
        echo $message . PHP_EOL;
    }
    if (!$apply) {
        echo "শুধু পর্যালোচনা করা হয়েছে; কোনো পরিবর্তন হয়নি। প্রয়োগ করতে --apply দিন।\n";
        return;
    }

    $sqlPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'marketplace'
        . DIRECTORY_SEPARATOR . 'database-marketplace.sql';
    $sql = file_get_contents($sqlPath);
    if ($sql === false) {
        throw new RuntimeException('marketplace/database-marketplace.sql পড়া যায়নি।');
    }
    $migrationPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'migrations'
        . DIRECTORY_SEPARATOR . '005_admin_coupons_categories.sql';
    $migrationSql = file_get_contents($migrationPath);
    if ($migrationSql === false) {
        throw new RuntimeException('migrations/005_admin_coupons_categories.sql পড়া যায়নি।');
    }
    $statements = array_merge(reset_sql_statements($sql), reset_sql_statements($migrationSql));
    foreach ($statements as $statement) {
        if (preg_match('/^CREATE\s+TABLE\b/i', $statement)) {
            $pdo->exec($statement);
        }
    }

    $pdo->beginTransaction();
    try {
        foreach ($products as $product) {
            $delete = $pdo->prepare('DELETE FROM mp_products WHERE id = ? AND seller_id = ?');
            $delete->execute([$product['id'], $sellerId]);
        }
        foreach ($requests as $request) {
            $delete = $pdo->prepare('DELETE FROM mp_wholesale_requests WHERE id = ? AND user_id = ?');
            $delete->execute([$request['id'], $sellerId]);
        }
        if ($deleteSeller) {
            $delete = $pdo->prepare('DELETE FROM users WHERE id = ? AND email = ?');
            $delete->execute([$sellerId, SAMPLE_SELLER_EMAIL]);
        } elseif ($sellerId !== null) {
            $update = $pdo->prepare('UPDATE users SET full_name = ? WHERE id = ? AND email = ?');
            $update->execute([SAMPLE_SELLER_NAME, $sellerId, SAMPLE_SELLER_EMAIL]);
        }
        foreach ($categoryRepairs as $category) {
            try {
                $update = $pdo->prepare('UPDATE mp_categories SET name = ? WHERE id = ? AND name = ?');
                $update->execute([$category['after'], $category['id'], $category['before']]);
            } catch (PDOException $exception) {
                if ((string) $exception->getCode() !== '23000') {
                    throw $exception;
                }
                fwrite(STDERR, 'UNIQUE সংঘর্ষে ক্যাটাগরি রাখা হয়েছে: ' . $category['after'] . PHP_EOL);
            }
        }

        foreach ($statements as $statement) {
            if (!preg_match('/^(CREATE\s+TABLE|SET\s+NAMES)\b/i', $statement)) {
                $pdo->exec($statement);
            }
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    echo "নিরাপদ sample data reset ও re-import সম্পন্ন।\n";
}

try {
    reset_sample_data(db(), $apply);
} catch (Throwable $exception) {
    fwrite(STDERR, 'নমুনা ডেটা reset ব্যর্থ: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
