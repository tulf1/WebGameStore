<?php
// Author: Faisal Abdulaziz Alhajri 

// check admin login
require_once __DIR__ . '/../../backend/includes/admin_page.php';

$self      = '/GamingStore/frontend/admin/dashboard.php';
$ordersUrl = '/GamingStore/frontend/admin/manage-orders.php';

$clock = store_clock($pdo);
$today = strtotime($clock['today']);

function short_money(float $v): string
{
    if ($v >= 1000000) return number_format($v / 1000000, 1) . 'M';
    if ($v >= 1000)    return number_format($v / 1000, 1) . 'K';
    return number_format($v, 2);
}

$splitSql = "SELECT CASE WHEN o.order_date >= ? THEN 'now' ELSE 'last' END AS part,
                    CASE WHEN p.condition_type = 'Pre-Owned' THEN 'used' ELSE 'new' END AS grp,
                    COALESCE(SUM(oi.quantity * oi.price_at_purchase), 0) AS sales,
                    COUNT(DISTINCT o.order_id) AS orders
             FROM order_items oi
             JOIN orders o   ON o.order_id = oi.order_id
             JOIN products p ON p.product_id = oi.product_id
             WHERE o.status <> 'Cancelled' AND o.order_date >= ? AND o.order_date < ?
             GROUP BY part, grp";
$stmt = $pdo->prepare($splitSql);

// this month and last month in one query
$noSales = ['new' => ['sales' => 0.0, 'orders' => 0], 'used' => ['sales' => 0.0, 'orders' => 0]];
$split   = ['now' => $noSales, 'last' => $noSales];
$stmt->execute([$clock['month_start'], $clock['last_month_start'], $clock['month_end']]);
foreach ($stmt as $r) {
    $split[$r['part']][$r['grp']] = ['sales' => (float) $r['sales'], 'orders' => (int) $r['orders']];
}
// sales cards
$splitNow  = $split['now'];
$splitLast = $split['last'];

$cards = [
    ['key' => 'new',  'title' => 'New Games Sales'],
    ['key' => 'used', 'title' => 'Pre-Owned Sales'],
];

