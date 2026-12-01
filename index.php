<?php
// Author: Saud Alshahrani 

// page home
require_once __DIR__ . '/backend/includes/customer_identity.php';   // set the cookie
require_once __DIR__ . '/backend/includes/catalog.php';

const PAGE_SIZE = 9;

// a search or filter link from before (index.php?q=...) opens the all games page with the same filters
$filterKeys = ['q', 'platform', 'condition', 'genre', 'price', 'sort', 'show', 'company'];
$asked      = array_intersect_key($_GET, array_flip($filterKeys));
if ($asked) {
    header('Location: /GamingStore/frontend/customer/games.php?' . http_build_query($asked));
    exit;
}

$pageTitle  = 'Home';
$pageType   = 'customer';
$pageCanonical = '';
// the store and its search box as schema.org data, so search engines and ai answers know what the site is
$pageJsonLd = [
    [
        '@type' => 'WebSite', 'name' => 'GamingStore', 'url' => site_url(),
        'potentialAction' => ['@type' => 'SearchAction', 'target' => site_url('frontend/customer/games.php') . '?q={search_term_string}',
                              'query-input' => 'required name=search_term_string'],
    ],
    store_json_ld(),
];
$pageScript = 'home';
$activeNav  = 'home';

$products = store_catalog($pdo);
$pageData = [
    'products' => $products,
    'bestSellers' => best_sellers($pdo, $products),   // game keys, most bought first (no numbers)
    'filters'  => ['q' => '', 'platform' => '', 'condition' => '', 'company' => '', 'genre' => '', 'price' => '', 'sort' => 'featured', 'show' => PAGE_SIZE],
    'options'  => catalog_options($pdo) + ['prices' => [], 'sorts' => [], 'pageSize' => PAGE_SIZE],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/frontend/components/header.php'; ?>
</head>
<body class="store-page">
<div id="app" v-cloak>
<?php require __DIR__ . '/frontend/components/navbar.php'; ?>

<main id="main">
    <h1 class="sr-only">GamingStore: new and pre-owned games</h1>

    <!-- release banner: the 5 newest games, changes every 6 seconds -->
    <section class="rel-banner" aria-roledescription="carousel" aria-label="New releases" v-if="bannerGames.length"
             @mouseenter="banner.paused = true" @mouseleave="banner.paused = false" @focusin="banner.paused = true" @focusout="banner.paused = false">
        <div v-for="(g, i) in bannerGames" :key="g.key" :class="['rel-slide', { 'is-active': i === banner.index }]"
             role="group" aria-roledescription="slide" :aria-label="(i + 1) + ' of ' + bannerGames.length + ': ' + g.name"
             :aria-hidden="i === banner.index ? null : 'true'" :inert="i === banner.index ? null : true">
            <div class="rel-bg" :style="{ '--cover': 'url(' + g.cover + ')' }" aria-hidden="true"></div>
            <div class="container rel-inner">
                <div class="rel-text">
                    <p class="rel-eyebrow">New release<template v-if="g.release_date"> · {{ releaseText(g.release_date) }}</template></p>
                    <h2 class="rel-title">{{ g.name }}</h2>
                    <p class="rel-meta">{{ platformList(g) }}<template v-if="g.developer"> · {{ g.developer }}</template></p>
                    <p class="rel-price"><span class="rel-from" v-if="g.fromPrice">From</span><span v-html="priceHtml(g.price)"></span></p>
                    <a class="btn btn-accent rel-btn" :href="'/GamingStore/frontend/customer/product-detail.php?id=' + g.product_id">View Game</a>
                </div>
                <a class="rel-cover" :href="'/GamingStore/frontend/customer/product-detail.php?id=' + g.product_id" tabindex="-1" aria-hidden="true">
                    <img :src="g.cover" alt="">
                </a>
            </div>
        </div>
        <template v-if="bannerGames.length > 1">
            <button type="button" class="rel-arrow is-prev" aria-label="Previous game" @click="moveBanner(-1)">
                <img src="<?= ICON_URL ?>chevron-down.svg" alt="">
            </button>
            <button type="button" class="rel-arrow is-next" aria-label="Next game" @click="moveBanner(1)">
                <img src="<?= ICON_URL ?>chevron-down.svg" alt="">
            </button>
            <div class="rel-dots">
                <button type="button" v-for="(g, i) in bannerGames" :key="'dot-' + g.key" :class="['rel-dot', { 'is-active': i === banner.index }]"
                        :aria-label="'Show ' + g.name" :aria-current="i === banner.index ? 'true' : null" @click="goBanner(i)"></button>
            </div>
        </template>
    </section>

    <!-- no game yet welcome banner instead -->
    <section class="hero" aria-labelledby="heroTitle" v-else>
        <div class="container hero-inner">
            <p class="hero-eyebrow">{{ ['New & Pre-Owned'].concat(options.platforms.slice(0, 3)).join(' · ') }}</p>
            <h2 class="hero-title" id="heroTitle">Every Game. Every Platform.<br>New or Pre-Owned.</h2>
            <p class="hero-text">Shop physical discs and cartridges, new, pre-owned or on pre-order.</p>
            <a class="btn btn-accent" :href="options.gamesUrl">Shop All Games</a>
        </div>
    </section>

    <!-- best sellers the most bought games of the last 30 days -->
    <section class="container shelf" aria-labelledby="bestTitle" v-if="bestSellers.length">
            <div class="section-head">
                <div>
                    <h2 class="section-title" id="bestTitle">Best Sellers</h2>
                    <p class="section-sub">The games everyone is buying this month</p>
                </div>
            </div>
            <div class="shelf-row">
                <gs-product-card v-for="(product, i) in bestSellers" :key="'best-' + product.key" :product="product" heading="h3"
                                 :flag="'#' + (i + 1) + ' Best Seller'"></gs-product-card>
            </div>
        </section>

    <!-- the latest games out and the ones still to come -->
    <section class="container shelf" aria-labelledby="soonTitle" v-if="comingSoon.length">
            <div class="section-head">
                <div>
                    <h2 class="section-title" id="soonTitle">Coming Soon</h2>
                    <p class="section-sub">Pre-order now, it ships on release day</p>
                </div>
            </div>
            <div class="shelf-row">
                <gs-product-card v-for="product in comingSoon" :key="'soon-' + product.key" :product="product" heading="h3"
                                 :flag="'Out ' + releaseText(product.release_date)"></gs-product-card>
            </div>
        </section>

    <!-- a first look at the games the all games page -->
    <section class="container games" id="games" aria-labelledby="gamesTitle">
        <div class="section-head">
            <div>
                <h2 class="section-title" id="gamesTitle">Explore Games</h2>
                <p class="section-sub">A first look at our games, search and filter them all on the All Games page</p>
            </div>
            <a class="btn btn-primary btn-sm games-browse" :href="options.gamesUrl">Browse All Games</a>
        </div>
        <template v-if="list.length">
            <div class="product-grid is-reveal" ref="grid">
                <gs-product-card v-for="(product, i) in visible" :key="product.key" :product="product" heading="h3"
                                 :style="{ '--i': i % options.pageSize }"></gs-product-card>
            </div>
            <div class="see-more">
                <a class="btn btn-outline" :href="options.gamesUrl">See More Games</a>
            </div>
        </template>
        <div class="empty-state" v-else>
            <p class="empty-title">No games yet</p>
            <p>New games are on the way, check back soon.</p>
        </div>
    </section>

    <!-- browse by platform -->
    <section class="container platforms" aria-labelledby="platTitle">
        <div class="section-head">
            <div>
                <h2 class="section-title" id="platTitle">Browse by Platform</h2>
                <p class="section-sub">Pick a platform to see its games</p>
            </div>
        </div>
        <ul class="plat-grid">
            <li v-for="box in platformBoxes" :key="box.key">
                <a :class="['plat-box', 'plat-' + box.key.toLowerCase().replace(/[^a-z0-9]+/g, '-'), { 'has-logo': box.logo }]" :href="box.url">
                    <!-- the logo from frontend/icons/platforms -->
                    <span class="plat-logo">
                        <img :src="box.logo" alt="" v-if="box.logo">
                        <span class="plat-name" v-else>{{ box.name }}</span>
                    </span>
                    <span class="plat-label">
                        <span class="plat-title">{{ box.name }}</span>
                        <img class="plat-arrow" src="<?= ICON_URL ?>chevron-down.svg" alt="">
                    </span>
                </a>
            </li>
        </ul>
    </section>
</main>

<?php require __DIR__ . '/frontend/components/footer.php'; ?>
</div>
<?php require __DIR__ . '/frontend/components/page-data.php'; ?>
</body>
</html>
<?php // Author: Saud Alshahrani ?>
