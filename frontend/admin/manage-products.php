<?php
// Author: Faisal Abdulaziz Alhajri 

// check admin login
require_once __DIR__ . '/../../backend/includes/admin_page.php';
require_once __DIR__ . '/../../backend/includes/ratings.php';


$genres   = $pdo->query('SELECT genre_id, genre_name FROM genres ORDER BY genre_name')->fetchAll();
$genreIds = array_map('intval', array_column($genres, 'genre_id'));

$STOCK_FILTERS  = ['in' => 'In stock', 'low' => 'Low (1–3)', 'out' => 'Out of stock'];
$STATUS_FILTERS = ['' => 'Active', 'deleted' => 'Deleted', 'all' => 'All'];

$searchError = '';
$q = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
if (mb_strlen($q, 'UTF-8') > 100) {
    $q           = mb_substr($q, 0, 100, 'UTF-8');
    $searchError = 'Search text was cut to 100 characters.';
}

function get_str(string $key): string
{
    return isset($_GET[$key]) && is_string($_GET[$key]) ? $_GET[$key] : '';
}
// read filters
$filters = [
    'q'         => $q,
    'platform'  => in_array(get_str('platform'), STORE_PLATFORMS, true) ? get_str('platform') : '',
    'genre'     => in_array((int) get_str('genre'), $genreIds, true) ? (string) (int) get_str('genre') : '',
    'condition' => in_array(get_str('condition'), CONDITION_TYPES, true) ? get_str('condition') : '',
    'stock'     => array_key_exists(get_str('stock'), $STOCK_FILTERS) ? get_str('stock') : '',
    'status'    => array_key_exists(get_str('status'), $STATUS_FILTERS) ? get_str('status') : '',
];

