<?php
declare(strict_types=1);

function auth_rate_limit_keys(string $email): array
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    return [
        hash('sha256', mb_strtolower(trim($email), 'UTF-8')),
        hash('sha256', $ip),
    ];
}

function auth_login_is_limited(string $email): bool
{
    [$emailHash, $ipHash] = auth_rate_limit_keys($email);
    $stmt = db()->prepare('SELECT locked_until IS NOT NULL AND locked_until>NOW() FROM login_rate_limits WHERE email_hash=? AND ip_hash=?');
    $stmt->execute([$emailHash, $ipHash]);
    return (int) $stmt->fetchColumn() === 1;
}

function auth_record_login_failure(string $email): void
{
    [$emailHash, $ipHash] = auth_rate_limit_keys($email);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT IGNORE INTO login_rate_limits (email_hash,ip_hash,failed_attempts,window_started_at) VALUES (?,?,0,NOW())');
        $stmt->execute([$emailHash, $ipHash]);
        $stmt = $pdo->prepare('SELECT failed_attempts,window_started_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE) AS window_expired FROM login_rate_limits WHERE email_hash=? AND ip_hash=? FOR UPDATE');
        $stmt->execute([$emailHash, $ipHash]);
        $attempt = $stmt->fetch();
        $windowExpired = (int) $attempt['window_expired'] === 1;
        $failedAttempts = $windowExpired ? 1 : (int) $attempt['failed_attempts'] + 1;
        $stmt = $pdo->prepare('UPDATE login_rate_limits SET failed_attempts=?,window_started_at=IF(?=1,NOW(),window_started_at),locked_until=IF(? >= 5,DATE_ADD(NOW(),INTERVAL 15 MINUTE),NULL) WHERE email_hash=? AND ip_hash=?');
        $stmt->execute([$failedAttempts, $windowExpired ? 1 : 0, $failedAttempts, $emailHash, $ipHash]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function auth_clear_login_failures(string $email): void
{
    [$emailHash, $ipHash] = auth_rate_limit_keys($email);
    $stmt = db()->prepare('DELETE FROM login_rate_limits WHERE email_hash=? AND ip_hash=?');
    $stmt->execute([$emailHash, $ipHash]);
}
