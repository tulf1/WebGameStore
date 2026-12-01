<?php
// Author: <FAHAD ALGHAMDI> 
// check out buy 

require_once __DIR__ . '/../includes/customer_identity.php';   
require_once __DIR__ . '/../includes/redeem_codes.php';

const CHECKOUT_PAGE = '/GamingStore/frontend/customer/checkout.php';

// $reload: the page must be opened again to show new prices, so fetch gets the redirect and the message waits in the session
function checkout_back(string $message, array $values = [], array $errors = [], bool $reload = false): void
{
    if ($reload || !is_fetch_request()) {
        $_SESSION['checkout_flash'] = ['message' => $message, 'values' => $values, 'errors' => $errors];
    }
    // fetch gets the message and field errors as json
    reply(['error' => $message, 'fields' => $errors] + ($reload ? ['redirect' => CHECKOUT_PAGE] : []), $reload ? 409 : 422, CHECKOUT_PAGE);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . CHECKOUT_PAGE);
    exit;
}

// re-validate everything 
$values = [
    'name'    => trim((string) ($_POST['name'] ?? '')),
    'email'   => strtolower(trim((string) ($_POST['email'] ?? ''))),
    'phone'   => preg_replace('/[\s-]+/', '', (string) ($_POST['phone'] ?? '')),
    'address' => normalize_short_address((string) ($_POST['address'] ?? '')),   // the national address, like RAAA2919
];
$errors = customer_field_errors($values);
$phone  = valid_ksa_phone($values['phone']);
if ($errors) {
    checkout_back('Please fix the highlighted fields.', $values, $errors);
}

$cart = $_SESSION['cart'] ?? [];
if (!$cart) {
    checkout_back('Your cart is empty, so there is nothing to buy.');
}

// the gift code checkout.js applied (empty = none), checked again below inside the transaction
$couponCode = trim((string) ($_POST['coupon'] ?? ''));
$usedCoupon = null;

$skipped = [];
$orderId = 0;
$hasDigital = $allDigital = false;
try {
    $pdo->beginTransaction();

    // current price, stock and is_deleted
    $ids   = array_map('intval', array_keys($cart));
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt  = $pdo->prepare("SELECT product_id, name, platform, condition_type, price, stock, is_deleted
                            FROM products WHERE product_id IN ($marks) FOR UPDATE");
    $stmt->execute($ids);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[(int) $row['product_id']] = $row;
    }

    // deleted games are skipped and reported
    $buy   = [];
    $short = [];
    foreach ($cart as $id => $line) {
        $id  = (int) $id;
        $qty = (int) ($line['quantity'] ?? 0);
        $row = $rows[$id] ?? null;
        if (!$row || (int) $row['is_deleted'] === 1) {
            $skipped[] = ($row['name'] ?? ($line['name'] ?? 'A game')) . ' (' . ($row['platform'] ?? ($line['platform'] ?? '')) . ')';
            continue;
        }
        $available = (int) $row['stock'];   // locked above with FOR UPDATE
        if ($qty < 1 || $qty > $available) {
            $short[] = $row['name'] . ' (' . $row['platform'] . '): ' . ($available > 0 ? 'only ' . $available . ' left' : 'out of stock');
            continue;
        }
        $buy[] = ['id' => $id, 'qty' => $qty, 'price' => (float) $row['price'], 'digital' => $row['condition_type'] === 'Digital',
                  'platform' => $row['platform']];
    }

    if ($short) {
        $pdo->rollBack();
        checkout_back('Nothing was charged. Not enough stock for ' . implode('; ', $short)
                    . '. Change the quantity in your cart and try again.', $values);
    }
    if (!$buy) {
        $pdo->rollBack();
        cart_clear($pdo, (int) $customer_id);
        foreach ($cart as $id => $line) {
            unset($_SESSION['cart'][$id]);   
        }
        checkout_back('Nothing was charged. These games are no longer sold: ' . implode(', ', $skipped) . '.', $values);
    }

    $total = 0.0;
    foreach ($buy as $item) {
        $total += $item['price'] * $item['qty'];
    }

    // the total the customer saw must still be right
    $shown = $_POST['expected_total'] ?? null;
    if (is_string($shown) && is_numeric($shown) && abs(round($total, 2) - (float) $shown) >= 0.005) {
        $pdo->rollBack();
        checkout_back('A price changed while you were checking out, so nothing was charged. '
                    . 'Please check the new total below and place the order again.', $values, [], true);
    }

    // the gift code is locked until commit, so it is used only once
    $paid = round($total, 2);
    if ($couponCode !== '') {
        $check = partner_coupon_check($pdo, $couponCode, array_column($buy, 'platform'), $paid, true);
        if (!$check['ok']) {
            $pdo->rollBack();
            unset($_SESSION[PARTNER_SESSION_KEY]);
            checkout_back('Nothing was charged. ' . $check['message'] . ' Remove the code or change your cart, then place the order again.', $values);
        }
        $usedCoupon = $check;
        $paid = $check['total'];
    }

    // the order status defaults to processing; total is what is paid
    $stmt = $pdo->prepare('INSERT INTO orders (customer_id, total, subtotal, discount_code, discount_percent, discount_amount, shipping_address, phone)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$customer_id, $paid, round($total, 2), $usedCoupon['code'] ?? null, $usedCoupon['percent'] ?? null,
                    $usedCoupon['amount'] ?? 0, $values['address'], $phone]);
    $orderId = (int) $pdo->lastInsertId();

    if ($usedCoupon) {
        $use = $pdo->prepare('UPDATE partner_coupons SET used_at = NOW(), used_order_id = ? WHERE coupon_id = ? AND used_at IS NULL');
        $use->execute([$orderId, (int) $usedCoupon['coupon']['coupon_id']]);
        if ($use->rowCount() !== 1) {
            throw new RuntimeException('gift code ' . $usedCoupon['code'] . ' was used at the same time');
        }
    }

    // one row per game at price
    $addItem   = $pdo->prepare('INSERT INTO order_items (order_id, product_id, quantity, price_at_purchase) VALUES (?, ?, ?, ?)');
    $takeStock = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE product_id = ? AND stock >= ?');
    foreach ($buy as $item) {
        $addItem->execute([$orderId, $item['id'], $item['qty'], $item['price']]);
        $orderItemId = (int) $pdo->lastInsertId();
        $takeStock->execute([$item['qty'], $item['id'], $item['qty']]);
        if ($takeStock->rowCount() !== 1) {
            throw new RuntimeException('stock changed during checkout');
        }
        if ($item['digital'] && !redeem_take($pdo, $item['id'], $orderItemId, $item['qty'])) {
            throw new RuntimeException('not enough redeem codes for product ' . $item['id']);
        }
    }
    $hasDigital = in_array(true, array_column($buy, 'digital'), true);
    $allDigital = !in_array(false, array_column($buy, 'digital'), true);

    cart_clear($pdo, (int) $customer_id);   
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('checkout_buy failed: ' . $e->getMessage());
    checkout_back('Something went wrong and nothing was charged. Please try again.', $values);
}

