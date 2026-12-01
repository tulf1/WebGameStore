<?php
// redeem code page 
// Author: Rakan Tawfiq 

require_once __DIR__ . '/../../backend/includes/admin_page.php';
require_once __DIR__ . '/../../backend/includes/redeem_codes.php';

$counts   = redeem_counts($pdo);
$products = $pdo->query("SELECT product_id, name, platform, picture, price, stock, is_deleted FROM products
                         WHERE condition_type = 'Digital' ORDER BY is_deleted, name, platform")->fetchAll();

$pageTitle  = 'Redeem Codes';
$pageType   = 'admin';
$pageScript = 'redeem-codes';
$activeNav  = 'redeem-codes';

$pageData = [
    'self'      => '/GamingStore/frontend/admin/redeem-codes.php',
    'actionUrl' => '/GamingStore/backend/admin/redeem_action.php',
    'addUrl'    => '/GamingStore/frontend/admin/add-product.php',
    'ordersUrl' => '/GamingStore/frontend/admin/manage-orders.php',
    'selected'  => (int) ($_GET['product'] ?? 0),
    'maxAdd'    => REDEEM_ADD_MAX,
    'products'  => array_map(fn($p) => [
        'product_id' => (int) $p['product_id'],
        'name'       => $p['name'],
        'platform'   => $p['platform'],
        'cover'      => cover_url($p['picture']),
        'price'      => (float) $p['price'],
        'is_deleted' => (int) $p['is_deleted'] === 1,
        'available'  => $counts[(int) $p['product_id']]['available'] ?? 0,
        'sold'       => $counts[(int) $p['product_id']]['sold'] ?? 0,
    ], $products),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../components/header.php'; ?>
</head>
<body class="admin-page rc-page">

<div class="app">
    <?php require __DIR__ . '/../components/admin-sidebar.php'; ?>

    <main class="content" id="main" v-cloak>
        <header class="page-header">
            <div>
                <h1>Redeem Codes</h1>
                <p>The codes of the digital games. A code is emailed to the customer right after they buy, and the stock is the number of codes left.</p>
            </div>
        </header>

        <div :class="'notice is-' + notice.type" :role="notice.type === 'error' ? 'alert' : 'status'" id="pageNotice" tabindex="-1" ref="notice" v-if="notice">
            <span :class="'ap-icon ap-icon-' + (notice.type === 'error' ? 'error' : 'check')" aria-hidden="true"></span>
            <p>{{ notice.text }}</p>
        </div>

        <div class="stat-grid mc-stats">
            <section class="card stat-card" aria-labelledby="statGames">
                <h2 class="stat-label" id="statGames">Digital games</h2>
                <p class="stat-value">{{ products.filter((p) => !p.is_deleted).length }}</p>
                <p class="stat-sub">{{ outOfCodes }} with no codes left</p>
            </section>
            <section class="card stat-card" aria-labelledby="statAvailable">
                <h2 class="stat-label" id="statAvailable">Codes for sale</h2>
                <p class="stat-value">{{ totals.available }}</p>
                <p class="stat-sub">Not sold yet</p>
            </section>
            <section class="card stat-card" aria-labelledby="statSold">
                <h2 class="stat-label" id="statSold">Codes sold</h2>
                <p class="stat-value">{{ totals.sold }}</p>
                <p class="stat-sub">Emailed to customers</p>
            </section>
        </div>

        <section class="card table-card" aria-labelledby="gamesHeading">
            <h2 id="gamesHeading" class="sr-only">Digital games</h2>
            <div class="empty-state" v-if="!products.length">
                <h3>No digital games yet</h3>
                <p>Add a game with the Digital condition in <a :href="addUrl">Add Product</a>, then add its codes here.</p>
            </div>
            <div class="table-scroll" v-else>
                <table class="data-table rc-table">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Cover</span></th>
                            <th scope="col">Game</th>
                            <th scope="col">Platform</th>
                            <th scope="col">Price</th>
                            <th scope="col">Codes for sale</th>
                            <th scope="col">Sold</th>
                            <th scope="col"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in products" :key="p.product_id" :class="{ 'is-highlight': p.product_id === selectedId, 'is-deleted': p.is_deleted }">
                            <td class="mp-thumb-cell"><img class="mp-thumb" :src="p.cover" :alt="p.name + ' cover'" loading="lazy"></td>
                            <td class="strong">{{ p.name }}<span class="mc-sub" v-if="p.is_deleted">Deleted from the store</span></td>
                            <td class="dim">{{ p.platform }}</td>
                            <td class="num" v-html="priceHtml(p.price)"></td>
                            <td class="num">
                                <span class="mp-stock is-out" v-if="p.available === 0">0 <span class="mp-stock-note">Out</span></span>
                                <span class="mp-stock is-low" v-else-if="p.available <= 3">{{ p.available }} <span class="mp-stock-note">Low</span></span>
                                <template v-else>{{ p.available }}</template>
                            </td>
                            <td class="num dim">{{ p.sold }}</td>
                            <td>
                                <button type="button" class="btn btn-secondary btn-sm" @click="open(p)" :aria-pressed="p.product_id === selectedId ? 'true' : 'false'">
                                    Manage codes<span class="sr-only"> for {{ p.name }} ({{ p.platform }})</span>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card rc-panel" aria-labelledby="codesHeading" v-if="selected" ref="panel">
            <h2 class="rc-title" id="codesHeading" tabindex="-1" ref="panelTitle">{{ selected.name }} <span class="dim">· {{ selected.platform }}</span></h2>

            <form class="rc-add" @submit.prevent="addCodes" novalidate>
                <label class="ap-label" for="newCodes">Add codes</label>
                <textarea id="newCodes" class="ap-input ap-textarea rc-textarea" rows="5" v-model="newCodes" ref="newCodes"
                          placeholder="ABCD-1234-EFGH-5678&#10;WXYZ-9876-QRST-5432" aria-describedby="newCodesError newCodesHint" @input="clearError"></textarea>
                <p class="ap-hint" id="newCodesHint">One code per line (or with commas), up to {{ maxAdd }} at a time. A code already in the store is skipped.</p>
                <p class="ap-error" id="newCodesError" role="alert"></p>
                <div class="rc-add-actions">
                    <button type="submit" class="btn btn-primary" :disabled="busy">Add codes</button>
                    <button type="button" class="btn btn-secondary" :disabled="busy" @click="fillTestCodes">Fill 5 random test codes</button>
                </div>
            </form>

            <div class="rc-list">
                <div class="rc-list-head">
                    <h3 class="rc-subtitle">Codes <span class="pill-count">({{ codes.length }})</span></h3>
                    <ul class="pill-row" aria-label="Show">
                        <li v-for="s in showOptions" :key="s.key">
                            <button type="button" :class="['pill', { 'is-active': show === s.key }]" :aria-pressed="show === s.key ? 'true' : 'false'" @click="show = s.key">
                                {{ s.label }} <span class="pill-count">({{ s.count }})</span>
                            </button>
                        </li>
                    </ul>
                </div>
                <p class="dim" v-if="loading">Loading the codes…</p>
                <div class="empty-state" v-else-if="!shownCodes.length">
                    <h3>{{ codes.length ? 'No codes here' : 'No codes yet' }}</h3>
                    <p>{{ codes.length ? 'Try the other filter.' : 'Add the codes you bought above. Until then this game shows as out of stock.' }}</p>
                </div>
                <div class="table-scroll" v-else>
                    <table class="data-table rc-codes">
                        <thead>
                            <tr><th scope="col">Code</th><th scope="col">Status</th><th scope="col">Order</th><th scope="col">Date</th><th scope="col"><span class="sr-only">Actions</span></th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="c in shownCodes" :key="c.id">
                                <td><code class="rc-code">{{ c.code }}</code></td>
                                <td><span :class="['status-badge', c.sold ? 'is-shipped' : 'is-active']">{{ c.sold ? 'Sold' : 'For sale' }}</span></td>
                                <td>
                                    <a class="row-link" v-if="c.order_id" :href="ordersUrl + '?order_id=' + c.order_id" data-order-modal>{{ c.order }}</a>
                                    <span class="dim" v-else>-</span>
                                </td>
                                <td class="dim mc-nowrap">{{ shortDate(c.sold ? c.sold_at : c.added) }}</td>
                                <td>
                                    <button type="button" class="btn btn-danger btn-sm" v-if="!c.sold" :disabled="busy" @click="removeCode(c)">
                                        Remove<span class="sr-only"> the code {{ c.code }}</span>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </main>
<?php require __DIR__ . '/../components/page-data.php'; ?>
</div>

</body>
</html>
