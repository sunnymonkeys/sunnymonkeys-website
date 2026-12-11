<?php
// Password reset for client accounts: a one-time link, valid for 1 hour, sent by email.
// Only a hash of the token is stored, so the database alone can't be used to reset a password.
// Admin passwords are not reset here (they are set in phpMyAdmin).

require_once __DIR__ . '/core.php';

const RESET_VALID_MINUTES = 60;
const RESET_MAX_PER_IP = 5;        // reset requests per connection per 15 minutes
const RESET_MAX_PER_ACCOUNT = 3;   // reset requests per email per 15 minutes

function resets_table(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS password_resets (
            id         INT AUTO_INCREMENT PRIMARY KEY,
            client_id  INT NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY (token_hash),
            INDEX (client_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

// Reset requests share the sign-in throttle table, under their own account hash, so they are
// counted separately from failed sign-ins.
function reset_request_blocked(PDO $pdo, string $ipHash, string $accountHash): bool
{
    login_attempts_table($pdo);
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(ip_hash = ?), 0) AS by_ip, COALESCE(SUM(account_hash = ?), 0) AS by_account
                           FROM login_attempts
                           WHERE created_at > (NOW() - INTERVAL ' . PORTAL_LOGIN_WINDOW_MINUTES . ' MINUTE)
                             AND (ip_hash = ? OR account_hash = ?)');
    $stmt->execute([$ipHash, $accountHash, $ipHash, $accountHash]);
    $row = $stmt->fetch();
    return (int) $row['by_ip'] >= RESET_MAX_PER_IP || (int) $row['by_account'] >= RESET_MAX_PER_ACCOUNT;
}

function reset_record_request(PDO $pdo, string $ipHash, string $accountHash): void
{
    $pdo->prepare('INSERT INTO login_attempts (ip_hash, account_hash) VALUES (?, ?)')->execute([$ipHash, $accountHash]);
}

// Creates a new link for the client and removes any older ones. Returns the raw token.
function reset_create(PDO $pdo, int $clientId): string
{
    resets_table($pdo);
    $token = bin2hex(random_bytes(32));
    $pdo->prepare('DELETE FROM password_resets WHERE client_id = ? OR expires_at < NOW()')->execute([$clientId]);
    $pdo->prepare('INSERT INTO password_resets (client_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL ' . RESET_VALID_MINUTES . ' MINUTE)')
        ->execute([$clientId, hash('sha256', $token)]);
    return $token;
}

// Returns the client id for a valid, unexpired token, or 0.
function reset_find(PDO $pdo, string $token): int
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return 0;
    }
    resets_table($pdo);
    $stmt = $pdo->prepare('SELECT client_id FROM password_resets WHERE token_hash = ? AND expires_at > NOW()');
    $stmt->execute([hash('sha256', $token)]);
    $row = $stmt->fetch();
    return $row ? (int) $row['client_id'] : 0;
}

function reset_finish(PDO $pdo, int $clientId, string $password): void
{
    $pdo->prepare('UPDATE clients SET password = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $clientId]);
    $pdo->prepare('DELETE FROM password_resets WHERE client_id = ?')->execute([$clientId]);
}
