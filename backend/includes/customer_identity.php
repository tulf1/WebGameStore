<?php
// Author: Rakan Tawfiq 

require_once __DIR__ . '/../config/db_connect.php';

start_session();
check_csrf();

const CUSTOMER_COOKIE      = 'customer_identifier';
const CUSTOMER_COOKIE_LIFE = 60 * 60 * 24 * 365;   // 1 year
const CUSTOMER_COOKIE_PATH = '/GamingStore/';

// set cookie  
function set_customer_cookie(string $token): void
{
    setcookie(CUSTOMER_COOKIE, $token, [
        'expires'  => time() + CUSTOMER_COOKIE_LIFE,
        'path'     => CUSTOMER_COOKIE_PATH,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[CUSTOMER_COOKIE] = $token;
}

// Inserts a new guest customer 
function create_guest_customer(PDO $pdo): int
{
    guests_cleanup($pdo);
    $token = bin2hex(random_bytes(32));   // 64 hex chars, unguessable
    $stmt  = $pdo->prepare('INSERT INTO customers (customer_identifier) VALUES (?)');
    $stmt->execute([$token]);
    set_customer_cookie($token);
    return (int) $pdo->lastInsertId();
}

// guest rows left with nothing on them (no cart, no wishlist, no orders) for a day are removed,
// each new guest row cleans up (a guest that bought something always stays, its orders need it)
function guests_cleanup(PDO $pdo): void
{
    $pdo->exec('DELETE FROM customers
                WHERE password_hash IS NULL AND created_at < NOW() - INTERVAL 1 DAY
                  AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.customer_id = customers.customer_id)
                  AND NOT EXISTS (SELECT 1 FROM cart c WHERE c.customer_id = customers.customer_id)
                  AND NOT EXISTS (SELECT 1 FROM wishlist w WHERE w.customer_id = customers.customer_id)');
}

// removes the cookie: it belonged to an account (an account needs its password, the cookie alone is not enough) or to nobody
function clear_customer_cookie(): void
{
    setcookie(CUSTOMER_COOKIE, '', [
        'expires'  => time() - 3600,
        'path'     => CUSTOMER_COOKIE_PATH,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    unset($_COOKIE[CUSTOMER_COOKIE]);
}

// the visitor's customer id, the guest row is only made here, the first time the visitor saves something
// (add to cart, wishlist, create account), so a visit that only looks adds no row
function customer_id_for_saving(PDO $pdo): int
{
    global $customer_id;
    if ($customer_id === null) {
        $customer_id = create_guest_customer($pdo);
    }
    return $customer_id;
}

// customer_id by cookie token
function find_customer_by_token(PDO $pdo, string $token): ?int
{
    $stmt = $pdo->prepare('SELECT customer_id FROM customers WHERE customer_identifier = ? AND password_hash IS NULL');
    $stmt->execute([$token]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int) $id;
}

$customer_id        = null;
$signed_in_customer = null;   // name, email, phone and address of the signed-in account, page-data.php shows them

// Signed-in account 
if (!empty($_SESSION['customer_id'])) {
    // a blocked account (is_active = 0) is signed out on its next page
    $stmt = $pdo->prepare('SELECT customer_id, name, email, phone, address FROM customers WHERE customer_id = ? AND is_active = 1');
    $stmt->execute([(int) $_SESSION['customer_id']]);
    $found = $stmt->fetch();
    if ($found !== false) {
        $customer_id        = (int) $found['customer_id'];
        $signed_in_customer = $found;
    } else {
        unset($_SESSION['customer_id']);   
    }
}

//  Returning guest 
if ($customer_id === null) {
    $token = $_COOKIE[CUSTOMER_COOKIE] ?? '';
    if (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)) {
        $customer_id = find_customer_by_token($pdo, $token);
        if ($customer_id !== null) {
            set_customer_cookie($token);   
        } else {
            clear_customer_cookie();
        }
    }
}

// The saved cart of this visitor in session of not log
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/cart_table.php';
if ($customer_id === null) {
    $_SESSION['cart'] = [];
} else {
    cart_load($pdo, $customer_id);
}

// a partner store's button (?coupon=GAME-7KQ2X9) saves the gift code for checkout
require_once __DIR__ . '/partner.php';
partner_coupon_remember();
