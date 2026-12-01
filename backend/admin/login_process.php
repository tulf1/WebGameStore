<?php
// Author: Rakan Tawfiq 

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/admin_accounts.php';

start_session();
check_csrf();

const LOGIN_PAGE = '/GamingStore/frontend/admin/login.php';
const ADMIN_CODE_MINUTES = 10;
const ADMIN_CODE_TRIES   = 5;
const ADMIN_CODE_SENDS   = 3;

// Sends the visitor back to the login page with an error
function back_to_login(string $error, string $username = '', int $minutes = 0): void
{
    $query = ['error' => $error];
    if ($username !== '') {
        $query['u'] = $username;   
    }
    if ($minutes > 0) {
        $query['m'] = $minutes;   // how long a locked login waits
    }
    // the vue login page sends fetch and wants json
    [$data, $status] = [
        'empty'  => [['error' => 'Please enter your email and password.'], 422],
        'locked' => [['error' => login_wait_message($minutes)], 429],
    ][$error] ?? [['error' => 'Incorrect email or password.'], 401];
    reply($data, $status, LOGIN_PAGE . '?' . http_build_query($query));
}

function admin_code_send(PDO $pdo, int $adminId, string $email, string $purpose = 'login'): array
{
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $_SESSION['admin_code'] = [
        'id'      => $adminId,
        'email'   => $email,
        'hash'    => password_hash($code, PASSWORD_DEFAULT),
        'expires' => time() + ADMIN_CODE_MINUTES * 60,
        'tries'   => 0,
    ];
    attempt_record('admin_code', $email);
    [$subject, $html] = email_admin_code($code, ADMIN_CODE_MINUTES, $purpose);
    $sent = send_email($pdo, $email, $subject, $html, 'admin_code', null, ['secret' => $code]);
    if (!$sent['ok']) {
        unset($_SESSION['admin_code']);
    }
    return $sent;
}

function code_sent_reply(array $sent, string $email): void
{
    if (!$sent['ok']) {
        reply(['error' => 'The login code could not be emailed. Check the MAIL settings in .env and try again.'], 503,
              LOGIN_PAGE . '?error=mail');
    }
    reply(['ok' => true, 'step' => 'code', 'email' => masked_email($email), 'minutes' => ADMIN_CODE_MINUTES],
          200, LOGIN_PAGE);
}

// a POST from the form.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . LOGIN_PAGE);
    exit;
}

$action  = (string) ($_POST['action'] ?? 'login');
$pending = $_SESSION['admin_code'] ?? null;

if ($action === 'cancel') {
    unset($_SESSION['admin_code'], $_SESSION['admin_setup_id']);
    reply(['ok' => true], 200, LOGIN_PAGE);
}

if ($action === 'setup') {
    $setupId = admin_setup_login_id($pdo);
    if (!$setupId && !admin_setup_needed($pdo)) {
        reply(['error' => 'The admin account is already set up. Please log in.', 'restart' => true], 409, LOGIN_PAGE);
    }
    $email     = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password  = (string) ($_POST['password'] ?? '');
    $password2 = (string) ($_POST['password2'] ?? '');
    $fields    = [];
    if ($problem = admin_email_problem($pdo, $email, $setupId ?: (int) $pdo->query('SELECT COALESCE(MIN(admin_id), 1) FROM admin')->fetchColumn())) {
        $fields['email'] = $problem;
    }
    if ($problem = password_problem($password)) {
        $fields['password'] = $problem;
    } elseif ($password !== $password2) {
        $fields['password2'] = 'The two passwords are not the same.';
    }
    if ($fields) {
        reply(['error' => reset($fields), 'fields' => $fields], 422, LOGIN_PAGE);
    }
    $wait = attempts_wait_minutes('admin_code', $email, ADMIN_CODE_SENDS, ADMIN_CODE_SENDS * 3, ADMIN_CODE_MINUTES);
    if ($wait > 0) {
        reply(['error' => 'Too many codes asked for. Please wait ' . $wait . ' minute' . ($wait === 1 ? '' : 's') . ' and try again.'],
              429, LOGIN_PAGE);
    }
    $sent = admin_code_send($pdo, $setupId, $email, 'setup');
    if ($sent['ok']) {
        $_SESSION['admin_code']['setup'] = password_hash($password, PASSWORD_DEFAULT);
    }
    code_sent_reply($sent, $email);
}

if ($action === 'resend') {
    if (!is_array($pending)) {
        reply(['error' => 'Please log in again.', 'restart' => true], 410, LOGIN_PAGE . '?error=expired');
    }
    $wait = attempts_wait_minutes('admin_code', $pending['email'], ADMIN_CODE_SENDS, ADMIN_CODE_SENDS * 3, ADMIN_CODE_MINUTES);
    if ($wait > 0) {
        reply(['error' => 'Too many codes asked for. Please wait ' . $wait . ' minute' . ($wait === 1 ? '' : 's') . ' and try again.'],
              429, LOGIN_PAGE);
    }
    $setup = $pending['setup'] ?? null;
    $sent  = admin_code_send($pdo, (int) $pending['id'], (string) $pending['email'], $setup ? 'setup' : 'login');
    if ($sent['ok'] && $setup) {
        $_SESSION['admin_code']['setup'] = $setup;
    }
    code_sent_reply($sent, (string) $pending['email']);
}

