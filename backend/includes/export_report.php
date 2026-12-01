<?php
// dashboard export csv file: every choice is one table (revenue is two)
// Author: Faisal Abdulaziz Alhajri 

const EXPORT_SETS = [
    'orders'    => ['Orders',           'Every order with its date, buyer, items, total, status and shipping address.'],
    'items'     => ['Order Items',      'Each game in every order with its quantity and price.'],
    'customers' => ['Customers',        'Everyone who ordered: name, email, phone, national address, orders and amount spent.'],
    'revenue'   => ['Revenue',          'Totals, new vs pre-owned sales and revenue week by week.'],
    'games'     => ['Game Sales',       'Which games sold the most, by copies and revenue.'],
    'products'  => ['Products & Stock', 'Every game in the store with its price and stock. Not limited to the period.'],
];

// q1-q4 of this year or the whole year: [from, to (not included), label, file part], null for anything else
function export_period(string $key, int $year): ?array
{
    if ($key === 'year') {
        return [$year . '-01-01', ($year + 1) . '-01-01', 'All of ' . $year, (string) $year];
    }
    if (!preg_match('/^q([1-4])$/', $key, $m)) {
        return null;
    }
    $q    = (int) $m[1];
    $from = mktime(0, 0, 0, ($q - 1) * 3 + 1, 1, $year);
    $to   = mktime(0, 0, 0, $q * 3 + 1, 1, $year);
    return [date('Y-m-d', $from), date('Y-m-d', $to), 'Quarter ' . $q . ' ' . $year, $year . '-Q' . $q];
}

// "1 Oct – 31 Dec 2026"
function export_range_text(string $from, string $to): string
{
    $end = strtotime($to . ' -1 day');
    return date('j M', strtotime($from)) . ' – ' . date('j M Y', $end);
}

// 9 saved digits -> (+966) 5XXXXXXXX, the brackets keep excel from reading "+966 ..." as a sum
function export_phone(?string $phone): string
{
    $phone = trim((string) $phone);
    return preg_match('/^5\d{8}$/', $phone) ? '(+966) ' . $phone : $phone;
}

// a table with only the titles and one line saying it is empty
function export_empty_row(string $text): array
{
    return [[$text]];
}

// ORDERS
function export_orders(PDO $pdo, string $from, string $to): array
{
    $stmt = $pdo->prepare(
        'SELECT o.order_id, o.order_date, o.status, o.total, o.phone, o.shipping_address, o.customer_id, c.name, c.email,
                (SELECT COALESCE(SUM(quantity), 0) FROM order_items oi WHERE oi.order_id = o.order_id) AS items
         FROM orders o JOIN customers c ON c.customer_id = o.customer_id
         WHERE o.order_date >= ? AND o.order_date < ?
         ORDER BY o.order_date DESC, o.order_id DESC'
    );
    $stmt->execute([$from, $to]);
    $rows = [];
    foreach ($stmt as $r) {
        $rows[] = [(int) $r['order_id'], order_ref($r['order_id']), $r['order_date'], substr((string) $r['order_date'], 11, 5),
                   buyer_name($r['name'], (int) $r['customer_id']), (string) $r['email'], export_phone($r['phone']),
                   (string) $r['shipping_address'], (int) $r['items'], (float) $r['total'], $r['status']];
    }
    return [[
        'name'    => 'Orders',
        'columns' => [['Order ID', 'int'], ['Order Ref', 'text'], ['Date', 'date'], ['Time', 'time'],
                      ['Buyer', 'text'], ['Email', 'text'], ['Phone', 'text'], ['National Address', 'text'],
                      ['Items', 'int'], ['Total (SAR)', 'money'], ['Status', 'text']],
        'rows'    => $rows ?: export_empty_row('No orders in this period.'),
    ]];
}

