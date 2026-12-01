<?php
// Author: Rakan Tawfiq 

require_once __DIR__ . '/../includes/admin_page.php';
require_once __DIR__ . '/../includes/redeem_codes.php';

require_method('POST');

$action    = (string) ($_POST['action'] ?? '');
$productId = (int) ($_POST['product_id'] ?? 0);

$stmt = $pdo->prepare("SELECT product_id, name, platform FROM products WHERE product_id = ? AND condition_type = 'Digital'");
$stmt->execute([$productId]);
$product = $stmt->fetch();
if (!$product) {
    json_out(['error' => 'This digital game was not found. Refresh the page.'], 404);
}

function codes_reply(PDO $pdo, int $productId, array $extra = []): void
{
    $codes = redeem_product_codes($pdo, $productId);
    $sold  = count(array_filter($codes, fn($c) => $c['sold']));
    json_out(['ok' => true, 'codes' => $codes, 'available' => count($codes) - $sold, 'sold' => $sold] + $extra);
}

switch ($action) {
    case 'list':
        codes_reply($pdo, $productId);
        break;

    case 'add':
        [$codes, $bad] = redeem_parse((string) ($_POST['codes'] ?? ''));
        if (!$codes && !$bad) {
            json_out(['error' => 'Paste at least one code, one per line.', 'field' => 'codes'], 422);
        }
        if ($bad) {
            json_out(['error' => 'These are not valid codes: ' . implode(', ', array_slice($bad, 0, 5)) . (count($bad) > 5 ? '…' : '')
                      . '. A code is 4 to ' . REDEEM_CODE_MAX . ' letters, numbers or dashes.', 'field' => 'codes'], 422);
        }
        if (count($codes) > REDEEM_ADD_MAX) {
            json_out(['error' => 'Add ' . REDEEM_ADD_MAX . ' codes at most in one go.', 'field' => 'codes'], 422);
        }
        $marks = implode(',', array_fill(0, count($codes), '?'));
        $taken = $pdo->prepare("SELECT code FROM redeem_codes WHERE code IN ($marks)");
        $taken->execute($codes);
        $known = array_flip($taken->fetchAll(PDO::FETCH_COLUMN));
        $new   = array_values(array_filter($codes, fn($c) => !isset($known[$c])));
        try {
            $pdo->beginTransaction();
            $add = $pdo->prepare('INSERT INTO redeem_codes (product_id, code) VALUES (?, ?)');
            foreach ($new as $code) {
                $add->execute([$productId, $code]);
            }
            redeem_recount($pdo, $productId);
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('redeem_action add failed: ' . $e->getMessage());
            json_out(['error' => 'The codes could not be saved. Nothing was added.'], 500);
        }
        $skipped = count($codes) - count($new);
        codes_reply($pdo, $productId, ['message' => count($new) . ' code' . (count($new) === 1 ? '' : 's') . ' added to '
            . $product['name'] . ' (' . $product['platform'] . ').' . ($skipped ? ' ' . $skipped . ' already in the store, skipped.' : '')]);
        break;

    case 'delete':
        $codeId = (int) ($_POST['code_id'] ?? 0);
        $del = $pdo->prepare('DELETE FROM redeem_codes WHERE code_id = ? AND product_id = ? AND order_item_id IS NULL AND sold_at IS NULL');
        $del->execute([$codeId, $productId]);
        if ($del->rowCount() === 0) {
            json_out(['error' => 'Only a code that is not sold yet can be removed. Refresh the page.'], 409);
        }
        redeem_recount($pdo, $productId);
        codes_reply($pdo, $productId, ['message' => 'The code was removed.']);
        break;

    default:
        json_out(['error' => 'Unknown action'], 400);
}
