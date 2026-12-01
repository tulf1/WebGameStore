<?php
// "Forgot password": a 6-digit code by email, typed back with the new password.
// Author: Rakan Tawfiq 

require_once __DIR__ . '/mailer.php';

const RESET_CODE_MINUTES  = 15;   // a code works this long
const RESET_CODE_TRIES    = 5;    // wrong codes before it stops working
const RESET_ASK_TRIES     = 3;    // codes one email can ask for from one browser in 15 minutes
const RESET_ASK_TRIES_ALL = 10;   // codes one browser can ask for in 15 minutes
const RESET_INBOX_MAX     = 3;    // codes one inbox gets in 15 minutes, whoever asks

// makes a new code for the account and emails it. $customer: customer_id, name, email
function reset_code_send(PDO $pdo, array $customer): array
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM email_log WHERE kind = 'reset_code' AND to_email = ?
                           AND created_at > NOW() - INTERVAL " . RESET_CODE_MINUTES . ' MINUTE');
    $stmt->execute([$customer['email']]);
    if ((int) $stmt->fetchColumn() >= RESET_INBOX_MAX) {
        return ['ok' => false, 'status' => 'failed', 'error' => 'This inbox already got ' . RESET_INBOX_MAX . ' codes in the last '
                . RESET_CODE_MINUTES . ' minutes.'];
    }

    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $id   = (int) $customer['customer_id'];
    $pdo->prepare('UPDATE customers SET reset_code_hash = ?, reset_expires = NOW() + INTERVAL ' . RESET_CODE_MINUTES . ' MINUTE,
                   reset_tries = 0 WHERE customer_id = ?')
        ->execute([password_hash($code, PASSWORD_DEFAULT), $id]);

    [$subject, $html] = email_reset_code((string) $customer['name'], $code, RESET_CODE_MINUTES);
    return send_email($pdo, (string) $customer['email'], $subject, $html, 'reset_code', $id, ['secret' => $code]);
}

// checks a typed code: 'ok', 'wrong', 'none' (no code, or it expired), 'locked' (too many wrong)
// $use: a right code is used up (false = only checked, the boxes before the new password)
function reset_code_check(PDO $pdo, int $customerId, string $code, bool $use = true): string
{
    $stmt = $pdo->prepare('SELECT reset_code_hash, reset_tries FROM customers
                           WHERE customer_id = ? AND reset_code_hash IS NOT NULL AND reset_expires > NOW()');
    $stmt->execute([$customerId]);
    $row = $stmt->fetch();
    if (!$row) {
        return 'none';
    }
    if (!preg_match('/^\d{6}$/', $code) || !password_verify($code, $row['reset_code_hash'])) {
        if ((int) $row['reset_tries'] + 1 >= RESET_CODE_TRIES) {
            reset_code_clear($pdo, $customerId);
            return 'locked';
        }
        $pdo->prepare('UPDATE customers SET reset_tries = reset_tries + 1 WHERE customer_id = ?')->execute([$customerId]);
        return 'wrong';
    }
    if ($use) {
        reset_code_clear($pdo, $customerId);
    }
    return 'ok';
}

// the account's code stops working (used, or too many wrong tries)
function reset_code_clear(PDO $pdo, int $customerId): void
{
    $pdo->prepare('UPDATE customers SET reset_code_hash = NULL, reset_expires = NULL, reset_tries = 0 WHERE customer_id = ?')
        ->execute([$customerId]);
}
