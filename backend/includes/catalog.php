<?php
// the store's games for the home page and the All Games page 
// Author: Saud Alshahrani 

if (!function_exists('e')) {
    require_once __DIR__ . '/functions.php';
}

// every game version on sale, with what the cards, the filters and the shelves need
function store_catalog(PDO $pdo): array
{
    $genresOf = [];
    foreach ($pdo->query('SELECT product_id, genre_id FROM product_genres') as $row) {
        $genresOf[(int) $row['product_id']][] = (int) $row['genre_id'];
    }
    $rows    = $pdo->query('SELECT product_id, name, platform, condition_type, picture, price, stock, created_at, igdb_id,
                                   developer, publisher, release_date
                            FROM products WHERE is_deleted = 0')->fetchAll();
    $groupOf = game_group_keys($rows);   // the platforms of one game get the same key, so they show as one card
    $products = [];
    foreach ($rows as $row) {
        $products[] = [
            'product_id'     => (int) $row['product_id'],
            'group'          => $groupOf[(int) $row['product_id']],
            'name'           => $row['name'],
            'platform'       => $row['platform'],
            'condition_type' => $row['condition_type'],
            'cover'          => cover_url($row['picture']),
            'price'          => (float) $row['price'],
            'stock'          => (int) $row['stock'],
            'created_at'     => (string) $row['created_at'],
            'genre_ids'      => $genresOf[(int) $row['product_id']] ?? [],
            'developer'      => company_list($row['developer'])[0] ?? '',   // the first one, for the banner
            'companies'      => array_values(array_unique(array_merge(company_list($row['developer']), company_list($row['publisher'])))),
            'release_date'   => (string) $row['release_date'],   // "" when it has none
        ];
    }
    return $products;
}

// the filter lists: only platforms and genres that have at least one game
function catalog_options(PDO $pdo): array
{
    $have    = $pdo->query('SELECT DISTINCT platform FROM products WHERE is_deleted = 0')->fetchAll(PDO::FETCH_COLUMN);
    $genres  = $pdo->query('SELECT DISTINCT g.genre_id, g.genre_name FROM genres g
                            JOIN product_genres pg ON pg.genre_id = g.genre_id
                            JOIN products p ON p.product_id = pg.product_id AND p.is_deleted = 0
                            ORDER BY g.genre_name')->fetchAll();
    return [
        'platforms'      => array_values(array_intersect(STORE_PLATFORMS, $have)),
        'genres'         => array_map(fn($g) => ['id' => (int) $g['genre_id'], 'name' => $g['genre_name']], $genres),
        'conditions'     => CONDITION_TYPES,
        'platformBoxes'  => PLATFORM_BOXES,
        'retro'          => RETRO_PLATFORMS,
        'hasRetro'       => (bool) array_intersect(RETRO_PLATFORMS, $have),
        'gamesUrl'       => '/GamingStore/frontend/customer/games.php',
        'platformLogos'  => platform_logos(),
        'today'          => date('Y-m-d'),   // new releases are on or before it
    ];
}

// the platform logo pictures the admin put in frontend/icons/platforms
// a platform without a picture gets its name in the brand colour
const PLATFORM_LOGO_FILES = [
    'PS5' => 'ps5', 'PS4' => 'ps4', 'Xbox Series X|S' => 'xbox-series', 'Xbox One' => 'xbox-one',
    'Switch 2' => 'switch-2', 'Switch' => 'switch', 'PC' => 'pc', 'retro' => 'retro',
];
function platform_logos(): array
{
    $dir   = __DIR__ . '/../../frontend/icons/platforms/';
    $logos = [];
    foreach (PLATFORM_LOGO_FILES as $key => $name) {
        foreach (['svg', 'png', 'webp', 'jpg'] as $ext) {
            if (is_file($dir . $name . '.' . $ext)) {
                // ?v= so a new picture with the same name shows at once
                $logos[$key] = '/GamingStore/frontend/icons/platforms/' . $name . '.' . $ext . '?v=' . filemtime($dir . $name . '.' . $ext);
                break;
            }
        }
    }
    return $logos;
}

// best sellers
const BEST_SELLER_DAYS  = 30;
const BEST_SELLER_COUNT = 8;
function best_sellers(PDO $pdo, array $products): array
{
    $stmt = $pdo->prepare("SELECT oi.product_id, SUM(oi.quantity) AS units
                           FROM order_items oi JOIN orders o ON o.order_id = oi.order_id
                           WHERE o.status <> 'Cancelled' AND o.order_date >= ?
                           GROUP BY oi.product_id");
    $stmt->execute([date('Y-m-d', strtotime('-' . BEST_SELLER_DAYS . ' days'))]);
    $groupOf = array_column($products, 'group', 'product_id');   // only games still in the store
    $units   = [];
    foreach ($stmt as $row) {
        $group = $groupOf[(int) $row['product_id']] ?? null;
        if ($group !== null) {
            $units[$group] = ($units[$group] ?? 0) + (int) $row['units'];
        }
    }
    arsort($units);
    return array_slice(array_map('strval', array_keys($units)), 0, BEST_SELLER_COUNT);
}
