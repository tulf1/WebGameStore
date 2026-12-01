<?php
// Author: Faisal Abdulaziz Alhajri ID: 2250030073

if (!function_exists('e')) {
    require_once __DIR__ . '/../../backend/includes/functions.php';
}

$activeNav = $activeNav ?? '';
$sbLogo    = '/GamingStore/frontend/icons/logos/';
$sbAdmin   = '/GamingStore/frontend/admin/';

// nav links
$sbGroups = [
    'Main' => [
        ['key' => 'dashboard',       'label' => 'Dashboard',       'href' => $sbAdmin . 'dashboard.php',       'icon' => 'dashboard'],
        ['key' => 'ai-assistant',    'label' => 'AI Assistant',    'href' => $sbAdmin . 'ai-assistant.php',    'icon' => 'ai'],
    ],
    'Sales' => [
        ['key' => 'manage-orders',   'label' => 'Manage Orders',   'href' => $sbAdmin . 'manage-orders.php',   'icon' => 'manage-orders'],
        ['key' => 'manage-customers', 'label' => 'Manage Customers', 'href' => $sbAdmin . 'manage-customers.php', 'icon' => 'customers'],
        ['key' => 'manage-reviews',  'label' => 'Manage Reviews',  'href' => $sbAdmin . 'manage-reviews.php',  'icon' => 'reviews'],
        ['key' => 'coupons',         'label' => 'Coupons',         'href' => $sbAdmin . 'coupons.php',         'icon' => 'coupons'],
    ],
    'Catalog' => [
        ['key' => 'add-product',     'label' => 'Add Product',     'href' => $sbAdmin . 'add-product.php',     'icon' => 'add-product'],
        ['key' => 'manage-products', 'label' => 'Manage Products', 'href' => $sbAdmin . 'manage-products.php', 'icon' => 'manage-products'],
        ['key' => 'redeem-codes',    'label' => 'Redeem Codes',    'href' => $sbAdmin . 'redeem-codes.php',    'icon' => 'redeem'],
    ],
    'Settings' => [
        ['key' => 'manage-admins',   'label' => 'Manage Admins',   'href' => $sbAdmin . 'manage-admins.php',   'icon' => 'admins'],
        ['key' => 'api-log',         'label' => 'API Log',         'href' => $sbAdmin . 'api-log.php',         'icon' => 'api-log'],
    ],
];
?>

<aside class="sidebar" id="adminSidebar" aria-label="Admin sidebar">
    <div class="sb-brand-row">
        <a class="sb-brand" href="<?= $sbAdmin ?>dashboard.php">
            <img class="sb-logo" src="<?= $sbLogo ?>header-logo.svg" alt="GamingStore">
            <span class="sb-brand-sub">Admin</span>
        </a>
        <button type="button" class="sb-toggle" id="sidebarToggle"
                aria-label="Collapse sidebar" aria-expanded="true" aria-controls="adminSidebar">
            <img src="<?= ICON_URL ?>sidebar.svg" alt="">
        </button>
    </div>

    <nav class="sb-nav" aria-label="Admin">
        <?php foreach ($sbGroups as $sbGroupLabel => $sbItems): ?>
            <p class="sb-label"><?= e($sbGroupLabel) ?></p>
            <?php foreach ($sbItems as $sbItem):
                $sbActive = ($sbItem['key'] === $activeNav); ?>
                <a class="sb-item<?= $sbActive ? ' is-active' : '' ?>" href="<?= e($sbItem['href']) ?>"
                   title="<?= e($sbItem['label']) ?>"<?= $sbActive ? ' aria-current="page"' : '' ?>>
                    <img src="<?= ICON_URL . $sbItem['icon'] . ($sbActive ? '-active' : '') ?>.svg" alt="">
                    <span class="sb-text"><?= e($sbItem['label']) ?></span>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>

        <p class="sb-label">Store</p>
        <a class="sb-item" href="/GamingStore/index.php" target="_blank" rel="noopener" title="View Store">
            <img src="<?= ICON_URL ?>view-store.svg" alt="">
            <span class="sb-text">View Store</span>
            <img class="sb-ext" src="<?= ICON_URL ?>external-link.svg" alt="(opens in a new tab)">
        </a>
    </nav>

    <div class="relative mt-auto" id="sidebarProfile">
        <div class="sb-menu" id="profileMenu" hidden>
            <a class="sb-menu-item" href="<?= $sbAdmin ?>manage-admins.php#me">
                <img src="<?= ICON_URL ?>user.svg" alt=""><span>My account</span>
            </a>
            <form method="post" action="<?= $sbAdmin ?>logout.php">
                <?= csrf_field() ?>
                <button type="submit" class="sb-menu-item">
                    <img src="<?= ICON_URL ?>logout.svg" alt=""><span>Log out</span>
                </button>
            </form>
        </div>
        <button type="button" class="sb-profile-btn" id="profileBtn"
                aria-expanded="false" aria-controls="profileMenu" aria-haspopup="true">
            <span class="sb-avatar"><img src="<?= $sbLogo ?>admin-user.svg" alt=""></span>
            <span class="sb-profile-text">
                <span class="sb-name" title="<?= e($_SESSION['admin_username'] ?? '') ?>"><?= e($_SESSION['admin_username'] ?? '') ?></span>
                <span class="sb-role">Administrator</span>
            </span>
            <span class="sr-only">- open account menu</span>
            <img class="sb-chevron" src="<?= ICON_URL ?>chevrons-up-down.svg" alt="">
        </button>
    </div>
</aside>

<div class="mbar">
    <img class="mbar-logo" src="<?= $sbLogo ?>header-logo.svg" alt="GamingStore Admin">
    <button type="button" class="mbar-btn" id="drawerBtn"
            aria-label="Open menu" aria-expanded="false" aria-controls="adminSidebar">
        <img src="<?= ICON_URL ?>sidebar.svg" alt="">
    </button>
</div>
<?php // Author: Faisal Abdulaziz Alhajri ID: 2250030073 ?>
