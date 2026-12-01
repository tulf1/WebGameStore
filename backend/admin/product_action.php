<?php
// Author: Faisal Abdulaziz Alhajri 

// check admin login
require_once __DIR__ . '/../includes/admin_page.php';
require_once __DIR__ . '/../includes/redeem_codes.php';

const MANAGE_PRODUCTS_URL = '/GamingStore/frontend/admin/manage-products.php';

// go back to the list
function back_to_list(string $return, array $extra): void
{
    parse_str($return, $given);
    $keep = array_intersect_key($given, array_flip(['q', 'platform', 'genre', 'condition', 'stock', 'status']));
    $keep = array_filter(array_map(fn($v) => is_string($v) ? mb_substr($v, 0, 100, 'UTF-8') : '', $keep), fn($v) => $v !== '');
    $query = http_build_query(array_merge($keep, $extra));
    // json for the vue page
    $msg   = $extra['msg'] ?? '';
    $codes = ['notfound' => 404, 'badaction' => 400, 'error' => 500];
    reply(['ok' => in_array($msg, ['updated', 'deleted', 'restored'], true), 'msg' => $msg, 'id' => $extra['id'] ?? null],
          $codes[$msg] ?? 200, MANAGE_PRODUCTS_URL . ($query !== '' ? '?' . $query : ''));
}

// back to the edit popup with the errors and what the admin typed
function back_to_edit(string $return, int $productId, array $errors, array $old): void
{
    if (is_fetch_request()) {
        json_out(['error' => $errors['_form'] ?? 'Please fix the highlighted fields.', 'fields' => $errors], 422);
    }
    $_SESSION['mp_flash'] = ['product_id' => $productId, 'errors' => $errors, 'old' => $old];
    back_to_list($return, ['edit' => $productId]);
}

// only post
require_method('POST');

if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    back_to_list('', ['msg' => 'error']);
}

$action    = (string) ($_POST['action'] ?? '');
$productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$return    = (string) ($_POST['return'] ?? '');

