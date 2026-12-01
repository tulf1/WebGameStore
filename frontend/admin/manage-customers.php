<?php
// Manage Customers: accounts and guest buyers, their details and orders, block an account,
// email a customer or send a password code, and the log of every email the store sent (mailer.php)
// Author: Rakan Tawfiq 

require_once __DIR__ . '/../../backend/includes/admin_page.php';
require_once __DIR__ . '/../../backend/includes/mailer.php';

$clock = store_clock($pdo);

// accounts, and guests who ordered (a guest who only looked around isn't a customer)
$rows = $pdo->query(
    "SELECT c.customer_id, c.name, c.email, c.phone, c.is_active, c.created_at,
            (c.password_hash IS NOT NULL) AS is_account,
            COUNT(o.order_id) AS orders,
            COALESCE(SUM(CASE WHEN o.status <> 'Cancelled' THEN o.total END), 0) AS spent,
            MAX(o.order_date) AS last_order
     FROM customers c
     LEFT JOIN orders o ON o.customer_id = c.customer_id
     GROUP BY c.customer_id
     HAVING is_account = 1 OR orders > 0
     ORDER BY COALESCE(MAX(o.order_date), c.created_at) DESC, c.customer_id DESC"
)->fetchAll();

$customers = array_map(fn($c) => [
    'customer_id' => (int) $c['customer_id'],
    'name'        => buyer_name($c['name'], (int) $c['customer_id']),
    'email'       => (string) $c['email'],
    'phone'       => (string) $c['phone'],
    'is_account'  => (int) $c['is_account'] === 1,
    'is_active'   => (int) $c['is_active'] === 1,
    'orders'      => (int) $c['orders'],
    'spent'       => (float) $c['spent'],
    'last_order'  => $c['last_order'] ? date('M j, Y', strtotime($c['last_order'])) : '',
    'new_month'   => (int) $c['is_account'] === 1 && $c['created_at'] >= $clock['month_start'],
], $rows);

// the email log, newest first (the body is loaded when one is opened)
$emails = $pdo->query(
    'SELECT e.email_id, e.customer_id, e.to_email, e.subject, e.kind, e.status, e.error, e.created_at, c.name AS customer_name
     FROM email_log e
     LEFT JOIN customers c ON c.customer_id = e.customer_id
     ORDER BY e.email_id DESC
     LIMIT 200'
)->fetchAll();

