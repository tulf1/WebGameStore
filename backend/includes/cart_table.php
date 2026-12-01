<?php
// Author: Rakan Tawfiq 

// refills $_SESSION['cart'] from the cart table
function cart_load(PDO $pdo, int $customerId): void
{
    $stmt = $pdo->prepare('SELECT c.product_id, c.quantity, p.name, p.platform, p.price, p.is_deleted
                           FROM cart c JOIN products p ON p.product_id = c.product_id
                           WHERE c.customer_id = ? ORDER BY c.added_date, c.product_id');
    $stmt->execute([$customerId]);
    $_SESSION['cart'] = [];
    foreach ($stmt->fetchAll() as $row) {
        $_SESSION['cart'][(int) $row['product_id']] = [
            'name'     => $row['name'],
            'platform' => $row['platform'],
            'price'    => (int) $row['is_deleted'] === 1 ? 0.0 : (float) $row['price'],
            'quantity' => (int) $row['quantity'],
        ];
    }
}

// saves cart
function cart_save_line(PDO $pdo, int $customerId, int $productId, int $quantity): void
{
    $stmt = $pdo->prepare('INSERT INTO cart (customer_id, product_id, quantity) VALUES (?, ?, ?)
                           ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)');
    $stmt->execute([$customerId, $productId, $quantity]);
}

// removes from cart. 
function cart_delete_line(PDO $pdo, int $customerId, int $productId): void
{
    $pdo->prepare('DELETE FROM cart WHERE customer_id = ? AND product_id = ?')->execute([$customerId, $productId]);
}

// empty the saved cart. 
function cart_clear(PDO $pdo, int $customerId): void
{
    $pdo->prepare('DELETE FROM cart WHERE customer_id = ?')->execute([$customerId]);
}

// copy guest cart to sign in
function cart_merge(PDO $pdo, int $fromCustomerId, int $toCustomerId): void
{
    if ($fromCustomerId === $toCustomerId) {
        return;
    }
    $stmt = $pdo->prepare('SELECT password_hash FROM customers WHERE customer_id = ?');
    $stmt->execute([$fromCustomerId]);
    if ($stmt->fetchColumn() !== null) {
        return;   
    }

    $stmt = $pdo->prepare('SELECT c.product_id, c.quantity, p.stock, a.quantity AS account_qty
                           FROM cart c
                           JOIN products p ON p.product_id = c.product_id
                           LEFT JOIN cart a ON a.customer_id = ? AND a.product_id = c.product_id
                           WHERE c.customer_id = ?');
    $stmt->execute([$toCustomerId, $fromCustomerId]);
    $lines = $stmt->fetchAll();

    $pdo->beginTransaction();
    try {
        foreach ($lines as $line) {
            $guest   = (int) $line['quantity'];
            $account = (int) ($line['account_qty'] ?? 0);
            $qty     = $account === 0 ? $guest : min($account + $guest, max($account, (int) $line['stock']));
            cart_save_line($pdo, $toCustomerId, (int) $line['product_id'], $qty);
        }
        cart_clear($pdo, $fromCustomerId);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('cart_merge failed: ' . $e->getMessage());
    }
}