// ORDER ITEMS: one line per game in an order
function export_items(PDO $pdo, string $from, string $to): array
{
    $stmt = $pdo->prepare(
        'SELECT o.order_id, o.order_date, o.status, p.name, p.platform, p.condition_type, oi.quantity, oi.price_at_purchase
         FROM order_items oi
         JOIN orders o   ON o.order_id = oi.order_id
         JOIN products p ON p.product_id = oi.product_id
         WHERE o.order_date >= ? AND o.order_date < ?
         ORDER BY o.order_date DESC, o.order_id DESC, oi.order_item_id'
    );
    $stmt->execute([$from, $to]);
    $rows = [];
    foreach ($stmt as $r) {
        $price  = (float) $r['price_at_purchase'];
        $rows[] = [order_ref($r['order_id']), $r['order_date'], $r['name'], $r['platform'], $r['condition_type'],
                   (int) $r['quantity'], $price, round($price * (int) $r['quantity'], 2), $r['status']];
    }
    return [[
        'name'    => 'Order Items',
        'columns' => [['Order Ref', 'text'], ['Date', 'date'], ['Game', 'text'], ['Platform', 'text'],
                      ['Condition', 'text'], ['Quantity', 'int'], ['Unit Price (SAR)', 'money'],
                      ['Line Total (SAR)', 'money'], ['Order Status', 'text']],
        'rows'    => $rows ?: export_empty_row('No orders in this period.'),
    ]];
}

// CUSTOMERS: everyone with an order in the period
function export_customers(PDO $pdo, string $from, string $to): array
{
    $stmt = $pdo->prepare(
        'SELECT c.customer_id, c.name, c.email, c.phone, c.address, c.password_hash, c.created_at,
                o.order_date, o.total, o.status, o.phone AS order_phone, o.shipping_address
         FROM orders o JOIN customers c ON c.customer_id = o.customer_id
         WHERE o.order_date >= ? AND o.order_date < ?
         ORDER BY o.order_date DESC, o.order_id DESC'
    );
    $stmt->execute([$from, $to]);
    $people = [];
    foreach ($stmt as $r) {
        $id = (int) $r['customer_id'];
        if (!isset($people[$id])) {
            // newest order first
            $people[$id] = [$id, buyer_name($r['name'], $id), (string) $r['email'],
                            export_phone($r['phone'] ?: $r['order_phone']), (string) ($r['address'] ?: $r['shipping_address']),
                            $r['password_hash'] ? 'Registered' : 'Guest', $r['created_at'], 0, 0.0, $r['order_date']];
        }
        $people[$id][7]++;
        if ($r['status'] !== 'Cancelled') {
            $people[$id][8] = round($people[$id][8] + (float) $r['total'], 2);
        }
    }
    // the best customers on top
    usort($people, fn($a, $b) => [$b[8], $b[7]] <=> [$a[8], $a[7]]);
    return [[
        'name'    => 'Customers',
        'columns' => [['Customer ID', 'int'], ['Name', 'text'], ['Email', 'text'], ['Phone', 'text'],
                      ['National Address', 'text'], ['Account', 'text'], ['Joined', 'date'],
                      ['Orders', 'int'], ['Spent (SAR)', 'money'], ['Last Order', 'date']],
        'rows'    => $people ?: export_empty_row('No customers ordered in this period.'),
    ]];
}

