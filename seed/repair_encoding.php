<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit;
}

$apply = false;
$deleteDuplicates = false;
$tableFilter = null;
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--apply' && !$apply) {
        $apply = true;
    } elseif ($argument === '--delete-duplicates' && !$deleteDuplicates) {
        $deleteDuplicates = true;
    } elseif (str_starts_with($argument, '--table=') && $tableFilter === null) {
        $tableFilter = substr($argument, 8);
        if ($tableFilter === '') {
            fwrite(STDERR, "--table=name-এ নাম দিতে হবে।\n");
            exit(2);
        }
    } else {
        fwrite(STDERR, "ব্যবহার: php seed/repair_encoding.php [--apply] [--delete-duplicates] [--table=name]\n");
        exit(2);
    }
}

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/encoding.php';

function repair_quote_identifier(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

function repair_table_specs(PDO $pdo, ?string $tableFilter): array
{
    $columnQuery = 'SELECT c.TABLE_NAME, c.COLUMN_NAME
        FROM information_schema.COLUMNS AS c
        JOIN information_schema.TABLES AS t
          ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
        WHERE c.TABLE_SCHEMA = DATABASE()
          AND t.TABLE_TYPE = \'BASE TABLE\'
          AND c.DATA_TYPE IN (\'char\', \'varchar\', \'tinytext\', \'text\', \'mediumtext\', \'longtext\', \'json\')';
    $statement = $pdo->prepare($columnQuery . ($tableFilter === null ? '' : ' AND c.TABLE_NAME = ?'));
    $statement->execute($tableFilter === null ? [] : [$tableFilter]);
    $columnsByTable = [];
    foreach ($statement->fetchAll() as $row) {
        $columnsByTable[$row['TABLE_NAME']][] = $row['COLUMN_NAME'];
    }

    if ($tableFilter !== null && !array_key_exists($tableFilter, $columnsByTable)) {
        throw new RuntimeException('নির্বাচিত টেবিল পাওয়া যায়নি অথবা তাতে পাঠ্য কলাম নেই: ' . $tableFilter);
    }

    $primaryQuery = $pdo->prepare(
        'SELECT COLUMN_NAME FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = \'PRIMARY\'
         ORDER BY SEQ_IN_INDEX'
    );
    $specs = [];
    foreach ($columnsByTable as $table => $columns) {
        $primaryQuery->execute([$table]);
        $specs[$table] = [
            'table' => $table,
            'columns' => $columns,
            'primary' => array_column($primaryQuery->fetchAll(), 'COLUMN_NAME'),
        ];
    }
    return $specs;
}

function repair_find_unique_duplicate(PDO $pdo, array $spec, string $column, string $replacement, array $currentKey): ?array
{
    if (!$spec['primary']) {
        return null;
    }

    $uniqueIndexQuery = $pdo->prepare(
        'SELECT INDEX_NAME FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND NON_UNIQUE = 0
         GROUP BY INDEX_NAME
         HAVING COUNT(*) = 1 AND MAX(COLUMN_NAME) = ? AND MAX(SUB_PART) IS NULL'
    );
    $uniqueIndexQuery->execute([$spec['table'], $column]);
    if (!$uniqueIndexQuery->fetchColumn()) {
        return null;
    }

    $sameRow = [];
    foreach ($spec['primary'] as $primaryColumn) {
        $sameRow[] = repair_quote_identifier($primaryColumn) . ' <=> ?';
    }
    $selectPrimary = implode(', ', array_map('repair_quote_identifier', $spec['primary']));
    $sql = 'SELECT ' . $selectPrimary . ' FROM ' . repair_quote_identifier($spec['table'])
        . ' WHERE BINARY ' . repair_quote_identifier($column) . ' = BINARY ?'
        . ' AND NOT (' . implode(' AND ', $sameRow) . ') LIMIT 1';
    $duplicateQuery = $pdo->prepare($sql);
    $duplicateQuery->execute(array_merge([$replacement], array_values($currentKey)));
    $duplicate = $duplicateQuery->fetch(PDO::FETCH_ASSOC);
    return $duplicate === false ? null : $duplicate;
}

function repair_duplicate_references(
    PDO $pdo,
    string $table,
    array $duplicateKey,
    string $column,
    string $before
): array {
    $references = [];
    $keyValues = $duplicateKey + [$column => $before];
    $foreignKeyQuery = $pdo->prepare(
        'SELECT CONSTRAINT_NAME, TABLE_NAME, COLUMN_NAME, REFERENCED_COLUMN_NAME
         FROM information_schema.KEY_COLUMN_USAGE
         WHERE REFERENCED_TABLE_SCHEMA = DATABASE()
           AND REFERENCED_TABLE_NAME = ?
           AND REFERENCED_COLUMN_NAME IS NOT NULL
         ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION'
    );
    $foreignKeyQuery->execute([$table]);
    $constraints = [];
    foreach ($foreignKeyQuery->fetchAll() as $reference) {
        $constraintKey = $reference['TABLE_NAME'] . "\0" . $reference['CONSTRAINT_NAME'];
        $constraints[$constraintKey]['table'] = $reference['TABLE_NAME'];
        $constraints[$constraintKey]['columns'][] = [
            'child' => $reference['COLUMN_NAME'],
            'parent' => $reference['REFERENCED_COLUMN_NAME'],
        ];
    }
    foreach ($constraints as $constraint) {
        $conditions = [];
        $values = [];
        foreach ($constraint['columns'] as $mapping) {
            if (!array_key_exists($mapping['parent'], $keyValues)) {
                continue;
            }
            $conditions[] = repair_quote_identifier($mapping['child']) . ' <=> ?';
            $values[] = $keyValues[$mapping['parent']];
        }
        if (!$conditions) {
            continue;
        }
        $childTable = repair_quote_identifier($constraint['table']);
        $query = $pdo->prepare(
            'SELECT 1 FROM ' . $childTable . ' WHERE ' . implode(' AND ', $conditions) . ' LIMIT 1'
        );
        $query->execute($values);
        if ($query->fetchColumn()) {
            $references[] = $constraint['table'];
        }
    }

    $knownNameReferences = [
        'mp_categories' => [['mp_products', 'category']],
    ];
    foreach ($knownNameReferences[$table] ?? [] as [$referenceTable, $referenceColumn]) {
        $exists = $pdo->prepare(
            'SELECT 1 FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $exists->execute([$referenceTable, $referenceColumn]);
        if (!$exists->fetchColumn()) {
            continue;
        }
        $query = $pdo->prepare(
            'SELECT 1 FROM ' . repair_quote_identifier($referenceTable)
            . ' WHERE BINARY ' . repair_quote_identifier($referenceColumn) . ' = BINARY ? LIMIT 1'
        );
        $query->execute([$before]);
        if ($query->fetchColumn()) {
            $references[] = $referenceTable . '.' . $referenceColumn;
        }
    }

    return array_values(array_unique($references));
}

function repair_scan(PDO $pdo, array $specs, bool $printExamples, bool $collectFixes = false): array
{
    $result = ['summary' => [], 'affected' => [], 'fixes' => [], 'total' => 0, 'shown' => 0, 'duplicates' => 0];
    foreach ($specs as $spec) {
        $allColumns = array_values(array_unique(array_merge($spec['primary'], $spec['columns'])));
        $quotedColumns = implode(', ', array_map('repair_quote_identifier', $allColumns));
        $query = $pdo->query('SELECT ' . $quotedColumns . ' FROM ' . repair_quote_identifier($spec['table']));
        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $primaryKey = [];
            foreach ($spec['primary'] as $primaryColumn) {
                $primaryKey[$primaryColumn] = $row[$primaryColumn];
            }

            foreach ($spec['columns'] as $column) {
                $before = $row[$column];
                if (!is_string($before) || !app_looks_garbled($before)) {
                    continue;
                }
                $candidate = app_repair_encoding_candidate($before);
                if ($candidate === null) {
                    continue;
                }

                $table = $spec['table'];
                $summaryKey = $table . '.' . $column;
                if (!isset($result['summary'][$summaryKey])) {
                    $result['summary'][$summaryKey] = [
                        'table' => $table,
                        'column' => $column,
                        'count' => 0,
                        'codepages' => [],
                    ];
                }
                $result['summary'][$summaryKey]['count']++;
                $result['summary'][$summaryKey]['codepages'][$candidate['codepage']] =
                    ($result['summary'][$summaryKey]['codepages'][$candidate['codepage']] ?? 0) + 1;
                $result['affected'][$table] = true;
                $result['total']++;
                $duplicate = repair_find_unique_duplicate(
                    $pdo,
                    $spec,
                    $column,
                    $candidate['value'],
                    $primaryKey
                );
                $references = $duplicate === null ? [] : repair_duplicate_references(
                    $pdo,
                    $table,
                    $primaryKey,
                    $column,
                    $before
                );
                if ($duplicate !== null) {
                    $result['duplicates']++;
                }

                if ($printExamples && $result['shown'] < 200) {
                    $keyDisplay = $primaryKey ? json_encode($primaryKey, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : '(no primary key)';
                    $beforeDisplay = json_encode($before, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                    $afterDisplay = json_encode($candidate['value'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                    echo $table . "\t" . $keyDisplay . "\t" . $column . "\t"
                        . $beforeDisplay . "\t" . $afterDisplay . "\t" . $candidate['codepage'];
                    if ($duplicate !== null) {
                        $duplicateKey = json_encode($duplicate, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                        echo "\tduplicate of id " . ($duplicate['id'] ?? $duplicateKey)
                            . ($references ? ' (referenced: ' . implode(', ', $references) . ')' : ' (unreferenced)');
                    }
                    echo PHP_EOL;
                    $result['shown']++;
                }

                if ($collectFixes) {
                    $result['fixes'][] = [
                        'primary' => $primaryKey,
                        'column' => $column,
                        'before' => $before,
                        'after' => $candidate['value'],
                        'primary_key' => $primaryKey,
                        'duplicate' => $duplicate,
                        'duplicate_references' => $references,
                    ];
                }
            }
        }
        $query->closeCursor();
    }
    return $result;
}

function repair_print_summary(array $scan): void
{
    foreach ($scan['summary'] as $entry) {
        echo $entry['table'] . '.' . $entry['column'] . ': ' . $entry['count'] . ' (' .
            implode(', ', array_map(
                static fn(string $codepage, int $count): string => $codepage . '=' . $count,
                array_keys($entry['codepages']),
                array_values($entry['codepages'])
            )) . ')' . PHP_EOL;
    }
    echo 'মোট সম্ভাব্য mojibake মান: ' . $scan['total'] . PHP_EOL;
    echo 'সঠিক মানের সঙ্গে duplicate: ' . $scan['duplicates'] . PHP_EOL;
    if ($scan['total'] > $scan['shown']) {
        echo 'প্রথম ২০০টি দেখানো হয়েছে; অবশিষ্ট উদাহরণ বাদ।' . PHP_EOL;
    }
}

function repair_write($handle, string $contents): void
{
    $length = strlen($contents);
    for ($written = 0; $written < $length; $written += $bytes) {
        $bytes = fwrite($handle, substr($contents, $written));
        if ($bytes === false || $bytes === 0) {
            throw new RuntimeException('ব্যাকআপ ফাইলে সম্পূর্ণ তথ্য লেখা যায়নি।');
        }
    }
}

function repair_backup_tables(PDO $pdo, array $tables): string
{
    $root = dirname(__DIR__);
    $directory = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('storage/backups ফোল্ডার তৈরি করা যায়নি।');
    }

    $path = $directory . DIRECTORY_SEPARATOR . 'encoding-' . date('Ymd-His') . '.sql';
    $handle = @fopen($path, 'x');
    if ($handle === false) {
        throw new RuntimeException('ব্যাকআপ ফাইল তৈরি করা যায়নি: ' . $path);
    }
    @chmod($path, 0600);

    try {
        repair_write($handle, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
        foreach ($tables as $table) {
            $quotedTable = repair_quote_identifier($table);
            $create = $pdo->query('SHOW CREATE TABLE ' . $quotedTable)->fetch(PDO::FETCH_NUM);
            if (!isset($create[1])) {
                throw new RuntimeException('টেবিলের ছক ব্যাকআপ করা যায়নি: ' . $table);
            }
            repair_write($handle, "\nDROP TABLE IF EXISTS {$quotedTable};\n" . $create[1] . ";\n");
            $columns = $pdo->query('SHOW COLUMNS FROM ' . $quotedTable)->fetchAll(PDO::FETCH_COLUMN);
            $columnSql = implode(', ', array_map('repair_quote_identifier', $columns));
            $rows = $pdo->query('SELECT * FROM ' . $quotedTable);
            while ($row = $rows->fetch(PDO::FETCH_NUM)) {
                $values = [];
                foreach ($row as $value) {
                    if ($value === null) {
                        $values[] = 'NULL';
                        continue;
                    }
                    $quotedValue = $pdo->quote((string) $value);
                    if ($quotedValue === false) {
                        throw new RuntimeException('টেবিলের মান ব্যাকআপ করা যায়নি: ' . $table);
                    }
                    $values[] = $quotedValue;
                }
                repair_write($handle, 'INSERT INTO ' . $quotedTable . ' (' . $columnSql . ') VALUES ('
                    . implode(', ', $values) . ");\n");
            }
            $rows->closeCursor();
        }
        repair_write($handle, "\nSET FOREIGN_KEY_CHECKS=1;\n");
        if (!fflush($handle)) {
            throw new RuntimeException('ব্যাকআপ ফাইল flush করা যায়নি।');
        }
    } catch (Throwable $exception) {
        fclose($handle);
        throw $exception;
    }

    fclose($handle);
    return $path;
}

function repair_validate_apply(PDO $pdo, array $specs, array $affectedTables): void
{
    foreach ($affectedTables as $table) {
        if (empty($specs[$table]['primary'])) {
            throw new RuntimeException('প্রাথমিক কী নেই, তাই নিরাপদে আপডেট করা যাবে না: ' . $table);
        }
    }
    $requiredAuditColumns = ['actor_user_id', 'action', 'entity_type', 'entity_id', 'details'];
    $auditQuery = $pdo->prepare(
        'SELECT COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'audit_logs\''
    );
    $auditQuery->execute();
    $auditColumns = array_column($auditQuery->fetchAll(), 'COLUMN_NAME');
    if (array_diff($requiredAuditColumns, $auditColumns)) {
        throw new RuntimeException('audit_logs অনুপস্থিত বা অসম্পূর্ণ; migration 006 চালানোর পর আবার চেষ্টা করুন।');
    }
}

function repair_apply(PDO $pdo, array $specs, array $affectedTables, bool $deleteDuplicates): array
{
    repair_validate_apply($pdo, $specs, $affectedTables);
    $pdo->beginTransaction();
    $updated = 0;
    $skippedUnique = 0;
    $deletedDuplicates = [];
    try {
        foreach ($affectedTables as $table) {
            $tableScan = repair_scan($pdo, [$table => $specs[$table]], false, true);
            $preparedUpdates = [];
            foreach ($tableScan['fixes'] as $fix) {
                $where = [];
                foreach (array_keys($fix['primary']) as $primaryColumn) {
                    $where[] = repair_quote_identifier($primaryColumn) . ' = ?';
                }
                $where[] = repair_quote_identifier($fix['column']) . ' <=> ?';
                $sql = 'UPDATE ' . repair_quote_identifier($table) . ' SET '
                    . repair_quote_identifier($fix['column']) . ' = ? WHERE ' . implode(' AND ', $where);
                if (!isset($preparedUpdates[$fix['column']])) {
                    $preparedUpdates[$fix['column']] = $pdo->prepare($sql);
                }
                $parameters = [$fix['after']];
                foreach ($fix['primary'] as $keyValue) {
                    $parameters[] = $keyValue;
                }
                $parameters[] = $fix['before'];

                try {
                    $preparedUpdates[$fix['column']]->execute($parameters);
                    if ($preparedUpdates[$fix['column']]->rowCount() > 0) {
                        $updated++;
                    }
                } catch (PDOException $exception) {
                    if ((string) $exception->getCode() !== '23000') {
                        throw $exception;
                    }
                    $currentDuplicate = repair_find_unique_duplicate(
                        $pdo,
                        $specs[$table],
                        $fix['column'],
                        $fix['after'],
                        $fix['primary']
                    );
                    $references = $currentDuplicate === null ? [] : repair_duplicate_references(
                        $pdo,
                        $table,
                        $fix['primary'],
                        $fix['column'],
                        $fix['before']
                    );
                    if ($deleteDuplicates && $currentDuplicate !== null && !$references) {
                        $deleteWhere = [];
                        $deleteParameters = [];
                        foreach ($fix['primary'] as $primaryColumn => $primaryValue) {
                            $deleteWhere[] = repair_quote_identifier($primaryColumn) . ' <=> ?';
                            $deleteParameters[] = $primaryValue;
                        }
                        $deleteWhere[] = repair_quote_identifier($fix['column']) . ' <=> ?';
                        $deleteParameters[] = $fix['before'];
                        $delete = $pdo->prepare(
                            'DELETE FROM ' . repair_quote_identifier($table)
                            . ' WHERE ' . implode(' AND ', $deleteWhere)
                        );
                        $delete->execute($deleteParameters);
                        if ($delete->rowCount() === 1) {
                            $deletedDuplicates[] = [
                                'table' => $table,
                                'primary' => $fix['primary'],
                                'duplicate' => $currentDuplicate,
                            ];
                            echo 'Deleted mojibake duplicate from ' . $table . ': primary='
                                . json_encode($fix['primary'], JSON_UNESCAPED_UNICODE)
                                . '; duplicate of id ' . ($currentDuplicate['id'] ?? json_encode($currentDuplicate))
                                . PHP_EOL;
                            continue;
                        }
                    }

                    $skippedUnique++;
                    $duplicateLabel = $currentDuplicate === null
                        ? ''
                        : '; duplicate of id ' . ($currentDuplicate['id'] ?? json_encode($currentDuplicate));
                    $referenceLabel = $references ? '; references=' . implode(',', $references) : '';
                    fwrite(STDERR, 'UNIQUE collision; রাখা হয়েছে: ' . $table . '.'
                        . $fix['column'] . ' primary='
                        . json_encode($fix['primary'], JSON_UNESCAPED_UNICODE)
                        . $duplicateLabel . $referenceLabel . PHP_EOL);
                }
            }
        }

        $details = json_encode(
            [
                'updated' => $updated,
                'skipped_unique_collisions' => $skippedUnique,
                'deleted_duplicates' => $deletedDuplicates,
                'tables' => $affectedTables,
            ],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
        $audit = $pdo->prepare(
            'INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, details)
             VALUES (NULL, ?, ?, 0, ?)'
        );
        $audit->execute(['encoding_repair', 'database', $details]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    return ['updated' => $updated, 'skipped' => $skippedUnique, 'deleted_duplicates' => count($deletedDuplicates)];
}

try {
    $pdo = db();
    $specs = repair_table_specs($pdo, $tableFilter);
    $initial = repair_scan($pdo, $specs, true);
    repair_print_summary($initial);

    if (!$apply) {
        echo "DRY RUN: কোনো ডেটা পরিবর্তন হয়নি। প্রয়োগ করতে --apply দিন।"
            . ($deleteDuplicates ? ' duplicate মুছতে --delete-duplicates-সহ --apply দিন।' : '') . PHP_EOL;
        exit(0);
    }
    if ($initial['total'] === 0) {
        echo "0 mojibake values remaining" . PHP_EOL;
        exit(0);
    }

    $affectedTables = array_keys($initial['affected']);
    repair_validate_apply($pdo, $specs, $affectedTables);
    $backupPath = repair_backup_tables($pdo, $affectedTables);
    echo 'ব্যাকআপ: ' . $backupPath . PHP_EOL;
    $result = repair_apply($pdo, $specs, $affectedTables, $deleteDuplicates);
    echo 'সংশোধিত মান: ' . $result['updated']
        . '; duplicate মোছা: ' . $result['deleted_duplicates']
        . '; UNIQUE সংঘর্ষে বাদ: ' . $result['skipped'] . PHP_EOL;

    $remaining = repair_scan($pdo, $specs, true);
    if ($remaining['total'] === 0) {
        echo "0 mojibake values remaining" . PHP_EOL;
    } else {
        echo 'এখনও সম্ভাব্য mojibake মান: ' . $remaining['total'] . PHP_EOL;
        repair_print_summary($remaining);
    }
} catch (Throwable $exception) {
    fwrite(STDERR, 'Encoding repair ব্যর্থ: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
