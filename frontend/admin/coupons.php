<?php
// Coupons: the gift codes the partner store sent us, and the ones we sent them.

require_once __DIR__ . '/../../backend/includes/admin_page.php';
require_once __DIR__ . '/../../backend/includes/partner.php';

$clock = store_clock($pdo);

// codes the partner sent us (a discount at our checkout). expires_at is UTC.
$received = $pdo->query(
    "SELECT coupon_id, code, discount_percent, expires_at, platforms, customer_name, customer_email, partner_items,
            issued_by, received_at, times_received, emailed_at, used_at, used_order_id,
            (expires_at < UTC_TIMESTAMP()) AS is_expired
     FROM partner_coupons
     ORDER BY received_at DESC, coupon_id DESC"
)->fetchAll();

// codes we sent the partner when a customer bought from us
$sent = $pdo->query(
    "SELECT x.outbox_id, x.order_id, x.code, x.discount_percent, x.expires_at, x.status, x.tries, x.last_status,
            x.last_error, x.sent_at, x.emailed_at, x.created_at,
            (x.expires_at < UTC_TIMESTAMP()) AS is_expired, c.name AS customer_name, c.customer_id, c.email
     FROM partner_outbox x
     JOIN orders o    ON o.order_id = x.order_id
     JOIN customers c ON c.customer_id = o.customer_id
     ORDER BY x.created_at DESC, x.outbox_id DESC"
)->fetchAll();

$utc  = fn($v) => $v ? date('j M Y, g:i A', strtotime($v . ' UTC')) : '';
$here = fn($v) => $v ? date('j M Y, g:i A', strtotime($v)) : '';

$tab = ($_GET['tab'] ?? '') === 'sent' ? 'sent' : 'received';

$pageTitle  = 'Coupons';
$pageType   = 'admin';
$pageScript = 'coupons';
$activeNav  = 'coupons';

