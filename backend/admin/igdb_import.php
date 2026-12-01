<?php
// Saves a new game from the Add Product form
// Name : NASSER TURKI WAHBU

require_once __DIR__ . '/../includes/admin_page.php';

header('Content-Type: application/json; charset=utf-8');

// oversized-request check.
require_method('POST');

// A request bigger than post_max_size
if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    json_out([
        'error'  => 'The upload is too large. Covers must be 2 MB or smaller.',
        'fields' => ['cover' => 'The image is larger than 2 MB.'],
    ], 413);
}

// re-validate every field.
$errors = [];

$igdbId = null;
if (trim((string) ($_POST['igdb_id'] ?? '')) !== '') {
    $igdbId = filter_var($_POST['igdb_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    if ($igdbId === false) {
        $errors['igdb_id'] = 'The selected game is not valid. Search for it again.';
        $igdbId = null;
    }
}

$fields = validate_product_fields($pdo, $_POST, $errors);
['name' => $name, 'condition_type' => $condition, 'age_rating' => $ageRating,
 'description' => $description, 'genres' => $genreIds] = $fields;

// platforms one or more console platforms
// Add Product is console-only STORE_PLATFORMS
$platforms = array_values(array_unique(array_map('strval', (array) ($_POST['platforms'] ?? []))));
if (array_diff($platforms, ADD_PLATFORMS)) {
    $errors['platforms'] = 'Choose platforms from the list only.';
} elseif (!$platforms) {
    $errors['platforms'] = 'Choose at least one platform.';
}

// price and stock for each platform: with 2 or more ticked the page sends prices[PS5] and stocks[PS5],
// each checked by the same rules as the one price and stock box 
$priceFor = $stockFor = $conditionFor = [];
$perPlatform = count($platforms) > 1 && is_array($_POST['prices'] ?? null) && is_array($_POST['stocks'] ?? null);
$posted = fn($list, $p) => is_array($_POST[$list] ?? null) && is_string($_POST[$list][$p] ?? null) ? $_POST[$list][$p] : '';

// pre-order platforms from the igdb release dates
$preorder = $igdbId !== null ? array_intersect($platforms, (array) ($_POST['preorder_platforms'] ?? [])) : [];

foreach ($platforms as $p) {
    $rowErrors = [];
    $chosen    = $perPlatform ? $posted('conditions', $p) : $condition;
    $noStock   = $chosen === 'Digital' || in_array($p, DIGITAL_ONLY_PLATFORMS, true);
    $row = $perPlatform
        ? validate_product_fields($pdo, ['price' => $posted('prices', $p), 'stock' => $noStock ? '0' : $posted('stocks', $p),
                                         'condition_type' => $chosen], $rowErrors)
        : $fields;
    $conditionKey = $perPlatform ? 'conditions[' . $p . ']' : 'condition_type';
    if (isset($rowErrors['condition_type'])) {
        $errors[$conditionKey] = $rowErrors['condition_type'];
    } elseif (in_array($p, DIGITAL_ONLY_PLATFORMS, true) && $chosen !== 'Digital') {
        $errors[$conditionKey] = $p . ' games are sold as Digital only.';
    } elseif ($igdbId !== null && $chosen === 'Pre-order' && !in_array($p, $preorder, true)) {
        $errors[$conditionKey] = $p . ' is already released, so it can only be New, Pre-Owned or Digital.';
    }
    foreach (['price' => 'prices', 'stock' => 'stocks'] as $field => $list) {
        if (isset($rowErrors[$field])) {
            $errors[$list . '[' . $p . ']'] = $rowErrors[$field];
        }
    }
    // condition per platform, igdb pre-order platforms are always Pre-order
    $conditionFor[$p] = in_array($p, $preorder, true) && $chosen !== 'Digital' ? 'Pre-order' : $chosen;
    $priceFor[$p] = number_format((float) $row['price'], 2, '.', '');
    $stockFor[$p] = $chosen === 'Digital' ? 0 : (int) $row['stock'];
}
if ($perPlatform) {
    unset($errors['price'], $errors['stock'], $errors['condition_type']);
} elseif ($condition === 'Digital') {
    unset($errors['stock']);
}

// release date per platform: the IGDB date of that platform, otherwise the date box
$igdbDates = is_array($_POST['release_dates'] ?? null) ? $_POST['release_dates'] : [];
$releaseFor = [];
foreach ($platforms as $p) {
    $releaseFor[$p] = ($igdbId !== null && is_string($igdbDates[$p] ?? null) ? valid_release_date($igdbDates[$p]) : null)
                    ?? $fields['release_date'];
}

// Cover uploaded file
$cover = $_FILES['cover'] ?? null;
if (!has_cover_upload($cover, $errors) && !isset($errors['cover'])) {
    $errors['cover'] = 'Upload a cover image (JPG, PNG or WebP, up to 2 MB).';
}

if ($errors) {
    json_out(['error' => 'Please fix the highlighted fields.', 'fields' => $errors], 422);
}


//  Duplicate checks per platform
$find = $pdo->prepare('SELECT product_id, name, platform, condition_type, is_deleted FROM products
                       WHERE platform = ? AND condition_type = ? AND (igdb_id = ? OR name = ?) LIMIT 1');
$duplicates = [];
foreach ($platforms as $p) {
    $find->execute([$p, $conditionFor[$p], $igdbId, $name]);
    $row = $find->fetch();
    if ($row) {
        // existing product row
        $duplicates[] = '"' . $row['name'] . '" (' . $row['platform'] . ', ' . $row['condition_type']
                      . ') is already in the catalog as product #' . $row['product_id']
                      . ($row['is_deleted']
                          ? ', marked as deleted. Edit that product in Manage Products instead of adding it again.'
                          : '. Change its stock in Manage Products instead of adding it again.');
    }
}
if ($duplicates) {
    json_out([
        'error'  => implode(' ', $duplicates) . ' Untick ' . (count($duplicates) === 1 ? 'that platform' : 'those platforms')
                  . ' and save again. Nothing was added.',
        'fields' => ['platforms' => 'Some of these platforms are already in the catalog with this condition.'],
    ], 409);
}

// screenshots from IGDB: all its codes and the ones the admin ticked to show
$shots      = $igdbId !== null ? valid_screenshot_ids($_POST['screenshots'] ?? []) : [];
$shotsShown = array_values(array_intersect(valid_screenshot_ids($_POST['screenshots_shown'] ?? []), $shots));
$videos      = $igdbId !== null ? valid_video_list($_POST['videos'] ?? []) : [];
$videosShown = array_values(array_intersect((array) ($_POST['videos_shown'] ?? []), array_column($videos, 'id')));

// The transaction every platform or none
$imagesDir  = __DIR__ . '/../../frontend/images/';
$savedFiles = [];
$created    = [];
$digital    = [];
$first      = null;

try {
    $pdo->beginTransaction();

    $insert = $pdo->prepare('INSERT INTO products
            (name, platform, condition_type, picture, description, price, stock, age_rating, igdb_id, developer, publisher,
             supporting_developers, game_modes, player_perspectives, release_date)
            VALUES (?, ?, ?, \'pending\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $setPic = $pdo->prepare('UPDATE products SET picture = ? WHERE product_id = ?');
    $link   = $pdo->prepare('INSERT INTO product_genres (product_id, genre_id) VALUES (?, ?)');

    foreach ($platforms as $p) {
        // Insert with a placeholder picture take the new id.
        $insert->execute([
            $name, $p, $conditionFor[$p],
            $description === '' ? null : $description,
            $priceFor[$p], $stockFor[$p], $ageRating, $igdbId,
            $fields['developer'] === '' ? null : $fields['developer'],
            $fields['publisher'] === '' ? null : $fields['publisher'],
            $fields['supporting_developers'], $fields['game_modes'], $fields['player_perspectives'],
            $releaseFor[$p],
        ]);
        $productId = (int) $pdo->lastInsertId();

        // Save the cover as {product_id}_cover.{ext}.
        if ($first === null) {
            $filename = $first = save_cover_image($cover, $productId);   // $_FILES entry → save_cover_image() validates it
        } else {
            $filename = $productId . '_cover.' . pathinfo($first, PATHINFO_EXTENSION);
            if (!copy($imagesDir . $first, $imagesDir . $filename)) {
                throw new RuntimeException('Could not copy the cover for the next platform.');
            }
        }
        $savedFiles[] = $imagesDir . $filename;

        // Point the row at the real file genre links.
        $setPic->execute([$filename, $productId]);
        foreach ($genreIds as $genreId) {
            $link->execute([$productId, $genreId]);
        }

        $created[] = '#' . $productId . ' ' . $p . ' (' . $conditionFor[$p] . ')'
                   . ($perPlatform ? ' at ' . $priceFor[$p] . ' SAR' . ($conditionFor[$p] === 'Digital' ? '' : ', ' . $stockFor[$p] . ' in stock') : '');
        if ($conditionFor[$p] === 'Digital') {
            $digital[] = $productId;
        }
    }

    // the game's screenshots the new choice replaces an older one
    if ($shots) {
        save_game_screenshots($pdo, $igdbId, $shots, $shotsShown);
    }
    if ($videos) {
        save_game_videos($pdo, $igdbId, $videos, $videosShown);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    foreach ($savedFiles as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }

    // Checked first PDOException
    if ($e instanceof PDOException) {
        if ($e->getCode() === '23000') {          // UNIQUE key hit by a request that raced the check
            json_out([
                'error'  => '"' . $name . '" is already in the catalog for one of these platforms. Nothing was added.',
                'fields' => ['platforms' => 'Some of these platforms are already in the catalog with this condition.'],
            ], 409);
        }
    } elseif ($e instanceof RuntimeException) {
        // Bad image (type/size/write)
        json_out(['error' => $e->getMessage(), 'fields' => ['cover' => $e->getMessage()]], 422);
    }
    error_log('igdb_import.php: ' . $e->getMessage());
    json_out(['error' => 'The product could not be saved because of a server error. Nothing was added.'], 500);
}

json_out([
    'ok'      => true,
    'price'   => $perPlatform ? null : $priceFor[$platforms[0]],   // one price for all, else each is in the message
    'message' => '"' . $name . '" was added as ' . (count($created) === 1 ? 'product ' : count($created) . ' products: ')
               . implode(', ', $created) . '.'
               . ($digital ? ' Digital products are sold when they have redeem codes, add them in Redeem Codes.' : ''),
    'codesUrl' => $digital ? '/GamingStore/frontend/admin/redeem-codes.php?product=' . $digital[0] : null,
], 201);
