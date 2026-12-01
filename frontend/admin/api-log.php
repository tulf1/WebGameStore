<?php
// API Log: every call between the store and outside services, with what was sent and what came back
// Name : NASSER TURKI WAHBU
require_once __DIR__ . '/../../backend/includes/admin_page.php';
require_once __DIR__ . '/../../backend/includes/api_log.php';

$days = (int) ($_GET['days'] ?? 7);
$days = in_array($days, [1, 7, 30], true) ? $days : 7;   // 24 hours, 7 days or 30 days

$pageTitle  = 'API Log';
$pageType   = 'admin';
$pageScript = 'api-log';
$activeNav  = 'api-log';

$pageData = [
    'self'      => '/GamingStore/frontend/admin/api-log.php',
    'actionUrl' => '/GamingStore/backend/admin/api_log_action.php',
    'service'   => mb_substr((string) ($_GET['service'] ?? ''), 0, 30),
    'q'         => mb_substr((string) ($_GET['q'] ?? ''), 0, 100),
    'tab'       => ($_GET['tab'] ?? '') === 'partner' ? 'partner' : 'calls',
] + api_log_page($pdo, $days);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../components/header.php'; ?>
</head>
<body class="admin-page al-page">

<div class="app">
    <?php require __DIR__ . '/../components/admin-sidebar.php'; ?>

    <main class="content" id="main" v-cloak>
        <header class="page-header">
            <div>
                <h1>API Log</h1>
                <p>Every call between the store and outside services: IGDB, Twitch, OpenCritic, Steam, the AI model and the partner store, and the gift codes sent to and received from the partner.</p>
            </div>
            <div class="page-header-actions">
                <span class="page-meta">Updated {{ updated }}</span>
                <button type="button" class="btn btn-secondary" :disabled="loading" @click="tab === 'partner' ? loadPartner() : load(days)">
                    <img src="<?= ICON_URL ?>refresh.svg" alt="">{{ loading ? 'Loading…' : 'Refresh' }}
                </button>
            </div>
        </header>

        <div :class="'notice is-' + notice.type" :role="notice.type === 'error' ? 'alert' : 'status'" tabindex="-1" ref="notice" v-if="notice">
            <span :class="'ap-icon ap-icon-' + (notice.type === 'error' ? 'error' : 'check')" aria-hidden="true"></span>
            <p>{{ notice.text }}</p>
        </div>

        <!-- the log user from .env: checked on every load, so the page says exactly what to fix -->
        <div class="notice is-error al-fix" role="status" v-if="!logUser.ok">
            <span class="ap-icon ap-icon-error" aria-hidden="true"></span>
            <div>
                <p><strong>Node can't save calls in MySQL.</strong> {{ logUser.why }}
                   <template v-if="fileCount">Meanwhile {{ fileCount }} call{{ fileCount === 1 ? ' is' : 's are' }} in node-server/api-log.jsonl, shown below as "file".</template></p>
                <p>If you made a separate log user, set it up in phpMyAdmin &gt; SQL (as root) with the LOG_DB_PASS from .env; otherwise the store's own database user is used for the log.</p>
            </div>
        </div>
        <div class="notice is-error al-fix" role="status" v-else-if="fileIsNewest">
            <span class="ap-icon ap-icon-error" aria-hidden="true"></span>
            <div>
                <p><strong>The log user works now, but Node is still writing to the file.</strong> Restart Node so it logs in again. Docker: run <code>docker compose up -d --build</code>. XAMPP: run <code>taskkill /F /IM node.exe</code> and open any admin page. Then press Refresh here.</p>
                <button type="button" class="btn btn-secondary btn-sm" :disabled="importing" @click="importFile">Move the {{ fileCount }} saved call{{ fileCount === 1 ? '' : 's' }} into the table</button>
            </div>
        </div>
        <div class="notice is-success al-fix" role="status" v-else-if="fileCount">
            <span class="ap-icon ap-icon-check" aria-hidden="true"></span>
            <div>
                <p><strong>The log user works and new calls go to MySQL.</strong> {{ fileCount }} older call{{ fileCount === 1 ? ' is' : 's are' }} still in node-server/api-log.jsonl from before the fix.</p>
                <button type="button" class="btn btn-secondary btn-sm" :disabled="importing" @click="importFile">{{ importing ? 'Moving…' : 'Move them into the table' }}</button>
            </div>
        </div>
        <div class="notice is-error al-fix" role="status" v-if="!hasBodies">
            <span class="ap-icon ap-icon-error" aria-hidden="true"></span>
            <div>
                <p><strong>The log can't save what was sent yet.</strong> Run this once in phpMyAdmin &gt; SQL, then restart Node:</p>
                <pre class="al-sql">ALTER TABLE gamestore_db.api_log ADD COLUMN request_body TEXT NULL AFTER ip, ADD COLUMN response_body TEXT NULL AFTER request_body;</pre>
            </div>
        </div>

        <div class="ai-tabs al-tabs" role="tablist" aria-label="API Log">
            <button type="button" role="tab" :class="['ai-tab', { 'is-active': tab === 'calls' }]" :aria-selected="tab === 'calls' ? 'true' : 'false'" @click="setTab('calls')">Calls</button>
            <button type="button" role="tab" :class="['ai-tab', { 'is-active': tab === 'partner' }]" :aria-selected="tab === 'partner' ? 'true' : 'false'" @click="setTab('partner')">Partner codes</button>
        </div>

        <template v-if="tab === 'calls'">
        <div class="stat-grid">
            <section class="card stat-card" aria-labelledby="statCalls">
                <h2 class="stat-label" id="statCalls">Calls</h2>
                <p class="stat-value">{{ rows.length.toLocaleString() }}</p>
                <p class="stat-sub">{{ periodLabel }}<template v-if="rows.length >= 500">, the newest 500</template></p>
            </section>
            <section class="card stat-card" aria-labelledby="statFailed">
                <h2 class="stat-label" id="statFailed">Failed</h2>
                <p :class="['stat-value', { 'al-bad': failed }]">{{ failed.toLocaleString() }}</p>
                <p class="stat-sub">{{ rows.length ? Math.round(failed * 100 / rows.length) + '% of the calls' : 'No calls yet' }}</p>
            </section>
            <section class="card stat-card" aria-labelledby="statTime">
                <h2 class="stat-label" id="statTime">Average time</h2>
                <p class="stat-value">{{ averageMs.toLocaleString() }}<span class="al-unit"> ms</span></p>
                <p class="stat-sub">Slowest {{ slowest.toLocaleString() }} ms</p>
            </section>
            <section class="card stat-card" aria-labelledby="statPartner">
                <h2 class="stat-label" id="statPartner">Partner calls in</h2>
                <p class="stat-value">{{ partnerIn.toLocaleString() }}</p>
                <p class="stat-sub">Gift codes and checks from the partner store</p>
            </section>
        </div>

        <div class="mc-filters al-filters">
            <div class="ap-input-wrap mp-search mc-search">
                <label for="logSearch" class="sr-only">Search the log by address, detail, error or status</label>
                <img class="ap-input-icon" src="<?= ICON_URL ?>search.svg" alt="">
                <input type="search" id="logSearch" class="ap-input ap-has-icon" v-model="q" maxlength="100" autocomplete="off"
                       placeholder="Search address, detail, error, status…">
            </div>
            <ul class="pill-row" aria-label="Period">
                <li v-for="p in periods" :key="p.days">
                    <button type="button" :class="['pill', { 'is-active': days === p.days }]" :aria-pressed="days === p.days ? 'true' : 'false'"
                            :disabled="loading" @click="load(p.days)">{{ p.label }}</button>
                </li>
            </ul>
            <ul class="pill-row" aria-label="Result">
                <li v-for="r in resultOptions" :key="r.key">
                    <button type="button" :class="['pill', { 'is-active': result === r.key }]" :aria-pressed="result === r.key ? 'true' : 'false'"
                            @click="result = r.key">{{ r.label }} <span class="pill-count">({{ r.count }})</span></button>
                </li>
            </ul>
            <ul class="pill-row" aria-label="Direction">
                <li v-for="d in directionOptions" :key="d.key">
                    <button type="button" :class="['pill', { 'is-active': direction === d.key }]" :aria-pressed="direction === d.key ? 'true' : 'false'"
                            @click="direction = d.key">{{ d.label }} <span class="pill-count">({{ d.count }})</span></button>
                </li>
            </ul>
            <ul class="pill-row" aria-label="Service">
                <li v-for="s in serviceOptions" :key="s.key">
                    <button type="button" :class="['pill', { 'is-active': service === s.key }]" :aria-pressed="service === s.key ? 'true' : 'false'"
                            @click="service = s.key">{{ s.label }} <span class="pill-count">({{ s.count }})</span></button>
                </li>
            </ul>
        </div>

        <section class="card table-card" aria-labelledby="logHeading">
            <h2 id="logHeading" class="sr-only">Calls</h2>
            <div class="empty-state" v-if="!shown.length">
                <h3>{{ rows.length ? 'No calls match' : 'No calls in this period' }}</h3>
                <p>{{ rows.length ? 'Try another search or filter.' : 'Calls show up here when the store talks to IGDB, OpenCritic, Steam or the partner store.' }}</p>
            </div>
            <div class="table-scroll" v-else>
                <table class="data-table al-table">
                    <thead>
                        <tr>
                            <th scope="col">Time</th>
                            <th scope="col">Service</th>
                            <th scope="col">Call</th>
                            <th scope="col">Result</th>
                            <th scope="col" class="num">Took</th>
                            <th scope="col"><span class="sr-only">Details</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in shown" :key="r.id" :class="{ 'al-failed': !r.ok }">
                            <td class="dim mc-nowrap">{{ r.date }}<span class="mc-sub" v-if="r.source === 'file'">file</span></td>
                            <td class="mc-nowrap">
                                <span class="strong">{{ r.service }}</span>
                                <span :class="['al-dir', 'is-' + r.direction]">{{ r.direction === 'in' ? 'Received' : 'Sent by us' }}</span>
                            </td>
                            <td class="al-call">
                                <code class="al-endpoint"><span class="al-method">{{ r.method }}</span> {{ r.endpoint }}</code>
                                <span class="mc-sub" v-if="r.detail">{{ r.detail }}</span>
                                <span class="mc-sub al-err" v-if="r.error">{{ r.error }}</span>
                            </td>
                            <td class="mc-nowrap">
                                <span :class="['status-badge', r.ok ? 'is-active' : 'is-cancelled']">{{ r.status === null ? 'No answer' : r.status }}</span>
                            </td>
                            <td class="num dim mc-nowrap">{{ r.ms.toLocaleString() }} ms</td>
                            <td>
                                <button type="button" class="btn btn-secondary btn-sm" @click="openRow(r, $event.currentTarget)">
                                    View<span class="sr-only"> {{ r.method }} {{ r.endpoint }} at {{ r.date }}</span>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="table-foot al-foot" v-if="rows.length">
                <span>{{ shown.length }} call{{ shown.length === 1 ? '' : 's' }}, newest first.</span>
                <button type="button" class="btn btn-secondary btn-sm" :disabled="clearing" @click="clearOld">Delete calls older than 30 days</button>
            </div>
        </section>
        </template>

        <!-- partner codes: ours sent to the partner store (with send again) and theirs received -->
        <template v-else>
        <p class="mc-loading" v-if="!partner">Loading…</p>
        <template v-else>
        <section class="card al-partner-setup" aria-label="Partner settings">
            <dl class="al-facts">
                <div><dt>Partner</dt><dd>{{ partner.partner.name }}</dd></div>
                <div><dt>Partner API</dt><dd :class="partner.partner.apiOn ? 'al-good' : 'al-bad'">{{ partner.partner.apiOn ? 'On' : 'Off (PARTNER_API=off)' }}</dd></div>
                <div><dt>Node</dt><dd :class="partner.partner.running ? 'al-good' : 'al-bad'">{{ partner.partner.running ? 'Running on port ' + partner.partner.port : 'Not running' }}</dd></div>
                <div><dt>Our codes go to</dt><dd :class="{ 'al-bad': !partner.partner.sendTo }">{{ partner.partner.sendTo || 'Nowhere: PARTNER_SEND_URL is empty' }}</dd></div>
                <div><dt>Key for sending</dt><dd :class="partner.partner.keySet ? 'al-good' : 'al-bad'">{{ partner.partner.keySet ? 'Set' : 'Missing' }}</dd></div>
                <div><dt>Gift codes</dt><dd>{{ partner.partner.giftsOn ? 'On' : 'Off (PARTNER_GIFTS=off)' }}</dd></div>
            </dl>
        </section>

        <div class="stat-grid">
            <section class="card stat-card" aria-labelledby="statPSent">
                <h2 class="stat-label" id="statPSent">Sent to the partner</h2>
                <p class="stat-value">{{ partnerCount('sent') }}</p>
                <p class="stat-sub">{{ periodLabel }}</p>
            </section>
            <section class="card stat-card" aria-labelledby="statPWait">
                <h2 class="stat-label" id="statPWait">Not sent yet</h2>
                <p :class="['stat-value', { 'al-bad': partnerWaiting }]">{{ partnerWaiting }}</p>
                <p class="stat-sub">Tried again on their own, or press Send again</p>
            </section>
            <section class="card stat-card" aria-labelledby="statPGot">
                <h2 class="stat-label" id="statPGot">Received from the partner</h2>
                <p class="stat-value">{{ partner.received.length }}</p>
                <p class="stat-sub">{{ periodLabel }}</p>
            </section>
            <section class="card stat-card" aria-labelledby="statPUsed">
                <h2 class="stat-label" id="statPUsed">Used in our store</h2>
                <p class="stat-value">{{ partner.received.filter((c) => c.usedAt).length }}</p>
                <p class="stat-sub">Of the codes received</p>
            </section>
        </div>

        <section class="card table-card" aria-labelledby="pSentHeading">
            <h2 id="pSentHeading" class="al-table-title">Our gift codes sent to {{ partner.partner.name }}</h2>
            <div class="empty-state" v-if="!partner.sent.length">
                <h3>No gift codes in this period</h3>
                <p>Every order makes one gift code, and the partner API sends it to the partner store.</p>
            </div>
            <div class="table-scroll" v-else>
                <table class="data-table al-table">
                    <thead>
                        <tr>
                            <th scope="col">Code</th>
                            <th scope="col">Order</th>
                            <th scope="col">Sent to the partner</th>
                            <th scope="col">Customer email</th>
                            <th scope="col"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="g in partner.sent" :key="g.id" :class="{ 'al-failed': g.status === 'failed' }">
                            <td><code>{{ g.code }}</code><span class="mc-sub">{{ g.percent }}% off · until {{ g.expires }}</span></td>
                            <td>{{ g.order }}<span class="mc-sub">{{ g.customer }} · {{ g.created }}</span></td>
                            <td>
                                <span :class="['status-badge', statusClass(g)]">{{ statusLabel(g) }}</span>
                                <span class="mc-sub">
                                    {{ g.tries }} tr{{ g.tries === 1 ? 'y' : 'ies' }}<template v-if="g.answer !== null"> · partner answered {{ g.answer }}</template>
                                    <template v-if="g.sentAt"> · {{ g.sentAt }}</template><template v-else-if="g.lastTry"> · last try {{ g.lastTry }}</template>
                                </span>
                                <span class="mc-sub al-err" v-if="g.error && g.status !== 'sent'">{{ g.error }}</span>
                            </td>
                            <td class="dim">{{ g.emailedAt ? 'Sent ' + g.emailedAt : (g.status === 'sent' ? 'Not sent yet' : 'After the partner has it') }}</td>
                            <td class="mc-nowrap"><div class="al-actions">
                                <button type="button" class="btn btn-secondary btn-sm" v-if="!g.expired" :disabled="g.busy" @click="partnerAction(g, 'partner_resend')">
                                    {{ g.busy === 'partner_resend' ? 'Sending…' : 'Send again' }}<span class="sr-only"> {{ g.code }}</span></button>
                                <button type="button" class="btn btn-secondary btn-sm" v-if="g.status === 'sent' && !g.expired" :disabled="g.busy" @click="partnerAction(g, 'partner_email')">
                                    {{ g.busy === 'partner_email' ? 'Emailing…' : 'Email again' }}<span class="sr-only"> {{ g.code }} to the customer</span></button>
                            </div></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card table-card" aria-labelledby="pGotHeading">
            <h2 id="pGotHeading" class="al-table-title">Codes received from {{ partner.partner.name }}</h2>
            <div class="empty-state" v-if="!partner.received.length">
                <h3>No codes received in this period</h3>
                <p>The partner store sends a code to /api/coupons when one of its customers earns a discount here.</p>
            </div>
            <div class="table-scroll" v-else>
                <table class="data-table al-table">
                    <thead>
                        <tr>
                            <th scope="col">Code</th>
                            <th scope="col">For</th>
                            <th scope="col">Received</th>
                            <th scope="col">Customer email</th>
                            <th scope="col">Used</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in partner.received" :key="c.code">
                            <td class="mc-nowrap"><code>{{ c.code }}</code><span class="mc-sub">{{ c.percent }}% off · {{ c.expired ? 'expired' : 'until' }} {{ c.expires }}</span></td>
                            <td>{{ c.customer || 'No name' }}<span class="mc-sub">{{ c.email }}</span><span class="mc-sub" v-if="c.items">Bought: {{ c.items }}</span></td>
                            <td class="mc-nowrap dim">{{ c.received }}<span class="mc-sub" v-if="c.times > 1">sent {{ c.times }} times by the partner</span></td>
                            <td class="mc-nowrap dim">{{ c.emailedAt ? 'Sent ' + c.emailedAt : (c.email ? 'Not sent' : 'No email') }}</td>
                            <td class="mc-nowrap"><span :class="['status-badge', c.usedAt ? 'is-active' : 'is-processing']">{{ c.usedAt ? 'Used on ' + c.usedOrder : 'Not used' }}</span>
                                <span class="mc-sub" v-if="c.usedAt">{{ c.usedAt }}</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
        <p class="ap-hint">Every call to and from the partner, with what was sent and what came back, is in the Calls tab under "partner".</p>
        </template>
        </template>

