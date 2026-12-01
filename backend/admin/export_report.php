<?php
// the dashboard export: makes one csv file with a table for every choice in the export popup
// GET export_report.php?period=q4&data[]=orders&data[]=revenue
// Author: Faisal Abdulaziz Alhajri 

// check admin login 
require_once __DIR__ . '/../includes/admin_page.php';
require_once __DIR__ . '/../includes/export_report.php';

// the popup shows the message, without javascript it is a short text page
function export_fail(string $message, int $status): void
{
    if (is_fetch_request()) {
        json_out(['error' => $message], $status);
    }
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}

// only GET, the export changes nothing
require_method('GET');
release_session();   // the file can take a moment, the admin's other pages keep working

// the period: a quarter of this year or the whole year
$clock  = store_clock($pdo);
$year   = (int) date('Y', strtotime($clock['today']));
$asked  = $_GET['period'] ?? '';
$period = is_string($asked) ? export_period($asked, $year) : null;   // period[]=... is not a period
if ($period === null) {
    export_fail('Choose a period to export.', 422);
}
[$from, $to, $label, $filePart] = $period;

// the chosen data, only names from the list and in the list's order
$data   = is_array($_GET['data'] ?? null) ? array_filter($_GET['data'], 'is_string') : [];
$chosen = array_values(array_filter(array_keys(EXPORT_SETS), fn($k) => in_array($k, $data, true)));
if (!$chosen) {
    export_fail('Choose at least one kind of data to export.', 422);
}

$sheets = [];
try {
    // no orders in the period and nothing else chosen: there is nothing to put in the file
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE order_date >= ? AND order_date < ?');
    $stmt->execute([$from, $to]);
    if ((int) $stmt->fetchColumn() === 0 && !in_array('products', $chosen, true)) {
        export_fail('There are no orders in ' . $label . ', so there is nothing to export.', 404);
    }

    // 5. the tables
    foreach ($chosen as $key) {
        $sheets = array_merge($sheets, match ($key) {
            'orders'    => export_orders($pdo, $from, $to),
            'items'     => export_items($pdo, $from, $to),
            'customers' => export_customers($pdo, $from, $to),
            'revenue'   => export_revenue($pdo, $from, $to, $label, $asked === 'year'),
            'games'     => export_games($pdo, $from, $to),
            'products'  => export_products($pdo),
        });
    }
} catch (Throwable $e) {
    error_log('export_report: ' . $e->getMessage());
    export_fail('The export failed. Please try again.', 500);
}

unset($pdo);   // all data is read, the connection is closed before the file is made

// the file: GamingStore-2026-Q4.csv, GamingStore-orders-2026-Q4.csv for one choice, products alone gets today's date
$name = 'GamingStore-' . (count($chosen) === 1 ? $chosen[0] . '-' : '') . ($chosen === ['products'] ? date('Y-m-d') : $filePart) . '.csv';
csv_send($name, $sheets);
