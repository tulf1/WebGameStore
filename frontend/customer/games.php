<?php
// page all games
// Name : NASSER TURKI WAHBU 

require_once __DIR__ . '/../../backend/includes/customer_identity.php';  
require_once __DIR__ . '/../../backend/includes/catalog.php';

const PAGE_SIZE = 9;

$priceRanges = [
    'under-100' => ['label' => 'Under ' . format_price(100), 'min' => 0,      'max' => 99.99],
    '100-250'   => ['label' => format_price(100) . ' – ' . format_price(250), 'min' => 100, 'max' => 250],
    'over-250'  => ['label' => 'Over ' . format_price(250),  'min' => 250.01, 'max' => 9999.99],
];
$sorts = [
    'featured'   => ['label' => 'Featured'],
    'price-asc'  => ['label' => 'Price: Low to High'],
    'price-desc' => ['label' => 'Price: High to Low'],
    'name'       => ['label' => 'Name: A to Z'],
    'release'    => ['label' => 'Release Date: Newest'],
];

// read and whitelist every filter from the url 
$q         = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$platform  = in_array($_GET['platform'] ?? '', STORE_PLATFORMS, true) || ($_GET['platform'] ?? '') === 'retro' ? $_GET['platform'] : '';
$condition = in_array($_GET['condition'] ?? '', CONDITION_TYPES, true) ? $_GET['condition'] : '';
$genreId   = max(0, (int) ($_GET['genre'] ?? 0));
$price     = isset($priceRanges[$_GET['price'] ?? '']) ? $_GET['price'] : '';
$sort      = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'featured';
$show      = max(PAGE_SIZE, (int) ($_GET['show'] ?? PAGE_SIZE));
$company   = mb_substr(trim((string) ($_GET['company'] ?? '')), 0, 150);   // developer or publisher link on the product page

$pageTitle  = $q !== '' ? 'Search: ' . $q : ($company !== '' ? 'Games by ' . $company : ($platform === 'retro' ? 'Retro Games' : ($platform !== '' ? $platform . ' Games' : 'All Games')));
$pageType   = 'customer';
// one link per game for search engines (the cards are drawn by js), filtered pages point to the plain all games page
$pageCanonical   = 'frontend/customer/games.php' . ($platform !== '' && $q === '' && $company === '' ? '?platform=' . rawurlencode($platform) : '');
$pageDescription = ($platform !== '' && $platform !== 'retro' ? $platform . ' games' : 'Video games for PlayStation, Xbox, Nintendo and PC')
                 . ' at GamingStore: new, pre-owned, pre-order and digital, with free delivery to your Saudi national address.';
$products = store_catalog($pdo);
$seoSeen  = [];
$seoList  = [];
foreach ($products as $p) {
    $onPage = $platform === '' || $p['platform'] === $platform || ($platform === 'retro' && in_array($p['platform'], RETRO_PLATFORMS, true));
    if ($onPage && !isset($seoSeen[$p['group']]) && count($seoList) < 100) {
        $seoSeen[$p['group']] = true;
        $seoList[] = ['@type' => 'ListItem', 'position' => count($seoList) + 1, 'name' => $p['name'],
                      'url' => site_url('frontend/customer/product-detail.php?id=' . $p['product_id'])];
    }
}
$pageJsonLd = $seoList ? [['@type' => 'ItemList', 'name' => 'Games at GamingStore', 'itemListElement' => $seoList]] : [];
$pageScript = 'home';    // the same vue code as the home page
$activeNav  = 'games';
$useDropdowns = true;    

