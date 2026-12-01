<?php
// Author: Saud Alshahrani 

// product detail price
require_once __DIR__ . '/../../backend/includes/customer_identity.php';
require_once __DIR__ . '/../../backend/includes/reviews.php';
require_once __DIR__ . '/../../backend/includes/ratings.php';

$gameId = max(0, (int) ($_GET['id'] ?? 0));
$stmt = $pdo->prepare('SELECT product_id, name, platform, condition_type, picture, description, price, stock, age_rating,
                              developer, publisher, release_date, supporting_developers, game_modes, player_perspectives
                       FROM products WHERE product_id = ? AND is_deleted = 0');
$stmt->execute([$gameId]);
$game = $stmt->fetch();

$genres  = [];
$related = [];
$relatedMore = '';
$reviews        = [];
$reviewSummary  = ['count' => 0, 'average' => 0.0];
$reviewStatus   = ['can' => false, 'reason' => 'not_bought', 'order_item_id' => null];
$reviewName     = '';
$versions       = [];
if ($game) {
    // every version of this game (its platforms and conditions) for the picker and the reviews
    $every   = $pdo->query('SELECT product_id, name, igdb_id, platform, condition_type, price, stock, is_deleted
                            FROM products')->fetchAll();   // read once: the versions on sale, and all of them for the reviews
    $all     = array_values(array_filter($every, fn($p) => (int) $p['is_deleted'] === 0));
    $groupOf = game_group_keys($all);
    $myGroup = $groupOf[$gameId];
    $versions = array_values(array_filter($all, fn($p) => $groupOf[(int) $p['product_id']] === $myGroup));
    // screenshots, trailers and ratings: this product's IGDB id first, then its other versions' ids (one added by hand has none)
    $ownIgdb = 0;
    foreach ($every as $p) {
        if ((int) $p['product_id'] === $gameId) {
            $ownIgdb = (int) $p['igdb_id'];
        }
    }
    $igdbIds = array_values(array_unique(array_filter(array_merge([$ownIgdb], array_map(fn($v) => (int) $v['igdb_id'], $versions)))));
    $firstWith = function (callable $load) use ($igdbIds) {
        foreach ($igdbIds as $id) {
            if ($found = $load($id)) {
                return $found;
            }
        }
        return null;
    };
    $screenshots = array_column($firstWith(fn($id) => game_screenshots($pdo, $id, true)) ?? [], 'id');
    $videos      = array_map(fn($v) => ['id' => $v['id'], 'name' => $v['name']], $firstWith(fn($id) => game_videos($pdo, $id, true)) ?? []);
    $ratings     = ratings_view($firstWith(fn($id) => ratings_load($pdo, $id)));
    // platforms in the store's order, then new, pre-owned, pre-order
    $order = fn($list, $value) => ($i = array_search($value, $list, true)) === false ? 99 : $i;
    usort($versions, fn($a, $b) => [$order(STORE_PLATFORMS, $a['platform']), $a['platform'], $order(CONDITION_TYPES, $a['condition_type'])]
                               <=> [$order(STORE_PLATFORMS, $b['platform']), $b['platform'], $order(CONDITION_TYPES, $b['condition_type'])]);
    $gameIds = game_version_ids($pdo, $gameId, $every);   // with removed versions, for the reviews

    $stmt = $pdo->prepare('SELECT g.genre_id, g.genre_name FROM product_genres pg
                           JOIN genres g ON g.genre_id = pg.genre_id
                           WHERE pg.product_id = ? ORDER BY g.genre_name');
    $stmt->execute([$gameId]);
    $genres = $stmt->fetchAll();

    $relatedMore = '/GamingStore/frontend/customer/games.php?platform=' . rawurlencode($game['platform']);
    if ($genres) {
        $marks = implode(',', array_fill(0, count($genres), '?'));
        $stmt  = $pdo->prepare("SELECT pg.genre_id FROM product_genres pg JOIN products p ON p.product_id = pg.product_id
                                WHERE p.is_deleted = 0 AND pg.genre_id IN ($marks)
                                GROUP BY pg.genre_id ORDER BY COUNT(*) DESC, pg.genre_id LIMIT 1");
        $stmt->execute(array_column($genres, 'genre_id'));
        $relatedMore = '/GamingStore/frontend/customer/games.php?genre=' . (int) $stmt->fetchColumn();
    }

    $stmt = $pdo->prepare('SELECT p.product_id, p.name, p.platform, p.condition_type, p.picture, p.price, p.stock
                           FROM products p
                           WHERE p.is_deleted = 0 AND p.product_id <> ?
                             AND (p.platform = ? OR EXISTS (
                                   SELECT 1 FROM product_genres a JOIN product_genres b ON a.genre_id = b.genre_id
                                   WHERE a.product_id = p.product_id AND b.product_id = ?))
                           ORDER BY (p.stock > 0) DESC, (p.platform = ?) DESC, p.created_at DESC
                           LIMIT 12');
    $stmt->execute([$gameId, $game['platform'], $gameId, $game['platform']]);
    // not this game's other platforms (they are in the picker), and one card per game
    $seen    = [$myGroup => true];
    $related = array_slice(array_values(array_filter($stmt->fetchAll(), function ($p) use (&$seen, $groupOf) {
        $key = $groupOf[(int) $p['product_id']] ?? 'p' . $p['product_id'];
        return isset($seen[$key]) ? false : ($seen[$key] = true);
    })), 0, 3);

    // customer reviews: all of them, vue shows 5 at a time (Show more reviews)
    $reviewSummary = review_summary($pdo, $gameIds);   // the reviews of all platforms together
    $reviews       = product_reviews($pdo, $gameIds);
    $reviewStatus  = review_status($pdo, (int) $customer_id, $gameIds);   // bought on any platform
    $stmt = $pdo->prepare('SELECT name FROM customers WHERE customer_id = ?');
    $stmt->execute([$customer_id]);
    $reviewName = review_default_name($stmt->fetchColumn() ?: '');
} else {
    not_found_page();   // no such game, or it was deleted
}

$inCart = (int) ($_SESSION['cart'][$gameId]['quantity'] ?? 0);

// help popup text
$conditionHelp = [
    'New'       => 'Factory sealed, never opened. Comes with everything that was in the original box.',
    'Pre-Owned' => 'Played before, tested by us and guaranteed to work. The case or manual may show light wear.',
    'Pre-order' => 'Not released yet on this platform. Order now and it ships on release day.',
    'Digital'   => 'A redeem code sent to your email right after you buy. Enter it in the platform’s store to download the game.',
];

$pageTitle = $game['name'] . ' (' . $game['platform'] . ')';
$pageType  = 'customer';

// search engines, share cards and ai answers: the game as schema.org data, the same facts the page shows
$pageCanonical   = 'frontend/customer/product-detail.php?id=' . $gameId;
$pageImage       = cover_url($game['picture']);
$pageOgType      = 'product';
$pageDescription = $game['name'] . ' for ' . $game['platform'] . ' (' . $game['condition_type'] . ') at GamingStore, '
                 . format_price((float) $game['price']) . '. ' . (string) $game['description'];
$seoAvailability = $game['condition_type'] === 'Pre-order' ? 'PreOrder' : ((int) $game['stock'] > 0 ? 'InStock' : 'OutOfStock');
$seoOffer = [
    '@type'         => 'Offer',
    'url'           => site_url($pageCanonical),
    'price'         => number_format((float) $game['price'], 2, '.', ''),
    'priceCurrency' => 'SAR',
    'availability'  => 'https://schema.org/' . $seoAvailability,
    'itemCondition' => 'https://schema.org/' . ($game['condition_type'] === 'Pre-Owned' ? 'UsedCondition' : 'NewCondition'),
    'seller'        => ['@type' => 'Store', 'name' => 'GamingStore', '@id' => site_url('#store')],
];
if ($game['condition_type'] !== 'Digital') {   // a digital code is emailed, the rest ships free in Saudi Arabia
    $seoOffer['shippingDetails'] = [
        '@type' => 'OfferShippingDetails',
        'shippingRate' => ['@type' => 'MonetaryAmount', 'value' => '0', 'currency' => 'SAR'],
        'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'SA'],
    ];
}
$seoGame = [
    '@type'        => ['Product', 'VideoGame'],
    'name'         => $pageTitle,
    'image'        => [site_url($pageImage)],
    'description'  => mb_substr((string) $game['description'], 0, 500),
    'sku'          => 'GS-' . $gameId,
    'category'     => 'Video games',
    'gamePlatform' => $game['platform'],
    'offers'       => $seoOffer,
];
if ($genres) {
    $seoGame['genre'] = array_column($genres, 'genre_name');
}
if (company_list($game['publisher'])) {
    $seoGame['brand']     = ['@type' => 'Brand', 'name' => company_list($game['publisher'])[0]];
    $seoGame['publisher'] = ['@type' => 'Organization', 'name' => company_list($game['publisher'])[0]];
}
if ($game['release_date']) {
    $seoGame['datePublished'] = (string) $game['release_date'];
}
if ($game['age_rating']) {
    $seoGame['contentRating'] = (string) $game['age_rating'];
}
if ($reviewSummary['count'] > 0) {   // only our own buyers' reviews, never the OpenCritic or Steam scores
    $seoGame['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => round((float) $reviewSummary['average'], 1),
                                   'reviewCount' => (int) $reviewSummary['count'], 'bestRating' => 5, 'worstRating' => 1];
    $seoGame['review'] = array_map(fn($r) => [
        '@type' => 'Review', 'author' => ['@type' => 'Person', 'name' => (string) $r['reviewer_name']],
        'datePublished' => date('Y-m-d', strtotime($r['review_date'])),
        'reviewRating' => ['@type' => 'Rating', 'ratingValue' => (int) $r['rating'], 'bestRating' => 5, 'worstRating' => 1],
        'reviewBody' => (string) $r['comment'],
    ], array_slice($reviews, 0, 3));
}
$pageJsonLd = [$seoGame, [
    '@type' => 'BreadcrumbList',
    'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => site_url()],
        ['@type' => 'ListItem', 'position' => 2, 'name' => $game['platform'], 'item' => site_url('frontend/customer/games.php?platform=' . rawurlencode($game['platform']))],
        ['@type' => 'ListItem', 'position' => 3, 'name' => $game['name']],
    ],
]];
$pageScript = 'product-detail';
$activeNav = 'home';

$pageData = [
    'game'          => $game ? [
        'product_id'     => (int) $game['product_id'],
        'name'           => $game['name'],
        'platform'       => $game['platform'],
        'condition_type' => $game['condition_type'],
        'cover'          => cover_url($game['picture']),
        'description'    => (string) $game['description'],
        'price'          => (float) $game['price'],
        'stock'          => (int) $game['stock'],
        'age_rating'     => (string) $game['age_rating'],
        // "Valve, Nightdive Studios" -> two names, each one links to its games
        'developers'     => company_list($game['developer']),
        'publishers'     => company_list($game['publisher']),
        'supporting'     => (string) $game['supporting_developers'],
        'modes'          => (string) $game['game_modes'],
        'perspectives'   => (string) $game['player_perspectives'],
        'release'        => release_text($game['release_date']),
        'releaseIso'     => (string) $game['release_date'],
        'upcoming'       => $game['release_date'] && $game['release_date'] > date('Y-m-d'),
    ] : null,
    'screenshots'   => $screenshots ?? [],
    'videos'        => $videos ?? [],
    'ratings'       => $ratings ?? null,
    'shotUrl'       => SCREENSHOT_URL,
    'versions'      => array_map(fn($v) => [
        'product_id'     => (int) $v['product_id'],
        'platform'       => $v['platform'],
        'condition_type' => $v['condition_type'],
        'price'          => (float) $v['price'],
        'stock'          => (int) $v['stock'],
    ], $versions),
    'genres'        => array_map(fn($g) => ['id' => (int) $g['genre_id'], 'name' => $g['genre_name']], $genres),
    'related'       => array_map(fn($p) => [
        'product_id'     => (int) $p['product_id'],
        'name'           => $p['name'],
        'platform'       => $p['platform'],
        'condition_type' => $p['condition_type'],
        'cover'          => cover_url($p['picture']),
        'price'          => (float) $p['price'],
        'stock'          => (int) $p['stock'],
    ], $related),
    'relatedMore'   => $relatedMore,
    'reviews'       => array_map(fn($r) => [
        'name'     => $r['reviewer_name'],
        'rating'   => (int) $r['rating'],
        'comment'  => (string) $r['comment'],
        'dateIso'  => date('Y-m-d', strtotime($r['review_date'])),
        'dateText' => date('M j, Y', strtotime($r['review_date'])),
        'version'  => $r['platform'] . ' · ' . $r['condition_type'],
    ], $reviews),
    'summary'       => $reviewSummary,
    'reviewStatus'  => ['can' => $reviewStatus['can'], 'reason' => $reviewStatus['reason'], 'version' => $reviewStatus['version'] ?? ''],
    'reviewName'    => $reviewName,
    'inCart'        => $inCart,
    'conditionHelp' => $conditionHelp,
    'conditions'    => CONDITION_TYPES,
    'reviewMax'     => REVIEW_COMMENT_MAX,
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../components/header.php'; ?>
</head>
<body class="store-page">
<div id="app" v-cloak>
<?php require __DIR__ . '/../components/navbar.php'; ?>

<main id="main" class="container pd-page">
<template v-if="game">
    <nav class="crumbs" aria-label="Breadcrumb">
        <ol>
            <li><a href="/GamingStore/index.php">Home</a></li>
            <li><a :href="'/GamingStore/frontend/customer/games.php?platform=' + encodeURIComponent(game.platform)">{{ game.platform }}</a></li>
            <li aria-current="page">{{ game.name }}</li>
        </ol>
    </nav>

    <div class="pd-grid">
        <!-- the cover and the screenshots -->
        <div :class="['pd-gallery', { 'has-thumbs': shownShots.length || videos.length }]">
            <ul class="pd-thumbs" aria-label="Pictures and trailers of the game" v-if="shownShots.length || videos.length">
                <li>
                    <button type="button" :class="['pd-thumb', { 'is-current': view < 0 && videoView < 0 }]" :aria-pressed="view < 0 && videoView < 0 ? 'true' : 'false'"
                            aria-label="Show the cover" @click="pick('cover')" @mouseenter="hoverPick('cover')">
                        <img :src="game.cover" alt="">
                    </button>
                </li>
                <li v-for="(v, j) in videos" :key="'v-' + v.id">
                    <button type="button" :class="['pd-thumb pd-thumb-video', { 'is-current': videoView === j }]" :aria-pressed="videoView === j ? 'true' : 'false'"
                            :aria-label="'Play trailer: ' + (v.name || 'Trailer ' + (j + 1))" @click="pick('video', j, true)" @mouseenter="hoverPick('video', j)">
                        <img :src="videoPoster(v.id, 'mqdefault')" alt="" loading="lazy">
                    </button>
                </li>
                <li v-for="(id, i) in shownShots" :key="id">
                    <button type="button" :class="['pd-thumb', { 'is-current': videoView < 0 && view === i }]" :aria-pressed="videoView < 0 && view === i ? 'true' : 'false'"
                            :aria-label="'Show screenshot ' + (i + 1) + ' of ' + shownShots.length" @click="pick('shot', i)" @mouseenter="hoverPick('shot', i)">
                        <img :src="shotSrc(id, 't_screenshot_med')" alt="" loading="lazy" @error="brokenShots.push(id)">
                    </button>
                </li>
            </ul>
            <div class="pd-media" :style="{ '--cover': 'url(\'' + mediaBackdrop + '\')' }">
                <template v-if="videoView >= 0">
                    <iframe class="pd-video" v-if="videoPlaying" :src="videoEmbed(videos[videoView].id)" :title="game.name + ' - ' + (videos[videoView].name || 'trailer')"
                            allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                    <button type="button" class="pd-video-poster" v-else @click="videoPlaying = true" :aria-label="'Play trailer: ' + (videos[videoView].name || game.name)">
                        <img :src="videoPoster(videos[videoView].id, 'hqdefault')" alt="">
                        <span class="pd-play" aria-hidden="true"></span>
                        <span class="pd-video-name" v-if="videos[videoView].name">{{ videos[videoView].name }}</span>
                    </button>
                </template>
                <img v-else-if="view < 0" :src="game.cover" :alt="game.name + ' - ' + game.platform + ' cover'">
                <button type="button" class="pd-shot-open" v-else @click="openShot(view, $event.currentTarget)"
                        :aria-label="'View screenshot ' + (view + 1) + ' larger'">
                    <img :key="shownShots[view]" :src="shotSrc(shownShots[view], 't_screenshot_big')" :alt="game.name + ' screenshot ' + (view + 1)">
                </button>
            </div>
        </div>

        <div class="pd-info">
            <div class="tag-row">
                <span class="tag tag-platform">{{ game.platform }}</span>
                <span :class="'tag tag-cond tag-' + game.condition_type.toLowerCase()">{{ game.condition_type }}</span>
            </div>
            <h1 class="pd-title" v-pre><?= e($game['name']) ?></h1>   <!-- printed by php for crawlers; v-pre so vue leaves it as it is -->

            <!-- the game's other platforms and conditions: each one is its own page with its own price and stock -->
            <div class="pd-pick" v-if="versions.length > 1">
                <div class="pd-pick-group" role="group" aria-labelledby="pickPlatformLabel" v-if="platformOptions.length > 1">
                    <p class="pd-pick-label" id="pickPlatformLabel">Platform: <strong>{{ game.platform }}</strong></p>
                    <div class="pd-pick-row">
                        <a v-for="opt in platformOptions" :key="opt.name" :href="versionUrl(opt.id)"
                           :class="['pd-opt', { 'is-current': opt.current, 'is-out': !opt.inStock }]" :aria-current="opt.current ? 'true' : null"
                           :aria-label="opt.name + (opt.inStock ? ', from ' + opt.price.toFixed(2) + ' riyals' : ', sold out')">
                            <span class="pd-opt-name">{{ opt.name }}</span>
                            <span class="pd-opt-sub" v-if="opt.inStock"><span v-if="opt.from">from </span><span v-html="priceHtml(opt.price)"></span></span>
                            <span class="pd-opt-sub" v-else>Sold out</span>
                        </a>
                    </div>
                </div>
                <div class="pd-pick-group" role="group" aria-labelledby="pickCondLabel" v-if="conditionOptions.length > 1">
                    <p class="pd-pick-label" id="pickCondLabel">Condition: <strong>{{ game.condition_type }}</strong></p>
                    <div class="pd-pick-row">
                        <a v-for="opt in conditionOptions" :key="opt.id" :href="versionUrl(opt.id)"
                           :class="['pd-opt', { 'is-current': opt.current, 'is-out': opt.stock <= 0 }]" :aria-current="opt.current ? 'true' : null"
                           :aria-label="opt.name + (opt.stock > 0 ? ', ' + opt.price.toFixed(2) + ' riyals' : ', sold out')">
                            <span class="pd-opt-name">{{ opt.name }}</span>
                            <span class="pd-opt-sub" v-if="opt.stock > 0" v-html="priceHtml(opt.price)"></span>
                            <span class="pd-opt-sub" v-else>Sold out</span>
                        </a>
                    </div>
                </div>
            </div>
            <p class="pd-price" v-html="priceHtml(game.price)"></p>

            <p :class="['pd-stock', { 'is-out': stock <= 0, 'is-low': stock > 0 && stock <= 3 }]" id="stockNote">
                <template v-if="stock <= 0">
                    Out of stock
                </template>
                <template v-else>
                    <img src="<?= ICON_URL ?>check.svg" alt="">
                    {{ game.condition_type === 'Pre-order' ? 'Available to pre-order' : 'In Stock' }}
                    - {{ stock }} {{ stock === 1 ? 'copy' : 'copies' }} available
                </template>
                <span id="inCartNote">{{ inCart > 0 ? ' · ' + inCart + ' in your cart' : '' }}</span>
            </p>

            <form class="pd-buy" id="addToCartForm" action="/GamingStore/backend/customer/cart_add.php" method="post" novalidate
                  @submit.prevent="submitAdd">
                <?= csrf_field() ?>
                <input type="hidden" name="product_id" :value="game.product_id">
                <div class="pd-actions">
                    <div class="pd-actions-row">
                        <div class="qty">
                            <label class="sr-only" for="quantity">Quantity</label>
                            <button type="button" class="qty-btn" aria-label="Decrease quantity" aria-controls="quantity" @click="stepQty(-1)">&minus;</button>
                            <input type="text" id="quantity" name="quantity" inputmode="numeric" maxlength="3" ref="quantity"
                                   v-model="qty" aria-describedby="quantityError" :disabled="canAdd <= 0" @input="clearError">
                            <button type="button" class="qty-btn" aria-label="Increase quantity" aria-controls="quantity" @click="stepQty(1)">+</button>
                        </div>
                        <button type="submit" class="btn btn-primary btn-cart" id="addToCartBtn" :disabled="canAdd <= 0 || addBusy || buyBusy">
                            <img src="<?= ICON_URL ?>cart.svg" alt="">
                            <span>{{ stock <= 0 ? 'Sold Out' : (canAdd <= 0 ? 'All copies in cart' : 'Add to Cart') }}</span>
                        </button>
                        <button type="button" :class="['btn btn-outline heart-wide', { 'is-saved': isSaved(game.product_id) }]"
                                data-wishlist-toggle :data-product-id="game.product_id" :disabled="!!heartBusy[game.product_id]"
                                :aria-pressed="isSaved(game.product_id) ? 'true' : 'false'" @click="toggleWishlist(game.product_id, $event)">
                            <img :src="icon + (isSaved(game.product_id) ? 'heart-red' : 'heart-white') + '.svg'" alt="">
                            <span>Wishlist</span>
                        </button>
                    </div>
                    <!-- buy now: puts the game in the cart and opens checkout -->
                    <button type="submit" name="buy" value="1" class="btn btn-buy" id="buyNowBtn" :disabled="stock <= 0 || buyBusy || addBusy"
                            @click.prevent="buyNow">
                        {{ stock <= 0 ? 'Sold Out' : (buyBusy ? 'Opening checkout…' : 'Buy Now') }}
                    </button>
                </div>
                <p class="field-error" id="quantityError" role="alert"></p>
                <p :class="['pd-msg', cartMsg.cls]" id="cartMsg" role="status">{{ cartMsg.text }}</p>
            </form>

            <p class="pd-help">
                <img src="<?= ICON_URL ?>info.svg" alt="">
                Need help choosing?
                <button type="button" class="link-btn" id="helpBtn" @click="showPopup('helpPopup', $event.currentTarget)">Click for condition &amp; buying info</button>
            </p>
        </div>
    </div>

    <!-- about the game and its reviews in one box -->
    <div class="panel pd-about">
    <section aria-labelledby="aboutTitle">
        <h2 class="panel-title" id="aboutTitle">About This Game</h2>
        <p class="pd-desc" v-if="game.description.trim() !== ''"><template v-for="(line, i) in lines(game.description)"><br v-if="i">{{ line }}</template></p>
        <p class="pd-desc" v-else>No description yet.</p>
        <dl class="pd-facts">
            <div><dt>Platform</dt><dd>{{ game.platform }}</dd></div>
            <div><dt>Condition</dt><dd>{{ game.condition_type }}</dd></div>
            <div v-if="game.age_rating"><dt>Age rating</dt><dd>{{ game.age_rating }}</dd></div>
            <div v-if="game.release"><dt>{{ game.upcoming ? 'Release date' : 'Released' }}</dt><dd><time :datetime="game.releaseIso">{{ game.release }}</time><span class="pd-soon" v-if="game.upcoming">Coming soon</span></dd></div>
            <div v-if="game.developers.length"><dt>Developer</dt><dd class="pd-companies">
                <template v-for="(c, i) in game.developers" :key="c"><template v-if="i">, </template><a :href="companyUrl(c)" :aria-label="'More games by ' + c">{{ c }}</a></template>
            </dd></div>
            <div v-if="game.publishers.length"><dt>Publisher</dt><dd class="pd-companies">
                <template v-for="(c, i) in game.publishers" :key="c"><template v-if="i">, </template><a :href="companyUrl(c)" :aria-label="'More games by ' + c">{{ c }}</a></template>
            </dd></div>
            <div v-if="game.supporting"><dt>Supporting developers</dt><dd>{{ game.supporting }}</dd></div>
            <div v-if="game.modes"><dt>Game modes</dt><dd>{{ game.modes }}</dd></div>
            <div v-if="game.perspectives"><dt>Player perspectives</dt><dd>{{ game.perspectives }}</dd></div>
        </dl>
        <ul class="chip-row" aria-label="Genres" v-if="genres.length">
            <li v-for="g in genres" :key="g.id"><a class="chip" :href="'/GamingStore/frontend/customer/games.php?genre=' + g.id">{{ g.name }}</a></li>
        </ul>
    </section>

    <!-- what critics (OpenCritic) and players (Steam) say, saved by the admin's Update ratings -->
    <section class="rt-panel" aria-labelledby="ratingsTitle" v-if="ratings && (ratings.critics || ratings.players)">
        <h2 class="panel-title" id="ratingsTitle">Critics and Players</h2>

        <div class="rt-scores">
            <div class="rt-score" v-if="ratings.critics">
                <p :class="['rt-num', scoreClass(ratings.critics.score)]">{{ ratings.critics.score }}</p>
                <div class="rt-what">
                    <p class="rt-who">Top critic average on OpenCritic</p>
                    <p class="rt-detail">
                        <template v-if="ratings.critics.tier">{{ ratings.critics.tier }}. </template>
                        <template v-if="ratings.critics.percent !== null">{{ ratings.critics.percent }}% of critics recommend it. </template>
                        <template v-if="ratings.critics.count">From {{ ratings.critics.count.toLocaleString() }} critic review{{ ratings.critics.count === 1 ? '' : 's' }}.</template>
                    </p>
                </div>
            </div>
            <div class="rt-score" v-if="ratings.players">
                <p :class="['rt-num', scoreClass(ratings.players.percent)]">{{ ratings.players.percent }}<span class="rt-unit">%</span></p>
                <div class="rt-what">
                    <p class="rt-who">Players on Steam</p>
                    <p class="rt-detail">
                        <template v-if="ratings.players.desc">{{ ratings.players.desc }}. </template>
                        <template v-if="ratings.players.total">From {{ ratings.players.total.toLocaleString() }} review{{ ratings.players.total === 1 ? '' : 's' }}.</template>
                    </p>
                </div>
            </div>
            <div class="rt-score" v-if="summary.count > 0">
                <p :class="['rt-num', scoreClass(summary.average * 20)]">{{ summary.average.toFixed(1) }}</p>
                <div class="rt-what">
                    <p class="rt-who">Our buyers</p>
                    <p class="rt-detail">Out of 5, from {{ summary.count }} review{{ summary.count === 1 ? '' : 's' }}.</p>
                </div>
            </div>
        </div>

        <!-- critics and players on one 0-100 line, so it's easy to see if they agree -->
        <div class="rt-scale" v-if="ratings.critics && ratings.players" role="img"
             :aria-label="'On a scale of 0 to 100, critics give ' + ratings.critics.score + ' and players ' + ratings.players.percent">
            <div class="rt-track">
                <span :class="['rt-pin is-critics', pinEdge(ratings.critics.score)]" :style="{ left: ratings.critics.score + '%' }"><span>Critics {{ ratings.critics.score }}</span></span>
                <span :class="['rt-pin is-players', pinEdge(ratings.players.percent)]" :style="{ left: ratings.players.percent + '%' }"><span>Players {{ ratings.players.percent }}</span></span>
            </div>
            <p class="rt-agree">{{ agreeText }}</p>
        </div>

        <div class="rt-quotes" v-if="ratings.criticReviews.length || ratings.playerReviews.length">
            <div class="rt-col" v-if="ratings.criticReviews.length">
                <h3 class="rt-col-title">What critics wrote</h3>
                <ul class="rt-list">
                    <li :class="['rt-quote', scoreClass(r.score)]" v-for="(r, i) in ratings.criticReviews.slice(0, criticLimit)" :key="'c' + i">
                        <p class="rt-quote-head">
                            <span class="rt-outlet">{{ r.outlet }}</span>
                            <span :class="['rt-chip', scoreClass(r.score)]" v-if="r.score_text">{{ r.score_text }}</span>
                        </p>
                        <blockquote class="rt-text">{{ r.snippet }}</blockquote>
                        <p class="rt-foot">
                            <span v-if="r.author">{{ r.author }}</span>
                            <a v-if="r.url" :href="r.url" target="_blank" rel="noopener nofollow">Read the review<span class="sr-only"> from {{ r.outlet }} (opens a new tab)</span></a>
                        </p>
                    </li>
                </ul>
                <button type="button" class="link-btn rt-more" v-if="ratings.criticReviews.length > criticLimit" @click="criticLimit = 6">Show more critics</button>
            </div>
            <div class="rt-col" v-if="ratings.playerReviews.length">
                <h3 class="rt-col-title">What players wrote on Steam</h3>
                <ul class="rt-list">
                    <li class="rt-quote" v-for="(r, i) in ratings.playerReviews" :key="'p' + i">
                        <p class="rt-quote-head">
                            <span :class="['rt-verdict', r.positive ? 'is-up' : 'is-down']">{{ r.positive ? 'Recommended' : 'Not recommended' }}</span>
                            <span class="rt-hours" v-if="r.hours">{{ r.hours.toLocaleString() }} hour{{ r.hours === 1 ? '' : 's' }} played</span>
                        </p>
                        <blockquote class="rt-text">{{ r.text }}</blockquote>
                        <p class="rt-foot" v-if="r.helpful">{{ r.helpful.toLocaleString() }} found it helpful</p>
                    </li>
                </ul>
            </div>
        </div>

        <p class="rt-source">
            <template v-if="ratings.critics">Critic scores and reviews from <a :href="ratings.critics.url" target="_blank" rel="noopener">OpenCritic</a>.</template>
            <template v-if="ratings.players"> Player reviews from <a :href="ratings.players.url" target="_blank" rel="noopener">Steam</a>.</template>
            <template v-if="ratings.updated"> Updated {{ ratings.updated }}.</template>
        </p>
    </section>

    <!-- the game's community on Steam: players in game, the developers' latest news and links to its discussions -->
    <section class="cm-panel" aria-labelledby="communityTitle" v-if="ratings && ratings.community">
        <h2 class="panel-title" id="communityTitle">Community on Steam</h2>
        <p class="cm-now" v-if="ratings.community.playersNow !== null">
            <span class="cm-now-num">{{ ratings.community.playersNow.toLocaleString() }}</span>
            player{{ ratings.community.playersNow === 1 ? '' : 's' }} in game on Steam<template v-if="ratings.updated"> on {{ ratings.updated }}</template>
        </p>
        <ul class="cm-links">
            <li><a :href="ratings.community.hub + '/discussions/'" target="_blank" rel="noopener">Discussions<span class="sr-only"> on Steam (opens a new tab)</span></a></li>
            <li><a :href="ratings.community.hub + '/guides/'" target="_blank" rel="noopener">Guides<span class="sr-only"> on Steam (opens a new tab)</span></a></li>
            <li><a :href="ratings.community.hub + '/screenshots/'" target="_blank" rel="noopener">Screenshots<span class="sr-only"> on Steam (opens a new tab)</span></a></li>
            <li><a :href="ratings.community.hub" target="_blank" rel="noopener">Community hub<span class="sr-only"> on Steam (opens a new tab)</span></a></li>
        </ul>
        <template v-if="ratings.community.news.length">
            <h3 class="rt-col-title">News from the developers</h3>
            <ul class="cm-news">
                <li class="cm-item" v-for="(n, i) in ratings.community.news" :key="'n' + i">
                    <p class="cm-item-head">
                        <a v-if="n.url" :href="n.url" target="_blank" rel="noopener nofollow">{{ n.title }}<span class="sr-only"> (opens a new tab)</span></a>
                        <span v-else>{{ n.title }}</span>
                        <time class="cm-date" v-if="n.date" :datetime="n.date">{{ new Date(n.date + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) }}</time>
                    </p>
                    <p class="cm-text" v-if="n.text">{{ n.text }}</p>
                </li>
            </ul>
        </template>
    </section>

    <section class="rv-panel" id="reviews" aria-labelledby="reviewsTitle" tabindex="-1" ref="reviews">
        <div class="rv-head">
            <div>
                <h2 class="panel-title" id="reviewsTitle">Customer Reviews</h2>
                <p class="rv-summary" v-if="summary.count > 0">
                    <gs-stars :rating="summary.average"></gs-stars>
                    <span>{{ summary.average.toFixed(1) }} out of 5 · {{ summary.count }} review{{ summary.count === 1 ? '' : 's' }}{{ versions.length > 1 ? ' for all platforms' : '' }}</span>
                </p>
                <p class="rv-summary" v-else>No reviews yet.</p>
            </div>
            <div class="rv-action">
                <button type="button" class="btn btn-outline" id="writeReviewBtn" v-if="reviewStatus.can"
                        @click="showPopup('reviewPopup', $event.currentTarget)">Write a Review</button>
                <p class="rv-note" v-else-if="reviewStatus.reason === 'reviewed'">You've reviewed this game. Thank you!</p>
                <template v-else>
                    <button type="button" class="btn btn-outline" disabled aria-describedby="reviewLockNote">Write a Review</button>
                    <p class="rv-note" id="reviewLockNote">Buy this game{{ versions.length > 1 ? ' on any platform' : '' }} to write a review.</p>
                </template>
            </div>
        </div>

        <p :class="['page-flash rv-flash', { 'is-error': reviewFlash.isError }]" :role="reviewFlash.isError ? 'alert' : 'status'" v-if="reviewFlash">{{ reviewFlash.text }}</p>

        <template v-if="reviews.length">
            <ul class="rv-list">
                <li class="rv-item" v-for="(r, i) in shownReviews" :key="i" tabindex="-1">
                        <div class="rv-top">
                            <span class="rv-name">{{ r.name }}</span>
                            <span class="rv-verified"><img src="<?= ICON_URL ?>check.svg" alt=""> Verified Purchase</span>
                            <gs-stars :rating="r.rating"></gs-stars>
                            <time class="rv-date" :datetime="r.dateIso">{{ r.dateText }}</time>
                            <span class="rv-version">Bought: {{ r.version }}</span>
                        </div>
                        <p class="rv-text" v-if="r.comment.trim() !== ''"><template v-for="(line, j) in lines(r.comment)"><br v-if="j">{{ line }}</template></p>
                    </li>
            </ul>
            <a class="btn btn-outline btn-sm rv-more" v-if="reviews.length > shownReviews.length"
               :href="'/GamingStore/frontend/customer/product-detail.php?id=' + game.product_id + '&reviews=all#reviews'"
               @click.prevent="showMore">Show more reviews ({{ reviews.length - shownReviews.length }} more)</a>
        </template>
        <p class="rv-empty" v-else-if="reviewStatus.can">Be the first to review this game.</p>
    </section>
    </div>

    <section class="panel related" aria-labelledby="relatedTitle" v-if="related.length">
            <h2 class="panel-title" id="relatedTitle">You Might Also Like</h2>
            <div class="product-grid">
                <gs-product-card v-for="product in related" :key="product.product_id" :product="product" heading="h3"></gs-product-card>
            </div>
            <div class="related-more" v-if="relatedMore">
                <a class="btn btn-outline" :href="relatedMore">View more like this</a>
            </div>
        </section>
</template>
</main>

<!-- once Buy Now scrolls out of view -->
<div :class="['pd-bar', { 'is-shown': barShown }]" v-if="game" :aria-hidden="barShown ? null : 'true'" :inert="barShown ? null : ''">
    <div class="container pd-bar-inner">
        <img class="pd-bar-cover" :src="game.cover" alt="">
        <p class="pd-bar-name"><strong>{{ game.name }}</strong><span>{{ game.platform }} · {{ game.condition_type }}</span></p>
        <p class="pd-bar-price" v-html="priceHtml(game.price)"></p>
        <button type="button" class="btn btn-outline pd-bar-cart" :disabled="canAdd <= 0 || addBusy || buyBusy" @click="submitAdd">
            {{ stock <= 0 ? 'Sold Out' : (canAdd <= 0 ? 'All in cart' : 'Add to Cart') }}
        </button>
        <button type="button" class="btn btn-buy pd-bar-buy" :disabled="stock <= 0 || buyBusy || addBusy" @click="buyNow">
            {{ buyBusy ? 'Opening…' : 'Buy Now' }}
        </button>
    </div>
</div>

<template v-if="game">
<!-- large screenshot: arrows or the buttons for the next one, esc or x to close -->
<div class="popup-backdrop shot-backdrop" id="shotPopup" :hidden="openPopup !== 'shotPopup'" @click.self="hidePopup()">
    <div class="popup shot-popup" role="dialog" aria-modal="true" aria-labelledby="shotTitle" @keydown.left.prevent="moveShot(-1)" @keydown.right.prevent="moveShot(1)">
        <button type="button" class="popup-close" data-popup-close aria-label="Close screenshot" @click="hidePopup()">
            <img src="<?= ICON_URL ?>close.svg" alt="">
        </button>
        <h2 class="sr-only" id="shotTitle">{{ game.name }} screenshot {{ shotIndex + 1 }} of {{ shownShots.length }}</h2>
        <div class="shot-stage">
            <img class="shot-big" v-if="shownShots[shotIndex]" :key="shownShots[shotIndex]" :src="shotSrc(shownShots[shotIndex], 't_screenshot_huge')"
                 :alt="game.name + ' screenshot ' + (shotIndex + 1)" @error="moveShotAfterError">
            <button type="button" class="shot-nav is-prev" v-if="shownShots.length > 1" @click="moveShot(-1)" aria-label="Previous screenshot">
                <img src="<?= ICON_URL ?>chevron-down.svg" alt="">
            </button>
            <button type="button" class="shot-nav is-next" v-if="shownShots.length > 1" @click="moveShot(1)" aria-label="Next screenshot">
                <img src="<?= ICON_URL ?>chevron-down.svg" alt="">
            </button>
        </div>
        <p class="shot-count" aria-live="polite">{{ shotIndex + 1 }} / {{ shownShots.length }}</p>
    </div>
</div>

<div class="popup-backdrop" id="helpPopup" :hidden="openPopup !== 'helpPopup'" @click.self="hidePopup()">
    <div class="popup popup-wide" role="dialog" aria-modal="true" aria-labelledby="helpTitle">
        <button type="button" class="popup-close" data-popup-close aria-label="Close help" @click="hidePopup()">
            <img src="<?= ICON_URL ?>close.svg" alt="">
        </button>
        <h2 class="popup-title" id="helpTitle">Help: choosing and buying</h2>
        <p class="popup-sub">Everything you need before adding this game to your cart.</p>

        <h3 class="help-head">Condition</h3>
        <dl class="help-list">
            <div v-for="cond in conditions" :key="cond" :class="{ 'is-current': cond === game.condition_type }">
                    <dt>{{ cond }}<template v-if="cond === game.condition_type"> <span class="help-this">this copy</span></template></dt>
                    <dd>{{ conditionHelp[cond] || 'Ask us through Contact Us for details about this condition.' }}</dd>
                </div>
        </dl>

        <h3 class="help-head">Platform</h3>
        <p class="help-text">This copy is for <strong>{{ game.platform }}</strong>. Each platform is sold as its own item with its own price and stock<template v-if="versions.length > 1">. Pick another platform or condition with the buttons under the game's name</template>, so check the platform tag before you buy.</p>

        <h3 class="help-head">Quantity &amp; stock</h3>
        <p class="help-text">Type a number or use − and +. You can't add more than we have in stock, and games already in your cart count towards that limit. The cart icon at the top shows your item count and total in
            <span class="price"><img class="riyal-icon" src="<?= e(RIYAL_ICON) ?>" alt="Saudi riyals (SAR)"></span>
        .</p>

        <h3 class="help-head">Checkout</h3>
        <p class="help-text"><strong>Add to Cart</strong> keeps shopping. <strong>Buy Now</strong> puts the game in your cart and takes you straight to checkout to enter your name, email and shipping address and place the order. Prices are always confirmed from our latest list at checkout.</p>

        <div class="popup-actions">
            <button type="button" class="btn btn-primary" data-popup-close @click="hidePopup()">Got it</button>
        </div>
    </div>
</div>

<!-- write a review popup -->
<div class="popup-backdrop" id="reviewPopup" v-if="reviewStatus.can" :hidden="openPopup !== 'reviewPopup'" @click.self="hidePopup()">
    <div class="popup" role="dialog" aria-modal="true" aria-labelledby="reviewPopupTitle">
        <button type="button" class="popup-close" data-popup-close aria-label="Close review form" @click="hidePopup()">
            <img src="<?= ICON_URL ?>close.svg" alt="">
        </button>
        <h2 class="popup-title" id="reviewPopupTitle">Write a Review</h2>
        <p class="popup-sub">{{ game.name }} · your copy: {{ reviewStatus.version }}</p>

        <form class="acc-form" id="reviewForm" action="/GamingStore/backend/customer/review_add.php" method="post" novalidate
              ref="reviewForm" @submit.prevent="submitReview">
            <?= csrf_field() ?>
            <input type="hidden" name="product_id" :value="game.product_id">

            <fieldset class="rv-rate" id="rvRating" aria-describedby="rvRatingError" ref="rvRating">
                <legend>Your rating <span class="req" aria-hidden="true">*</span></legend>
                <div class="rv-rate-stars" @mouseleave="hoverStars = 0">
                    <template v-for="s in 5" :key="s">
                        <input type="radio" class="sr-only" name="rating" :id="'rvStar' + s" :value="s" v-model="rating" @change="clearGroupError('rvRating')">
                        <label :for="'rvStar' + s" @mouseenter="hoverStars = s">
                            <img :src="'<?= ICON_URL ?>' + (s <= (hoverStars || rating) ? 'star-full' : 'star-empty') + '.svg'" alt="">
                            <span class="sr-only">{{ s }} star{{ s === 1 ? '' : 's' }}</span>
                        </label>
                    </template>
                    <span class="rv-rate-text" id="rvRateText" aria-hidden="true">{{ (hoverStars || rating) ? (hoverStars || rating) + ' out of 5 · ' + ratingWords[hoverStars || rating] : '' }}</span>
                </div>
                <p class="field-error" id="rvRatingError" role="alert"></p>
            </fieldset>

            <div class="field">
                <label for="rvName">Name on your review <span class="req" aria-hidden="true">*</span></label>
                <input class="input" id="rvName" name="reviewer_name" maxlength="50" autocomplete="name"
                       v-model="reviewer" aria-describedby="rvNameError" @input="clearError">
                <p class="field-error" id="rvNameError" role="alert"></p>
            </div>

            <div class="field">
                <label for="rvComment">Your review <span class="field-optional">(optional)</span></label>
                <textarea class="input" id="rvComment" name="comment" rows="4" :maxlength="reviewMax" v-model="comment"
                          aria-describedby="rvCommentError rvCommentHint" @input="clearError"></textarea>
                <p class="field-error" id="rvCommentError" role="alert"></p>
                <p class="field-hint" id="rvCommentHint">What did you think of the game and its condition? Up to {{ reviewMax.toLocaleString('en-US') }} characters.</p>
            </div>

            <p :class="['form-msg', reviewMsg.cls]" role="status">{{ reviewMsg.text }}</p>
            <div class="popup-actions mt-0!">
                <button type="button" class="btn btn-outline" data-popup-close @click="hidePopup()">Cancel</button>
                <button type="submit" class="btn btn-primary" id="reviewSubmit" :disabled="reviewSending">{{ reviewSending ? 'Posting…' : 'Post Review' }}</button>
            </div>
        </form>
    </div>
</div>
</template>

<?php require __DIR__ . '/../components/footer.php'; ?>
</div>
<?php require __DIR__ . '/../components/page-data.php'; ?>
</body>
</html>
<?php // Author: Saud Alshahrani ?>