if ($action === 'code') {
    if (!is_array($pending) || $pending['expires'] < time()) {
        unset($_SESSION['admin_code']);
        reply(['error' => 'This code has expired. Please log in again.', 'restart' => true], 410, LOGIN_PAGE . '?error=expired');
    }
    $code = preg_replace('/\D+/', '', (string) ($_POST['code'] ?? ''));
    if (!preg_match('/^\d{6}$/', $code) || !password_verify($code, $pending['hash'])) {
        $_SESSION['admin_code']['tries'] = (int) $pending['tries'] + 1;
        if ($_SESSION['admin_code']['tries'] >= ADMIN_CODE_TRIES) {
            unset($_SESSION['admin_code']);
            reply(['error' => 'Too many wrong codes. Please log in again.', 'restart' => true], 429, LOGIN_PAGE . '?error=codelocked');
        }
        reply(['error' => 'That code is not right. Check the email and try again.', 'fields' => ['code' => 'Wrong code.']], 401,
              LOGIN_PAGE . '?error=code');
    }
    if (isset($pending['setup'])) {
        unset($_SESSION['admin_code']);
        $setupId = (int) $pending['id'];
        if ($setupId > 0 ? $setupId !== admin_setup_login_id($pdo) : !admin_setup_needed($pdo)) {
            reply(['error' => 'The admin account is already set up. Please log in.', 'restart' => true], 409, LOGIN_PAGE);
        }
        $admin = admin_finish_setup($pdo, (string) $pending['email'], (string) $pending['setup'], $setupId);
        unset($_SESSION['admin_setup_id']);
    } else {
        $stmt = $pdo->prepare('SELECT admin_id, email FROM admin WHERE admin_id = ?');
        $stmt->execute([(int) $pending['id']]);
        $admin = $stmt->fetch();
        unset($_SESSION['admin_code']);
    }
    if (!$admin) {
        reply(['error' => 'Please log in again.', 'restart' => true], 410, LOGIN_PAGE . '?error=expired');
    }
    attempts_clear('admin_code', $admin['email']);
    $pdo->prepare('UPDATE admin SET last_login = NOW() WHERE admin_id = ?')->execute([(int) $admin['admin_id']]);

    // Success
    session_regenerate_id(true);
    $_SESSION['admin_logged_in'] = true;
    $_SESSION['admin_id']        = (int) $admin['admin_id'];
    $_SESSION['admin_username']  = $admin['email'];

    if (is_fetch_request()) {
        json_out(['ok' => true, 'redirect' => '/GamingStore/frontend/admin/dashboard.php']);
    }
    header('Location: /GamingStore/frontend/admin/dashboard.php');
    exit;
}

$username = strtolower(trim((string) ($_POST['email'] ?? '')));
$password = (string) ($_POST['password'] ?? '');

// Server-side re-validation 
if ($username === '' || $password === '') {
    back_to_login('empty', $username);
}
if (mb_strlen($username) > 100 || !filter_var($username, FILTER_VALIDATE_EMAIL) || strlen($password) > 255) {
    back_to_login('1', $username);
}
if (admin_setup_needed($pdo)) {
    reply(['error' => 'There is no admin account yet. Set one up first.', 'setup' => true], 409, LOGIN_PAGE);
}

// too many wrong passwords: wait before trying again
$wait = login_wait_minutes('admin', $username);
if ($wait > 0) {
    back_to_login('locked', $username, $wait);
}

$stmt = $pdo->prepare('SELECT admin_id, email, password FROM admin WHERE email = ?');
$stmt->execute([$username]);
$admin = $stmt->fetch();

// username or the password is wrong.
if (!$admin || !password_verify($password, $admin['password'])) {
    login_failed('admin', $username);
    back_to_login('1', $username);
}
login_succeeded('admin', $username);

// hash pass 
if (password_needs_rehash($admin['password'], PASSWORD_DEFAULT)) {
    $update = $pdo->prepare('UPDATE admin SET password = ? WHERE admin_id = ?');
    $update->execute([password_hash($password, PASSWORD_DEFAULT), $admin['admin_id']]);
}

if (admin_is_example_email((string) $admin['email'])) {
    $_SESSION['admin_setup_id'] = ['id' => (int) $admin['admin_id'], 'expires' => time() + ADMIN_CODE_MINUTES * 60];
    reply(['ok' => true, 'step' => 'setup',
           'message' => 'Password is right. This account still uses the example email, so enter your real email and a new password.'],
          200, LOGIN_PAGE);
}

$wait = attempts_wait_minutes('admin_code', $admin['email'], ADMIN_CODE_SENDS, ADMIN_CODE_SENDS * 3, ADMIN_CODE_MINUTES);
if ($wait > 0) {
    reply(['error' => 'Too many codes asked for. Please wait ' . $wait . ' minute' . ($wait === 1 ? '' : 's') . ' and try again.'],
          429, LOGIN_PAGE . '?error=locked&m=' . $wait);
}
code_sent_reply(admin_code_send($pdo, (int) $admin['admin_id'], (string) $admin['email']), (string) $admin['email']);