// the cart is done
$_SESSION['cart'] = [];
if ($usedCoupon) {
    unset($_SESSION[PARTNER_SESSION_KEY]);
}
$_SESSION['checkout_skipped'] = $skipped;
$_SESSION['last_order_id']    = $orderId;   

// remember the buyer's details
try {
    $email = email_taken($pdo, $values['email'], (int) $customer_id) ? '' : $values['email'];
    $stmt = $pdo->prepare('UPDATE customers SET name = ?, email = COALESCE(NULLIF(?, \'\'), email), phone = ?, address = ?
                           WHERE customer_id = ?');
    $stmt->execute([$values['name'], $email, $phone, $values['address'], $customer_id]);
} catch (Throwable $e) {
    error_log('checkout_buy: could not save customer details: ' . $e->getMessage());
}

// email the order confirmation to the email typed at checkout
try {
    require_once __DIR__ . '/../includes/order_receipt.php';
    require_once __DIR__ . '/../includes/mailer.php';
    $placed = order_load($pdo, $orderId, (int) $customer_id);
    if ($placed) {
        [$subject, $html] = email_order_placed($placed, $values['name']);
        send_email($pdo, $values['email'], $subject, $html, 'order_placed', (int) $customer_id);
    }
    if ($placed && $hasDigital) {
        [$subject, $html] = email_redeem_codes($placed, $values['name']);
        $codes = array_merge(...array_values(array_map(fn($it) => $it['codes'], $placed['items'])));
        $sent  = send_email($pdo, $values['email'], $subject, $html, 'redeem_codes', (int) $customer_id, ['secret' => $codes, 'always_mask' => true]);
        if ($sent['ok'] && $allDigital) {
            $pdo->prepare("UPDATE orders SET status = 'Shipped' WHERE order_id = ? AND status = 'Processing'")->execute([$orderId]);
        }
    }
} catch (Throwable $e) {
    error_log('checkout_buy: confirmation email: ' . $e->getMessage());
}

// our gift code for the partner store: saved now, the partner API (node) sends it to the partner (later if it is off),
// and the customer's email with the code goes once the partner has it
try {
    partner_send_gift($pdo, $orderId);
} catch (Throwable $e) {
    error_log('checkout_buy: partner gift: ' . $e->getMessage());
}

if (is_fetch_request()) {
    json_out(['ok' => true, 'redirect' => CHECKOUT_PAGE . '?order=' . $orderId]);
}
header('Location: ' . CHECKOUT_PAGE . '?order=' . $orderId);
exit;

// Author: <FAHAD ALGHAMDI> 