$pageData = [
    'products' => $products,
    'filters'  => [
        'q' => $q, 'platform' => $platform, 'condition' => $condition, 'company' => $company,
        'genre' => $genreId ?: '', 'price' => $price, 'sort' => $sort, 'show' => $show,
    ],
    'options'  => catalog_options($pdo) + [
        'prices'   => array_map(fn($k, $r) => ['key' => $k] + $r, array_keys($priceRanges), $priceRanges),
        'sorts'    => array_map(fn($k, $s) => ['key' => $k, 'label' => $s['label']], array_keys($sorts), $sorts),
        'pageSize' => PAGE_SIZE,
    ],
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

<main id="main">
    <section class="container games games-page" id="games" aria-labelledby="gamesTitle">
        <div class="section-head">
            <h1 class="section-title" id="gamesTitle">{{ listTitle }} <span class="count">({{ list.length }})</span></h1>
            <a class="btn btn-outline btn-sm" :href="options.gamesUrl" v-if="filtering" @click.prevent="clearAll">Clear search &amp; filters</a>
        </div>

        <form class="filter-bar is-live" id="filterForm" :action="options.gamesUrl" method="get" aria-label="Filter and sort games" @submit.prevent>
            <div class="flex flex-wrap gap-3">
                <div class="pill">
                    <label for="fPlatform">Platform:</label>
                    <select id="fPlatform" name="platform" data-prefix="Platform" aria-label="Filter by platform" ref="fPlatform"
                            v-model="filters.platform" @change="filterChanged">
                        <option value="">All</option>
                        <option v-for="opt in options.platforms" :key="opt" :value="opt">{{ opt }}</option>
                        <option value="retro" v-if="options.hasRetro">Retro (older consoles)</option>
                    </select>
                </div>
                <div class="pill">
                    <label for="fGenre">Genre:</label>
                    <select id="fGenre" name="genre" data-prefix="Genre" aria-label="Filter by genre" ref="fGenre"
                            v-model="filters.genre" @change="filterChanged">
                        <option value="">All</option>
                        <option v-for="g in options.genres" :key="g.id" :value="String(g.id)">{{ g.name }}</option>
                    </select>
                </div>
                <div class="pill">
                    <label for="fCondition">Condition:</label>
                    <select id="fCondition" name="condition" data-prefix="Condition" aria-label="Filter by condition" ref="fCondition"
                            v-model="filters.condition" @change="filterChanged">
                        <option value="">All</option>
                        <option v-for="opt in options.conditions" :key="opt" :value="opt">{{ opt }}</option>
                    </select>
                </div>
                <div class="pill">
                    <label for="fPrice">Price:</label>
                    <select id="fPrice" name="price" data-prefix="Price" aria-label="Filter by price" ref="fPrice"
                            v-model="filters.price" @change="filterChanged">
                        <option value="">All</option>
                        <option v-for="range in options.prices" :key="range.key" :value="range.key">{{ range.label }}</option>
                    </select>
                </div>
                <!-- from a developer publisher link on a product page -->
                <button type="button" class="pill pill-company" v-if="filters.company" @click="clearCompany"
                        :aria-label="'Remove filter: games by ' + filters.company">
                    <span>By: <strong>{{ filters.company }}</strong></span>
                    <img src="<?= ICON_URL ?>close.svg" alt="">
                </button>
            </div>
            <div class="pill pill-sort">
                <label for="fSort">Sort:</label>
                <select id="fSort" name="sort" data-prefix="Sort" aria-label="Sort games" ref="fSort"
                        v-model="sortValue" @change="filterChanged">
                    <option v-for="s in options.sorts" :key="s.key" :value="s.key === 'featured' ? '' : s.key">{{ s.label }}</option>
                </select>
            </div>
            <button type="submit" class="btn btn-outline btn-sm filter-apply">Apply</button>
        </form>

        <template v-if="list.length">
            <div class="product-grid is-reveal" ref="grid" :key="gridKey">
                <gs-product-card v-for="(product, i) in visible" :key="product.key" :product="product" heading="h2"
                                 :style="{ '--i': i % options.pageSize }"></gs-product-card>
            </div>
            <div class="see-more" v-if="list.length > filters.show">
                <a class="btn btn-outline" :href="listUrl({ show: filters.show + options.pageSize })" @click.prevent="seeMore">See More</a>
            </div>
        </template>
        <div class="empty-state" v-else>
            <p class="empty-title">No games found</p>
            <p>{{ filters.q !== '' ? 'Nothing matches “' + filters.q + '”' + (hasFilters ? ' with these filters' : '') : 'Nothing matches these filters' }}. Try another name or clear the filters.</p>
            <a class="btn btn-primary" :href="options.gamesUrl" @click.prevent="clearAll">Show all games</a>
        </div>
    </section>
</main>

<?php require __DIR__ . '/../components/footer.php'; ?>
</div>
<?php require __DIR__ . '/../components/page-data.php'; ?>
</body>
</html>
