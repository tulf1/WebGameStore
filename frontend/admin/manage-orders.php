<?php
// Author: Faisal Abdulaziz Alhajri 

// check admin login
require_once __DIR__ . '/../../backend/includes/admin_page.php';
require_once __DIR__ . '/../../backend/includes/receipt_pdf.php';

$self  = '/GamingStore/frontend/admin/manage-orders.php';
$embed = ($_GET['embed'] ?? '') === '1';

function order_date(string $datetime): string
{
    return date('M j, Y', strtotime($datetime));
}

$clock = store_clock($pdo);

// one order or list
$orderId = filter_var($_GET['order_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$order   = null;
$items   = [];
$missing = '';

if ($orderId) {
    $stmt = $pdo->prepare(
        'SELECT o.*, c.name AS buyer_name, c.email AS buyer_email
         FROM orders o
         JOIN customers c ON c.customer_id = o.customer_id
         WHERE o.order_id = ?'
    );
    $stmt->execute([$orderId]);
    $order = $stmt->fetch() ?: null;

    if ($order) {
        $stmt = $pdo->prepare(
            'SELECT p.product_id, p.name, p.platform, p.condition_type, p.picture, p.is_deleted,
                    oi.quantity, oi.price_at_purchase,
                    (oi.quantity * oi.price_at_purchase) AS line_total
             FROM order_items oi
             JOIN products p ON p.product_id = oi.product_id
             WHERE oi.order_id = ?
             ORDER BY oi.order_item_id'
        );
        $stmt->execute([$orderId]);
        $items = $stmt->fetchAll();
    } else {
        $missing = order_ref($orderId) . ' doesn’t exist. It may have been typed wrong.';
    }
}

$statusFilter = in_array($_GET['status'] ?? '', ORDER_STATUSES, true) ? (string) $_GET['status'] : 'All';
$stats    = [];
$counts   = array_fill_keys(ORDER_STATUSES, 0);
$orders   = [];

if (!$order) {
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS total_orders,
                SUM(order_date >= NOW() - INTERVAL 7 DAY) AS this_week,
                COALESCE(SUM(CASE WHEN status <> 'Cancelled' AND order_date >= :m0 AND order_date < :m1 THEN total END), 0) AS revenue_month,
                COALESCE(SUM(CASE WHEN status <> 'Cancelled' AND order_date >= :lm0 AND order_date < :m0b THEN total END), 0) AS revenue_last
         FROM orders"
    );
    $stmt->execute([
        ':m0'  => $clock['month_start'], ':m1' => $clock['month_end'],
        ':lm0' => $clock['last_month_start'], ':m0b' => $clock['month_start'],
    ]);
    $stats = $stmt->fetch();

    // count per status
    $counts = array_fill_keys(ORDER_STATUSES, 0);
    foreach ($pdo->query('SELECT status, COUNT(*) AS n FROM orders GROUP BY status') as $row) {
        $counts[$row['status']] = (int) $row['n'];
    }

    // every order, vue filters them by status
    $stmt = $pdo->query(
        "SELECT o.order_id, o.order_date, o.total, o.status,
                o.customer_id, c.name AS buyer_name,
                (SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = o.order_id) AS item_count
         FROM orders o
         JOIN customers c ON c.customer_id = o.customer_id
         ORDER BY o.order_date DESC, o.order_id DESC"
    );
    $orders = $stmt->fetchAll();
}

$pageTitle  = $order ? order_ref($order['order_id']) . ' · Manage Orders' : 'Manage Orders';
$pageType   = 'admin';
$pageScript = 'manage-orders';
$activeNav  = 'manage-orders';

$pageData = [
    'view'         => $order ? 'detail' : 'list',
    'embed'        => $embed,
    'self'         => $self,
    'updateUrl'    => '/GamingStore/backend/admin/order_status_update.php',
    'receiptUrl'   => '/GamingStore/backend/admin/receipt_download.php',
    'receiptCss'   => asset_url('css/style.css'),
    'pdfReady'     => $order !== null && receipt_pdf_ready(),
    'transitions'  => ORDER_TRANSITIONS,
    'statuses'     => ORDER_STATUSES,
    'statusFilter' => $statusFilter,
    'missing'      => $missing,
    'clock'        => [
        'updated'     => date('g:i A', strtotime($clock['now_at'])),
        'month_start' => $clock['month_start'],
        'month_end'   => $clock['month_end'],
    ],
    'stats'        => $stats ? [
        'total_orders'  => (int) $stats['total_orders'],
        'this_week'     => (int) $stats['this_week'],
        'revenue_month' => (float) $stats['revenue_month'],
        'revenue_last'  => (float) $stats['revenue_last'],
    ] : null,
    'counts'       => $counts,
    'orders'       => array_map(fn($o) => [
        'order_id'   => (int) $o['order_id'],
        'ref'        => order_ref($o['order_id']),
        'buyer'      => buyer_name($o['buyer_name'], (int) $o['customer_id']),
        'date'       => order_date($o['order_date']),
        'order_date' => (string) $o['order_date'],
        'total'      => (float) $o['total'],
        'status'     => $o['status'],
        'item_count' => (int) $o['item_count'],
    ], $orders),
    'order'        => $order ? [
        'order_id'   => (int) $order['order_id'],
        'ref'        => order_ref($order['order_id']),
        'status'     => $order['status'],
        'placed'     => date('M j, Y \a\t g:i A', strtotime($order['order_date'])),
        'buyer'      => buyer_name($order['buyer_name'], (int) $order['customer_id']),
        'email'      => (string) $order['buyer_email'],
        'phone'      => !empty($order['phone']) ? phone_display($order['phone']) : '',
        'address'    => (string) $order['shipping_address'],
        'total'      => (float) $order['total'],
        'subtotal'   => $order['subtotal'] !== null ? (float) $order['subtotal'] : (float) $order['total'],
        'discount'   => (float) ($order['discount_amount'] ?? 0),
        'discount_label' => (float) ($order['discount_amount'] ?? 0) > 0
            ? 'Discount ' . $order['discount_code'] . ' (' . (int) $order['discount_percent'] . '%)' : '',
        'item_count' => (int) array_sum(array_column($items, 'quantity')),
    ] : null,
    'items'        => array_map(fn($it) => [
        'name'      => $it['name'],
        'platform'  => $it['platform'],
        'condition' => $it['condition_type'],
        'cover'     => cover_url($it['picture']),
        'deleted'   => (int) $it['is_deleted'] === 1,
        'quantity'  => (int) $it['quantity'],
        'price'     => (float) $it['price_at_purchase'],
        'total'     => (float) $it['line_total'],
    ], $items),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../components/header.php'; ?>
</head>
<body class="admin-page mo-page<?= $embed ? ' is-embed' : '' ?>">

<div class="app">
    <?php if (!$embed) { require __DIR__ . '/../components/admin-sidebar.php'; } ?>

    <main class="content" id="main" v-cloak>
    <template v-if="view === 'detail'">

        <a class="link-arrow is-back mb-4" :href="moUrl()" v-if="!embed">
            <span class="ap-icon ap-icon-chevron" aria-hidden="true"></span>All orders
        </a>

        <header class="page-header">
            <div>
                <h1 class="mo-detail-title">
                    Order {{ order.ref }}
                    <span :class="['status-badge', statusClass(order.status)]">{{ order.status }}</span>
                </h1>
                <p>Placed {{ order.placed }}</p>
            </div>
            <div class="page-header-actions">
                <span class="page-meta">Updated {{ clock.updated }}</span>
                <button type="button" class="btn btn-secondary" :disabled="receiptBusy" @click="downloadReceipt">
                    <img src="<?= ICON_URL ?>receipt.svg" alt="">Download receipt
                </button>
                <a class="btn btn-secondary" :href="moUrl({ order_id: order.order_id })">
                    <img src="<?= ICON_URL ?>refresh.svg" alt="">Refresh
                </a>
            </div>
        </header>

        <div :class="'notice is-' + notice.type" :role="notice.type === 'error' ? 'alert' : 'status'" id="pageNotice" tabindex="-1" ref="notice" v-if="notice">
                <span :class="'ap-icon ap-icon-' + (notice.type === 'error' ? 'error' : 'check')" aria-hidden="true"></span>
                <p>{{ notice.text }}</p>
            </div>

        <div class="mo-detail-grid">
            <section class="card mo-info" aria-labelledby="buyerHeading">
                <h2 class="mo-info-title" id="buyerHeading">Customer</h2>
                <p class="mo-info-main">{{ order.buyer }}</p>
                <p class="mo-info-line" v-if="order.email"><a :href="'mailto:' + order.email">{{ order.email }}</a></p>
                <p class="mo-info-line" v-if="order.phone">{{ order.phone }}</p>
            </section>

            <section class="card mo-info" aria-labelledby="shipHeading">
                <h2 class="mo-info-title" id="shipHeading">Shipping address</h2>
                <p class="mo-info-address"><template v-for="(line, i) in lines(order.address)"><br v-if="i">{{ line }}</template></p>
            </section>

            <section class="card mo-info" aria-labelledby="statusHeading">
                <h2 class="mo-info-title" id="statusHeading">Update status</h2>
                <span class="mo-final" v-if="!nextStatuses(order).length">Final - no changes</span>
                <form class="mo-status-form" method="post" action="/GamingStore/backend/admin/order_status_update.php" v-else :key="order.status"
                      :data-ref="order.ref" :data-items="order.item_count" @submit.prevent>
                    <?= csrf_field() ?>
                    <label class="sr-only" :for="'status-' + order.order_id + '-detail'">New status for {{ order.ref }}</label>
                    <select class="ap-input mo-status-select" :id="'status-' + order.order_id + '-detail'" name="status" @change="statusChange(order, $event)">
                        <option :value="order.status" selected>{{ order.status }}</option>
                        <option v-for="s in nextStatuses(order)" :key="s" :value="s">{{ s }}</option>
                    </select>
                    <button type="submit" class="btn btn-secondary btn-sm no-js-only">Save<span class="sr-only"> status for {{ order.ref }}</span></button>
                </form>
                <p class="mo-info-line mo-rule">
                    <template v-if="order.status === 'Processing'">
                        Next: Shipped, or Cancelled (puts the items back in stock).
                    </template>
                    <template v-else-if="order.status === 'Shipped'">
                        Next: Delivered.
                    </template>
                    <template v-else>
                        {{ order.status }} is final.
                    </template>
                </p>
            </section>
        </div>

        <section class="card table-card" aria-labelledby="itemsHeading">
            <div class="mo-card-head">
                <h2 class="section-title" id="itemsHeading">Items</h2>
                <span class="page-meta">{{ order.item_count }} item{{ order.item_count === 1 ? '' : 's' }}</span>
            </div>
            <div class="empty-state" v-if="!items.length"><p>This order has no items.</p></div>
            <div class="table-scroll" v-else>
                    <table class="data-table mo-items">
                        <thead>
                            <tr>
                                <th scope="col"><span class="sr-only">Cover</span></th>
                                <th scope="col">Product</th>
                                <th scope="col">Platform</th>
                                <th scope="col">Condition</th>
                                <th scope="col">Qty</th>
                                <th scope="col">Unit price</th>
                                <th scope="col">Line total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(it, i) in items" :key="i">
                                <td class="mp-thumb-cell">
                                    <img class="mp-thumb" :src="it.cover"
                                         :alt="it.name + ' - ' + it.platform + ' cover'" loading="lazy">
                                </td>
                                <td class="strong">
                                    {{ it.name }}
                                    <span class="mo-removed" v-if="it.deleted">Removed from store</span>
                                </td>
                                <td class="dim">{{ it.platform }}</td>
                                <td><span :class="['cond-badge', { 'is-preorder': it.condition === 'Pre-order', 'is-digital': it.condition === 'Digital' }]">{{ it.condition }}</span></td>
                                <td class="num">× {{ it.quantity }}</td>
                                <td class="num dim" v-html="priceHtml(it.price)"></td>
                                <td class="num strong" v-html="priceHtml(it.total)"></td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr v-if="order.discount > 0">
                                <th scope="row" colspan="6" class="mo-total-label">Subtotal</th>
                                <td class="num" v-html="priceHtml(order.subtotal)"></td>
                            </tr>
                            <tr v-if="order.discount > 0">
                                <th scope="row" colspan="6" class="mo-total-label">{{ order.discount_label }}</th>
                                <td class="num">−<span v-html="priceHtml(order.discount)"></span></td>
                            </tr>
                            <tr>
                                <th scope="row" colspan="6" class="mo-total-label">Order total</th>
                                <td class="num mo-total" v-html="priceHtml(order.total)"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
        </section>

    </template>
    <template v-else>

        <header class="page-header">
            <div>
                <h1 :class="embed ? 'sr-only' : null">Manage Orders</h1>
                <p>Track fulfillment and update order status.</p>
            </div>
            <div class="page-header-actions">
                <span class="page-meta">Updated {{ clock.updated }}</span>
                <a class="btn btn-secondary" :href="moUrl(statusFilter !== 'All' ? { status: statusFilter } : {})">
                    <img src="<?= ICON_URL ?>refresh.svg" alt="">Refresh
                </a>
            </div>
        </header>

        <div :class="'notice is-' + notice.type" :role="notice.type === 'error' ? 'alert' : 'status'" id="pageNotice" tabindex="-1" ref="notice" v-if="notice">
                <span :class="'ap-icon ap-icon-' + (notice.type === 'error' ? 'error' : 'check')" aria-hidden="true"></span>
                <p>
                    {{ notice.text }}
                    <a :href="moUrl({ order_id: notice.order })" v-if="notice.type === 'success' && notice.order > 0">View {{ refOf(notice.order) }}</a>
                </p>
            </div>

        <div class="stat-grid">
            <section class="card stat-card" aria-labelledby="statTotal">
                <h2 class="stat-label" id="statTotal">Total Orders</h2>
                <p class="stat-value">{{ stats.total_orders.toLocaleString('en-US') }}</p>
                <p class="stat-sub">{{ stats.this_week > 0 ? '+' + stats.this_week + ' this week' : 'None in the last 7 days' }}</p>
            </section>
            <section class="card stat-card" aria-labelledby="statProcessing">
                <h2 class="stat-label" id="statProcessing">Processing</h2>
                <p class="stat-value">{{ counts.Processing.toLocaleString('en-US') }}</p>
                <p class="stat-sub">{{ counts.Processing > 0 ? 'Needs attention' : 'All caught up' }}</p>
            </section>
            <section class="card stat-card" aria-labelledby="statRevenue">
                <h2 class="stat-label" id="statRevenue">Revenue (This Month)</h2>
                <p class="stat-value" v-html="priceHtml(stats.revenue_month)"></p>
                <p :class="['stat-sub', revenueTrend.cls]">{{ revenueTrend.text }}</p>
            </section>
        </div>

        <nav aria-label="Filter orders by status">
            <ul class="pill-row">
                <li v-for="s in ['All'].concat(statuses)" :key="s">
                        <a :class="['pill', { 'is-active': statusFilter === s }]" :href="s === 'All' ? moUrl() : moUrl({ status: s })"
                           :aria-current="statusFilter === s ? 'page' : null" @click.prevent="setFilter(s)">
                            {{ s }} <span class="pill-count">({{ s === 'All' ? allCount : counts[s] }})</span>
                        </a>
                    </li>
            </ul>
        </nav>

        <section class="card table-card" aria-labelledby="ordersHeading">
            <h2 id="ordersHeading" class="sr-only">{{ statusFilter === 'All' ? 'All orders' : statusFilter + ' orders' }}</h2>
            <div class="empty-state" v-if="!shown.length">
                    <template v-if="statusFilter === 'All'">
                        <h3>No orders yet</h3>
                        <p>Orders placed in the store will show up here.</p>
                    </template>
                    <template v-else>
                        <h3>No {{ statusFilter.toLowerCase() }} orders</h3>
                        <p>There are no orders with the status {{ statusFilter }} right now.</p>
                        <a class="btn btn-secondary" :href="moUrl()" @click.prevent="setFilter('All')">Show all orders</a>
                    </template>
                </div>
            <template v-else>
                <div class="table-scroll">
                    <table class="data-table mo-table">
                        <thead>
                            <tr>
                                <th scope="col">Order Ref</th>
                                <th scope="col">Customer</th>
                                <th scope="col">Date</th>
                                <th scope="col">Total</th>
                                <th scope="col">Status</th>
                                <th scope="col">Update Status</th>
                                <th scope="col"><span class="sr-only">Details</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="o in shown" :key="o.order_id" :class="['mo-row', { 'is-highlight': o.order_id === highlightId }]"
                                :data-order-href="moUrl({ order_id: o.order_id })" @click="rowClick(o, $event)">
                                <td><a class="row-link" :href="moUrl({ order_id: o.order_id })" data-order-modal>{{ o.ref }}</a></td>
                                <td class="dim">{{ o.buyer }}</td>
                                <td class="dim">{{ o.date }}</td>
                                <td class="strong num" v-html="priceHtml(o.total)"></td>
                                <td><span :class="['status-badge', statusClass(o.status)]">{{ o.status }}</span></td>
                                <td>
                                    <span class="mo-final" v-if="!nextStatuses(o).length">Final - no changes</span>
                                    <form class="mo-status-form" method="post" action="/GamingStore/backend/admin/order_status_update.php" v-else :key="o.status"
                                          :data-ref="o.ref" :data-items="o.item_count" @submit.prevent>
                                        <?= csrf_field() ?>
                                        <label class="sr-only" :for="'status-' + o.order_id">New status for {{ o.ref }}</label>
                                        <select class="ap-input mo-status-select" :id="'status-' + o.order_id" name="status" @change="statusChange(o, $event)">
                                            <option :value="o.status" selected>{{ o.status }}</option>
                                            <option v-for="s in nextStatuses(o)" :key="s" :value="s">{{ s }}</option>
                                        </select>
                                        <button type="submit" class="btn btn-secondary btn-sm no-js-only">Save<span class="sr-only"> status for {{ o.ref }}</span></button>
                                    </form>
                                </td>
                                <td>
                                    <a class="link-arrow" :href="moUrl({ order_id: o.order_id })" data-order-modal>
                                        View<span class="sr-only"> {{ o.ref }}</span>
                                        <span class="ap-icon ap-icon-chevron" aria-hidden="true"></span>
                                    </a>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="table-foot">
                    {{ shown.length }} order{{ shown.length === 1 ? '' : 's' }}{{ statusFilter !== 'All' ? ' · ' + statusFilter : '' }}, newest first.
                </p>
            </template>
        </section>

    </template>
    </main>
<?php require __DIR__ . '/../components/page-data.php'; ?>
</div>

</body>
</html>
<?php // Author: Faisal Abdulaziz Alhajri ?>
