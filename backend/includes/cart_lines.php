<?php
// Author: <FAHAD ALGHAMDI> 

// check if data update for prodcut in the cart 
if (!function_exists('cart_count')) {
    require_once __DIR__ . '/functions.php';
}

function cart_lines(PDO $pdo): array
{
    $cart   = $_SESSION['cart'] ?? [];
    $result = ['lines' => [], 'count' => 0, 'total' => 0.0, 'problems' => 0];
    if (!$cart) {
        return $result;
    }

    $ids   = array_map('intval', array_keys($cart));
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt  = $pdo->prepare("SELECT product_id, name, platform, condition_type, picture, price, stock, is_deleted
                            FROM products WHERE product_id IN ($marks)");
    $stmt->execute($ids);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[(int) $row['product_id']] = $row;
    }

    foreach ($cart as $id => $saved) {
        $id   = (int) $id;
        $row  = $rows[$id] ?? null;
        $qty  = (int) ($saved['quantity'] ?? 0);
        $line = [
            'id'        => $id,
            'name'      => $row['name'] ?? ($saved['name'] ?? 'Unknown game'),
            'platform'  => $row['platform'] ?? ($saved['platform'] ?? ''),
            'condition' => $row['condition_type'] ?? '',
            'cover'     => cover_url($row['picture'] ?? null),
            'price'     => (float) ($row['price'] ?? ($saved['price'] ?? 0)),
            'quantity'  => $qty,
            'stock'     => (int) ($row['stock'] ?? 0),
        ];
        if (!$row || (int) $row['is_deleted'] === 1) {
            $line['state'] = 'gone';
        } elseif ($line['stock'] <= 0) {
            $line['state'] = 'out';
        } elseif ($qty > $line['stock']) {
            $line['state'] = 'short';
        } else {
            $line['state'] = 'ok';
        }
        $line['line_total'] = round($line['price'] * $qty, 2);

        if ($line['state'] !== 'gone') {
            $result['count'] += $qty;
            $result['total'] += $line['line_total'];
        }
        if ($line['state'] === 'short' || $line['state'] === 'out') {
            $result['problems']++;
        }
        $result['lines'][] = $line;
    }
    $result['total'] = round($result['total'], 2);
    return $result;
}

// keeps display price in step with the current price
function cart_sync_prices(array $lines): void
{
    foreach ($lines as $line) {
        if (isset($_SESSION['cart'][$line['id']])) {
            $_SESSION['cart'][$line['id']]['price'] = $line['state'] === 'gone' ? 0.0 : $line['price'];
        }
    }
}

// Author: <FAHAD ALGHAMDI> 