$pageData = [
    'self'      => '/GamingStore/frontend/admin/coupons.php',
    'ordersUrl' => '/GamingStore/frontend/admin/manage-orders.php',
    'updated'   => date('g:i A', strtotime($clock['now_at'])),
    'partner'   => partner_name(),
    'tab'       => $tab,
    'show'      => (string) ($_GET['show'] ?? 'all'),
    'q'         => mb_substr((string) ($_GET['q'] ?? ''), 0, 100),
    'received'  => array_map(function ($r) use ($utc, $here) {
        $state = $r['used_at'] !== null ? 'used' : ((int) $r['is_expired'] ? 'expired' : 'active');
        return [
            'id'        => (int) $r['coupon_id'],
            'code'      => $r['code'],
            'percent'   => (int) $r['discount_percent'],
            'state'     => $state,
            'expires'   => $utc($r['expires_at']),
            'platforms' => array_values(array_filter(explode(',', (string) $r['platforms']))),
            'customer'  => (string) $r['customer_name'],
            'email'     => (string) $r['customer_email'],
            'items'     => (string) $r['partner_items'],
            'from'      => trim((string) $r['issued_by']),
            'received'  => $here($r['received_at']),
            'times'     => (int) $r['times_received'],
            'emailed'   => $here($r['emailed_at']),
            'used'      => $here($r['used_at']),
            'order_id'  => $r['used_order_id'] !== null ? (int) $r['used_order_id'] : 0,
            'order_ref' => $r['used_order_id'] !== null ? order_ref($r['used_order_id']) : '',
        ];
    }, $received),
    'sent'      => array_map(function ($s) use ($utc, $here) {
        return [
            'id'        => (int) $s['outbox_id'],
            'code'      => $s['code'],
            'percent'   => (int) $s['discount_percent'],
            'state'     => $s['status'],
            'expired'   => (bool) (int) $s['is_expired'],
            'expires'   => $utc($s['expires_at']),
            'tries'     => (int) $s['tries'],
            'http'      => $s['last_status'] !== null ? (int) $s['last_status'] : 0,
            'error'     => (string) $s['last_error'],
            'created'   => $here($s['created_at']),
            'sent_at'   => $here($s['sent_at']),
            'emailed'   => $here($s['emailed_at']),
            'customer'  => buyer_name($s['customer_name'], (int) $s['customer_id']),
            'email'     => (string) $s['email'],
            'order_id'  => (int) $s['order_id'],
            'order_ref' => order_ref($s['order_id']),
        ];
    }, $sent),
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
                <h1>Coupons</h1>
                <p>The gift codes shared with {{ partner }}. Received codes are discounts for their customers at our checkout. Sent codes are the ones our customers get at {{ partner }}.</p>
            </div>
            <div class="page-header-actions">
                <span class="page-meta">Updated {{ updated }}</span>
                <a class="btn btn-secondary" :href="pageUrl()">
                    <img src="<?= ICON_URL ?>refresh.svg" alt="">Refresh
                </a>
            </div>
        </header>

        <div class="stat-grid mc-stats">
            <section class="card stat-card" aria-labelledby="statReceived">
                <h2 class="stat-label" id="statReceived">Received</h2>
                <p class="stat-value">{{ received.length }}</p>
                <p class="stat-sub">{{ rc.active }} can still be used</p>
            </section>
            <section class="card stat-card" aria-labelledby="statUsed">
                <h2 class="stat-label" id="statUsed">Used at checkout</h2>
                <p class="stat-value">{{ rc.used }}</p>
                <p class="stat-sub">{{ rc.expired }} expired unused</p>
            </section>
            <section class="card stat-card" aria-labelledby="statSent">
                <h2 class="stat-label" id="statSent">Sent</h2>
                <p class="stat-value">{{ sent.length }}</p>
                <p class="stat-sub">{{ sc.failed ? sc.failed + ' failed, check the API Log' : sc.sent + ' delivered to ' + partner }}</p>
            </section>
        </div>

        <div class="mc-filters">
            <ul class="pill-row mc-show" aria-label="Coupons">
                <li v-for="t in tabs" :key="t.key">
                    <button type="button" :class="['pill', { 'is-active': tab === t.key }]" :aria-pressed="tab === t.key ? 'true' : 'false'" @click="setTab(t.key)">
                        {{ t.label }} <span class="pill-count">({{ t.count }})</span>
                    </button>
                </li>
            </ul>
            <div class="ap-input-wrap mp-search mc-search">
                <label for="couponSearch" class="sr-only">Search coupons by code, customer, email or order</label>
                <img class="ap-input-icon" src="<?= ICON_URL ?>search.svg" alt="">
                <input type="search" id="couponSearch" class="ap-input ap-has-icon" v-model="q" maxlength="100" autocomplete="off"
                       placeholder="Search by code, customer or order…">
            </div>
            <ul class="pill-row mc-show" aria-label="Show">
                <li v-for="s in showOptions" :key="s.key">
                    <button type="button" :class="['pill', { 'is-active': show === s.key }]" :aria-pressed="show === s.key ? 'true' : 'false'" @click="show = s.key">
                        {{ s.label }} <span class="pill-count">({{ s.count }})</span>
                    </button>
                </li>
            </ul>
        </div>

        <section class="card table-card" aria-labelledby="couponsHeading">
            <h2 id="couponsHeading" class="sr-only">{{ tab === 'sent' ? 'Sent coupons' : 'Received coupons' }}</h2>
            <div class="empty-state" v-if="!shown.length">
                <h3>{{ rows.length ? 'No coupons match' : (tab === 'sent' ? 'No coupons sent yet' : 'No coupons received yet') }}</h3>
                <p v-if="rows.length">Try another search or filter.</p>
                <p v-else-if="tab === 'sent'">A code is made when a customer buys from us, and sent to {{ partner }}.</p>
                <p v-else>Codes {{ partner }} sends when their customers buy show up here.</p>
            </div>

            <div class="table-scroll" v-else-if="tab === 'received'">
                <table class="data-table mr-table">
                    <thead>
                        <tr>
                            <th scope="col">Code</th>
                            <th scope="col">Discount</th>
                            <th scope="col">Customer</th>
                            <th scope="col">Works for</th>
                            <th scope="col">Expires</th>
                            <th scope="col">Received</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in shown" :key="c.id">
                            <td>
                                <code class="rc-code">{{ c.code }}</code>
                                <span class="mc-sub" v-if="c.from">From {{ c.from }}</span>
                            </td>
                            <td class="num strong">{{ c.percent }}%</td>
                            <td>
                                <span class="strong" v-if="c.customer">{{ c.customer }}</span>
                                <span class="dim" v-else>-</span>
                                <span class="mc-sub" v-if="c.email">{{ c.email }}</span>
                                <span class="mc-sub" v-if="c.items">Bought: {{ c.items }}</span>
                            </td>
                            <td class="dim">{{ c.platforms.length ? c.platforms.join(', ') : 'Any order' }}</td>
                            <td class="dim mc-nowrap">{{ c.expires }}</td>
                            <td class="dim">
                                <span class="mc-nowrap">{{ c.received }}</span>
                                <span class="mc-sub" v-if="c.times > 1">Sent {{ c.times }} times</span>
                                <span class="mc-sub" v-if="c.emailed">Emailed {{ c.emailed }}</span>
                            </td>
                            <td>
                                <span :class="['status-badge', receivedBadge[c.state]]">{{ receivedLabel[c.state] }}</span>
                                <span class="mc-sub" v-if="c.state === 'used'">
                                    {{ c.used }}
                                    <a class="row-link" v-if="c.order_id" :href="ordersUrl + '?order_id=' + c.order_id" data-order-modal>{{ c.order_ref }}</a>
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="table-scroll" v-else>
                <table class="data-table mr-table">
                    <thead>
                        <tr>
                            <th scope="col">Code</th>
                            <th scope="col">Discount</th>
                            <th scope="col">Customer</th>
                            <th scope="col">Order</th>
                            <th scope="col">Expires</th>
                            <th scope="col">Created</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in shown" :key="c.id">
                            <td><code class="rc-code">{{ c.code }}</code></td>
                            <td class="num strong">{{ c.percent }}%</td>
                            <td>
                                <span class="strong">{{ c.customer }}</span>
                                <span class="mc-sub">{{ c.email }}</span>
                            </td>
                            <td><a class="row-link" :href="ordersUrl + '?order_id=' + c.order_id" data-order-modal>{{ c.order_ref }}</a></td>
                            <td class="dim mc-nowrap">
                                {{ c.expires }}
                                <span class="mc-sub" v-if="c.expired">Expired</span>
                            </td>
                            <td class="dim">
                                <span class="mc-nowrap">{{ c.created }}</span>
                                <span class="mc-sub" v-if="c.emailed">Emailed {{ c.emailed }}</span>
                            </td>
                            <td>
                                <span :class="['status-badge', sentBadge[c.state]]">{{ sentLabel[c.state] }}</span>
                                <span class="mc-sub" v-if="c.sent_at">{{ c.sent_at }}</span>
                                <span class="mc-sub" v-if="c.state !== 'sent' && c.tries">{{ c.tries }} {{ c.tries === 1 ? 'try' : 'tries' }}<template v-if="c.http">, answer {{ c.http }}</template></span>
                                <span class="mc-sub" v-if="c.error">{{ c.error }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="table-foot" v-if="shown.length">{{ shown.length }} coupon{{ shown.length === 1 ? '' : 's' }}, newest first.</p>
        </section>
    </main>
<?php require __DIR__ . '/../components/page-data.php'; ?>
</div>

</body>
</html>
