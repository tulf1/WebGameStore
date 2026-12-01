<?php
// Author: <FAHAD ALGHAMDI> 

require_once __DIR__ . '/../includes/customer_identity.php';   

// sends the json reply cart.js
function cart_action_reply(array $data, int $status = 200): void
{
    $note = !empty($data['ok']) ? 'updated' : (($data['error'] ?? '') === 'stock' ? 'stock' : 'error');
    reply($data, $status, '/GamingStore/frontend/customer/cart.php?cart=' . $note);
}

// the reply every successful action sends
function cart_action_ok(array $extra = []): void
{
    cart_action_reply(['ok' => true, 'count' => cart_count(), 'total' => cart_total()] + $extra);
}

// product_id from the post
function cart_action_product_id(): int
{
    $id = filter_var($_POST['product_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false || !isset($_SESSION['cart'][$id])) {
        cart_action_reply(['error' => 'invalid', 'message' => 'That game is not in your cart any more.',
                           'count' => cart_count(), 'total' => cart_total()], 400);
    }
    return $id;
}

require_method('POST');

$action = (string) ($_POST['action'] ?? '');

switch ($action) {
    case 'update':
        $productId = cart_action_product_id();
        $quantity  = filter_var($_POST['quantity'] ?? '', FILTER_VALIDATE_INT, ['options' => ['max_range' => 999]]);
        if ($quantity === false) {
            cart_action_reply(['error' => 'invalid', 'message' => 'Quantity must be a whole number of 1 or more.'], 400);
        }
        // 0 or less removes the line
        if ($quantity <= 0) {
            cart_delete_line($pdo, (int) $customer_id, $productId);
            unset($_SESSION['cart'][$productId]);
            cart_action_ok(['removed' => true, 'quantity' => 0]);
        }
        $stmt = $pdo->prepare('SELECT price, stock FROM products WHERE product_id = ? AND is_deleted = 0');
        $stmt->execute([$productId]);
        $row       = $stmt->fetch();
        $available = $row ? (int) $row['stock'] : 0;
        if ($quantity > $available) {
            $name = $_SESSION['cart'][$productId]['name'] ?? 'This game';
            $msg  = $available <= 0 ? 'Sorry, ' . $name . ' is out of stock now.' : 'Only ' . $available . ' left.';
            cart_action_reply(['error' => 'stock', 'message' => $msg, 'available' => $available,
                               'quantity' => (int) $_SESSION['cart'][$productId]['quantity'],
                               'count' => cart_count(), 'total' => cart_total()], 409);
        }
        // refresh the display price
        cart_save_line($pdo, (int) $customer_id, $productId, $quantity);
        $_SESSION['cart'][$productId]['price']    = (float) $row['price'];
        $_SESSION['cart'][$productId]['quantity'] = $quantity;
        cart_action_ok(['quantity' => $quantity, 'available' => $available]);
        break;

    case 'remove':
        $productId = cart_action_product_id();
        cart_delete_line($pdo, (int) $customer_id, $productId);
        unset($_SESSION['cart'][$productId]);
        cart_action_ok(['removed' => true]);
        break;

    case 'empty':
        cart_clear($pdo, (int) $customer_id);
        $_SESSION['cart'] = [];
        cart_action_ok();
        break;

    default:
        cart_action_reply(['error' => 'action', 'message' => 'Unknown action.'], 400);
}

// Author: <FAHAD ALGHAMDI> 