// get products, vue filters them like the old sql
$genresOf = [];
foreach ($pdo->query('SELECT product_id, genre_id FROM product_genres') as $row) {
    $genresOf[(int) $row['product_id']][] = (int) $row['genre_id'];
}
$products = [];
foreach ($pdo->query('SELECT product_id, name, platform, condition_type, picture, price, stock, age_rating,
                             is_deleted, igdb_id, description, developer, publisher, release_date, created_at,
                             supporting_developers, game_modes, player_perspectives
                      FROM products ORDER BY created_at DESC, product_id DESC') as $row) {
    $products[] = admin_product_row($row, $genresOf[(int) $row['product_id']] ?? []);
}

// every game's IGDB screenshots for the edit popup: igdb_id => [['id' => 'sc6kzm', 'shown' => true], ...]
$screenshots = [];
foreach ($pdo->query('SELECT igdb_id, image_id, is_shown FROM game_screenshots ORDER BY igdb_id, position, image_id') as $r) {
    $screenshots[(int) $r['igdb_id']][] = ['id' => $r['image_id'], 'shown' => (bool) $r['is_shown']];
}

// every game's trailers and ratings for the edit popup
$videos = [];
$ratings = [];
try {
    foreach ($pdo->query('SELECT igdb_id, video_id, name, is_shown FROM game_videos ORDER BY igdb_id, position, video_id') as $r) {
        $videos[(int) $r['igdb_id']][] = ['id' => $r['video_id'], 'name' => (string) $r['name'], 'shown' => (bool) $r['is_shown']];
    }
    foreach ($pdo->query('SELECT * FROM game_ratings') as $r) {
        $ratings[(int) $r['igdb_id']] = ratings_view($r);
    }
} catch (PDOException $e) {
    error_log('manage-products: ' . $e->getMessage() . ' (run database/migrations/002_videos_ratings.sql)');
}

$pageTitle = 'Manage Products';
$pageType  = 'admin';
$pageScript = 'manage-products';
$activeNav = 'manage-products';

$pageData = [
    'products'     => $products,
    'genres'       => array_map(fn($g) => ['id' => (int) $g['genre_id'], 'name' => $g['genre_name']], $genres),
    'platforms'    => STORE_PLATFORMS,
    'conditions'   => CONDITION_TYPES,
    'codesUrl'     => '/GamingStore/frontend/admin/redeem-codes.php',
    'ageRatings'   => AGE_RATINGS,
    'stockFilters' => $STOCK_FILTERS,
    'filters'      => $filters,
    'screenshots'  => (object) $screenshots,
    'shotUrl'      => SCREENSHOT_URL,
    'shotsUrl'     => '/GamingStore/backend/admin/igdb_screenshots.php',
    'videos'       => (object) $videos,
    'ratings'      => (object) $ratings,
    'ratingsUrl'   => '/GamingStore/backend/admin/ratings_refresh.php',
    'restockUrl'   => '/GamingStore/backend/admin/restock.php',
    'actionUrl'    => '/GamingStore/backend/admin/product_action.php',
    'companiesUrl' => '/GamingStore/backend/admin/igdb_companies.php',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../components/header.php'; ?>
</head>
<body class="admin-page mp-page">

<div class="app">
    <?php require __DIR__ . '/../components/admin-sidebar.php'; ?>

    <main class="content" id="main" v-cloak>
        <header class="page-header">
            <div>
                <h1>Manage Products</h1>
                <p>Search, edit, or remove products from your catalog.</p>
            </div>
            <div class="page-header-actions">
                <!-- developer, publisher and release date for the games added before they were saved -->
                <button type="button" class="btn btn-secondary" v-if="missingCompanies > 0" :disabled="filling" @click="fillCompanies"
                        :title="missingCompanies + ' IGDB game' + (missingCompanies === 1 ? '' : 's') + ' without a developer, publisher or release date'">
                    {{ filling ? 'Asking IGDB…' : 'Fill from IGDB (' + missingCompanies + ')' }}
                </button>
                <a class="btn btn-primary" href="/GamingStore/frontend/admin/add-product.php">Add Product</a>
            </div>
        </header>

        <div :class="'notice is-' + notice.type" :role="notice.type === 'error' ? 'alert' : 'status'" id="pageNotice" tabindex="-1" ref="notice" v-if="notice">
                <span :class="'ap-icon ap-icon-' + (notice.type === 'error' ? 'error' : 'check')" aria-hidden="true"></span>
                <p>{{ notice.text }}</p>
            </div>

        <!-- low stock first: games with 3 or fewer copies, add copies right here -->
        <section class="card db-panel db-low mp-low" aria-labelledby="lowHeading">
            <div class="db-panel-head">
                <h2 class="section-title" id="lowHeading">Low Stock <span class="db-low-count" v-if="lowStock.length">{{ lowStock.length }}</span></h2>
            </div>
            <p class="db-low-msg" role="status" aria-live="polite" v-if="restockMsg">{{ restockMsg }}</p>
            <p class="mp-low-ok" v-if="!lowStock.length">Stock looks good: every game has more than 3 copies.</p>
            <ul class="db-low-list" v-else>
                <li class="db-low-item" v-for="g in lowStock" :key="g.product_id">
                    <img :src="g.cover" alt="" width="40" height="54">
                    <div class="db-low-info">
                        <span class="db-low-name">{{ g.name }}</span>
                        <span class="db-low-meta">{{ g.platform }} · {{ g.condition_type }}</span>
                    </div>
                    <span :class="['db-low-badge', { 'is-out': g.stock === 0 }]">{{ g.stock === 0 ? 'Sold out' : g.stock + ' left' }}</span>
                    <a class="btn btn-secondary btn-sm mp-codes-btn" v-if="g.condition_type === 'Digital'" :href="data.codesUrl + '?product=' + g.product_id">
                        Add codes<span class="sr-only"> for {{ g.name }} ({{ g.platform }})</span>
                    </a>
                    <form class="db-restock" @submit.prevent="addStock(g)" novalidate v-else>
                        <label class="sr-only" :for="'add-' + g.product_id">Copies to add to {{ g.name }} ({{ g.platform }})</label>
                        <input class="ap-input db-restock-input" type="number" :id="'add-' + g.product_id" min="1" max="1000" step="1" inputmode="numeric"
                               v-model.number="restock[g.product_id].add" :aria-invalid="restock[g.product_id].error ? 'true' : 'false'" :aria-describedby="'add-err-' + g.product_id">
                        <button type="submit" class="btn btn-secondary btn-sm" :disabled="restock[g.product_id].busy">{{ restock[g.product_id].busy ? 'Adding…' : 'Add' }}</button>
                        <p class="db-restock-err" :id="'add-err-' + g.product_id" role="alert">{{ restock[g.product_id].error }}</p>
                    </form>
                </li>
            </ul>
        </section>

        <form class="mp-filters" id="filterForm" method="get" action="/GamingStore/frontend/admin/manage-products.php" role="search" novalidate
              @submit.prevent="applyFilters">
            <div class="mp-search-row">
                <label for="productSearch" class="sr-only">Search products by name, platform, developer or publisher</label>
                <div class="ap-input-wrap mp-search">
                    <img class="ap-input-icon" src="<?= ICON_URL ?>search.svg" alt="">
                    <input type="search" id="productSearch" name="q" class="ap-input ap-has-icon" ref="searchInput"
                           v-model="searchText" maxlength="100" autocomplete="off"
                           placeholder="Search by name, platform or company…" aria-describedby="productSearchError" @input="clearError">
                </div>
                <button type="submit" class="btn btn-secondary">Search</button>
            </div>
            <p class="ap-error" id="productSearchError" role="alert"><?= e($searchError) ?></p>

            <div class="mp-filter-row">
                <div>
                    <label for="fPlatform" class="sr-only">Platform</label>
                    <select id="fPlatform" name="platform" class="ap-input mp-filter" data-prefix="Platform" v-model="filters.platform" @change="applyFilters">
                        <option value="">All</option>
                        <option v-for="p in data.platforms" :key="p" :value="p">{{ p }}</option>
                    </select>
                </div>
                <div>
                    <label for="fGenre" class="sr-only">Genre</label>
                    <select id="fGenre" name="genre" class="ap-input mp-filter" data-prefix="Genre" v-model="filters.genre" @change="applyFilters">
                        <option value="">All</option>
                        <option v-for="g in data.genres" :key="g.id" :value="String(g.id)">{{ g.name }}</option>
                    </select>
                </div>
                <div>
                    <label for="fCondition" class="sr-only">Condition</label>
                    <select id="fCondition" name="condition" class="ap-input mp-filter" data-prefix="Condition" v-model="filters.condition" @change="applyFilters">
                        <option value="">All</option>
                        <option v-for="c in data.conditions" :key="c" :value="c">{{ c }}</option>
                    </select>
                </div>
                <div>
                    <label for="fStock" class="sr-only">Stock</label>
                    <select id="fStock" name="stock" class="ap-input mp-filter" data-prefix="Stock" v-model="filters.stock" @change="applyFilters">
                        <option value="">All</option>
                        <option v-for="(label, v) in data.stockFilters" :key="v" :value="v">{{ label }}</option>
                    </select>
                </div>
                <div>
                    <label for="fStatus" class="sr-only">Status</label>
                    <select id="fStatus" name="status" class="ap-input mp-filter" data-prefix="Status" v-model="filters.status" @change="applyFilters">
                        <option value="">Active</option>
                        <option value="deleted">Deleted</option>
                        <option value="all">All</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-secondary no-js-only">Apply filters</button>
                <a class="ap-link-btn mp-clear" href="/GamingStore/frontend/admin/manage-products.php" v-if="anyFilter" @click.prevent="clearFilters">Clear search and filters</a>
            </div>
        </form>

        <p class="sr-only" role="status" id="resultCount">
            {{ shown.length }} product{{ shown.length === 1 ? '' : 's' }} shown.
        </p>

        <section class="card table-card" aria-labelledby="productsHeading">
            <h2 id="productsHeading" class="sr-only">Products</h2>
            <div class="empty-state" v-if="!shown.length">
                    <template v-if="catalogCount === 0 && !anyFilter">
                        <h3>No products yet</h3>
                        <p>Add your first game from IGDB and it will appear here.</p>
                        <a class="btn btn-primary" href="/GamingStore/frontend/admin/add-product.php">Add Product</a>
                    </template>
                    <template v-else>
                        <h3>No products match</h3>
                        <p>
                            <template v-if="filters.q !== ''">Nothing found for “{{ filters.q }}”. </template>
                            Try a different search or clear the filters.
                        </p>
                        <a class="btn btn-secondary" href="/GamingStore/frontend/admin/manage-products.php" @click.prevent="clearFilters">Clear search and filters</a>
                    </template>
                </div>
            <template v-else>
                <div class="table-scroll">
                    <table class="data-table mp-table" ref="table">
                        <thead>
                            <tr>
                                <th scope="col"><span class="sr-only">Cover</span></th>
                                <th scope="col">Product</th>
                                <th scope="col">Platform</th>
                                <th scope="col">Condition</th>
                                <th scope="col">Price</th>
                                <th scope="col">Stock</th>
                                <th scope="col">Age</th>
                                <th scope="col">Status</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in tableRows" :key="row.product_id" :class="[{ 'is-deleted': row.is_deleted }, { 'is-highlight': row.product_id === highlightId }]" :id="'product-' + row.product_id">
                                <td class="mp-thumb-cell">
                                    <img class="mp-thumb" :src="row.cover"
                                         :alt="row.name + ' - ' + row.platform + ' cover'" loading="lazy">
                                </td>
                                <td class="mp-name" :title="row.name">{{ row.name }}</td>
                                <td class="dim">{{ row.platform }}</td>
                                <td><span :class="['cond-badge', { 'is-preorder': row.condition_type === 'Pre-order', 'is-digital': row.condition_type === 'Digital' }]">{{ row.condition_type }}</span></td>
                                <td class="strong num" v-html="priceHtml(row.price)"></td>
                                <td class="num">
                                    <span class="mp-stock is-out" v-if="row.stock === 0">0 <span class="mp-stock-note">Out</span></span>
                                    <span class="mp-stock is-low" v-else-if="row.stock <= 3">{{ row.stock }} <span class="mp-stock-note">Low</span></span>
                                    <template v-else>{{ row.stock }}</template>
                                    <a class="mp-codes-link" v-if="row.condition_type === 'Digital'" :href="data.codesUrl + '?product=' + row.product_id">Codes<span class="sr-only"> for {{ row.name }} ({{ row.platform }})</span></a>
                                </td>
                                <td class="dim">{{ row.age_rating || '-' }}</td>
                                <td>
                                    <span :class="['status-badge', row.is_deleted ? 'is-deleted' : 'is-active']">{{ row.is_deleted ? 'Deleted' : 'Active' }}</span>
                                </td>
                                <td>
                                    <div class="mp-actions">
                                        <template v-if="!row.is_deleted">
                                            <a class="btn btn-outline btn-sm" :href="'/GamingStore/frontend/admin/manage-products.php?edit=' + row.product_id"
                                               :aria-label="'Edit ' + label(row)" @click.prevent="openEdit(row, $event.currentTarget)">Edit</a>
                                            <form method="post" action="/GamingStore/backend/admin/product_action.php" @submit.prevent="changeStatus(row, 'delete')">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="product_id" :value="row.product_id">
                                                <button type="submit" class="btn btn-danger btn-sm" :aria-label="'Delete ' + label(row)">Delete</button>
                                            </form>
                                        </template>
                                        <form method="post" action="/GamingStore/backend/admin/product_action.php" v-else @submit.prevent="changeStatus(row, 'restore')">
                                            <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="restore">
                                                <input type="hidden" name="product_id" :value="row.product_id">
                                                <button type="submit" class="btn btn-secondary btn-sm" :aria-label="'Restore ' + label(row)">Restore</button>
                                            </form>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <!-- 10 rows at a time -->
                <div class="mp-more" v-if="shown.length > limit">
                    <button type="button" class="btn btn-secondary" @click="showMoreRows">Show more</button>
                </div>
                <p class="table-foot">
                    Showing {{ tableRows.length }} of {{ shown.length }} product{{ shown.length === 1 ? '' : 's' }}{{ anyFilter ? ' matching your search' : '' }}
                    · {{ catalogCount }} in the store.
                </p>
            </template>
        </section>

<teleport to="body">
<gs-shot-viewer v-if="edit && edit.igdb_id" ref="shotViewer" :shots="edit.shots" :shown="edit.shotsShown" :url="data.shotUrl"
                @update:shown="(v) => { edit.shotsShown = v; edit.shotsDirty = true; }"></gs-shot-viewer>
<div class="modal-backdrop mp-edit-backdrop" id="editBackdrop" v-if="edit" @click.self="closeEdit">
    <div class="modal mp-edit" role="dialog" aria-modal="true" aria-labelledby="editTitle" id="editDialog" ref="editDialog" @keydown="trapTab">
        <div class="mp-edit-head">
            <div>
                <h2 class="modal-title" id="editTitle" tabindex="-1" ref="editTitle">Edit product</h2>
                <p class="ap-hint mp-edit-meta">
                    Product #{{ edit.product_id }}
                    {{ edit.igdb_id ? ' · IGDB id ' + edit.igdb_id : ' · added manually' }}
                    - these can’t be changed.
                </p>
            </div>
            <a class="mp-edit-close" :href="listUrl()" id="editClose" aria-label="Close without saving" @click.prevent="closeEdit">
                <span class="ap-icon ap-icon-close" aria-hidden="true"></span>
            </a>
        </div>

        <div class="notice is-error" role="alert" id="editNotice" tabindex="-1" :hidden="!editNotice"><span class="ap-icon ap-icon-error" aria-hidden="true"></span><p>{{ editNotice }}</p></div>

        <form id="editForm" method="post" action="/GamingStore/backend/admin/product_action.php" ref="editForm"
              enctype="multipart/form-data" novalidate @submit.prevent="saveEdit">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="product_id" :value="edit.product_id">
            <input type="hidden" name="return" :value="returnQuery">

            <div class="mp-edit-grid">
                <div class="mp-edit-main">
                    <div class="ap-field">
                        <label class="ap-label" for="editName">Game Name <span class="ap-req" aria-hidden="true">*</span></label>
                        <input type="text" id="editName" name="name" class="ap-input" maxlength="150" ref="editName"
                               v-model="edit.name" autocomplete="off" aria-required="true"
                               aria-describedby="editNameError" @input="clearError">
                        <p class="ap-error" id="editNameError" role="alert"></p>
                    </div>

                    <div class="mp-two">
                        <div class="ap-field">
                            <label class="ap-label" for="editPlatform">Platform <span class="ap-req" aria-hidden="true">*</span></label>
                            <select id="editPlatform" name="platform" class="ap-input" aria-required="true" ref="editPlatform"
                                    v-model="edit.platform" aria-describedby="editPlatformError" @change="clearError">
                                <option v-for="p in data.platforms" :key="p" :value="p">{{ p }}</option>
                            </select>
                            <p class="ap-error" id="editPlatformError" role="alert"></p>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="editAge">Age Rating <span class="ap-req" aria-hidden="true">*</span></label>
                            <select id="editAge" name="age_rating" class="ap-input" aria-required="true" ref="editAge"
                                    v-model="edit.age_rating" aria-describedby="editAgeError" @change="clearError">
                                <option value="">Choose</option>
                                <option v-for="a in data.ageRatings" :key="a" :value="a">{{ a }}</option>
                            </select>
                            <p class="ap-error" id="editAgeError" role="alert"></p>
                        </div>
                    </div>

                    <fieldset class="ap-field ap-fieldset" id="editConditionGroup" aria-describedby="editConditionError" ref="editConditionGroup"
                              @change="clearGroupError('editConditionGroup')">
                        <legend class="ap-label">Condition <span class="ap-req" aria-hidden="true">*</span></legend>
                        <div class="segmented ap-segmented">
                            <template v-for="(c, i) in data.conditions" :key="c">
                                <input type="radio" class="sr-only ap-seg-radio" name="condition_type"
                                       :id="'editCondition' + i" :value="c" v-model="edit.condition_type">
                                <label class="segmented-btn ap-seg-btn" :for="'editCondition' + i">{{ c }}</label>
                            </template>
                        </div>
                        <p class="ap-hint">Pre-order game released? Change it to New. PC games are Digital only.</p>
                        <p class="ap-error" id="editConditionError" role="alert"></p>
                    </fieldset>

                    <div class="mp-two">
                        <div class="ap-field">
                            <label class="ap-label ap-price-label" for="editPrice">Price <img class="riyal-icon" src="<?= e(RIYAL_ICON) ?>" alt="(SAR)"> <span class="ap-req" aria-hidden="true">*</span></label>
                            <div class="ap-input-wrap">
                                <img class="ap-input-icon ap-riyal" src="<?= e(RIYAL_ICON) ?>" alt="">
                                <input type="text" id="editPrice" name="price" class="ap-input ap-has-icon" inputmode="decimal" ref="editPrice"
                                       v-model="edit.price" autocomplete="off" aria-required="true"
                                       aria-describedby="editPriceError" @input="clearError">
                            </div>
                            <p class="ap-error" id="editPriceError" role="alert"></p>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="editStock">Stock Quantity <span class="ap-req" aria-hidden="true">*</span></label>
                            <input type="text" id="editStock" name="stock" class="ap-input" inputmode="numeric" ref="editStock"
                                   v-model="edit.stock" autocomplete="off" aria-required="true" :readonly="edit.condition_type === 'Digital'"
                                   aria-describedby="editStockError editStockHint" @input="clearError">
                            <p class="ap-hint" id="editStockHint" v-if="edit.condition_type === 'Digital'">The number of redeem codes left.
                                <a :href="data.codesUrl + '?product=' + edit.product_id">Manage codes</a></p>
                            <p class="ap-error" id="editStockError" role="alert"></p>
                        </div>
                    </div>

                    <fieldset class="ap-field ap-fieldset" id="editGenreGroup" aria-describedby="editGenresError" ref="editGenreGroup">
                        <legend class="ap-label">Genres</legend>
                        <div class="ap-platforms mp-genres">
                            <label class="ap-pf" v-for="g in data.genres" :key="g.id">
                                    <input type="checkbox" class="sr-only ap-pf-input" name="genres[]" :value="String(g.id)"
                                           :id="'editGenre' + g.id" v-model="edit.genres">
                                    <span class="ap-pf-btn">{{ g.name }}</span>
                                </label>
                        </div>
                        <p class="ap-error" id="editGenresError" role="alert"></p>
                    </fieldset>

                    <div class="ap-field">
                        <label class="ap-label" for="editDescription">Description</label>
                        <textarea id="editDescription" name="description" class="ap-input ap-textarea" rows="4" ref="editDescription"
                                  maxlength="2000" aria-describedby="editDescriptionError" v-model="edit.description" @input="clearError"></textarea>
                        <p class="ap-error" id="editDescriptionError" role="alert"></p>
                    </div>

                    <!-- who made and sells the game -->
                    <div class="mp-two">
                        <div class="ap-field">
                            <label class="ap-label" for="editDeveloper">Developer</label>
                            <input type="text" id="editDeveloper" name="developer" class="ap-input" maxlength="150" ref="editDeveloper"
                                   v-model="edit.developer" autocomplete="off" aria-describedby="editDeveloperError editCompanyHint" @input="clearError">
                            <p class="ap-error" id="editDeveloperError" role="alert"></p>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="editPublisher">Publisher</label>
                            <input type="text" id="editPublisher" name="publisher" class="ap-input" maxlength="150" ref="editPublisher"
                                   v-model="edit.publisher" autocomplete="off" aria-describedby="editPublisherError editCompanyHint" @input="clearError">
                            <p class="ap-error" id="editPublisherError" role="alert"></p>
                        </div>
                    </div>
                    <div class="ap-field ap-supporting">
                        <label class="ap-label" for="editSupporting">Supporting developers</label>
                        <input type="text" id="editSupporting" name="supporting_developers" class="ap-input" maxlength="150" ref="editSupporting"
                               v-model="edit.supporting_developers" autocomplete="off" aria-describedby="editSupportingError editCompanyHint" @input="clearError">
                        <p class="ap-error" id="editSupportingError" role="alert"></p>
                    </div>
                    <p class="ap-hint mp-company-hint" id="editCompanyHint">Separate more than one with commas, like "Valve, Nightdive Studios".</p>

                    <!-- shown in About This Game on the product page -->
                    <div class="mp-two">
                        <div class="ap-field">
                            <label class="ap-label" for="editModes">Game modes</label>
                            <input type="text" id="editModes" name="game_modes" class="ap-input" maxlength="150" ref="editModes" placeholder="Single player, Multiplayer"
                                   v-model="edit.game_modes" autocomplete="off" aria-describedby="editModesError" @input="clearError">
                            <p class="ap-error" id="editModesError" role="alert"></p>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="editPerspectives">Player perspectives</label>
                            <input type="text" id="editPerspectives" name="player_perspectives" class="ap-input" maxlength="150" ref="editPerspectives" placeholder="First person, Third person"
                                   v-model="edit.player_perspectives" autocomplete="off" aria-describedby="editPerspectivesError" @input="clearError">
                            <p class="ap-error" id="editPerspectivesError" role="alert"></p>
                        </div>
                    </div>

                    <div class="ap-field mp-date-field">
                        <label class="ap-label" for="editReleaseDate">Release date <span class="field-optional">(on this platform)</span></label>
                        <input type="date" id="editReleaseDate" name="release_date" class="ap-input" min="1970-01-01" max="2100-12-31" ref="editReleaseDate"
                               v-model="edit.release_date" aria-describedby="editReleaseDateError" @input="clearError">
                        <p class="ap-error" id="editReleaseDateError" role="alert"></p>
                    </div>

                    <!-- the IGDB screenshots -->
                    <!-- loads the game's screenshots on IGDB now, they are saved with Save -->
                    <fieldset class="ap-field ap-shots" v-if="edit.igdb_id">
                        <template v-if="edit.shotsDirty">
                            <input type="hidden" name="screenshots_sent" value="1">
                            <input type="hidden" name="screenshots_all[]" v-for="id in edit.shots" :key="'all-' + id" :value="id">
                        </template>
                        <legend class="ap-label">Screenshots <span class="field-optional" v-if="edit.shots.length">({{ edit.shotsShown.filter((id) => !brokenShots.includes(id)).length }} of {{ edit.shots.filter((id) => !brokenShots.includes(id)).length }} shown)</span></legend>
                        <p class="ap-hint" v-if="edit.shots.length">Click a picture to show or hide it. This changes every platform of this game. They load from IGDB.</p>
                        <p class="ap-hint" v-else>No screenshots saved for this game yet. Get them from IGDB, then pick the ones to show.</p>
                        <div class="ap-shot-grid" v-if="edit.shots.length">
                            <label :class="['ap-shot', { 'is-off': !edit.shotsShown.includes(id), 'is-broken': brokenShots.includes(id) }]" v-for="(id, i) in edit.shots" :key="id">
                                <input type="checkbox" class="ap-shot-check" name="screenshots_shown[]" :value="id" v-model="edit.shotsShown" @change="edit.shotsDirty = true">
                                <img :src="data.shotUrl + 't_screenshot_med/' + id + '.jpg'" alt="" loading="lazy" @error="brokenShots.push(id)">
                                <span class="ap-shot-mark" aria-hidden="true"></span>
                                <span class="sr-only">Show screenshot {{ i + 1 }} on the product page</span>
                                <button type="button" class="ap-shot-zoom" @click.prevent.stop="$refs.shotViewer.open(i)">
                                    <span class="sr-only">See screenshot {{ i + 1 }} bigger</span>
                                </button>
                            </label>
                        </div>
                        <div class="ap-shot-tools">
                            <button type="button" class="ap-shot-all" v-if="edit.shots.length" @click="toggleAllShots">
                                {{ edit.shotsShown.length === edit.shots.length ? 'Hide all' : 'Show all' }}
                            </button>
                            <button type="button" class="btn btn-secondary btn-sm ap-shot-load" :disabled="shotsLoading" @click="loadShotsFromIgdb">
                                {{ shotsLoading ? 'Asking IGDB…' : (edit.shots.length ? 'Refresh from IGDB' : 'Get from IGDB') }}
                            </button>
                        </div>
                        <p :class="['ap-shot-msg', { 'is-error': shotsMsg.error }]" role="status" aria-live="polite" v-if="shotsMsg.text">{{ shotsMsg.text }}</p>
                    </fieldset>

                    <!-- the IGDB trailers, saved with Save -->
                    <fieldset class="ap-field ap-shots" v-if="edit.igdb_id">
                        <template v-if="edit.videosDirty">
                            <input type="hidden" name="videos_sent" value="1">
                            <template v-for="(v, i) in edit.videos" :key="'v-' + v.id">
                                <input type="hidden" :name="'videos_all[' + i + '][id]'" :value="v.id">
                                <input type="hidden" :name="'videos_all[' + i + '][name]'" :value="v.name">
                            </template>
                        </template>
                        <legend class="ap-label">Trailers <span class="field-optional" v-if="edit.videos.length">({{ edit.videosShown.length }} of {{ edit.videos.length }} shown)</span></legend>
                        <p class="ap-hint" v-if="edit.videos.length">Click a trailer to show or hide it on every platform of this game. They play from YouTube.</p>
                        <p class="ap-hint" v-else>No trailers saved for this game yet. Get them from IGDB, then pick the ones to show.</p>
                        <div class="ap-shot-grid" v-if="edit.videos.length">
                            <label :class="['ap-shot ap-video', { 'is-off': !edit.videosShown.includes(v.id) }]" v-for="v in edit.videos" :key="v.id">
                                <input type="checkbox" class="ap-shot-check" name="videos_shown[]" :value="v.id" v-model="edit.videosShown" @change="edit.videosDirty = true">
                                <img :src="'https://i.ytimg.com/vi/' + encodeURIComponent(v.id) + '/mqdefault.jpg'" alt="" loading="lazy">
                                <span class="ap-shot-mark" aria-hidden="true"></span>
                                <span class="ap-video-name">{{ v.name || 'Trailer' }}</span>
                                <span class="sr-only">Show this trailer on the product page</span>
                                <a class="ap-video-watch" :href="'https://www.youtube.com/watch?v=' + v.id" target="_blank" rel="noopener" @click.stop>
                                    <span class="sr-only">Watch {{ v.name || 'the trailer' }} on YouTube</span>
                                </a>
                            </label>
                        </div>
                        <div class="ap-shot-tools">
                            <button type="button" class="ap-shot-all" v-if="edit.videos.length" @click="toggleAllVideos">
                                {{ edit.videosShown.length === edit.videos.length ? 'Hide all' : 'Show all' }}
                            </button>
                            <button type="button" class="btn btn-secondary btn-sm ap-shot-load" :disabled="videosLoading" @click="loadVideosFromIgdb">
                                {{ videosLoading ? 'Asking IGDB…' : (edit.videos.length ? 'Refresh from IGDB' : 'Get from IGDB') }}
                            </button>
                        </div>
                        <p :class="['ap-shot-msg', { 'is-error': videosMsg.error }]" role="status" aria-live="polite" v-if="videosMsg.text">{{ videosMsg.text }}</p>
                    </fieldset>

                    <!-- critic and player ratings: saved at once, not with Save -->
                    <fieldset class="ap-field mp-ratings" v-if="edit.igdb_id">
                        <legend class="ap-label">Ratings <span class="field-optional" v-if="edit.ratings && edit.ratings.updated">(updated {{ edit.ratings.updated }})</span></legend>
                        <div class="mp-rating-now" v-if="edit.ratings">
                            <p v-if="edit.ratings.critics"><strong>Critics (OpenCritic):</strong> {{ edit.ratings.critics.score }}/100
                                <span v-if="edit.ratings.critics.tier"> · {{ edit.ratings.critics.tier }}</span>
                                <span v-if="edit.ratings.critics.percent !== null"> · {{ edit.ratings.critics.percent }}% recommend</span>
                                <span v-if="edit.ratings.critics.count"> · {{ edit.ratings.critics.count.toLocaleString() }} reviews</span></p>
                            <p v-else><strong>Critics (OpenCritic):</strong> none yet</p>
                            <p v-if="edit.ratings.players"><strong>Players (Steam):</strong>
                                <span v-if="edit.ratings.players.desc">{{ edit.ratings.players.desc }} · </span>{{ edit.ratings.players.percent }}%
                                <span v-if="edit.ratings.players.total">of {{ edit.ratings.players.total.toLocaleString() }}</span></p>
                            <p v-else><strong>Players (Steam):</strong> none</p>
                            <p v-if="edit.ratings.community"><strong>Community (Steam):</strong>
                                {{ edit.ratings.community.news.length }} news<span v-if="edit.ratings.community.playersNow !== null"> · {{ edit.ratings.community.playersNow.toLocaleString() }} in game</span></p>
                        </div>
                        <p class="ap-hint" v-else>No ratings saved yet. Press Update ratings.</p>
                        <div class="mp-rating-ids">
                            <div>
                                <label class="ap-label" for="editOpenCritic">OpenCritic game <span class="field-optional">(id or link, only if the match is wrong)</span></label>
                                <input class="ap-input" id="editOpenCritic" v-model.trim="edit.ocInput" placeholder="https://opencritic.com/game/1548/…" autocomplete="off">
                            </div>
                            <div>
                                <label class="ap-label" for="editSteam">Steam app <span class="field-optional">(id or link, only if the match is wrong)</span></label>
                                <input class="ap-input" id="editSteam" v-model.trim="edit.steamInput" placeholder="https://store.steampowered.com/app/620/…" autocomplete="off">
                            </div>
                        </div>
                        <div class="ap-shot-tools">
                            <a class="ap-shot-all" v-if="edit.ratings && edit.ratings.critics && edit.ratings.critics.url" :href="edit.ratings.critics.url" target="_blank" rel="noopener">Open on OpenCritic</a>
                            <button type="button" class="btn btn-secondary btn-sm ap-shot-load" :disabled="ratingsBusy" @click="refreshRatings">
                                {{ ratingsBusy ? 'Asking OpenCritic and Steam…' : 'Update ratings' }}
                            </button>
                        </div>
                        <div :class="['ap-shot-msg', { 'is-error': ratingsMsg.error, 'is-warn': ratingsMsg.warn }]" role="status" aria-live="polite" v-if="ratingsMsg.text">
                            {{ ratingsMsg.text }}
                            <ul v-if="ratingsMsg.notes && ratingsMsg.notes.length"><li v-for="(n, i) in ratingsMsg.notes" :key="i">{{ n }}</li></ul>
                        </div>
                    </fieldset>
                </div>

                <div class="mp-edit-cover">
                    <span class="ap-label">Cover Image</span>
                    <img class="ap-cover-preview" id="editCoverPreview"
                         :src="coverPreview || edit.cover"
                         :alt="edit.originalName + ' - ' + edit.originalPlatform + ' cover'">
                    <div class="ap-dropzone">
                        <img class="ap-dropzone-icon" src="<?= ICON_URL ?>upload.svg" alt="">
                        <p class="ap-dropzone-text">Replace the cover (optional)</p>
                        <input type="file" id="editCover" name="cover" class="sr-only ap-file" ref="editCover"
                               accept="image/jpeg,image/png,image/webp" aria-describedby="editCoverError editCoverHint" @change="handleCover">
                        <label for="editCover" class="btn btn-secondary ap-browse">
                            Browse Files<span class="sr-only"> - new cover image (JPG, PNG or WebP, up to 2 MB)</span>{{ ' ' }}
                        </label>
                        <p class="ap-hint" id="editCoverHint" aria-live="polite">{{ coverHint }}</p>
                        <button type="button" class="ap-link-btn" id="editCoverReset" :hidden="!coverPreview" @click="keepCover">Keep the current cover</button>
                    </div>
                    <p class="ap-error" id="editCoverError" role="alert"></p>
                </div>
            </div>

            <div class="modal-actions">
                <a class="btn btn-secondary" :href="listUrl()" @click.prevent="closeEdit">Cancel</a>
                <button type="submit" class="btn btn-primary" id="editSave" :disabled="saving">{{ saving ? 'Saving…' : 'Save changes' }}</button>
            </div>
        </form>
    </div>
</div>
</teleport>
    </main>
<?php require __DIR__ . '/../components/page-data.php'; ?>
</div>

</body>
</html>
<?php // Author: Faisal Abdulaziz Alhajri ?>
