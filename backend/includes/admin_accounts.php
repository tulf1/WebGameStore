<?php
// setup when there no admin in the db
// Name : NASSER TURKI WAHBU 

require_once __DIR__ . '/functions.php';

function admin_setup_needed(PDO $pdo): bool
{
    return $pdo->query('SELECT 1 FROM admin LIMIT 1')->fetchColumn() === false;
}

function admin_is_example_email(string $email): bool
{
    return (bool) preg_match('/@example\.(com|net|org)$/i', $email);
}

function admin_setup_login_id(PDO $pdo): int
{
    $setup = $_SESSION['admin_setup_id'] ?? null;
    if (!is_array($setup) || $setup['expires'] < time()) {
        unset($_SESSION['admin_setup_id']);
        return 0;
    }
    $stmt = $pdo->prepare('SELECT email FROM admin WHERE admin_id = ?');
    $stmt->execute([(int) $setup['id']]);
    $email = $stmt->fetchColumn();
    if ($email === false || !admin_is_example_email((string) $email)) {
        unset($_SESSION['admin_setup_id']);
        return 0;
    }
    return (int) $setup['id'];
}

function admin_email_problem(PDO $pdo, string $email, int $exceptId): string
{
    if ($email === '') {
        return 'Please enter an email.';
    }
    if (mb_strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Please enter a valid email address.';
    }
    if (admin_is_example_email($email)) {
        return 'Use a real email: the login code is sent there.';
    }
    $stmt = $pdo->prepare('SELECT 1 FROM admin WHERE email = ? AND admin_id <> ?');
    $stmt->execute([$email, $exceptId]);
    return $stmt->fetchColumn() ? 'Another admin already uses this email.' : '';
}

function admin_finish_setup(PDO $pdo, string $email, string $passwordHash, int $adminId = 0): array
{
    $first = $adminId > 0 ? $adminId : $pdo->query('SELECT admin_id FROM admin ORDER BY admin_id LIMIT 1')->fetchColumn();
    if ($first === false) {
        $pdo->prepare('INSERT INTO admin (admin_id, email, password) VALUES (1, ?, ?)')->execute([$email, $passwordHash]);
        $first = 1;
    } else {
        $pdo->prepare('UPDATE admin SET email = ?, password = ? WHERE admin_id = ?')->execute([$email, $passwordHash, (int) $first]);
    }
    return ['admin_id' => (int) $first, 'email' => $email];
}