// REVENUE: a summary table and a table by week (by month for the whole year)
function export_revenue(PDO $pdo, string $from, string $to, string $label, bool $byMonth): array
{
    $stmt = $pdo->prepare('SELECT order_date, total, status FROM orders WHERE order_date >= ? AND order_date < ?');
    $stmt->execute([$from, $to]);
    $orders = $stmt->fetchAll();

    // new vs pre-owned like the dashboard cards
    $stmt = $pdo->prepare(
        "SELECT p.condition_type, SUM(oi.quantity) AS units, SUM(oi.quantity * oi.price_at_purchase) AS sales
         FROM order_items oi
         JOIN orders o   ON o.order_id = oi.order_id
         JOIN products p ON p.product_id = oi.product_id
         WHERE o.status <> 'Cancelled' AND o.order_date >= ? AND o.order_date < ?
         GROUP BY p.condition_type"
    );
    $stmt->execute([$from, $to]);
    $newSales = $usedSales = 0.0;
    $units = 0;
    foreach ($stmt as $r) {
        $units += (int) $r['units'];
        if ($r['condition_type'] === 'Pre-Owned') {
            $usedSales += (float) $r['sales'];
        } else {
            $newSales += (float) $r['sales'];
        }
    }

    // the buckets: 7 days from the first day of the period, or the 12 months
    $buckets = [];
    $start   = strtotime($from);
    $end     = strtotime($to);
    for ($b = $start, $n = 1; $b < $end; $n++) {
        $next = $byMonth ? strtotime('+1 month', $b) : min(strtotime('+7 days', $b), $end);
        $buckets[] = ['name' => $byMonth ? date('F Y', $b) : 'Week ' . $n, 'from' => $b, 'to' => $next,
                      'orders' => 0, 'sales' => 0.0, 'Processing' => 0, 'Shipped' => 0, 'Delivered' => 0, 'Cancelled' => 0];
        $b = $next;
    }

    $status = ['Processing' => 0, 'Shipped' => 0, 'Delivered' => 0, 'Cancelled' => 0];
    $sales  = 0.0;
    foreach ($orders as $o) {
        $at = strtotime((string) $o['order_date']);
        $st = (string) $o['status'];
        $status[$st] = ($status[$st] ?? 0) + 1;
        if ($st !== 'Cancelled') {
            $sales += (float) $o['total'];
        }
        foreach ($buckets as &$bk) {
            if ($at >= $bk['from'] && $at < $bk['to']) {
                $bk[$st] = ($bk[$st] ?? 0) + 1;
                if ($st !== 'Cancelled') {
                    $bk['orders']++;
                    $bk['sales'] += (float) $o['total'];
                }
                break;
            }
        }
        unset($bk);
    }
    $paid = count($orders) - $status['Cancelled'];

    $summary = [
        ['Period',                    $label . ' (' . export_range_text($from, $to) . ')'],
        ['Revenue (SAR)',             ['money', round($sales, 2)]],
        ['New games revenue (SAR)',   ['money', round($newSales, 2)]],
        ['Pre-owned revenue (SAR)',   ['money', round($usedSales, 2)]],
        ['Orders (not cancelled)',    ['int', $paid]],
        ['Average order (SAR)',       ['money', $paid > 0 ? round($sales / $paid, 2) : 0]],
        ['Games sold (copies)',       ['int', $units]],
        ['Processing orders',         ['int', $status['Processing']]],
        ['Shipped orders',            ['int', $status['Shipped']]],
        ['Delivered orders',          ['int', $status['Delivered']]],
        ['Cancelled orders',          ['int', $status['Cancelled']]],
        ['Exported on',               ['datetime', date('Y-m-d H:i:s')]],
    ];

    $rows = [];
    foreach ($buckets as $bk) {
        $rows[] = [$bk['name'], date('Y-m-d', $bk['from']), date('Y-m-d', $bk['to'] - 86400), $bk['orders'], round($bk['sales'], 2),
                   $bk['Processing'], $bk['Shipped'], $bk['Delivered'], $bk['Cancelled']];
    }
    // totals row at the end
    $rows[] = ['Total', '', '', ['int', $paid], ['money', round($sales, 2)],
               $status['Processing'], $status['Shipped'], $status['Delivered'], $status['Cancelled']];

    return [
        [
            'name'      => 'Revenue Summary',
            'columns'   => [['Item', 'text'], ['Value', 'text']],
            'rows'      => $summary,
        ],
        [
            'name'      => $byMonth ? 'Revenue by Month' : 'Revenue by Week',
            'columns'   => [[$byMonth ? 'Month' : 'Week', 'text'], ['From', 'date'], ['To', 'date'],
                            ['Orders', 'int'], ['Revenue (SAR)', 'money'], ['Processing', 'int'],
                            ['Shipped', 'int'], ['Delivered', 'int'], ['Cancelled', 'int']],
            'rows'      => $rows,
        ],
    ];
}

// GAME SALES: cancelled orders don't count
function export_games(PDO $pdo, string $from, string $to): array
{
    $stmt = $pdo->prepare(
        "SELECT p.product_id, p.name, p.platform, p.condition_type, oi.order_id, oi.quantity, oi.price_at_purchase
         FROM order_items oi
         JOIN orders o   ON o.order_id = oi.order_id
         JOIN products p ON p.product_id = oi.product_id
         WHERE o.status <> 'Cancelled' AND o.order_date >= ? AND o.order_date < ?"
    );
    $stmt->execute([$from, $to]);
    $games = [];
    foreach ($stmt as $r) {
        $id = (int) $r['product_id'];
        $games[$id] ??= ['name' => $r['name'], 'platform' => $r['platform'], 'cond' => $r['condition_type'],
                         'units' => 0, 'orders' => [], 'sales' => 0.0];
        $games[$id]['units'] += (int) $r['quantity'];
        $games[$id]['orders'][(int) $r['order_id']] = true;
        $games[$id]['sales'] += (int) $r['quantity'] * (float) $r['price_at_purchase'];
    }
    usort($games, fn($a, $b) => [$b['units'], $b['sales']] <=> [$a['units'], $a['sales']]);
    $rows = [];
    foreach ($games as $i => $g) {
        $rows[] = [$i + 1, $g['name'], $g['platform'], $g['cond'], $g['units'], count($g['orders']), round($g['sales'], 2)];
    }
    return [[
        'name'    => 'Game Sales',
        'columns' => [['Rank', 'int'], ['Game', 'text'], ['Platform', 'text'], ['Condition', 'text'],
                      ['Copies Sold', 'int'], ['Orders', 'int'], ['Revenue (SAR)', 'money']],
        'rows'    => $rows ?: export_empty_row('No games sold in this period.'),
    ]];
}

