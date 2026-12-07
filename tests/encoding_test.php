<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/encoding.php';

function encoding_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$bangla = 'অফিস নোটবুক';
$mojibake = mb_convert_encoding($bangla, 'UTF-8', 'CP850');
$candidate = app_repair_encoding_candidate($mojibake);
encoding_test_assert($candidate !== null, 'CP850 mojibake sample was not detected.');
encoding_test_assert($candidate['value'] === $bangla, 'CP850 mojibake sample was not restored.');
encoding_test_assert($candidate['codepage'] === 'CP850', 'Unexpected codepage matched.');
encoding_test_assert(!app_looks_garbled($bangla), 'Valid Bangla text was marked as mojibake.');
encoding_test_assert(!app_looks_garbled('Plain English text 123'), 'Plain English was marked as mojibake.');

$pdo = db();
$pdo->exec(
    'CREATE TEMPORARY TABLE encoding_roundtrip_test (
        value VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL
    )'
);
try {
    $insert = $pdo->prepare('INSERT INTO encoding_roundtrip_test (value) VALUES (?)');
    $insert->execute([$bangla]);
    $roundTrip = $pdo->query('SELECT value FROM encoding_roundtrip_test LIMIT 1')->fetchColumn();
    encoding_test_assert($roundTrip === $bangla, 'Database UTF-8 round-trip changed the Bangla string.');
} finally {
    $pdo->exec('DROP TEMPORARY TABLE IF EXISTS encoding_roundtrip_test');
}

echo "Encoding tests passed.\n";