<teleport to="body">
<!-- one call: everything saved about it -->
<div class="modal-backdrop" v-if="call" @click.self="closeRow">
    <div class="modal al-modal" role="dialog" aria-modal="true" aria-labelledby="callTitle" ref="callDialog" @keydown="trapTab($event, 'callDialog')">
        <div class="mp-edit-head">
            <div>
                <h2 class="modal-title al-modal-title" id="callTitle" tabindex="-1" ref="callTitle">{{ call.base.method }} {{ call.base.endpoint }}</h2>
                <p class="ap-hint mp-edit-meta">
                    {{ call.base.service }} · {{ call.base.direction === 'in' ? 'received' : 'sent by us' }} · {{ call.base.date }} · {{ call.base.ms.toLocaleString() }} ms
                    <span :class="['status-badge', call.base.ok ? 'is-active' : 'is-cancelled']">{{ call.base.status === null ? 'No answer' : 'HTTP ' + call.base.status }}</span>
                </p>
            </div>
            <button type="button" class="mp-edit-close" aria-label="Close" @click="closeRow">
                <span class="ap-icon ap-icon-close" aria-hidden="true"></span>
            </button>
        </div>
        <p class="mc-loading" v-if="call.loading">Loading…</p>
        <div class="notice is-error" role="alert" v-if="call.loadError"><span class="ap-icon ap-icon-error" aria-hidden="true"></span><p>{{ call.loadError }}</p></div>
        <template v-if="call.data">
            <div class="notice is-error" role="alert" v-if="call.data.error"><span class="ap-icon ap-icon-error" aria-hidden="true"></span><p>Error: {{ call.data.error }}</p></div>
            <dl class="al-facts">
                <div v-if="call.data.detail"><dt>Detail</dt><dd>{{ call.data.detail }}</dd></div>
                <div v-if="call.data.ip"><dt>From</dt><dd>{{ call.data.ip }}</dd></div>
                <div><dt>Saved in</dt><dd>{{ call.data.source === 'file' ? 'node-server/api-log.jsonl' : 'the api_log table' }}</dd></div>
            </dl>
            <h3 class="al-body-title">Sent</h3>
            <pre class="al-body" v-if="call.data.sent">{{ call.data.sent }}</pre>
            <p class="ap-hint" v-else>{{ hasBodies || call.data.source === 'file' ? 'Nothing was sent with this call (only the address).' : 'Not saved: run the ALTER TABLE at the top of the page.' }}</p>
            <h3 class="al-body-title">Answer</h3>
            <pre class="al-body" v-if="call.data.got">{{ call.data.got }}</pre>
            <p class="ap-hint" v-else>{{ call.data.status === null ? 'No answer came back.' : 'The answer was empty or not saved.' }}</p>
            <p class="ap-hint al-mask">Keys, passwords, tokens and emails are masked before they are saved, and long bodies are cut to 4 KB.</p>
        </template>
        <div class="modal-actions">
            <button type="button" class="btn btn-secondary" @click="closeRow">Close</button>
        </div>
    </div>
</div>
</teleport>
    </main>
<?php require __DIR__ . '/../components/page-data.php'; ?>
</div>

</body>
</html>
