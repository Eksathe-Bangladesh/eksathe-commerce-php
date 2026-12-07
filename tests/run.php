<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (($argv[1] ?? '') === '--csrf-probe') {
    require_once dirname(__DIR__) . '/config.php';
    register_shutdown_function(static function (): void {
        fwrite(STDOUT, 'CSRF_STATUS=' . http_response_code());
    });
    $_POST = [];
    verify_csrf();
    exit(1);
}

if (($argv[1] ?? '') === '--idle-probe') {
    session_id('test' . bin2hex(random_bytes(12)));
    session_start();
    $_SESSION['user'] = ['id' => 999999];
    $_SESSION['_last_activity'] = time() - 7200;
    session_write_close();
    require_once dirname(__DIR__) . '/config.php';
    echo 'IDLE_USER_CLEARED=' . (isset($_SESSION['user']) ? '0' : '1');
    echo ';IDLE_FLASH=' . (empty($_SESSION['_flash']['error']) ? '0' : '1');
    exit;
}

$testDatabase = getenv('TEST_DB_NAME') ?: 'eksathe_test';
if (!preg_match('/^[A-Za-z0-9_]+_test$/', $testDatabase)) {
    fwrite(STDERR, "TEST_DB_NAME must end in _test to protect non-test databases.\n");
    exit(2);
}
putenv('DB_NAME=' . $testDatabase);
putenv('APP_ENV=testing');
putenv('MP_BKASH_NUMBER=01712345678');
putenv('MP_NAGAD_NUMBER=01712345679');

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/encoding.php';
require_once dirname(__DIR__) . '/marketplace/helpers.php';
require_once dirname(__DIR__) . '/marketplace/wholesale_helpers.php';

function test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function test_expect_domain_exception(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (DomainException) {
        return;
    }
    throw new RuntimeException($message);
}

function test_database_round_trip(): void
{
    require __DIR__ . '/encoding_test.php';
}