switch ($action) {

    // update product
    case 'update':
        if ($productId === false) {
            back_to_list($return, ['msg' => 'notfound']);
        }
        $find = $pdo->prepare('SELECT product_id, picture, condition_type FROM products WHERE product_id = ? AND is_deleted = 0');
        $find->execute([$productId]);
        $current = $find->fetch();
        if (!$current) {
            back_to_list($return, ['msg' => 'notfound']);
        }

        $errors = [];

        $fields = validate_product_fields($pdo, $_POST, $errors);
        ['name' => $name, 'condition_type' => $condition, 'age_rating' => $ageRating, 'price' => $priceRaw,
         'stock' => $stockRaw, 'description' => $description, 'genres' => $genreIds] = $fields;

        $platform = (string) ($_POST['platform'] ?? '');
        if (!in_array($platform, STORE_PLATFORMS, true)) {
            $errors['platform'] = 'Choose a platform from the list.';
        } elseif (in_array($platform, DIGITAL_ONLY_PLATFORMS, true) && $condition !== 'Digital' && !isset($errors['condition_type'])) {
            $errors['condition_type'] = $platform . ' games are sold as Digital only.';
        }
        if ($condition === 'Digital') {
            unset($errors['stock']);
        }
        if ($current['condition_type'] === 'Digital' && $condition !== 'Digital' && !isset($errors['condition_type'])) {
            $left = $pdo->prepare('SELECT COUNT(*) FROM redeem_codes WHERE product_id = ? AND order_item_id IS NULL AND sold_at IS NULL');
            $left->execute([$productId]);
            if ((int) $left->fetchColumn() > 0) {
                $errors['condition_type'] = 'This game still has redeem codes for sale. Remove them in Redeem Codes first.';
            }
        }
        $old = $fields + ['platform' => $platform];

        $cover    = $_FILES['cover'] ?? null;
        $hasCover = has_cover_upload($cover, $errors);

        if (!array_intersect_key($errors, array_flip(['name', 'platform', 'condition_type']))) {
            $dup = $pdo->prepare(
                'SELECT p2.product_id FROM products p1
                 JOIN products p2 ON p2.product_id <> p1.product_id
                                 AND p2.platform = ? AND p2.condition_type = ?
                                 AND ( (p1.igdb_id IS NOT NULL AND p2.igdb_id = p1.igdb_id)
                                    OR (p1.igdb_id IS NULL AND p2.igdb_id IS NULL AND p2.name = ?) )
                 WHERE p1.product_id = ? LIMIT 1'
            );
            $dup->execute([$platform, $condition, $name, $productId]);
            if ($dup->fetchColumn()) {
                $errors['_form'] = "This game is already in the catalog as {$platform} · {$condition}. "
                                 . 'Change its stock there instead, or pick another platform/condition.';
                $errors['platform'] = 'Another product already uses this platform + condition.';
            }
        }

        if ($errors) {
            back_to_edit($return, $productId, $errors, $old);
        }

        try {
            // save everything
            $pdo->beginTransaction();

            $upd = $pdo->prepare(
                'UPDATE products
                 SET name = ?, platform = ?, condition_type = ?, price = ?, stock = ?,
                     description = ?, age_rating = ?, developer = ?, publisher = ?, release_date = ?,
                     supporting_developers = ?, game_modes = ?, player_perspectives = ?
                 WHERE product_id = ? AND is_deleted = 0'
            );
            $upd->execute([
                $name, $platform, $condition, $priceRaw, (int) $stockRaw,
                $description === '' ? null : $description, $ageRating,
                $fields['developer'] === '' ? null : $fields['developer'],
                $fields['publisher'] === '' ? null : $fields['publisher'], $fields['release_date'],
                $fields['supporting_developers'], $fields['game_modes'], $fields['player_perspectives'], $productId,
            ]);
            if ($condition === 'Digital') {
                redeem_recount($pdo, $productId);
            }

            $pdo->prepare('DELETE FROM product_genres WHERE product_id = ?')->execute([$productId]);
            $link = $pdo->prepare('INSERT INTO product_genres (product_id, genre_id) VALUES (?, ?)');
            foreach ($genreIds as $genreId) {
                $link->execute([$productId, $genreId]);
            }

            if ($hasCover) {
                $filename = save_cover_image($cover, $productId);
                $pdo->prepare('UPDATE products SET picture = ? WHERE product_id = ?')->execute([$filename, $productId]);
            }

            // the screenshots the admin ticked to show (shared by every platform of the game)
            if (isset($_POST['screenshots_sent'])) {
                $g = $pdo->prepare('SELECT igdb_id FROM products WHERE product_id = ?');
                $g->execute([$productId]);
                $gameIgdb = (int) $g->fetchColumn();
                if ($gameIgdb > 0) {
                    // the whole list in the popup (it may come fresh from IGDB), and the ticked ones
                    $all   = valid_screenshot_ids($_POST['screenshots_all'] ?? []);
                    $shown = array_values(array_intersect(valid_screenshot_ids($_POST['screenshots_shown'] ?? []), $all));
                    save_game_screenshots($pdo, $gameIgdb, $all, $shown);
                }
            }

            // the trailers the admin ticked to show (shared by every platform of the game)
            if (isset($_POST['videos_sent'])) {
                $g = $pdo->prepare('SELECT igdb_id FROM products WHERE product_id = ?');
                $g->execute([$productId]);
                $gameIgdb = (int) $g->fetchColumn();
                if ($gameIgdb > 0) {
                    $all = valid_video_list($_POST['videos_all'] ?? []);
                    save_game_videos($pdo, $gameIgdb, $all, array_values(array_intersect((array) ($_POST['videos_shown'] ?? []), array_column($all, 'id'))));
                }
            }

            $pdo->commit();
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            back_to_edit($return, $productId, ['cover' => $e->getMessage()], $old);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('product_action update failed: ' . $e->getMessage());
            $friendly = ($e->getCode() === '23000')
                ? 'This game is already in the catalog with that platform and condition.'
                : (($e->getCode() === '22001')
                    ? 'The game name is too long for the database.'
                    : 'The product could not be saved because of a server error. Nothing was changed.');
            back_to_edit($return, $productId, ['_form' => $friendly], $old);
        }

        // the saved row for the vue table
        if (is_fetch_request()) {
            $s = $pdo->prepare('SELECT product_id, name, platform, condition_type, picture, price, stock, age_rating,
                                       is_deleted, igdb_id, description, developer, publisher, release_date, created_at,
                                       supporting_developers, game_modes, player_perspectives
                                FROM products WHERE product_id = ?');
            $s->execute([$productId]);
            $row = $s->fetch();
            $s = $pdo->prepare('SELECT genre_id FROM product_genres WHERE product_id = ?');
            $s->execute([$productId]);
            json_out(['ok' => true, 'msg' => 'updated', 'id' => $productId,
                      'product' => admin_product_row($row, array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN)))]);
        }
        back_to_list($return, ['msg' => 'updated', 'id' => $productId]);
        break;

    // soft delete, not real delete
    case 'delete':
        if ($productId === false) {
            back_to_list($return, ['msg' => 'notfound']);
        }
        $del = $pdo->prepare('UPDATE products SET is_deleted = 1 WHERE product_id = ? AND is_deleted = 0');
        $del->execute([$productId]);
        if ($del->rowCount() === 0) {
            back_to_list($return, ['msg' => 'notfound']);
        }
        back_to_list($return, ['msg' => 'deleted', 'id' => $productId]);
        break;

    // restore
    case 'restore':
        if ($productId === false) {
            back_to_list($return, ['msg' => 'notfound']);
        }
        $res = $pdo->prepare('UPDATE products SET is_deleted = 0 WHERE product_id = ? AND is_deleted = 1');
        $res->execute([$productId]);
        if ($res->rowCount() === 0) {
            back_to_list($return, ['msg' => 'notfound']);
        }
        back_to_list($return, ['msg' => 'restored', 'id' => $productId]);
        break;

    // unknown action
    default:
        back_to_list($return, ['msg' => 'badaction']);
}

// Author: Faisal Abdulaziz Alhajri 
