<?php
// Author: Saud Alshahrani 
// Manage Reviews: every customer review with its game, buyer and order.

require_once __DIR__ . '/../../backend/includes/admin_page.php';

$clock = store_clock($pdo);

$rows = $pdo->query(
    "SELECT r.review_id, r.reviewer_name, r.rating, r.comment, r.review_date, r.is_hidden,
            p.product_id, p.name AS game, p.platform, p.condition_type,
            o.order_id, o.status AS order_status, c.customer_id, c.name AS customer_name, c.email
     FROM reviews r
     JOIN order_items oi ON oi.order_item_id = r.order_item_id
     JOIN orders o       ON o.order_id = oi.order_id
     JOIN products p     ON p.product_id = oi.product_id
     JOIN customers c    ON c.customer_id = o.customer_id
     ORDER BY r.review_date DESC, r.review_id DESC"
)->fetchAll();

$show  = in_array($_GET['show'] ?? '', ['shown', 'hidden'], true) ? (string) $_GET['show'] : 'all';
$stars = filter_var($_GET['stars'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]) ?: 0;

$pageTitle  = 'Manage Reviews';
$pageType   = 'admin';
$pageScript = 'manage-reviews';
$activeNav  = 'manage-reviews';

$pageData = [
    'self'       => '/GamingStore/frontend/admin/manage-reviews.php',
    'actionUrl'  => '/GamingStore/backend/admin/review_action.php',
    'productUrl' => '/GamingStore/frontend/customer/product-detail.php?id=',
    'ordersUrl'  => '/GamingStore/frontend/admin/manage-orders.php',
    'updated'    => date('g:i A', strtotime($clock['now_at'])),
    'show'       => $show,
    'stars'      => $stars,
    'q'          => mb_substr((string) ($_GET['q'] ?? ''), 0, 100),
    'reviews'    => array_map(fn($r) => [
        'review_id'  => (int) $r['review_id'],
        'reviewer'   => $r['reviewer_name'],
        'rating'     => (int) $r['rating'],
        'comment'    => (string) $r['comment'],
        'date'       => date('M j, Y', strtotime($r['review_date'])),
        'new_month'  => $r['review_date'] >= $clock['month_start'],
        'is_hidden'  => (int) $r['is_hidden'] === 1,
        'product_id' => (int) $r['product_id'],
        'game'       => $r['game'],
        'version'    => $r['platform'] . ' · ' . $r['condition_type'],
        'order_id'   => (int) $r['order_id'],
        'order_ref'  => order_ref($r['order_id']),
        'cancelled'  => $r['order_status'] === 'Cancelled',   // a cancelled order's review isn't on the store anyway
        'customer'   => buyer_name($r['customer_name'], (int) $r['customer_id']),
        'email'      => (string) $r['email'],
    ], $rows),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../components/header.php'; ?>
</head>
<body class="admin-page mr-page">

<div class="app">
    <?php require __DIR__ . '/../components/admin-sidebar.php'; ?>

    <main class="content" id="main" v-cloak>
        <header class="page-header">
            <div>
                <h1>Manage Reviews</h1>
                <p>Every customer review. Hide one to take it off the store, or delete it.</p>
            </div>
            <div class="page-header-actions">
                <span class="page-meta">Updated {{ updated }}</span>
                <a class="btn btn-secondary" :href="pageUrl()">
                    <img src="<?= ICON_URL ?>refresh.svg" alt="">Refresh
                </a>
            </div>
        </header>

        <div :class="'notice is-' + notice.type" :role="notice.type === 'error' ? 'alert' : 'status'" id="pageNotice" tabindex="-1" ref="notice" v-if="notice">
            <span :class="'ap-icon ap-icon-' + (notice.type === 'error' ? 'error' : 'check')" aria-hidden="true"></span>
            <p>{{ notice.text }}</p>
        </div>

        <div class="stat-grid mc-stats">
            <section class="card stat-card" aria-labelledby="statReviews">
                <h2 class="stat-label" id="statReviews">Reviews</h2>
                <p class="stat-value">{{ reviews.length }}</p>
                <p class="stat-sub">{{ newThisMonth > 0 ? '+' + newThisMonth + ' this month' : 'None new this month' }}</p>
            </section>
            <section class="card stat-card" aria-labelledby="statAverage">
                <h2 class="stat-label" id="statAverage">Average rating</h2>
                <p class="stat-value">{{ average ? average.toFixed(1) : '-' }}<span class="mr-of" v-if="average"> / 5</span></p>
                <p class="stat-sub">Of the reviews on the store</p>
            </section>
            <section class="card stat-card" aria-labelledby="statHidden">
                <h2 class="stat-label" id="statHidden">Hidden</h2>
                <p class="stat-value">{{ counts.hidden }}</p>
                <p class="stat-sub">Not on the store, not in the stars</p>
            </section>
        </div>

        <div class="mc-filters">
            <div class="ap-input-wrap mp-search mc-search">
                <label for="reviewSearch" class="sr-only">Search reviews by game, customer or words in the review</label>
                <img class="ap-input-icon" src="<?= ICON_URL ?>search.svg" alt="">
                <input type="search" id="reviewSearch" class="ap-input ap-has-icon" v-model="q" maxlength="100" autocomplete="off"
                       placeholder="Search by game, customer or words…">
            </div>
            <ul class="pill-row mc-show" aria-label="Show">
                <li v-for="s in showOptions" :key="s.key">
                    <button type="button" :class="['pill', { 'is-active': show === s.key }]" :aria-pressed="show === s.key ? 'true' : 'false'"
                            @click="show = s.key">
                        {{ s.label }} <span class="pill-count">({{ s.count }})</span>
                    </button>
                </li>
            </ul>
            <ul class="pill-row mc-show" aria-label="Stars">
                <li v-for="s in starOptions" :key="s.key">
                    <button type="button" :class="['pill', { 'is-active': stars === s.key }]" :aria-pressed="stars === s.key ? 'true' : 'false'"
                            @click="stars = s.key">
                        <template v-if="s.key">{{ s.key }}<img class="mr-pill-star" src="<?= ICON_URL ?>star-full.svg" alt=""><span class="sr-only"> stars</span></template>
                        <template v-else>Any stars</template>
                        <span class="pill-count">({{ s.count }})</span>
                    </button>
                </li>
            </ul>
        </div>

        <section class="card table-card" aria-labelledby="reviewsHeading">
            <h2 id="reviewsHeading" class="sr-only">Reviews</h2>
            <div class="empty-state" v-if="!shown.length">
                <h3>{{ reviews.length ? 'No reviews match' : 'No reviews yet' }}</h3>
                <p>{{ reviews.length ? 'Try another search or filter.' : 'Reviews customers write after buying a game show up here.' }}</p>
            </div>
            <div class="table-scroll" v-else>
                <table class="data-table mr-table">
                    <thead>
                        <tr>
                            <th scope="col">Game</th>
                            <th scope="col">Customer</th>
                            <th scope="col">Rating</th>
                            <th scope="col">Review</th>
                            <th scope="col">Date</th>
                            <th scope="col">Status</th>
                            <th scope="col"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in shown" :key="r.review_id" :class="{ 'is-hidden-row': r.is_hidden }">
                            <td>
                                <a class="strong mr-game" :href="productUrl + r.product_id + '#reviews'" target="_blank" rel="noopener">{{ r.game }}</a>
                                <span class="mc-sub">{{ r.version }}</span>
                            </td>
                            <td>
                                <span class="strong">{{ r.reviewer }}</span>
                                <span class="mc-sub" v-if="r.customer !== r.reviewer">{{ r.customer }}</span>
                                <span class="mc-sub">
                                    <a class="row-link" :href="ordersUrl + '?order_id=' + r.order_id" data-order-modal>{{ r.order_ref }}</a>
                                </span>
                            </td>
                            <td class="mc-nowrap">
                                <!-- the same star icons as the reviews on the product page -->
                                <span class="mr-stars" role="img" :aria-label="r.rating + ' out of 5 stars'">
                                    <img v-for="n in 5" :key="n" :src="'<?= ICON_URL ?>' + (n <= r.rating ? 'star-full' : 'star-empty') + '.svg'" alt="">
                                </span>
                            </td>
                            <td class="mr-comment">
                                <p v-if="r.comment" :class="{ 'is-open': open[r.review_id] }">{{ r.comment }}</p>
                                <button type="button" class="mr-more" v-if="r.comment.length > 140"
                                        :aria-expanded="open[r.review_id] ? 'true' : 'false'" @click="open[r.review_id] = !open[r.review_id]">
                                    {{ open[r.review_id] ? 'Show less' : 'Read all' }}
                                </button>
                                <span class="dim" v-if="!r.comment">No comment, stars only</span>
                            </td>
                            <td class="dim mc-nowrap">{{ r.date }}</td>
                            <td>
                                <span :class="['status-badge', r.is_hidden ? 'is-cancelled' : 'is-active']">{{ r.is_hidden ? 'Hidden' : 'Shown' }}</span>
                                <span class="mc-sub" v-if="r.cancelled">Order cancelled: not on the store</span>
                            </td>
                            <td>
                                <div class="mr-actions">
                                    <button type="button" class="btn btn-secondary btn-sm" :disabled="busy === r.review_id" @click="toggleHidden(r)">
                                        {{ r.is_hidden ? 'Show' : 'Hide' }}<span class="sr-only"> the review by {{ r.reviewer }} on {{ r.game }}</span>
                                    </button>
                                    <button type="button" class="btn btn-danger btn-sm" :disabled="busy === r.review_id" @click="remove(r)">
                                        Delete<span class="sr-only"> the review by {{ r.reviewer }} on {{ r.game }}</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="table-foot" v-if="shown.length">{{ shown.length }} review{{ shown.length === 1 ? '' : 's' }}, newest first.</p>
        </section>
    </main>
<?php require __DIR__ . '/../components/page-data.php'; ?>
</div>

</body>
</html>
<?php // Author: Saud Alshahrani ?>