$week = $pdo->query("SELECT COUNT(*) AS n, COALESCE(SUM(status = 'failed'), 0) AS failed
                     FROM email_log WHERE created_at >= NOW() - INTERVAL 7 DAY")->fetch();

$tab     = ($_GET['tab'] ?? '') === 'emails' ? 'emails' : 'customers';
$show    = in_array($_GET['show'] ?? '', ['accounts', 'guests', 'blocked'], true) ? (string) $_GET['show'] : 'all';
$openId  = filter_var($_GET['customer'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;

$pageTitle  = 'Manage Customers';
$pageType   = 'admin';
$pageScript = 'manage-customers';
$activeNav  = 'manage-customers';

$pageData = [
    'self'      => '/GamingStore/frontend/admin/manage-customers.php',
    'actionUrl' => '/GamingStore/backend/admin/customer_action.php',
    'ordersUrl' => '/GamingStore/frontend/admin/manage-orders.php',
    'updated'   => date('g:i A', strtotime($clock['now_at'])),
    'tab'       => $tab,
    'show'      => $show,
    'q'         => mb_substr((string) ($_GET['q'] ?? ''), 0, 100),
    'openId'    => $openId,
    'week'      => ['emails' => (int) $week['n'], 'failed' => (int) $week['failed']],
    'customers' => $customers,
    'emails'    => array_map(fn($r) => [
        'email_id' => (int) $r['email_id'],
        'to'       => $r['to_email'],
        'name'     => $r['customer_id'] !== null ? buyer_name($r['customer_name'], (int) $r['customer_id']) : '',
        'customer' => $r['customer_id'] !== null ? (int) $r['customer_id'] : null,
        'subject'  => $r['subject'],
        'kind'     => $r['kind'],
        'type'     => MAIL_KINDS[$r['kind']] ?? $r['kind'],
        'status'   => $r['status'],
        'error'    => (string) $r['error'],
        'date'     => date('M j, Y g:i A', strtotime($r['created_at'])),
    ], $emails),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../components/header.php'; ?>
</head>
<body class="admin-page mc-page">

<div class="app">
    <?php require __DIR__ . '/../components/admin-sidebar.php'; ?>

    <main class="content" id="main" v-cloak>
        <header class="page-header">
            <div>
                <h1>Manage Customers</h1>
                <p>Accounts, guest buyers, and every email the store sends.</p>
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
            <section class="card stat-card" aria-labelledby="statAccounts">
                <h2 class="stat-label" id="statAccounts">Accounts</h2>
                <p class="stat-value">{{ counts.accounts }}</p>
                <p class="stat-sub">{{ newThisMonth > 0 ? '+' + newThisMonth + ' this month' : 'None new this month' }}</p>
            </section>
            <section class="card stat-card" aria-labelledby="statGuests">
                <h2 class="stat-label" id="statGuests">Guest buyers</h2>
                <p class="stat-value">{{ counts.guests }}</p>
                <p class="stat-sub">Ordered without an account</p>
            </section>
            <section class="card stat-card" aria-labelledby="statEmails">
                <h2 class="stat-label" id="statEmails">Emails (7 days)</h2>
                <p class="stat-value">{{ week.emails }}</p>
                <p :class="['stat-sub', { 'is-down': week.failed > 0 }]">
                    {{ week.failed > 0 ? week.failed + ' failed' : 'None failed' }}
                </p>
            </section>
        </div>

        <nav aria-label="Customers or emails">
            <ul class="pill-row mc-tabs">
                <li><a :class="['pill', { 'is-active': tab === 'customers' }]" :href="pageUrl({ tab: 'customers' })"
                       :aria-current="tab === 'customers' ? 'page' : null" @click.prevent="setTab('customers')">
                    Customers <span class="pill-count">({{ customers.length }})</span></a></li>
                <li><a :class="['pill', { 'is-active': tab === 'emails' }]" :href="pageUrl({ tab: 'emails' })"
                       :aria-current="tab === 'emails' ? 'page' : null" @click.prevent="setTab('emails')">
                    Emails <span class="pill-count">({{ emails.length }})</span></a></li>
            </ul>
        </nav>

        <!-- customers -->
        <template v-if="tab === 'customers'">
            <div class="mc-filters">
                <div class="ap-input-wrap mp-search mc-search">
                    <label for="customerSearch" class="sr-only">Search customers by name, email or phone</label>
                    <img class="ap-input-icon" src="<?= ICON_URL ?>search.svg" alt="">
                    <input type="search" id="customerSearch" class="ap-input ap-has-icon" v-model="q" maxlength="100" autocomplete="off"
                           placeholder="Search by name, email or phone…">
                </div>
                <ul class="pill-row mc-show" aria-label="Show">
                    <li v-for="s in showOptions" :key="s.key">
                        <button type="button" :class="['pill', { 'is-active': show === s.key }]" :aria-pressed="show === s.key ? 'true' : 'false'"
                                @click="show = s.key">
                            {{ s.label }} <span class="pill-count">({{ s.count }})</span>
                        </button>
                    </li>
                </ul>
            </div>

            <section class="card table-card" aria-labelledby="customersHeading">
                <h2 id="customersHeading" class="sr-only">Customers</h2>
                <div class="empty-state" v-if="!shown.length">
                    <h3>{{ customers.length ? 'No customers match' : 'No customers yet' }}</h3>
                    <p>{{ customers.length ? 'Try another search or filter.' : 'Accounts and guests who order will show up here.' }}</p>
                </div>
                <div class="table-scroll" v-else>
                    <table class="data-table mc-table">
                        <thead>
                            <tr>
                                <th scope="col">Customer</th>
                                <th scope="col">Type</th>
                                <th scope="col">Orders</th>
                                <th scope="col">Spent</th>
                                <th scope="col">Last order</th>
                                <th scope="col">Status</th>
                                <th scope="col"><span class="sr-only">Details</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="c in shown" :key="c.customer_id" class="mc-row" @click="rowClick(c, $event)">
                                <td>
                                    <span class="strong">{{ c.name }}</span>
                                    <span class="mc-sub" v-if="c.email">{{ c.email }}</span>
                                </td>
                                <td><span :class="['mc-type', { 'is-account': c.is_account }]">{{ c.is_account ? 'Account' : 'Guest' }}</span></td>
                                <td class="num">{{ c.orders }}</td>
                                <td class="num strong" v-html="priceHtml(c.spent)"></td>
                                <td class="dim">{{ c.last_order || '-' }}</td>
                                <td>
                                    <span :class="['status-badge', c.is_active ? 'is-active' : 'is-cancelled']" v-if="c.is_account">{{ c.is_active ? 'Active' : 'Blocked' }}</span>
                                    <span class="dim" v-else>-</span>
                                </td>
                                <td>
                                    <button type="button" class="link-arrow mc-view" @click.stop="openCustomer(c.customer_id, $event.currentTarget)">
                                        View<span class="sr-only"> {{ c.name }}</span>
                                        <span class="ap-icon ap-icon-chevron" aria-hidden="true"></span>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="table-foot" v-if="shown.length">{{ shown.length }} customer{{ shown.length === 1 ? '' : 's' }}, latest order first.</p>
            </section>
        </template>

        <!-- emails -->
        <template v-else>
            <ul class="pill-row mc-show" aria-label="Show emails">
                <li v-for="s in mailOptions" :key="s.key">
                    <button type="button" :class="['pill', { 'is-active': mailShow === s.key }]" :aria-pressed="mailShow === s.key ? 'true' : 'false'"
                            @click="mailShow = s.key">
                        {{ s.label }} <span class="pill-count">({{ s.count }})</span>
                    </button>
                </li>
            </ul>

            <section class="card table-card" aria-labelledby="emailsHeading">
                <h2 id="emailsHeading" class="sr-only">Emails</h2>
                <div class="empty-state" v-if="!shownEmails.length">
                    <h3>No emails here</h3>
                    <p>Password codes, order emails, Contact Us messages and your messages to customers show up here.</p>
                </div>
                <div class="table-scroll" v-else>
                    <table class="data-table mc-table">
                        <thead>
                            <tr>
                                <th scope="col">Date</th>
                                <th scope="col">To</th>
                                <th scope="col">Subject</th>
                                <th scope="col">Type</th>
                                <th scope="col">Status</th>
                                <th scope="col"><span class="sr-only">Open</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="m in shownEmails" :key="m.email_id" class="mc-row" @click="rowClick(m, $event)">
                                <td class="dim mc-nowrap">{{ m.date }}</td>
                                <td><span class="strong" v-if="m.name">{{ m.name }}</span><span class="mc-sub">{{ m.to }}</span></td>
                                <td>{{ m.subject }}</td>
                                <td class="dim">{{ m.type }}</td>
                                <td><span :class="['status-badge', mailClass(m.status)]" :title="m.error || null">{{ mailLabel(m.status) }}</span></td>
                                <td>
                                    <button type="button" class="link-arrow mc-view" @click.stop="openEmail(m.email_id, $event.currentTarget)">
                                        Open<span class="sr-only"> {{ m.subject }}</span>
                                        <span class="ap-icon ap-icon-chevron" aria-hidden="true"></span>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="table-foot" v-if="shownEmails.length">{{ shownEmails.length }} email{{ shownEmails.length === 1 ? '' : 's' }}, newest first (the last 200).</p>
            </section>
        </template>

<teleport to="body">
<!-- one customer -->
<div class="modal-backdrop" v-if="cust" @click.self="closeCustomer">
    <div class="modal mc-modal" role="dialog" aria-modal="true" aria-labelledby="custTitle" ref="custDialog" @keydown="trapTab($event, 'custDialog')">
        <div class="mp-edit-head">
            <div>
                <h2 class="modal-title" id="custTitle" tabindex="-1" ref="custTitle">{{ cust.data ? cust.data.name : 'Customer' }}</h2>
                <p class="ap-hint mp-edit-meta" v-if="cust.data">
                    <span :class="['mc-type', { 'is-account': cust.data.is_account }]">{{ cust.data.is_account ? 'Account' : 'Guest' }}</span>
                    <span class="status-badge is-cancelled" v-if="cust.data.is_account && !cust.data.is_active">Blocked</span>
                    Customer #{{ cust.data.customer_id }} · since {{ cust.data.since }}
                </p>
            </div>
            <button type="button" class="mp-edit-close" aria-label="Close" @click="closeCustomer">
                <span class="ap-icon ap-icon-close" aria-hidden="true"></span>
            </button>
        </div>

        <p class="mc-loading" v-if="cust.loading">Loading…</p>
        <div class="notice is-error" role="alert" v-if="cust.error"><span class="ap-icon ap-icon-error" aria-hidden="true"></span><p>{{ cust.error }}</p></div>
        <div :class="'notice is-' + cust.msg.type" :role="cust.msg.type === 'error' ? 'alert' : 'status'" v-if="cust.msg"
             tabindex="-1" ref="custMsg">
            <span :class="'ap-icon ap-icon-' + (cust.msg.type === 'error' ? 'error' : 'check')" aria-hidden="true"></span><p>{{ cust.msg.text }}</p>
        </div>

        <template v-if="cust.data">
            <div class="mc-grid">
                <form class="mc-details" id="custForm" novalidate @submit.prevent="saveCustomer">
                    <h3 class="mc-h3">Details</h3>
                    <div class="mp-two">
                        <div class="ap-field">
                            <label class="ap-label" for="custName">Name <span class="ap-req" aria-hidden="true">*</span></label>
                            <input class="ap-input" id="custName" name="name" maxlength="50" v-model="cust.form.name" aria-describedby="custNameError" @input="clearError">
                            <p class="ap-error" id="custNameError" role="alert"></p>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="custEmail">Email <span class="ap-req" aria-hidden="true">*</span></label>
                            <input class="ap-input" id="custEmail" name="email" type="email" maxlength="100" v-model="cust.form.email" aria-describedby="custEmailError" @input="clearError">
                            <p class="ap-error" id="custEmailError" role="alert"></p>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="custPhone">Phone <span class="field-optional">(9 digits after +966)</span></label>
                            <input class="ap-input" id="custPhone" name="phone" inputmode="numeric" maxlength="16" placeholder="5XXXXXXXX"
                                   v-model="cust.form.phone" aria-describedby="custPhoneError" @input="clearError">
                            <p class="ap-error" id="custPhoneError" role="alert"></p>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="custAddress">National address <span class="field-optional">(optional)</span></label>
                            <input class="ap-input" id="custAddress" name="address" maxlength="12" placeholder="RAAA2919" spellcheck="false"
                                   v-model="cust.form.address" aria-describedby="custAddressError" @input="clearError">
                            <p class="ap-error" id="custAddressError" role="alert"></p>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm" :disabled="cust.busy">Save details</button>
                </form>

                <aside class="mc-side" aria-label="Summary and actions">
                    <h3 class="mc-h3">Summary</h3>
                    <dl class="mc-facts">
                        <div><dt>Orders</dt><dd>{{ cust.orders.length }}</dd></div>
                        <div><dt>Spent</dt><dd v-html="priceHtml(spentOf(cust.orders))"></dd></div>
                        <div><dt>Wishlist</dt><dd>{{ cust.wishlist }}</dd></div>
                        <div><dt>In cart</dt><dd>{{ cust.cart }}</dd></div>
                    </dl>
                    <div class="mc-actions">
                        <button type="button" class="btn btn-secondary btn-sm" :aria-expanded="cust.compose ? 'true' : 'false'" aria-controls="composeForm"
                                :disabled="!cust.data.email" @click="toggleCompose">
                            <img src="<?= ICON_URL ?>mail-blue.svg" alt="">Email customer
                        </button>
                        <button type="button" class="btn btn-secondary btn-sm" v-if="cust.data.is_account" :disabled="cust.busy || !cust.data.is_active"
                                @click="sendCode">
                            <img src="<?= ICON_URL ?>password.svg" alt="">Send password code
                        </button>
                        <button type="button" :class="['btn', 'btn-sm', cust.data.is_active ? 'btn-danger' : 'btn-secondary']" v-if="cust.data.is_account"
                                :disabled="cust.busy" @click="toggleBlock">
                            {{ cust.data.is_active ? 'Block account' : 'Unblock account' }}
                        </button>
                    </div>
                    <p class="ap-hint" v-if="cust.data.is_account">A blocked account can’t sign in. Its orders stay.</p>
                </aside>
            </div>

            <form class="mc-compose" id="composeForm" novalidate v-show="cust.compose" @submit.prevent="sendMessage">
                <h3 class="mc-h3">Email {{ cust.data.email }}</h3>
                <div class="ap-field">
                    <label class="ap-label" for="composeInstruction">What should it say? <span class="ap-hint">(optional)</span></label>
                    <textarea class="ap-input" id="composeInstruction" rows="2" maxlength="500" v-model="cust.instruction" aria-describedby="composeAiNote"
                              placeholder="e.g. Their order ORD-00012 is on the way and will arrive in two days"></textarea>
                    <div class="mc-actions">
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="cust.busy" @click="writeWithAi">Write with AI</button>
                    </div>
                    <p class="ap-hint" id="composeAiNote" role="status">{{ cust.aiNote }}</p>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="composeSubject">Subject <span class="ap-req" aria-hidden="true">*</span></label>
                    <input class="ap-input" id="composeSubject" name="subject" maxlength="150" v-model="cust.mail.subject" aria-describedby="composeSubjectError" @input="clearError">
                    <p class="ap-error" id="composeSubjectError" role="alert"></p>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="composeMessage">Message <span class="ap-req" aria-hidden="true">*</span></label>
                    <textarea class="ap-input" id="composeMessage" name="message" rows="5" maxlength="4000" v-model="cust.mail.message"
                              aria-describedby="composeMessageError composeHint" @input="clearError"></textarea>
                    <p class="ap-error" id="composeMessageError" role="alert"></p>
                    <p class="ap-hint" id="composeHint">Starts with “Hi {{ cust.data.raw_name || 'there' }},” and ends with “- GamingStore team”. Replies come to the store email.</p>
                </div>
                <div class="mc-actions">
                    <button type="submit" class="btn btn-primary btn-sm" :disabled="cust.busy">Send email</button>
                    <button type="button" class="btn btn-secondary btn-sm" @click="cust.compose = false">Cancel</button>
                </div>
            </form>

            <h3 class="mc-h3">Orders</h3>
            <p class="ap-hint" v-if="!cust.orders.length">No orders yet.</p>
            <div class="table-scroll" v-else>
                <table class="data-table mc-mini">
                    <thead><tr><th scope="col">Order</th><th scope="col">Date</th><th scope="col">Status</th><th scope="col">Total</th></tr></thead>
                    <tbody>
                        <tr v-for="o in cust.orders" :key="o.order_id">
                            <td><a class="row-link" :href="ordersUrl + '?order_id=' + o.order_id" data-order-modal>{{ o.ref }}</a></td>
                            <td class="dim">{{ o.date }}</td>
                            <td><span :class="['status-badge', 'is-' + o.status.toLowerCase()]">{{ o.status }}</span></td>
                            <td class="num strong" v-html="priceHtml(o.total)"></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <h3 class="mc-h3">Emails to this customer</h3>
            <p class="ap-hint" v-if="!cust.emails.length">None yet.</p>
            <ul class="mc-mails" v-else>
                <li v-for="m in cust.emails" :key="m.email_id">
                    <button type="button" class="mc-mail" @click="openEmail(m.email_id, $event.currentTarget)">
                        <span class="mc-mail-subject">{{ m.subject }}</span>
                        <span class="mc-sub">{{ m.type }} · {{ m.date }}</span>
                    </button>
                    <span :class="['status-badge', mailClass(m.status)]" :title="m.error || null">{{ mailLabel(m.status) }}</span>
                </li>
            </ul>
        </template>
    </div>
</div>

<!-- one email from the log -->
<div class="modal-backdrop" v-if="mail" @click.self="closeEmail">
    <div class="modal mc-modal mc-mail-modal" role="dialog" aria-modal="true" aria-labelledby="mailTitle" ref="mailDialog" @keydown="trapTab($event, 'mailDialog')">
        <div class="mp-edit-head">
            <div>
                <h2 class="modal-title" id="mailTitle" tabindex="-1" ref="mailTitle">{{ mail.data ? mail.data.subject : 'Email' }}</h2>
                <p class="ap-hint mp-edit-meta" v-if="mail.data">
                    To {{ mail.data.to }} · {{ mail.data.type }} · {{ mail.data.date }}
                    <span :class="['status-badge', mailClass(mail.data.status)]">{{ mailLabel(mail.data.status) }}</span>
                </p>
            </div>
            <button type="button" class="mp-edit-close" aria-label="Close" @click="closeEmail">
                <span class="ap-icon ap-icon-close" aria-hidden="true"></span>
            </button>
        </div>
        <p class="mc-loading" v-if="mail.loading">Loading…</p>
        <div class="notice is-error" role="alert" v-if="mail.error"><span class="ap-icon ap-icon-error" aria-hidden="true"></span><p>{{ mail.error }}</p></div>
        <div class="notice is-error" role="alert" v-if="mail.data && mail.data.error">
            <span class="ap-icon ap-icon-error" aria-hidden="true"></span><p>Why it failed: {{ mail.data.error }}</p>
        </div>
        <div :class="'notice is-' + mail.msg.type" role="status" v-if="mail.msg">
            <span :class="'ap-icon ap-icon-' + (mail.msg.type === 'error' ? 'error' : 'check')" aria-hidden="true"></span><p>{{ mail.msg.text }}</p>
        </div>
        <!-- the email as the customer sees it -->
        <iframe class="mc-mail-frame" v-if="mail.data" :srcdoc="mail.data.html" sandbox="" title="The email"></iframe>
        <div class="modal-actions" v-if="mail.data">
            <button type="button" class="btn btn-secondary" @click="closeEmail">Close</button>
            <button type="button" class="btn btn-primary" v-if="mail.data.resend" :disabled="mail.busy" @click="resendEmail">
                {{ mail.busy ? 'Sending…' : 'Send again' }}
            </button>
        </div>
    </div>
</div>
</teleport>
    </main>
<?php require __DIR__ . '/../components/page-data.php'; ?>
</div>

</body>
</html>