// PRODUCTS & STOCK: the whole store now, removed games are left out
function export_products(PDO $pdo): array
{
    $genres = [];
    foreach ($pdo->query('SELECT pg.product_id, g.genre_name FROM product_genres pg
                          JOIN genres g ON g.genre_id = pg.genre_id ORDER BY g.genre_name') as $r) {
        $genres[(int) $r['product_id']][] = $r['genre_name'];
    }
    $rows = [];
    foreach ($pdo->query('SELECT product_id, name, platform, condition_type, price, stock, age_rating, developer, publisher, release_date, created_at
                          FROM products WHERE is_deleted = 0 ORDER BY name, platform') as $r) {
        $stock  = (int) $r['stock'];
        // same words as the product page
        $state  = $stock <= 0 ? 'Sold out' : ($stock <= 3 ? 'Few left' : 'In stock');
        $rows[] = [(int) $r['product_id'], $r['name'], $r['platform'], $r['condition_type'], (float) $r['price'],
                   $stock, $state, (string) $r['age_rating'], implode(', ', $genres[(int) $r['product_id']] ?? []),
                   (string) $r['developer'], (string) $r['publisher'], (string) $r['release_date'], $r['created_at']];
    }
    return [[
        'name'    => 'Products & Stock',
        'columns' => [['Product ID', 'int'], ['Game', 'text'], ['Platform', 'text'], ['Condition', 'text'],
                      ['Price (SAR)', 'money'], ['Stock', 'int'], ['Stock Status', 'text'],
                      ['Age Rating', 'text'], ['Genres', 'text'], ['Developer', 'text'], ['Publisher', 'text'],
                      ['Release Date', 'date'], ['Added', 'date']],
        'rows'    => $rows ?: export_empty_row('There are no games in the store.'),
    ]];
}


// THE CSV FILE
function csv_send(string $filename, array $tables): void
{
    $text = '';
    foreach (array_values($tables) as $i => $table) {
        if ($i > 0) {
            $text .= "\r\n";   // empty line between two tables
        }
        if (count($tables) > 1) {
            $text .= csv_line([$table['name']]);
        }
        $text .= csv_line(array_column($table['columns'], 0));
        foreach ($table['rows'] as $row) {
            $cells = [];
            foreach (array_values($row) as $c => $value) {
                $cells[] = csv_value($value, $table['columns'][$c][1] ?? 'text');
            }
            $text .= csv_line($cells);
        }
    }
    $body = "\xFF\xFE" . mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');   // the two bytes tell excel it is utf-16

    header('Content-Type: text/csv; charset=UTF-16LE');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($body));
    header('Cache-Control: no-store');
    echo $body;
    exit;
}

// one value as text: money with 2 decimals, dates as 2026-11-07 so excel reads them as dates
function csv_value(mixed $value, string $type): string
{
    if (is_array($value)) {   // [type, value] for this cell only
        [$type, $value] = $value;
    }
    if ($value === null || $value === '') {
        return '';
    }
    $value = (string) $value;
    switch ($type) {
        case 'money':
            return number_format((float) $value, 2, '.', '');
        case 'int':
            return (string) (int) $value;
        case 'date':
            return substr($value, 0, 10);
        case 'datetime':
            return substr($value, 0, 16);
        case 'time':
            return substr($value, 0, 5);
    }
    // text a customer typed (a name, an email) that starts like a formula gets a ' so excel shows it and never runs it
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
}

// one line: values between tabs, a value with a tab, quote or line break goes in quotes
function csv_line(array $cells): string
{
    return implode("\t", array_map(
        fn($v) => preg_match('/[\t"\r\n]/', (string) $v) ? '"' . str_replace('"', '""', (string) $v) . '"' : (string) $v,
        $cells
    )) . "\r\n";
}