$stmt = $pdo->prepare("SELECT COALESCE(SUM(total), 0) FROM orders
                       WHERE status <> 'Cancelled' AND order_date >= ? AND order_date < ?");
$stmt->execute([$clock['month_start'], $clock['month_end']]);
$revenueMonth = (float) $stmt->fetchColumn();

$rangeLabel    = date('M 1', $today) . ' – ' . date('j, Y', $today);
$lastMonthName = date('F', strtotime($clock['last_month_start']));

$year  = (int) date('Y', $today);
$curQ  = (int) ceil((int) date('n', $today) / 3);
// pipeline period
$PIPES = [];
for ($q = 1; $q <= 4; $q++) {
    $PIPES['q' . $q] = 'Quarter ' . $q;
}
$pipe = array_key_exists($_GET['pipe'] ?? '', $PIPES) ? (string) $_GET['pipe'] : 'q' . $curQ;

$q      = (int) substr($pipe, 1);
$pStart = mktime(0, 0, 0, ($q - 1) * 3 + 1, 1, $year);
$pEnd   = mktime(0, 0, 0, $q * 3 + 1, 0, $year);
$pDays  = (int) round(($pEnd - $pStart) / 86400) + 1;
$nWeeks = (int) ceil($pDays / 7);
$pipeLabel = $PIPES[$pipe];
$pipeFrom  = date('Y-m-d', $pStart);
$pipeTo    = date('Y-m-d', strtotime('+1 day', $pEnd));

// export: the popup sends the choices to backend/admin/export_report.php, which makes the excel file
require_once __DIR__ . '/../../backend/includes/export_report.php';

$stmt = $pdo->prepare(
    "SELECT FLOOR(DATEDIFF(DATE(order_date), :start) / 7) AS wk,
            SUM(status <> 'Cancelled')                          AS orders,
            COALESCE(SUM(CASE WHEN status <> 'Cancelled' THEN total END), 0) AS sales,
            SUM(status = 'Processing') AS processing,
            SUM(status = 'Shipped')    AS shipped,
            SUM(status = 'Delivered')  AS delivered,
            SUM(status = 'Cancelled')  AS cancelled
     FROM orders
     WHERE order_date >= :start2 AND order_date < :end + INTERVAL 1 DAY
     GROUP BY wk"
);
$stmt->execute([
    ':start'  => date('Y-m-d', $pStart),
    ':start2' => date('Y-m-d', $pStart),
    ':end'    => date('Y-m-d', $pEnd),
]);
$byWeek = [];
foreach ($stmt as $row) {
    $byWeek[(int) $row['wk']] = $row;
}

$weeks = [];
for ($i = 0; $i < $nWeeks; $i++) {
    $ws  = strtotime('+' . ($i * 7) . ' days', $pStart);
    $we  = min(strtotime('+6 days', $ws), $pEnd);
    $row = $byWeek[$i] ?? [];
    $weeks[] = [
        'label'      => 'W' . ($i + 1),
        'range'      => date('M j', $ws) . ' – ' . date('M j', $we),
        'future'     => $ws > $today,
        'orders'     => (int) ($row['orders'] ?? 0),
        'sales'      => (float) ($row['sales'] ?? 0),
        'processing' => (int) ($row['processing'] ?? 0),
        'shipped'    => (int) ($row['shipped'] ?? 0),
        'delivered'  => (int) ($row['delivered'] ?? 0),
        'cancelled'  => (int) ($row['cancelled'] ?? 0),
    ];
}
$orderCol   = array_column($weeks, 'orders');
$salesCol   = array_column($weeks, 'sales');
$pipeOrders = array_sum($orderCol);
$pipeSales  = array_sum($salesCol);
$bestOrders = (int) array_search(max($orderCol), $orderCol, true);
$bestSales  = (int) array_search(max($salesCol), $salesCol, true);
$pipeRange  = date('M j', $pStart) . ' – ' . date('M j, Y', $pEnd);

// tooltip text
function week_tip(array $w): string
{
    if ($w['future']) {
        return $w['label'] . ' · ' . $w['range'] . "\nThis week hasn’t happened yet.";
    }
    $lines = [$w['label'] . ' · ' . $w['range'],
              'Orders: ' . $w['orders'],
              'Sales: ' . format_price($w['sales'])];
    $status = [];
    foreach (['processing' => 'Processing', 'shipped' => 'Shipped', 'delivered' => 'Delivered'] as $k => $label) {
        if ($w[$k] > 0) {
            $status[] = $label . ' ' . $w[$k];
        }
    }
    $lines[] = $status ? implode(' · ', $status) : 'No active orders';
    if ($w['cancelled'] > 0) {
        $lines[] = 'Cancelled ' . $w['cancelled'] . ' (not counted)';
    }
    return implode("\n", $lines);
}

// one bar per week for vue
function pipeline_bars(array $weeks, string $key, int $best, bool $money): array
{
    $max  = max(array_column($weeks, $key)) ?: 1;
    $bars = [];
    foreach ($weeks as $i => $w) {
        $value  = $w[$key];
        $height = $value > 0 ? max(4, round($value / $max * 100)) : 0;
        $text   = $money ? format_price($value) : $value . ' order' . ($value == 1 ? '' : 's');
        $cls    = 'db-bar' . ($i === $best && $value > 0 ? ' is-best' : '') . ($value == 0 ? ' is-zero' : '')
                . ($w['future'] ? ' is-future' : '');
        $bars[] = [
            'height' => $height,
            'cls'    => $cls,
            'tip'    => week_tip($w),
            'label'  => $w['label'],
            'srText' => 'Week ' . $w['range'] . ': ' . $text,
        ];
    }
    return $bars;
}

// line chart
$CHARTS = ['week' => 'Week', 'month' => 'Month', '3m' => '3M'];
$chart  = array_key_exists($_GET['chart'] ?? '', $CHARTS) ? (string) $_GET['chart'] : 'month';

$buckets = [];
if ($chart === 'week') {
    for ($i = 6; $i >= 0; $i--) {
        $d = strtotime("-{$i} days", $today);
        $buckets[date('Y-m-d', $d)] = date('D', $d);
    }
    $from = date('Y-m-d', strtotime('-6 days', $today));
} elseif ($chart === '3m') {
    for ($i = 12; $i >= 0; $i--) {
        $buckets[$i] = date('M j', strtotime('-' . ($i * 7 + 6) . ' days', $today));
    }
    $from = date('Y-m-d', strtotime('-90 days', $today));
} else {
    for ($m = 1; $m <= (int) date('n', $today); $m++) {
        $buckets[$m] = date('M', mktime(0, 0, 0, $m, 1, (int) date('Y', $today)));
    }
    $from = date('Y-01-01', $today);
}

$stmt = $pdo->prepare(
    "SELECT o.order_id, o.status, o.order_date, p.condition_type, oi.quantity * oi.price_at_purchase AS line
     FROM order_items oi
     JOIN orders o   ON o.order_id = oi.order_id
     JOIN products p ON p.product_id = oi.product_id
     WHERE o.status <> 'Cancelled' AND o.order_date >= ? AND o.order_date < ? + INTERVAL 1 DAY"
);
$stmt->execute([$from, $clock['today']]);

$lineNew  = array_fill_keys(array_keys($buckets), 0.0);
$lineUsed = $lineNew;
$lineOrders = array_fill_keys(array_keys($buckets), []);
foreach ($stmt as $r) {
    $t = strtotime($r['order_date']);
    if ($chart === 'week') {
        $k = date('Y-m-d', $t);
    } elseif ($chart === '3m') {
        $k = intdiv((int) round(($today - strtotime(date('Y-m-d', $t))) / 86400), 7);
    } else {
        $k = (int) date('n', $t);
    }
    if (!array_key_exists($k, $lineNew)) {
        continue;
    }
    $lineOrders[$k][(int) $r['order_id']] = $r['status'];
    if ($r['condition_type'] === 'Pre-Owned') {
        $lineUsed[$k] += (float) $r['line'];
    } else {
        $lineNew[$k] += (float) $r['line'];
    }
}
$lineMax   = max(1, max($lineNew), max($lineUsed));
$lineTotal = array_sum($lineNew) + array_sum($lineUsed);

function line_points(array $values, float $max): string
{
    $n   = count($values);
    $pts = [];
    $i   = 0;
    foreach ($values as $v) {
        $x = $n > 1 ? $i / ($n - 1) * 1000 : 500;
        $y = 230 - ($v / $max) * 220;
        $pts[] = round($x, 1) . ',' . round($y, 1);
        $i++;
    }
    return implode(' ', $pts);
}
function point_tip(string $label, float $new, float $used, array $orders): string
{
    $lines = [$label, 'New games: ' . format_price($new), 'Pre-Owned: ' . format_price($used),
              'Orders: ' . count($orders)];
    $counts = array_count_values($orders);
    $status = [];
    foreach (['Processing', 'Shipped', 'Delivered'] as $st) {
        if (!empty($counts[$st])) {
            $status[] = $st . ' ' . $counts[$st];
        }
    }
    if ($status) {
        $lines[] = implode(' · ', $status);
    }
    return implode("\n", $lines);
}

$chartNote = ['week' => 'Last 7 days', 'month' => 'January – ' . date('F Y', $today), '3m' => 'Last 13 weeks'][$chart];

// last orders
$recent = recent_orders($pdo);   // the page asks again every 20 seconds, so a new order shows by itself

// sales by platform with its own period: this month, this quarter, this year or all time (cancelled orders don't count)
$qStart = mktime(0, 0, 0, intdiv((int) date('n', $today) - 1, 3) * 3 + 1, 1, (int) date('Y', $today));
$platformPeriods = [
    'month'   => ['label' => 'Month',    'note' => date('F Y', $today),
                  'from' => $clock['month_start'], 'to' => $clock['month_end']],
    'quarter' => ['label' => 'Quarter',  'note' => 'Q' . (intdiv((int) date('n', $today) - 1, 3) + 1) . ' ' . date('Y', $today),
                  'from' => date('Y-m-d', $qStart), 'to' => date('Y-m-d', strtotime('+3 months', $qStart))],
    'year'    => ['label' => 'Year',     'note' => date('Y', $today),
                  'from' => date('Y', $today) . '-01-01', 'to' => (date('Y', $today) + 1) . '-01-01'],
    'all'     => ['label' => 'All time', 'note' => 'Since the store opened',
                  'from' => '1970-01-01', 'to' => '2100-01-01'],
];
// every period in one query: each platform's copies and sales in each period
$cols = [];
$args = [];
foreach ($platformPeriods as $key => $period) {
    $cols[] = "SUM(CASE WHEN o.order_date >= ? AND o.order_date < ? THEN oi.quantity ELSE 0 END) AS units_$key, "
            . "SUM(CASE WHEN o.order_date >= ? AND o.order_date < ? THEN oi.quantity * oi.price_at_purchase ELSE 0 END) AS sales_$key";
    array_push($args, $period['from'], $period['to'], $period['from'], $period['to']);
}
$stmt = $pdo->prepare('SELECT p.platform, ' . implode(', ', $cols) . "
     FROM order_items oi
     JOIN orders o   ON o.order_id = oi.order_id
     JOIN products p ON p.product_id = oi.product_id
     WHERE o.status <> 'Cancelled'
     GROUP BY p.platform");
$stmt->execute($args);
$byPlatform = $stmt->fetchAll();
foreach ($platformPeriods as $key => $period) {
    // the platforms sold in this period, best first (sales, then copies)
    $rows  = array_values(array_filter(array_map(fn($r) => ['platform' => $r['platform'], 'units' => $r['units_' . $key], 'sales' => $r['sales_' . $key]],
                                                 $byPlatform), fn($r) => (int) $r['units'] > 0));
    usort($rows, fn($a, $b) => [(float) $b['sales'], (int) $b['units']] <=> [(float) $a['sales'], (int) $a['units']]);
    $top   = $rows ? (float) $rows[0]['sales'] : 0;
    $total = array_sum(array_map(fn($r) => (float) $r['sales'], $rows));
    $platformPeriods[$key]['total'] = round($total, 2);
    $platformPeriods[$key]['rows']  = array_map(fn($r) => [
        'name'  => $r['platform'],
        'units' => (int) $r['units'],
        'sales' => round((float) $r['sales'], 2),
        'width' => $top > 0 ? max(2, round((float) $r['sales'] / $top * 100)) : 0,   // bar length, the best one is full
        'share' => $total > 0 ? round((float) $r['sales'] / $total * 100) : 0,
    ], $rows);
    unset($platformPeriods[$key]['from'], $platformPeriods[$key]['to']);
}

function dash_url(array $set): string
{
    global $self, $chart, $pipe, $curQ;
    $p = array_merge(['chart' => $chart, 'pipe' => $pipe], $set);
    if ($p['chart'] === 'month') unset($p['chart']);
    if ($p['pipe'] === 'q' . $curQ) unset($p['pipe']);
    return $self . ($p ? '?' . http_build_query($p) : '');
}

// the orders of each quarter of this year in one query (the year is the four together)
$stmt = $pdo->prepare('SELECT QUARTER(order_date) AS q, COUNT(*) AS n FROM orders WHERE order_date >= ? AND order_date < ? GROUP BY q');
$stmt->execute([$year . '-01-01', ($year + 1) . '-01-01']);
$perQuarter = array_map('intval', array_column($stmt->fetchAll(), 'n', 'q'));

// export popup: the periods with their order count, so it can say when a period is empty
$exportPeriods = [];
foreach (array_merge(array_keys($PIPES), ['year']) as $key) {
    [$exFrom, $exTo, $exLabel] = export_period($key, $year);
    $count = $key === 'year' ? array_sum($perQuarter) : ($perQuarter[(int) substr($key, 1)] ?? 0);
    $exportPeriods[] = ['key' => $key, 'label' => $exLabel, 'range' => export_range_text($exFrom, $exTo), 'count' => $count];
}

$pageTitle  = 'Dashboard';
$pageType   = 'admin';
$pageScript = 'dashboard';
$activeNav  = 'dashboard';

// sales cards this month vs last month
$cardData = [];
foreach ($cards as $c) {
    $now  = $splitNow[$c['key']];
    $last = $splitLast[$c['key']];
    $cardData[] = [
        'key'       => $c['key'],
        'title'     => $c['title'],
        // no % until this month has a sale, a 0 month would always show −100%
        'pct'       => $now['sales'] > 0 ? pct_change($now['sales'], $last['sales']) : null,
        'diff'      => $now['sales'] - $last['sales'],
        'sales'     => $now['sales'],
        'orders'    => $now['orders'],
        'lastSales' => $last['sales'],
    ];
}

// hover points of the revenue chart
$hits = [];
$n = count($buckets);
$i = 0;
foreach ($buckets as $k => $label) {
    $x  = $n > 1 ? $i / ($n - 1) * 100 : 50;
    $yN = (230 - $lineNew[$k] / $lineMax * 220) / 240 * 100;
    $yU = (230 - $lineUsed[$k] / $lineMax * 220) / 240 * 100;
    $w  = 100 / max(1, $n - 1);
    $hl = max(0, $x - $w / 2);
    $hr = min(100, $x + $w / 2);
    $hx = ($x - $hl) / ($hr - $hl) * 100;
    $hits[] = [
        'left'  => round($hl, 3),
        'width' => round($hr - $hl, 3),
        'x'     => round($hx, 3),
        'yN'    => round($yN, 2),
        'yU'    => round($yU, 2),
        'tip'   => point_tip($label, $lineNew[$k], $lineUsed[$k], $lineOrders[$k]),
        'label' => $label,
    ];
    $i++;
}

$pageData = [
    'cards'         => $cardData,
    'lastMonthName' => $lastMonthName,
    'revenueMonth'  => $revenueMonth,
    'revenueLabel'  => date('M Y', $today),
    'pipe'          => [
        'key'         => $pipe,
        'label'       => $pipeLabel,
        'range'       => $pipeRange,
        'options'     => $PIPES,
        'chart'       => $chart,
        'started'     => $pStart <= $today,
        'orders'      => $pipeOrders,
        'sales'       => short_money($pipeSales),
        'weeksOrders' => pipeline_bars($weeks, 'orders', $bestOrders, false),
        'weeksSales'  => pipeline_bars($weeks, 'sales', $bestSales, true),
    ],
    'line'          => [
        'total'      => $lineTotal,
        'chart'      => $chart,
        'charts'     => array_map(fn($k, $label) => ['key' => $k, 'label' => $label, 'href' => dash_url(['chart' => $k]) . '#revHeading'],
                                  array_keys($CHARTS), $CHARTS),
        'note'       => $chartNote,
        'pointsNew'  => line_points($lineNew, $lineMax),
        'pointsUsed' => line_points($lineUsed, $lineMax),
        'hits'       => $hits,
        'labels'     => array_values($buckets),
        'table'      => array_map(fn($k, $label) => ['label' => $label, 'new' => format_price($lineNew[$k]), 'used' => format_price($lineUsed[$k])],
                                  array_keys($buckets), $buckets),
    ],
    'recent'        => $recent,
    'recentUrl'     => '/GamingStore/backend/admin/recent_orders.php',
    'platformPeriods' => $platformPeriods,
    'export'        => [
        'url'     => '/GamingStore/backend/admin/export_report.php',
        'period'  => $pipe,
        'periods' => $exportPeriods,
        'sets'    => array_map(fn($k, $s) => ['key' => $k, 'title' => $s[0], 'note' => $s[1]],
                               array_keys(EXPORT_SETS), EXPORT_SETS),
    ],
    'refreshUrl'    => dash_url([]),
    'self'          => $self,
    'ordersUrl'     => $ordersUrl,
    'rangeLabel'    => $rangeLabel,
    'refreshTitle'  => 'Refresh (updated ' . date('g:i A', strtotime($clock['now_at'])) . ')',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../components/header.php'; ?>
</head>
<body class="admin-page db-page">

<div class="app">
    <?php require __DIR__ . '/../components/admin-sidebar.php'; ?>

    <main class="content" id="main" v-cloak>
        <header class="page-header">
            <div>
                <h1>Dashboard Overview</h1>
                <p>A summary of sales, orders, and store performance.</p>
            </div>
            <div class="page-header-actions">
                <span class="page-meta">{{ d.rangeLabel }}</span>
                <button type="button" class="btn db-export" id="exportBtn" aria-haspopup="dialog" :aria-expanded="ex.open ? 'true' : 'false'"
                        @click="openExport">
                    <img src="<?= ICON_URL ?>export.svg" alt="">Export<span class="sr-only"> data as a CSV file</span>{{ ' ' }}
                </button>
                <a class="btn btn-icon" :href="d.refreshUrl"
                   aria-label="Refresh the dashboard" :title="d.refreshTitle">
                    <img src="<?= ICON_URL ?>refresh.svg" alt="">
                </a>
            </div>
        </header>

        <div class="db-cards">
            <section class="card stat-card db-card" :aria-labelledby="'card-' + c.key" v-for="c in d.cards" :key="c.key">
                    <h2 class="stat-label" :id="'card-' + c.key">{{ c.title }}</h2>
                    <span :class="['stat-chip', { 'is-down': c.diff < 0 }]" v-if="c.pct !== null">{{ c.pct }}<span class="sr-only"> compared with {{ d.lastMonthName }}</span></span>
                    <p class="stat-value" v-html="priceHtml(c.sales)"></p>
                    <p class="stat-sub" v-if="c.orders === 0">No sales yet this month.</p>
                    <p :class="['stat-sub', c.diff >= 0 ? 'is-up' : 'is-down']" v-else-if="c.lastSales > 0">
                            {{ c.diff >= 0 ? '+' : '−' }}<span v-html="priceHtml(Math.abs(c.diff))"></span> from last month
                        </p>
                    <p class="stat-sub" v-else>No sales in {{ d.lastMonthName }} to compare with.</p>
                    <p class="stat-note">Based on {{ c.orders }} order{{ c.orders === 1 ? '' : 's' }}</p>
                </section>
        </div>

        <section class="card db-panel" aria-labelledby="pipeHeading">
            <div class="db-panel-head">
                <h2 class="section-title db-title" id="pipeHeading">
                    <img src="<?= ICON_URL ?>chart.svg" alt="">Sales Pipeline
                </h2>
                <form class="db-head-right" id="pipeForm" method="get" :action="d.self">
                    <span class="page-meta">{{ d.pipe.range }}</span>
                    <input type="hidden" name="chart" :value="d.pipe.chart" v-if="d.pipe.chart !== 'month'">
                    <label for="pipePeriod" class="sr-only">Sales Pipeline period</label>
                    <select id="pipePeriod" name="pipe" class="ap-input db-pipe-select">
                        <option v-for="(label, k) in d.pipe.options" :key="k" :value="k" :selected="d.pipe.key === k">{{ label }}</option>
                    </select>
                    <button type="submit" class="btn btn-secondary btn-sm no-js-only">Show</button>
                </form>
            </div>

            <div class="empty-state" v-if="d.pipe.orders === 0">
                    <template v-if="!d.pipe.started">
                        <h3>{{ d.pipe.label }} hasn’t started yet</h3>
                        <p>{{ d.pipe.range }} sales will show here once it starts.</p>
                    </template>
                    <template v-else>
                    <h3>No sales in {{ d.pipe.label }}</h3>
                    <p>Weekly orders and sales will be charted here once customers start buying.</p>
                    </template>
                </div>
            <div class="db-pipe" v-else>
                    <figure class="db-chart">
                        <p class="db-chart-total">{{ d.pipe.orders.toLocaleString('en-US') }}</p>
                        <figcaption class="db-chart-label">Total orders <span class="sr-only">per week, {{ d.pipe.range }}</span></figcaption>
                        <ol class="db-bars" :style="{ '--cols': d.pipe.weeksOrders.length }"><li class="db-bar-col" tabindex="0" :data-tip="b.tip" v-for="(b, i) in d.pipe.weeksOrders" :key="i"><span :class="b.cls" :style="{ height: b.height + '%' }"></span><span class="db-bar-label" aria-hidden="true">{{ b.label }}</span><span class="sr-only">{{ b.srText }}</span></li></ol>
                    </figure>
                    <figure class="db-chart">
                        <p class="db-chart-total"><span class="price"><img class="riyal-icon" src="<?= e(RIYAL_ICON) ?>" alt="SAR">{{ d.pipe.sales }}</span></p>
                        <figcaption class="db-chart-label">Total sales <span class="sr-only">per week, {{ d.pipe.range }}</span></figcaption>
                        <ol class="db-bars" :style="{ '--cols': d.pipe.weeksSales.length }"><li class="db-bar-col" tabindex="0" :data-tip="b.tip" v-for="(b, i) in d.pipe.weeksSales" :key="i"><span :class="b.cls" :style="{ height: b.height + '%' }"></span><span class="db-bar-label" aria-hidden="true">{{ b.label }}</span><span class="sr-only">{{ b.srText }}</span></li></ol>
                    </figure>
                </div>
        </section>

        <section class="card db-panel db-revenue" aria-labelledby="revHeading">
            <div class="db-panel-head items-start!">
                <div>
                    <p class="db-revenue-total" id="revHeading"><span class="db-revenue-word">Total</span> <span v-html="priceHtml(d.revenueMonth)"></span></p>
                    <p class="db-revenue-sub">Total Revenue ({{ d.revenueLabel }})</p>
                </div>
                <nav class="db-seg" aria-label="Chart period">
                    <a :class="['db-seg-btn', { 'is-active': d.line.chart === c.key }]" v-for="c in d.line.charts" :key="c.key"
                           :href="c.href"
                           :aria-current="d.line.chart === c.key ? 'true' : null">{{ c.label }}</a>
                </nav>
            </div>

            <div class="empty-state" v-if="d.line.total <= 0">
                    <h3>No revenue in this period</h3>
                    <p>{{ d.line.note }}: no completed or active orders yet.</p>
                </div>
            <figure class="db-line" v-else>
                    <svg class="db-line-svg" viewBox="0 0 1000 240" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                        <defs>
                            <linearGradient id="dbAreaNew" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0" stop-color="#9fd4ff" stop-opacity="0.22"/>
                                <stop offset="1" stop-color="#9fd4ff" stop-opacity="0"/>
                            </linearGradient>
                        </defs>
                        <line class="db-grid" x1="0" y1="10" x2="1000" y2="10"/>
                        <line class="db-grid" x1="0" y1="120" x2="1000" y2="120"/>
                        <line class="db-grid" x1="0" y1="230" x2="1000" y2="230"/>
                        <polygon fill="url(#dbAreaNew)" :points="'0,230 ' + d.line.pointsNew + ' 1000,230'"/>
                        <polyline class="db-line-new" :points="d.line.pointsNew"/>
                        <polyline class="db-line-used" :points="d.line.pointsUsed"/>
                    </svg>
                    <div class="db-hits">
                        <span class="db-hit" tabindex="0" v-for="(h, i) in d.line.hits" :key="i"
                              :style="{ left: h.left + '%', width: h.width + '%', '--x': h.x + '%' }"
                              :data-tip="h.tip">
                                <i class="db-dot db-dot-new" :style="{ top: h.yN + '%' }"></i>
                                <i class="db-dot db-dot-used" :style="{ top: h.yU + '%' }"></i>
                                <span class="sr-only">{{ h.label }}</span>
                            </span>
                    </div>
                    <div class="db-line-labels" aria-hidden="true"><span v-for="(label, i) in d.line.labels" :key="i">{{ label }}</span></div>
                    <figcaption class="db-legend">
                        <span class="db-key db-key-new" aria-hidden="true"></span>New games
                        <span class="db-key db-key-used" aria-hidden="true"></span>Pre-Owned
                        <span class="db-legend-note">{{ d.line.note }} · cancelled orders not counted</span>
                    </figcaption>
                    <div class="sr-only">
                    <table>
                        <caption>Revenue per period, {{ d.line.note }}</caption>
                        <thead><tr><th scope="col">Period</th><th scope="col">New games</th><th scope="col">Pre-Owned</th></tr></thead>
                        <tbody>
                            <tr v-for="(row, i) in d.line.table" :key="i"><th scope="row">{{ row.label }}</th><td>{{ row.new }}</td><td>{{ row.used }}</td></tr>
                        </tbody>
                    </table>
                    </div>
                </figure>
        </section>

        <!-- sales by platform: its own period, one bar per platform, the best seller is the full length -->
        <section class="card db-panel db-platforms" aria-labelledby="platHeading">
            <div class="db-panel-head">
                <div>
                    <h2 class="section-title" id="platHeading">Sales by Platform</h2>
                    <p class="db-revenue-sub">{{ plat.note }}<template v-if="plat.total > 0"> · <span class="db-plat-total">Total <span v-html="priceHtml(plat.total)"></span></span></template></p>
                </div>
                <div class="db-seg" role="group" aria-label="Sales by platform period">
                    <button type="button" :class="['db-seg-btn', { 'is-active': platPeriod === key }]" v-for="(p, key) in d.platformPeriods" :key="key"
                            :aria-pressed="platPeriod === key ? 'true' : 'false'" @click="platPeriod = key">{{ p.label }}</button>
                </div>
            </div>
            <div class="empty-state" v-if="!plat.rows.length">
                <h3>No sales in this period</h3>
                <p>Each platform's sales will show here once customers buy.</p>
            </div>
            <ol class="db-plat-list" v-else>
                <li class="db-plat" v-for="(p, i) in plat.rows" :key="platPeriod + p.name">
                    <div class="db-plat-top">
                        <span class="db-plat-name">{{ p.name }}</span>
                        <span class="db-plat-value"><span v-html="priceHtml(p.sales)"></span><span class="db-plat-share">{{ p.share }}%</span></span>
                    </div>
                    <div class="db-plat-track" aria-hidden="true"><span :class="['db-plat-bar', { 'is-best': i === 0 }]" :style="{ width: p.width + '%' }"></span></div>
                    <p class="db-plat-units">{{ p.units }} cop{{ p.units === 1 ? 'y' : 'ies' }} sold</p>
                </li>
            </ol>
        </section>

        <section class="card table-card db-panel db-recent" aria-labelledby="recentHeading">
            <div class="db-panel-head">
                <h2 class="section-title" id="recentHeading">Recent Orders</h2>
                <a class="link-arrow" :href="d.ordersUrl">View All<span class="ap-icon ap-icon-chevron" aria-hidden="true"></span></a>
            </div>
            <div class="empty-state" v-if="!d.recent.length">
                    <h3>No orders yet</h3>
                    <p>New orders from the store will show up here.</p>
                </div>
            <div class="table-scroll" v-else>
                    <table class="data-table db-table">
                        <thead>
                            <tr>
                                <th scope="col">Order Ref</th>
                                <th scope="col">Buyer</th>
                                <th scope="col">Total</th>
                                <th scope="col">Status</th>
                                <th scope="col"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- click a row = the order popup, like manage orders -->
                            <tr v-for="o in d.recent" :key="o.order_id" :class="['mo-row', { 'is-new': newIds.includes(o.order_id) }]" @click="rowClick(o, $event)">
                                <td><a class="row-link" :href="d.ordersUrl + '?order_id=' + o.order_id" data-order-modal>{{ o.ref }}</a></td>
                                <td class="dim">{{ o.buyer }}</td>
                                <td class="strong num" v-html="priceHtml(o.total)"></td>
                                <td><span :class="['status-badge', statusClass(o.status)]">{{ o.status }}</span></td>
                                <td class="db-recent-act"><a class="btn btn-outline btn-sm" :href="d.ordersUrl + '?order_id=' + o.order_id" data-order-modal
                                       :aria-label="'View order ' + o.ref">View</a></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
        </section>

        <!-- export popup -->
        <div class="modal-backdrop ex-backdrop" v-if="ex.open" @click.self="closeExport">
            <div class="modal ex-modal" role="dialog" aria-modal="true" aria-labelledby="exTitle" aria-describedby="exSub" ref="exDialog" @keydown="exportTab">
                <div class="mp-edit-head">
                    <div>
                        <h2 class="modal-title" id="exTitle">Export data</h2>
                        <p class="modal-text" id="exSub">Pick what goes in the CSV file. Each choice is its own table in it.</p>
                    </div>
                    <button type="button" class="mp-edit-close" aria-label="Close export" @click="closeExport">
                        <span class="ap-icon ap-icon-close" aria-hidden="true"></span>
                    </button>
                </div>

                <form :action="d.export.url" method="get" novalidate @submit.prevent="downloadExport">
                    <div class="ex-period">
                        <label class="ap-label" for="exPeriod">Period <span class="ap-req" aria-hidden="true">*</span></label>
                        <select class="ap-input" id="exPeriod" name="period" v-model="ex.period" ref="exPeriod" required @change="ex.error = ''">
                            <option v-for="p in d.export.periods" :key="p.key" :value="p.key">{{ p.label }} ({{ p.range }})</option>
                        </select>
                        <p class="ap-hint ex-count" aria-live="polite">{{ periodNote }}</p>
                    </div>

                    <fieldset class="ex-sets" :aria-invalid="ex.error && !ex.chosen.length ? 'true' : 'false'" aria-describedby="exError">
                        <legend class="ap-label">Data to export <span class="ap-req" aria-hidden="true">*</span></legend>
                        <button type="button" class="ex-all" @click="toggleAllSets">{{ allChosen ? 'Clear all' : 'Select all' }}</button>
                        <div class="ex-grid">
                            <label class="ex-opt" v-for="s in d.export.sets" :key="s.key">
                                <input type="checkbox" class="ex-check" name="data[]" :value="s.key" v-model="ex.chosen" @change="ex.error = ''">
                                <span class="ex-opt-text">
                                    <span class="ex-opt-title">{{ s.title }}</span>
                                    <span class="ex-opt-note">{{ s.note }}</span>
                                </span>
                            </label>
                        </div>
                    </fieldset>

                    <p class="ex-error" id="exError" role="alert">{{ ex.error }}</p>

                    <div class="modal-actions">
                        <button type="button" class="btn btn-secondary" @click="closeExport">Cancel</button>
                        <button type="submit" class="btn btn-primary ex-download" :disabled="ex.busy">
                            <img src="<?= ICON_URL ?>export.svg" alt="">{{ ex.busy ? 'Preparing…' : 'Download CSV' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </main>
<?php require __DIR__ . '/../components/page-data.php'; ?>
</div>

</body>
</html>
<?php // Author: Faisal Abdulaziz Alhajri ?>
