<?php
// customer account 
// Author: Rakan Tawfiq 

require_once __DIR__ . '/../includes/customer_identity.php';
require_once __DIR__ . '/../includes/order_receipt.php';
require_once __DIR__ . '/../includes/password_reset.php';

header('Content-Type: application/json; charset=utf-8');

// fields customer 
function customer_public(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT name, email, phone, address FROM customers WHERE customer_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: [];
}

// first problem in the customer fields
function first_field_error(array $values): ?string
{
    $errors = customer_field_errors($values, false);
    return $errors ? reset($errors) : null;
}

// signs this browser in to the account 
function sign_in_customer(PDO $pdo, ?int $guestId, array $row): void
{
    // the guest cart of this browser moves into the account's cart
    if ($guestId !== null) {
        cart_merge($pdo, $guestId, (int) $row['customer_id']);
        guest_join_account($pdo, $guestId, (int) $row['customer_id']);
    }

    session_regenerate_id(true);
    $_SESSION['customer_id'] = (int) $row['customer_id'];
    // Point browser cookie at the account
    set_customer_cookie($row['customer_identifier']);
}

// after the cart, the guest's wishlist moves into the account too
function guest_join_account(PDO $pdo, int $guestId, int $accountId): void
{
    if ($guestId === $accountId) {
        return;
    }
    $pdo->prepare('INSERT IGNORE INTO wishlist (customer_id, product_id, added_date)
                   SELECT ?, w.product_id, w.added_date FROM wishlist w
                   JOIN customers g ON g.customer_id = w.customer_id AND g.password_hash IS NULL
                   WHERE w.customer_id = ?')
        ->execute([$accountId, $guestId]);
    $pdo->prepare('DELETE FROM customers WHERE customer_id = ? AND password_hash IS NULL
                   AND NOT EXISTS (SELECT 1 FROM orders WHERE customer_id = ?)')
        ->execute([$guestId, $guestId]);
}

// a password the customer chose: 8 to 72 characters (72 is the most password_hash() reads)
function check_new_password(string $password): void
{
    if ($problem = password_problem($password)) {
        json_out(['error' => $problem, 'field' => 'password'], 422);
    }
}

// the account that uses this email, or null
function account_by_email(PDO $pdo, string $email): ?array
{
    $stmt = $pdo->prepare('SELECT customer_id, customer_identifier, name, email FROM customers
                           WHERE email = ? AND password_hash IS NOT NULL AND is_active = 1 LIMIT 1');
    $stmt->execute([$email]);
    return $stmt->fetch() ?: null;
}

require_method('POST');

// the reply for a code that didn't pass reset_code_check(): shown under the code boxes
function code_error(string $result): void
{
    [$msg, $status] = [
        'wrong'  => ['That code isn’t right. Check the email and try again.', 422],
        'locked' => ['Too many wrong codes, so that code stopped working. Please ask for a new one.', 429],
    ][$result] ?? ['This code is wrong or has expired. Please ask for a new one.', 410];
    json_out(['error' => $msg, 'field' => 'code'], $status);
}

// the 6 numbers from the email, or a reply under the code boxes
function posted_code(): string
{
    $code = preg_replace('/\D+/', '', (string) ($_POST['code'] ?? ''));
    if (strlen($code) !== 6) {
        json_out(['error' => 'The code is the 6 numbers in the email.', 'field' => 'code'], 422);
    }
    return $code;
}

$action = (string) ($_POST['action'] ?? '');

switch ($action) {

    case 'register':
        $name     = trim((string) ($_POST['name'] ?? ''));
        $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');

        if ($msg = first_field_error(['name' => $name, 'email' => $email])) {
            json_out(['error' => $msg], 422);
        }
        if ($problem = password_problem($password)) {
            json_out(['error' => $problem, 'field' => 'password'], 422);
        }

        $customer_id = customer_id_for_saving($pdo);   // this browser's guest row becomes the account
        $stmt = $pdo->prepare('SELECT password_hash FROM customers WHERE customer_id = ?');
        $stmt->execute([$customer_id]);
        if ($stmt->fetchColumn() !== null) {
            json_out(['error' => 'This browser already has an account. Please sign in instead.'], 409);
        }
        if (email_taken($pdo, $email, $customer_id)) {
            json_out(['error' => 'An account with this email already exists.'], 409);
        }

        $stmt = $pdo->prepare('UPDATE customers SET name = ?, email = ?, password_hash = ?
                               WHERE customer_id = ?');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $customer_id]);

        session_regenerate_id(true);
        $_SESSION['customer_id'] = $customer_id;
        json_out(['ok' => true, 'customer' => customer_public($pdo, $customer_id)]);
        break;

    case 'login':
        $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');

        if ($email === '' || $password === '') {
            json_out(['error' => 'Please enter your email and password.'], 422);
        }
        // too many wrong passwords: wait before trying again
        $wait = login_wait_minutes('customer', $email);
        if ($wait > 0) {
            json_out(['error' => login_wait_message($wait)], 429);
        }

        $stmt = $pdo->prepare('SELECT customer_id, customer_identifier, password_hash, is_active FROM customers
                               WHERE email = ? AND password_hash IS NOT NULL LIMIT 1');
        $stmt->execute([$email]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($password, $row['password_hash'])) {
            login_failed('customer', $email);
            json_out(['error' => 'Incorrect email or password.'], 401);
        }
        login_succeeded('customer', $email);

        // blocked by the admin 
        if ((int) $row['is_active'] !== 1) {
            json_out(['error' => 'This account is blocked. Please contact us at ' . STORE_INFO['email'] . '.'], 403);
        }

        sign_in_customer($pdo, $customer_id, $row);

        json_out(['ok' => true, 'customer' => customer_public($pdo, (int) $row['customer_id'])]);
        break;

    // "Forgot password" step 1: emails a 6-digit code. the reply is the same whether the email has an account or not
    case 'forgot':
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_out(['error' => 'Please enter a valid email address.', 'field' => 'email'], 422);
        }
        $wait = attempts_wait_minutes('reset', $email, RESET_ASK_TRIES, RESET_ASK_TRIES_ALL, RESET_CODE_MINUTES);
        if ($wait > 0) {
            json_out(['error' => 'Too many codes were asked for. Please wait ' . $wait . ' minute' . ($wait === 1 ? '' : 's')
                               . ' and try again.'], 429);
        }
        attempt_record('reset', $email);

        $row = account_by_email($pdo, $email);
        if ($row) {
            reset_code_send($pdo, $row);
        }
        json_out(['ok' => true,
                  'message' => 'If an account uses this email, we sent it a 6-digit code. It works for ' . RESET_CODE_MINUTES . ' minutes.']);
        break;

    // the 6 code boxes are full: is the code right? 
    case 'code_check':
        $code = posted_code();
        if (!empty($_SESSION['customer_id']) && !isset($_POST['email'])) {
            $id = (int) $_SESSION['customer_id'];
        } else {
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                json_out(['error' => 'Please enter a valid email address.', 'field' => 'email'], 422);
            }
            $row = account_by_email($pdo, $email);
            $id  = $row ? (int) $row['customer_id'] : 0;
        }
        $result = $id ? reset_code_check($pdo, $id, $code, false) : 'none';
        if ($result !== 'ok') {
            code_error($result);
        }
        json_out(['ok' => true]);
        break;

    // "Forgot password" step 2: the code from the email and the new password, then the customer is signed in
    case 'reset':
        $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_out(['error' => 'Please enter a valid email address.', 'field' => 'email'], 422);
        }
        $code = posted_code();
        check_new_password($password);

        $row    = account_by_email($pdo, $email);
        $result = $row ? reset_code_check($pdo, (int) $row['customer_id'], $code) : 'none';
        if ($result !== 'ok') {
            code_error($result);
        }

        $id = (int) $row['customer_id'];
        $pdo->prepare('UPDATE customers SET password_hash = ? WHERE customer_id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
        attempts_clear('customer', $email);   // a lock from wrong passwords ends with the new one
        sign_in_customer($pdo, $customer_id, $row);
        [$subject, $html] = email_password_changed((string) $row['name']);
        send_email($pdo, $email, $subject, $html, 'password_changed', $id);

        json_out(['ok' => true, 'customer' => customer_public($pdo, $id)]);
        break;

    // my account, change password step 1: a 6-digit code to the account's own email
    case 'password_code':
        if (empty($_SESSION['customer_id'])) {
            json_out(['error' => 'Please sign in first.'], 401);
        }
        $stmt = $pdo->prepare('SELECT customer_id, name, email FROM customers WHERE customer_id = ? AND password_hash IS NOT NULL');
        $stmt->execute([(int) $_SESSION['customer_id']]);
        $row = $stmt->fetch();
        if (!$row || !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            json_out(['error' => 'Your account has no email to send the code to.'], 422);
        }
        $wait = attempts_wait_minutes('reset', (string) $row['email'], RESET_ASK_TRIES, RESET_ASK_TRIES_ALL, RESET_CODE_MINUTES);
        if ($wait > 0) {
            json_out(['error' => 'Too many codes were asked for. Please wait ' . $wait . ' minute' . ($wait === 1 ? '' : 's')
                               . ' and try again.'], 429);
        }
        attempt_record('reset', (string) $row['email']);

        $sent = reset_code_send($pdo, $row);
        if (!$sent['ok']) {
            json_out(['error' => 'The code couldn’t be sent right now. Please wait a few minutes and try again.'], 502);
        }
        json_out(['ok' => true, 'message' => 'We sent a 6-digit code to ' . $row['email'] . '. It works for ' . RESET_CODE_MINUTES . ' minutes.']);
        break;

    // my account, change password step 2: the code from the email and the new password
    case 'password':
        if (empty($_SESSION['customer_id'])) {
            json_out(['error' => 'Please sign in first.'], 401);
        }
        $id       = (int) $_SESSION['customer_id'];
        $password = (string) ($_POST['password'] ?? '');
        $code     = posted_code();
        check_new_password($password);

        $stmt = $pdo->prepare('SELECT name, email, password_hash FROM customers WHERE customer_id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (password_verify($password, (string) $row['password_hash'])) {
            json_out(['error' => 'The new password is the same as the current one.', 'field' => 'password'], 422);
        }
        $result = reset_code_check($pdo, $id, $code);
        if ($result !== 'ok') {
            code_error($result);
        }

        $pdo->prepare('UPDATE customers SET password_hash = ? WHERE customer_id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
        attempts_clear('customer', (string) $row['email']);   // a lock from wrong passwords ends with the new one
        [$subject, $html] = email_password_changed((string) $row['name']);
        send_email($pdo, (string) $row['email'], $subject, $html, 'password_changed', $id);

        json_out(['ok' => true]);
        break;

    case 'logout':
        unset($_SESSION['customer_id']);
        session_regenerate_id(true);
        // no cookie, so the next person on this browser can't see the account's orders or cart
        clear_customer_cookie();
        $_SESSION['cart'] = [];
        json_out(['ok' => true]);
        break;

    case 'update':
        if (empty($_SESSION['customer_id'])) {
            json_out(['error' => 'Please sign in first.'], 401);
        }
        $id      = (int) $_SESSION['customer_id'];
        $name    = trim((string) ($_POST['name'] ?? ''));
        $email   = strtolower(trim((string) ($_POST['email'] ?? '')));
        $address = normalize_short_address((string) ($_POST['address'] ?? ''));
        $phone   = preg_replace('/[\s-]+/', '', (string) ($_POST['phone'] ?? ''));

        if ($msg = first_field_error(['name' => $name, 'email' => $email, 'phone' => $phone, 'address' => $address])) {
            json_out(['error' => $msg], 422);
        }
        if (email_taken($pdo, $email, $id)) {
            json_out(['error' => 'An account with this email already exists.'], 409);
        }

        $stmt = $pdo->prepare('UPDATE customers SET name = ?, email = ?, phone = ?, address = ?
                               WHERE customer_id = ?');
        $stmt->execute([$name, $email, $phone === '' ? null : valid_ksa_phone($phone),
                        $address === '' ? null : $address, $id]);

        json_out(['ok' => true, 'customer' => customer_public($pdo, $id)]);
        break;

    // every order of the signed-in account
    case 'orders':
        if (empty($_SESSION['customer_id'])) {
            json_out(['error' => 'Please sign in first.'], 401);
        }
        $orders = [];
        foreach (customer_orders($pdo, (int) $_SESSION['customer_id']) as $o) {
            $orders[] = [
                'id'      => (int) $o['order_id'],
                'ref'     => order_ref($o['order_id']),
                'date'    => date('j M Y', strtotime($o['order_date'])),
                'status'  => $o['status'],
                'total'   => (float) $o['total'],
                'address' => $o['shipping_address'],
                'items'   => array_map(fn($it) => [
                    'name'     => $it['name'],
                    'platform' => $it['platform'],
                    'quantity' => (int) $it['quantity'],
                    'cover'    => cover_url($it['picture']),
                ], $o['items']),
            ];
        }
        json_out(['ok' => true, 'orders' => $orders]);
        break;

    default:
        json_out(['error' => 'Unknown action'], 400);
}