function test_csrf_rejection(): void
{
    $pipes = [];
    $process = proc_open(
        [PHP_BINARY, __FILE__, '--csrf-probe'],
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes,
        dirname(__DIR__)
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start the CSRF rejection probe.');
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    test_assert(str_contains((string) $output, 'CSRF_STATUS=419'), 'A missing CSRF token was not rejected with HTTP 419. ' . $errors);
}

function test_session_idle_timeout(): void
{
    $pipes = [];
    $process = proc_open(
        [PHP_BINARY, __FILE__, '--idle-probe'],
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes,
        dirname(__DIR__)
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start the idle timeout probe.');
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    test_assert(
        str_contains((string) $output, 'IDLE_USER_CLEARED=1;IDLE_FLASH=1'),
        'An idle session was not cleared with a user-facing expiry message. ' . $errors
    );
}

function test_login_rate_limit(): void
{
    $_SERVER['REMOTE_ADDR'] = '127.0.0.77';
    $email = 'rate-' . bin2hex(random_bytes(6)) . '@example.invalid';
    try {
        test_assert(!auth_login_is_limited($email), 'A new email/IP pair was unexpectedly locked.');
        for ($attempt = 0; $attempt < 5; $attempt++) {
            auth_record_login_failure($email);
        }
        test_assert(auth_login_is_limited($email), 'Five failed attempts did not trigger a lockout.');
    } finally {
        auth_clear_login_failures($email);
    }
}

function test_business_rules(): void
{
    $coupon = [
        'discount_type' => 'percentage',
        'discount_value' => 10,
        'minimum_subtotal' => 100,
        'max_discount' => 50,
    ];
    test_assert(mp_coupon_discount($coupon, 250) === 25.0, 'Percentage coupon discount was calculated incorrectly.');
    test_expect_domain_exception(
        static fn() => mp_coupon_discount($coupon, 99),
        'Coupon minimum subtotal was not enforced.'
    );

    $pricing = ['price_50' => 95, 'price_200' => 85, 'price_500' => 70];
    test_assert(mp_wholesale_unit_price(100, $pricing, 49) === 100.0, 'Base price tier was not selected.');
    test_assert(mp_wholesale_unit_price(100, $pricing, 50) === 95.0, '50-unit tier was not selected.');
    test_assert(mp_wholesale_unit_price(100, $pricing, 200) === 85.0, '200-unit tier was not selected.');
    test_assert(mp_wholesale_unit_price(100, $pricing, 500) === 70.0, '500-unit tier was not selected.');
    test_expect_domain_exception(
        static fn() => mp_validate_wholesale_tier_prices(100, ['price_50' => 90, 'price_200' => 95, 'price_500' => null]),
        'Increasing wholesale tier prices were accepted.'
    );
}

function test_pagination_state(): void
{
    $previousGet = $_GET;
    try {
        $_GET = ['q' => 'needle', 'page' => '999'];
        $pagination = mp_page_state(45, 20);
        test_assert($pagination['page'] === 3 && $pagination['offset'] === 40, 'Pagination did not clamp an excessive page to the last page.');
        $markup = mp_pagination_markup($pagination['page'], $pagination['page_count']);
        test_assert(str_contains($markup, 'q=needle') && str_contains($markup, 'page=2'), 'Pagination links did not preserve unrelated query filters.');

        $_GET = ['page' => 'invalid'];
        $pagination = mp_page_state(45, 20);
        test_assert($pagination['page'] === 1 && $pagination['offset'] === 0, 'Invalid page input did not safely fall back to the first page.');
    } finally {
        $_GET = $previousGet;
    }
}

function test_upload_rejection(): void
{
    $temporaryFile = tempnam(sys_get_temp_dir(), 'eksathe-upload-test-');
    if ($temporaryFile === false) {
        throw new RuntimeException('Could not create an upload validation fixture.');
    }
    try {
        file_put_contents($temporaryFile, 'not an image');
        $_FILES['test_image'] = [
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($temporaryFile),
            'tmp_name' => $temporaryFile,
        ];
        try {
            mp_upload('test_image');
        } catch (RuntimeException) {
            return;
        } finally {
            unset($_FILES['test_image']);
        }
        throw new RuntimeException('A non-image upload was accepted.');
    } finally {
        if (is_file($temporaryFile)) {
            unlink($temporaryFile);
        }
    }
}

function test_demo_image_source(): void
{
    $image = mp_product_image([
        'title' => 'পণ্য',
        'category' => 'অফিস ও স্টেশনারি',
        'image_path' => 'uploads/marketplace/demo-product-p001.jpg',
    ]);
    test_assert(
        $image['path'] === 'marketplace/assets/product-images/listings/demo-product-p001.jpg',
        'A legacy demo image reference did not resolve to the bundled source.'
    );
    test_assert(is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . $image['path']), 'The bundled demo image source is missing.');
}

function test_checkout_ownership_and_stock(): void
{
    $pdo = db();
    $suffix = bin2hex(random_bytes(6));
    $userIds = [];
    $productIds = [];
    $orderIds = [];
    $transactionId = 'QA' . strtoupper(bin2hex(random_bytes(8)));

    try {
        $insertUser = $pdo->prepare('INSERT INTO users (full_name,email,phone,password_hash,role,status) VALUES (?,?,?,?,?,?)');
        foreach ([
            ['buyer', 'checkout-buyer-' . $suffix . '@example.invalid', '01711111111', 'guest'],
            ['seller', 'checkout-seller-' . $suffix . '@example.invalid', '01711111112', 'guest'],
            ['other', 'checkout-other-' . $suffix . '@example.invalid', '01711111113', 'guest'],
            ['admin', 'checkout-admin-' . $suffix . '@example.invalid', '01711111114', 'super_admin'],
        ] as [$name, $email, $phone, $role]) {
            $insertUser->execute([$name, $email, $phone, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $role, 'active']);
            $userIds[$name] = (int) $pdo->lastInsertId();
        }

        $insertProduct = $pdo->prepare('INSERT INTO mp_products (seller_id,title,description,category,price,unit,stock,location,contact_phone,status) VALUES (?,?,?,?,?,?,?,?,?,\'approved\')');
        foreach (['stock', 'payment'] as $kind) {
            $insertProduct->execute([
                $userIds['seller'],
                'QA test ' . $kind . ' ' . $suffix,
                'Temporary product used by the automated test runner.',
                'অন্যান্য',
                100,
                'টি',
                $kind === 'stock' ? 1 : 2,
                'ঢাকা',
                '01711111112',
            ]);
            $productIds[$kind] = (int) $pdo->lastInsertId();
        }

        $insertCart = $pdo->prepare('INSERT INTO mp_cart_items (user_id,product_id,quantity) VALUES (?,?,?)');
        $insertCart->execute([$userIds['buyer'], $productIds['stock'], 2]);
        $address = [
            'label' => 'পরীক্ষা',
            'recipient_name' => 'QA Buyer',
            'phone' => '01711111111',
            'address_line' => 'Test address',
            'district' => 'ঢাকা',
            'postal_code' => null,
        ];
        test_expect_domain_exception(
            static fn() => mp_place_orders($userIds['buyer'], $address, 'cod', null),
            'Checkout accepted a quantity above stock.'
        );
        $stock = $pdo->prepare('SELECT stock FROM mp_products WHERE id=?');
        $stock->execute([$productIds['stock']]);
        test_assert((int) $stock->fetchColumn() === 1, 'Failed checkout changed stock.');
        $quantity = $pdo->prepare('SELECT quantity FROM mp_cart_items WHERE user_id=? AND product_id=?');
        $quantity->execute([$userIds['buyer'], $productIds['stock']]);
        test_assert((int) $quantity->fetchColumn() === 2, 'Failed checkout did not preserve the cart.');

        $pdo->prepare('UPDATE mp_cart_items SET quantity=1 WHERE user_id=? AND product_id=?')->execute([$userIds['buyer'], $productIds['stock']]);
        $createdOrderNumbers = mp_place_orders($userIds['buyer'], $address, 'cod', null);
        test_assert(count($createdOrderNumbers) === 1, 'A valid one-item checkout did not create an order.');
        $orderQuery = $pdo->prepare('SELECT id FROM orders WHERE user_id=? AND order_number=?');
        $orderQuery->execute([$userIds['buyer'], $createdOrderNumbers[0]]);
        $orderId = (int) $orderQuery->fetchColumn();
        $orderIds[] = $orderId;
        $stock->execute([$productIds['stock']]);
        test_assert((int) $stock->fetchColumn() === 0, 'A valid checkout did not decrement stock exactly once.');

        test_expect_domain_exception(
            static fn() => mp_transition_order($orderId, ['id' => $userIds['other'], 'role' => 'guest'], 'confirmed'),
            'An unrelated user was allowed to change an order.'
        );
        $status = $pdo->prepare('SELECT status FROM orders WHERE id=?');
        $status->execute([$orderId]);
        test_assert($status->fetchColumn() === 'pending', 'A denied ownership action changed the order.');

        $insertCart->execute([$userIds['buyer'], $productIds['payment'], 1]);
        $firstPaymentOrders = mp_place_orders($userIds['buyer'], $address, 'bkash', $transactionId);
        $orderQuery->execute([$userIds['buyer'], $firstPaymentOrders[0]]);
        $orderIds[] = (int) $orderQuery->fetchColumn();

        $otherAddress = $address;
        $otherAddress['recipient_name'] = 'QA Other Buyer';
        $insertCart->execute([$userIds['other'], $productIds['payment'], 1]);
        test_expect_domain_exception(
            static fn() => mp_place_orders($userIds['other'], $otherAddress, 'bkash', $transactionId),
            'A duplicate bKash TrxID was accepted.'
        );
        $stock->execute([$productIds['payment']]);
        test_assert((int) $stock->fetchColumn() === 1, 'Rejected duplicate payment changed stock.');
        $quantity->execute([$userIds['other'], $productIds['payment']]);
        test_assert((int) $quantity->fetchColumn() === 1, 'Rejected duplicate payment did not preserve the cart.');

        $nagadOrderNumbers = mp_place_orders($userIds['other'], $otherAddress, 'nagad', 'NG' . strtoupper(bin2hex(random_bytes(8))));
        test_assert(count($nagadOrderNumbers) === 1, 'A valid Nagad checkout did not create an order.');
        $orderQuery->execute([$userIds['other'], $nagadOrderNumbers[0]]);
        $orderIds[] = (int) $orderQuery->fetchColumn();
        $stock->execute([$productIds['payment']]);
        test_assert((int) $stock->fetchColumn() === 0, 'A valid Nagad checkout did not decrement stock exactly once.');
    } finally {
        $allUserIds = array_values($userIds);
        $buyerIds = array_values(array_filter([
            $userIds['buyer'] ?? null,
            $userIds['other'] ?? null,
        ]));
        if ($buyerIds) {
            $placeholders = implode(',', array_fill(0, count($buyerIds), '?'));
            $pdo->prepare("DELETE FROM mp_payment_transactions WHERE user_id IN ({$placeholders})")->execute($buyerIds);
            $pdo->prepare("DELETE FROM orders WHERE user_id IN ({$placeholders})")->execute($buyerIds);
            $pdo->prepare("DELETE FROM addresses WHERE user_id IN ({$placeholders})")->execute($buyerIds);
            $pdo->prepare("DELETE FROM mp_cart_items WHERE user_id IN ({$placeholders})")->execute($buyerIds);
        }
        if ($allUserIds) {
            $userPlaceholders = implode(',', array_fill(0, count($allUserIds), '?'));
            $pdo->prepare("DELETE FROM mp_notifications WHERE user_id IN ({$userPlaceholders}) OR actor_id IN ({$userPlaceholders})")->execute(array_merge($allUserIds, $allUserIds));
        }
        if ($orderIds) {
            $orderPlaceholders = implode(',', array_fill(0, count($orderIds), '?'));
            $pdo->prepare("DELETE FROM audit_logs WHERE entity_type='order' AND entity_id IN ({$orderPlaceholders})")->execute($orderIds);
        }
        if ($productIds) {
            $productValues = array_values($productIds);
            $productPlaceholders = implode(',', array_fill(0, count($productValues), '?'));
            $pdo->prepare("DELETE FROM mp_products WHERE id IN ({$productPlaceholders})")->execute($productValues);
        }
        if ($allUserIds) {
            $userPlaceholders = implode(',', array_fill(0, count($allUserIds), '?'));
            $pdo->prepare("DELETE FROM audit_logs WHERE actor_user_id IN ({$userPlaceholders})")->execute($allUserIds);
            $pdo->prepare("DELETE FROM users WHERE id IN ({$userPlaceholders})")->execute($allUserIds);
        }
    }
}

$tests = [
    'encoding and database round-trip' => 'test_database_round_trip',
    'missing CSRF token rejection' => 'test_csrf_rejection',
    'session idle timeout' => 'test_session_idle_timeout',
    'email/IP login lockout' => 'test_login_rate_limit',
    'coupon and wholesale pricing rules' => 'test_business_rules',
    'validated pagination state and links' => 'test_pagination_state',
    'invalid upload rejection' => 'test_upload_rejection',
    'single bundled demo image source' => 'test_demo_image_source',
    'checkout transaction, stock and order ownership' => 'test_checkout_ownership_and_stock',
];

$passed = 0;
foreach ($tests as $label => $test) {
    try {
        $test();
        $passed++;
        echo "[PASS] {$label}\n";
    } catch (Throwable $exception) {
        fwrite(STDERR, "[FAIL] {$label}: {$exception->getMessage()}\n");
        exit(1);
    }
}

echo "All {$passed} tests passed.\n";
