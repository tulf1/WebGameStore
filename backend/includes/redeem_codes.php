<?php
// Author: Rakan Tawfiq 

require_once __DIR__ . '/functions.php';

const REDEEM_CODE_MAX  = 100;
const REDEEM_ADD_MAX   = 500;

function redeem_parse(string $text): array
{
    $codes = $bad = [];
    foreach (preg_split('/[\r\n,;]+/', $text) as $line) {
        $code = trim($line);
        if ($code === '') {
            continue;
        }
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9\-]{3,' . (REDEEM_CODE_MAX - 1) . '}$/', $code)) {
            $bad[] = mb_substr($code, 0, 40);
            continue;
        }
        $codes[$code] = $code;
    }
    return [array_values($codes), $bad];
}

function redeem_recount(PDO $pdo, int $productId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM redeem_codes WHERE product_id = ? AND order_item_id IS NULL AND sold_at IS NULL');
    $stmt->execute([$productId]);
    $left = (int) $stmt->fetchColumn();
    $pdo->prepare('UPDATE products SET stock = ? WHERE product_id = ?')->execute([$left, $productId]);
    return $left;
}

function redeem_take(PDO $pdo, int $productId, int $orderItemId, int $qty): array
{
    $stmt = $pdo->prepare('SELECT code_id, code FROM redeem_codes WHERE product_id = ? AND order_item_id IS NULL AND sold_at IS NULL
                           ORDER BY code_id LIMIT ' . max(1, $qty) . ' FOR UPDATE');
    $stmt->execute([$productId]);
    $rows = $stmt->fetchAll();
    if (count($rows) < $qty) {
        return [];
    }
    $sell = $pdo->prepare('UPDATE redeem_codes SET order_item_id = ?, sold_at = NOW() WHERE code_id = ? AND order_item_id IS NULL');
    foreach ($rows as $row) {
        $sell->execute([$orderItemId, (int) $row['code_id']]);
        if ($sell->rowCount() !== 1) {
            return [];
        }
    }
    return array_column($rows, 'code');
}

function redeem_order_codes(PDO $pdo, int $orderId): array
{
    $stmt = $pdo->prepare('SELECT rc.order_item_id, rc.code FROM redeem_codes rc
                           JOIN order_items oi ON oi.order_item_id = rc.order_item_id
                           WHERE oi.order_id = ? ORDER BY rc.code_id');
    $stmt->execute([$orderId]);
    $codes = [];
    foreach ($stmt->fetchAll() as $row) {
        $codes[(int) $row['order_item_id']][] = $row['code'];
    }
    return $codes;
}

function redeem_mask(string $code): string
{
    $keep = 3;
    $out  = '';
    for ($i = strlen($code) - 1; $i >= 0; $i--) {
        $ch   = $code[$i];
        $out  = ($ch === '-' ? '-' : ($keep-- > 0 ? $ch : '•')) . $out;
    }
    return $out;
}

function redeem_product_codes(PDO $pdo, int $productId): array
{
    $stmt = $pdo->prepare('SELECT rc.code_id, rc.code, rc.added_at, rc.sold_at, oi.order_id
                           FROM redeem_codes rc LEFT JOIN order_items oi ON oi.order_item_id = rc.order_item_id
                           WHERE rc.product_id = ?
                           ORDER BY rc.sold_at IS NOT NULL, rc.sold_at DESC, rc.code_id DESC');
    $stmt->execute([$productId]);
    return array_map(fn($r) => [
        'id'       => (int) $r['code_id'],
        'code'     => redeem_mask($r['code']),
        'added'    => (string) $r['added_at'],
        'sold'     => $r['sold_at'] !== null || $r['order_id'] !== null,
        'sold_at'  => (string) $r['sold_at'],
        'order'    => $r['order_id'] !== null ? order_ref($r['order_id']) : '',
        'order_id' => $r['order_id'] !== null ? (int) $r['order_id'] : null,
    ], $stmt->fetchAll());
}

function redeem_counts(PDO $pdo): array
{
    $counts = [];
    foreach ($pdo->query('SELECT product_id, SUM(CASE WHEN order_item_id IS NULL AND sold_at IS NULL THEN 1 ELSE 0 END) AS available,
                                 SUM(CASE WHEN order_item_id IS NULL AND sold_at IS NULL THEN 0 ELSE 1 END) AS sold
                          FROM redeem_codes GROUP BY product_id') as $r) {
        $counts[(int) $r['product_id']] = ['available' => (int) $r['available'], 'sold' => (int) $r['sold']];
    }
    return $counts;
}
