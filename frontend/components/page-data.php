<?php
// Author: Saud Alshahrani 

// prints the shell and page json for vue
if (!function_exists('e')) {
    require_once __DIR__ . '/../../backend/includes/functions.php';
}

$pdFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

// customer shell: account, wishlist, cart badge, search box
if (($pageType ?? 'customer') !== 'admin') {
    // signed-in account 
    $pdCustomer = null;
    if (!empty($_SESSION['customer_id']) && isset($pdo)) {
        $pdRow = $signed_in_customer ?? null;   // already read by customer_identity.php
        if ($pdRow) {
            $pdCustomer = [
                'name'    => (string) $pdRow['name'],
                'email'   => (string) $pdRow['email'],
                'phone'   => valid_ksa_phone((string) $pdRow['phone']) ?: (string) $pdRow['phone'],
                'address' => (string) $pdRow['address'],
            ];
        }
    }
    $shellData = [
        'customer'  => $pdCustomer,
        // saved games for the wishlist popup 
        'wishlist'  => isset($pdo, $customer_id) ? wishlist_items($pdo, (int) $customer_id) : [],
        'cart'      => ['count' => cart_count(), 'total' => cart_total()],
        'navQuery'  => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100),
        'activeNav' => $activeNav ?? '',
    ];
    echo '<script type="application/json" id="shellData">' . json_encode($shellData, $pdFlags) . "</script>\n";
}

if (isset($pageData)) {
    echo '<script type="application/json" id="pageData">' . json_encode($pageData, $pdFlags) . "</script>\n";
}
?>
<?php // Author: Saud Alshahrani ?>
