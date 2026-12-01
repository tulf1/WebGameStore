<?php
// Name : NASSER TURKI WAHBU 

require_once __DIR__ . '/../includes/admin_page.php';
require_once __DIR__ . '/../includes/admin_accounts.php';
require_once __DIR__ . '/../includes/mailer.php';

require_method('POST');

const EMAIL_CODE_MINUTES = 10;
const EMAIL_CODE_TRIES   = 5;

$me     = (int) $_SESSION['admin_id'];
$action = (string) ($_POST['action'] ?? '');

function admins_list(PDO $pdo, int $me): array
{
    return array_map(fn($a) => [
        'admin_id'   => (int) $a['admin_id'],
        'email'      => $a['email'],
        'last_login' => (string) $a['last_login'],
        'me'         => (int) $a['admin_id'] === $me,
    ], $pdo->query('SELECT admin_id, email, last_login FROM admin ORDER BY admin_id')->fetchAll());
}

function admins_reply(PDO $pdo, int $me, string $message, array $extra = []): void
{
    json_out(['ok' => true, 'message' => $message, 'admins' => admins_list($pdo, $me)] + $extra);
}

function new_password_fields(string $password, string $password2): array
{
    if ($problem = password_problem($password)) {
        return ['password' => $problem];
    }
    return $password !== $password2 ? ['password2' => 'The two passwords are not the same.'] : [];
}

function fields_error(array $fields): void
{
    json_out(['error' => reset($fields), 'fields' => $fields], 422);
}

switch ($action) {
    case 'add':
        $email  = strtolower(trim((string) ($_POST['email'] ?? '')));
        $fields = [];
        if ($problem = admin_email_problem($pdo, $email, 0)) {
            $fields['email'] = $problem;
        }
        $fields += new_password_fields((string) ($_POST['password'] ?? ''), (string) ($_POST['password2'] ?? ''));
        if ($fields) {
            fields_error($fields);
        }
        $pdo->prepare('INSERT INTO admin (email, password) VALUES (?, ?)')
            ->execute([$email, password_hash((string) $_POST['password'], PASSWORD_DEFAULT)]);
        admins_reply($pdo, $me, $email . ' was added. They log in with this email and password, then the code sent to the email.');
        break;

    case 'remove':
        $id = (int) ($_POST['admin_id'] ?? 0);
        if ($id === $me) {
            json_out(['error' => 'You can’t remove your own account.'], 422);
        }
        if ((int) $pdo->query('SELECT COUNT(*) FROM admin')->fetchColumn() <= 1) {
            json_out(['error' => 'The store needs at least one admin.'], 422);
        }
        $find = $pdo->prepare('SELECT email FROM admin WHERE admin_id = ?');
        $find->execute([$id]);
        $email = $find->fetchColumn();
        if ($email === false) {
            json_out(['error' => 'This admin was not found. Refresh the page.'], 404);
        }
        $pdo->prepare('DELETE FROM admin WHERE admin_id = ?')->execute([$id]);
        admins_reply($pdo, $me, $email . ' was removed and can’t log in anymore.');
        break;

    case 'password':
        $stmt = $pdo->prepare('SELECT password FROM admin WHERE admin_id = ?');
        $stmt->execute([$me]);
        if (!password_verify((string) ($_POST['current'] ?? ''), (string) $stmt->fetchColumn())) {
            fields_error(['current' => 'Your current password is not right.']);
        }
        if ($fields = new_password_fields((string) ($_POST['password'] ?? ''), (string) ($_POST['password2'] ?? ''))) {
            fields_error($fields);
        }
        $pdo->prepare('UPDATE admin SET password = ? WHERE admin_id = ?')
            ->execute([password_hash((string) $_POST['password'], PASSWORD_DEFAULT), $me]);
        admins_reply($pdo, $me, 'Your password was changed.');
        break;

    case 'email_code':
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        if ($problem = admin_email_problem($pdo, $email, $me)) {
            fields_error(['email' => $problem]);
        }
        if ($email === strtolower((string) $_SESSION['admin_username'])) {
            fields_error(['email' => 'This is already your email.']);
        }
        $wait = attempts_wait_minutes('admin_code', $email, 3, 9, EMAIL_CODE_MINUTES);
        if ($wait > 0) {
            json_out(['error' => 'Too many codes asked for. Please wait ' . $wait . ' minute' . ($wait === 1 ? '' : 's') . ' and try again.'], 429);
        }
        attempt_record('admin_code', $email);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        [$subject, $html] = email_admin_code($code, EMAIL_CODE_MINUTES, 'email');
        $sent = send_email($pdo, $email, $subject, $html, 'admin_code', null, ['secret' => $code]);
        if (!$sent['ok']) {
            json_out(['error' => 'The code could not be emailed. Check the email and the MAIL settings in .env.'], 503);
        }
        $_SESSION['admin_email_change'] = ['email' => $email, 'hash' => password_hash($code, PASSWORD_DEFAULT),
                                           'expires' => time() + EMAIL_CODE_MINUTES * 60, 'tries' => 0];
        json_out(['ok' => true, 'sentTo' => masked_email($email), 'message' => 'We emailed a 6-digit code to ' . masked_email($email) . '.']);
        break;

    case 'email_confirm':
        $change = $_SESSION['admin_email_change'] ?? null;
        if (!is_array($change) || $change['expires'] < time()) {
            unset($_SESSION['admin_email_change']);
            json_out(['error' => 'This code has expired. Ask for a new one.', 'restart' => true], 410);
        }
        $code = preg_replace('/\D+/', '', (string) ($_POST['code'] ?? ''));
        if (!preg_match('/^\d{6}$/', $code) || !password_verify($code, $change['hash'])) {
            $_SESSION['admin_email_change']['tries'] = (int) $change['tries'] + 1;
            if ($_SESSION['admin_email_change']['tries'] >= EMAIL_CODE_TRIES) {
                unset($_SESSION['admin_email_change']);
                json_out(['error' => 'Too many wrong codes. Ask for a new one.', 'restart' => true], 429);
            }
            fields_error(['code' => 'That code is not right. Check the email and try again.']);
        }
        unset($_SESSION['admin_email_change']);
        if ($problem = admin_email_problem($pdo, $change['email'], $me)) {
            json_out(['error' => $problem, 'restart' => true], 409);
        }
        $pdo->prepare('UPDATE admin SET email = ? WHERE admin_id = ?')->execute([$change['email'], $me]);
        $_SESSION['admin_username'] = $change['email'];
        admins_reply($pdo, $me, 'Your email is now ' . $change['email'] . '. Use it the next time you log in.', ['email' => $change['email']]);
        break;

    default:
        json_out(['error' => 'Unknown action'], 400);
}
