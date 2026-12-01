<?php
// add prodcut
// Name : NASSER TURKI WAHBU 

require_once __DIR__ . '/../../backend/includes/admin_page.php';

// Add Product is console-only
$addPlatforms = ADD_PLATFORMS;

// The 23 pre-seeded IGDB genres
$genres = $pdo->query('SELECT genre_id, genre_name FROM genres ORDER BY genre_name')->fetchAll();

$pageTitle = 'Add Product';
$pageType  = 'admin';
$pageScript = 'add-product';
$activeNav = 'add-product';


release_session();   

// start the igdb(node) service if it isn't running yet
// from includes/function.php
igdb_service_start();

// signed pass for the igdb service, made first so .env is loaded
$igdbPass = igdb_pass();

// Everything from PHP
$pageData = [
    'igdbUrl'          => getenv('IGDB_SERVICE_URL') ?: 'http://127.0.0.1:3000',
    'igdbPass'         => $igdbPass,
    'importUrl'        => '/GamingStore/backend/admin/igdb_import.php',
    'startUrl'         => '/GamingStore/backend/admin/igdb_start.php',
    'manageUrl'        => '/GamingStore/frontend/admin/manage-products.php',
    'placeholderCover' => cover_url(null),
    'shotUrl'          => SCREENSHOT_URL,
    'ratingsUrl'       => '/GamingStore/backend/admin/ratings_refresh.php',
    'platforms'        => $addPlatforms,
    'ageRatings'       => AGE_RATINGS,
    'conditions'       => CONDITION_TYPES,
    'digitalOnly'      => DIGITAL_ONLY_PLATFORMS,
    'maxCoverBytes'    => 2 * 1024 * 1024,
    'genres'           => array_map(
        fn($g) => ['id' => (int) $g['genre_id'], 'name' => $g['genre_name']],
        $genres
    ),
    'searchGenres'     => [
        'g31' => 'Adventure', 'g33' => 'Arcade', 'g35' => 'Card & Board Game', 'g4' => 'Fighting',
        'g25' => 'Hack and slash/Beat \'em up', 'g32' => 'Indie', 'g36' => 'MOBA', 'g7' => 'Music', 'g30' => 'Pinball',
        'g8' => 'Platform', 'g2' => 'Point-and-click', 'g9' => 'Puzzle', 'g26' => 'Quiz/Trivia', 'g10' => 'Racing',
        'g11' => 'Real Time Strategy (RTS)', 'g12' => 'Role-playing (RPG)', 'g5' => 'Shooter', 'g13' => 'Simulator',
        'g14' => 'Sport', 'g15' => 'Strategy', 'g24' => 'Tactical', 'g16' => 'Turn-based strategy (TBS)', 'g34' => 'Visual Novel',
    ],
    'searchThemes'     => [
        't1' => 'Action', 't28' => 'Business', 't27' => 'Comedy', 't31' => 'Drama', 't34' => 'Educational', 't17' => 'Fantasy',
        't22' => 'Historical', 't19' => 'Horror', 't35' => 'Kids', 't43' => 'Mystery', 't32' => 'Non-fiction', 't38' => 'Open world',
        't40' => 'Party', 't44' => 'Romance', 't33' => 'Sandbox', 't18' => 'Science fiction', 't23' => 'Stealth', 't21' => 'Survival',
        't20' => 'Thriller', 't39' => 'Warfare', 't41' => '4X',
    ],
    'gameTypes'        => ['main' => 'Main games only', 'remake' => 'Remakes & remasters', 'expansion' => 'Expansions',
                           'bundle' => 'Bundles', 'port' => 'Ports'],
    'gameModes'        => ['1' => 'Single player', '2' => 'Multiplayer', '3' => 'Co-operative', '4' => 'Split screen',
                           '5' => 'MMO', '6' => 'Battle Royale'],
    'sorts'            => ['best' => 'Best match', 'popular' => 'Most popular'],
    'maxYear'          => (int) date('Y') + 5,
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../components/header.php'; ?>
</head>
<body class="admin-page ap-page">

<div class="app">
<?php require __DIR__ . '/../components/admin-sidebar.php'; ?>

    <main class="content ap-content" id="main" v-cloak>
        <header class="page-header">
            <div>
                <h1>Add New Product</h1>
                <p>Search for a game, then review and save it to your catalog.</p>
            </div>
        </header>

        <!-- success message after a save -->
        <div class="ap-notice is-success" id="pageMessage" role="status" tabindex="-1" ref="pageMessage" :hidden="!saved"><template v-if="saved"><p>{{ saved.message }}<template v-if="saved.price"> Price: <span v-html="priceHtml(saved.price)"></span></template></p><a :href="data.manageUrl">View it in Manage Products</a><template v-if="saved.codesUrl"> · <a :href="saved.codesUrl">Add redeem codes</a></template><p class="ap-hint">{{ saved.tip }}</p><div :class="['ap-shot-msg', { 'is-error': ratingsMsg.error, 'is-warn': ratingsMsg.warn }]" v-if="ratingsMsg">{{ ratingsMsg.text }}<ul v-if="ratingsMsg.notes.length"><li v-for="(n, i) in ratingsMsg.notes" :key="i">{{ n }}</li></ul></div></template></div>

        <!-- igdb search -->
        <section class="card ap-panel ap-search-card" aria-labelledby="searchHeading">
            <h2 id="searchHeading" class="sr-only">Search for a game</h2>

            <form id="searchForm" role="search" novalidate @submit.prevent="onSearch">
                <div class="ap-search-row">
                    <label for="igdbQuery" class="sr-only">Search by game name</label>
                    <div class="ap-input-wrap">
                        <img class="ap-input-icon" src="<?= ICON_URL ?>search.svg" alt="">
                        <input type="search" id="igdbQuery" name="q" class="ap-input ap-has-icon" ref="queryInput"
                               placeholder='Search games - e.g. "zelda"' maxlength="100" v-model="query"
                               autocomplete="off" aria-describedby="igdbQueryError" @input="clearIfFilled">
                    </div>
                    <button type="submit" class="btn btn-primary" id="searchBtn" :disabled="busy === 'search'">{{ busy === 'search' ? 'Searching…' : 'Search' }}</button>
                    <!-- empties the box and the results -->
                    <button type="button" class="btn btn-secondary" id="clearSearchBtn" v-if="query || showResults || searchError" @click="clearSearch">Clear</button>
                </div>
                <p class="ap-error" id="igdbQueryError" role="alert"></p>

                <div class="flex flex-wrap items-center justify-between gap-x-5 gap-y-2 mt-3">
                    <button type="button" class="ap-link-btn ap-filter-toggle" id="filterToggle" aria-controls="searchFilters"
                            :aria-expanded="filtersOpen ? 'true' : 'false'" @click="filtersOpen = !filtersOpen">
                        <img src="<?= ICON_URL ?>filter.svg" alt="">{{ filtersOpen ? 'Hide filters' : 'Filters' }}<span class="ap-filter-count" v-if="filterCount">{{ filterCount }}</span>
                    </button>
                    <button type="button" class="ap-link-btn" id="manualBtn" @click="startManual">
                        Can't find it? Add the product manually
                    </button>
                </div>

                <div class="ap-filters" id="searchFilters" v-show="filtersOpen">
                    <p class="ap-hint ap-filters-intro">Filters work with or without a game name. The store's hidden games stay hidden.</p>
                    <div class="ap-filter-grid">
                        <div class="ap-field">
                            <label class="ap-label" for="filterPlatform">Platform</label>
                            <select id="filterPlatform" class="ap-input ap-select" ref="filterPlatform" v-model="filters.platform">
                                <option value="">Any platform</option>
                                <option v-for="p in data.platforms" :key="p" :value="p">{{ p }}</option>
                            </select>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="filterGenre">Genre or theme</label>
                            <select id="filterGenre" class="ap-input ap-select" ref="filterGenre" v-model="filters.genre">
                                <option value="">Any genre</option>
                                <optgroup label="Genres">
                                    <option v-for="(name, key) in data.searchGenres" :key="key" :value="key">{{ name }}</option>
                                </optgroup>
                                <optgroup label="Themes">
                                    <option v-for="(name, key) in data.searchThemes" :key="key" :value="key">{{ name }}</option>
                                </optgroup>
                            </select>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="filterType">Game type</label>
                            <select id="filterType" class="ap-input ap-select" ref="filterType" v-model="filters.type">
                                <option value="">All types</option>
                                <option v-for="(name, key) in data.gameTypes" :key="key" :value="key">{{ name }}</option>
                            </select>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="filterMode">Game mode</label>
                            <select id="filterMode" class="ap-input ap-select" ref="filterMode" v-model="filters.gmode">
                                <option value="">Any mode</option>
                                <option v-for="(name, key) in data.gameModes" :key="key" :value="key">{{ name }}</option>
                            </select>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="filterCompany">Developer or publisher</label>
                            <input type="text" id="filterCompany" class="ap-input" ref="filterCompany" maxlength="60" autocomplete="off"
                                   placeholder="e.g. Capcom" v-model="filters.company" aria-describedby="filterCompanyError" @input="clearIfFilled">
                            <p class="ap-error" id="filterCompanyError" role="alert"></p>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="filterSort">Sort by</label>
                            <select id="filterSort" class="ap-input ap-select" ref="filterSort" v-model="filters.sort">
                                <option v-for="(name, key) in data.sorts" :key="key" :value="key">{{ name }}</option>
                            </select>
                        </div>
                        <fieldset class="ap-field ap-fieldset ap-filter-years">
                            <legend class="ap-label">Release year</legend>
                            <div class="ap-year-row">
                                <label class="sr-only" for="filterFrom">From year</label>
                                <input type="text" id="filterFrom" class="ap-input" ref="filterFrom" inputmode="numeric" maxlength="4" placeholder="From"
                                       v-model.trim="filters.from" :disabled="filters.upcoming" aria-describedby="filterFromError" @input="clearError">
                                <span class="ap-year-dash" aria-hidden="true">–</span>
                                <label class="sr-only" for="filterTo">To year</label>
                                <input type="text" id="filterTo" class="ap-input" ref="filterTo" inputmode="numeric" maxlength="4" placeholder="To"
                                       v-model.trim="filters.to" :disabled="filters.upcoming" aria-describedby="filterToError" @input="clearError">
                                <label class="ap-upcoming">
                                    <input type="checkbox" class="ex-check" id="filterUpcoming" v-model="filters.upcoming" @change="clearYearErrors">
                                    Not released yet
                                </label>
                            </div>
                            <p class="ap-error" id="filterFromError" role="alert"></p>
                            <p class="ap-error" id="filterToError" role="alert"></p>
                        </fieldset>
                    </div>
                    <p class="ap-error" id="filterError" role="alert">{{ filterError }}</p>
                    <div class="ap-filter-actions">
                        <button type="button" class="btn btn-secondary btn-sm" id="clearFiltersBtn" v-if="filterCount || filters.sort !== 'best'" @click="clearFilters">Clear filters</button>
                        <button type="submit" class="btn btn-primary btn-sm" :disabled="busy === 'search'">Search with filters</button>
                    </div>
                </div>
            </form>

            <!-- IGDB down or no internet -->
            <div class="ap-notice is-error" id="searchMessage" role="alert" :hidden="!searchError">
                <p id="searchMessageText">{{ searchError }}</p>
                <button type="button" class="btn btn-secondary" id="searchManualBtn" @click="startManual">Add the product manually</button>
            </div>
        </section>

        <p class="sr-only" id="searchStatus" role="status" aria-live="polite">{{ searchStatus }}</p>

        <section class="ap-results" id="resultsSection" aria-labelledby="resultsHeading" :hidden="!showResults">
            <h2 class="ap-section-title" id="resultsHeading">{{ lastQuery ? 'Results for "' + lastQuery + '"' : 'Results' }}</h2>
            <p class="ap-hint ap-filter-summary" id="resultsFilters" v-if="lastFilterText">Filters: {{ lastFilterText }}</p>
            <p class="ap-hint" id="resultsNote">{{ resultsNote }}</p>
            <ul class="ap-results-grid is-reveal" id="resultsList" role="list" ref="resultsList" :key="searchId" :aria-busy="busy ? 'true' : null"><li v-for="(game, i) in results" :key="game.igdb_id" :style="{ '--i': i < batchStart ? 0 : Math.min(i - batchStart, 14) }"><button type="button" class="ap-result" :data-igdb-id="game.igdb_id" :aria-pressed="selected && selected.igdb_id === game.igdb_id ? 'true' : 'false'" @click="selectGame(game)"><img class="ap-result-cover" alt="" loading="lazy" :src="game.cover_url || data.placeholderCover" @error="coverFallback" @load="coverLoaded"><span class="ap-result-name">{{ game.name }}</span><span class="ap-result-meta">{{ cardMeta(game) }}</span><span class="ap-result-badge" :hidden="!game.preorder">Pre-order</span></button></li></ul>
            <div class="flex justify-center mt-4">
                <button type="button" class="btn btn-secondary" id="loadMoreBtn" :hidden="!hasMore" :disabled="busy === 'more'" @click="runSearch(true)">{{ busy === 'more' ? 'Loading…' : 'Load more results' }}</button>
            </div>
        </section>

        <!-- prodcut form -->
        <section class="card ap-panel ap-form-card" id="productSection" aria-labelledby="formHeading" ref="productSection" :hidden="!formOpen">
            <form id="productForm" action="/GamingStore/backend/admin/igdb_import.php" method="post" ref="form"
                  enctype="multipart/form-data" novalidate @submit.prevent="save">
                <?= csrf_field() ?>

                <h2 class="ap-form-title" id="formHeading" tabindex="-1" ref="formHeading">{{ formHeading }}</h2>
                <p class="ap-hint" id="formModeNote">{{ formModeNote }}</p>
                <p class="ap-hint mt-1! mx-0! mb-0!">Fields marked <span class="ap-req" aria-hidden="true">*</span><span class="sr-only">with an asterisk</span> are required.</p>

                <div class="ap-notice is-error" id="formMessage" role="alert" tabindex="-1" ref="formMessage" :hidden="!formMessage">{{ formMessage }}</div>

                <input type="hidden" name="igdb_id" id="igdbId" :value="selected ? selected.igdb_id : ''">

                <div class="ap-form-grid">
                    <div class="ap-form-main">
                        <!-- game name -->
                        <div class="ap-field">
                            <label class="ap-label" for="productName">Game Name <span class="ap-req" aria-hidden="true">*</span></label>
                            <input type="text" id="productName" name="name" class="ap-input" ref="nameInput" v-model="form.name"
                                   maxlength="150" autocomplete="off" aria-required="true" aria-describedby="productNameError" @input="clearError">
                            <p class="ap-error" id="productNameError" role="alert"></p>
                        </div>

                        <!-- Platforms -->
                        <fieldset class="ap-field ap-fieldset" id="platformGroup" aria-describedby="platformError" ref="platformGroup">
                            <legend class="ap-label">Platforms <span class="ap-req" aria-hidden="true">*</span></legend>
                            <div class="ap-platforms" id="platformList" ref="platformList"><label class="ap-pf" v-for="(p, i) in platformList" :key="p.value"><input type="checkbox" class="sr-only ap-pf-input" name="platforms[]" :id="'platform' + i" :value="p.value" v-model="form.platforms" @change="onPlatformChange"><span class="ap-pf-btn"><span class="ap-pf-name">{{ p.value }}</span><span class="ap-pf-tag" :hidden="!p.preorder">Pre-order</span></span></label></div>
                            <p class="ap-hint" id="platformHint">{{ platformHint }}</p>
                            <p class="ap-error" id="platformError" role="alert"></p>
                        </fieldset>

                        <!-- Genres -->
                        <div class="ap-field">
                            <label class="ap-label" for="genres">Genres</label>
                            <select id="genres" name="genres[]" class="ap-input" multiple aria-describedby="genreError" ref="genreSelect"
                                    v-model="form.genres" @change="clearError">
                                <option v-for="g in data.genres" :key="g.id" :value="String(g.id)">{{ g.name }}</option>
                            </select>
                            <p class="ap-error" id="genreError" role="alert"></p>
                        </div>

                        <!-- description -->
                        <div class="ap-field">
                            <label class="ap-label" for="description">Description</label>
                            <textarea id="description" name="description" class="ap-input ap-textarea" ref="descInput" v-model="form.description"
                                      rows="4" maxlength="2000" aria-describedby="descriptionError" @input="clearError"></textarea>
                            <p class="ap-error" id="descriptionError" role="alert"></p>
                        </div>

                        <!-- developer and publisher, filled from IGDB -->
                        <div class="ap-two">
                            <div class="ap-field">
                                <label class="ap-label" for="developer">Developer</label>
                                <input type="text" id="developer" name="developer" class="ap-input" ref="developerInput" v-model="form.developer"
                                       maxlength="150" autocomplete="off" aria-describedby="developerError companyHint" @input="clearError">
                                <p class="ap-error" id="developerError" role="alert"></p>
                            </div>
                            <div class="ap-field">
                                <label class="ap-label" for="publisher">Publisher</label>
                                <input type="text" id="publisher" name="publisher" class="ap-input" ref="publisherInput" v-model="form.publisher"
                                       maxlength="150" autocomplete="off" aria-describedby="publisherError companyHint" @input="clearError">
                                <p class="ap-error" id="publisherError" role="alert"></p>
                            </div>
                        </div>
                        <div class="ap-field ap-supporting">
                            <label class="ap-label" for="supporting">Supporting developers</label>
                            <input type="text" id="supporting" name="supporting_developers" class="ap-input" ref="supportingInput" v-model="form.supporting"
                                   maxlength="150" autocomplete="off" aria-describedby="supportingError companyHint" @input="clearError">
                            <p class="ap-error" id="supportingError" role="alert"></p>
                        </div>
                        <p class="ap-hint ap-company-hint" id="companyHint">Separate more than one with commas, like "Valve, Nightdive Studios".</p>

                        <!-- game modes and player perspectives, shown in About This Game -->
                        <div class="ap-two ap-modes">
                            <div class="ap-field">
                                <label class="ap-label" for="gameModes">Game modes</label>
                                <input type="text" id="gameModes" name="game_modes" class="ap-input" ref="modesInput" v-model="form.modes"
                                       maxlength="150" autocomplete="off" placeholder="Single player, Multiplayer" aria-describedby="gameModesError" @input="clearError">
                                <p class="ap-error" id="gameModesError" role="alert"></p>
                            </div>
                            <div class="ap-field">
                                <label class="ap-label" for="perspectives">Player perspectives</label>
                                <input type="text" id="perspectives" name="player_perspectives" class="ap-input" ref="perspectivesInput" v-model="form.perspectives"
                                       maxlength="150" autocomplete="off" placeholder="First person, Third person" aria-describedby="perspectivesError" @input="clearError">
                                <p class="ap-error" id="perspectivesError" role="alert"></p>
                            </div>
                        </div>

                        <!-- release date: each platform keeps its own IGDB date, the box is for the ones IGDB has no date for -->
                        <div class="ap-field">
                            <span class="ap-label" v-if="!needsReleaseBox">Release date</span>
                            <label class="ap-label" for="releaseDate" v-else>Release date <span class="field-optional">{{ igdbDates.length ? '(for ' + noDatePlatforms.join(', ') + ')' : '(optional)' }}</span></label>
                            <p class="ap-hint ap-dates" v-if="igdbDates.length">{{ igdbDates.join(' · ') }}</p>
                            <input type="date" id="releaseDate" name="release_date" class="ap-input ap-date" min="1970-01-01" max="2100-12-31" ref="releaseInput"
                                   v-model="form.releaseDate" aria-describedby="releaseDateError" v-show="needsReleaseBox" @input="clearError">
                            <p class="ap-error" id="releaseDateError" role="alert"></p>
                        </div>

                        <!-- IGDB screenshots: tick the ones the product page shows, only their codes are saved -->
                        <fieldset class="ap-field ap-shots" v-if="selected && shots.length">
                            <legend class="ap-label">Screenshots <span class="field-optional">({{ shotsShown.length }} of {{ shots.length }} shown on the product page)</span></legend>
                            <p class="ap-hint">From IGDB. Click a picture to show or hide it. They load from IGDB, only their codes are saved.</p>
                            <div class="ap-shot-grid">
                                <label :class="['ap-shot', { 'is-off': !shotsShown.includes(id) }]" v-for="(id, i) in shots" :key="id">
                                    <input type="checkbox" class="ap-shot-check" :value="id" v-model="shotsShown">
                                    <img :src="data.shotUrl + 't_screenshot_med/' + id + '.jpg'" alt="" loading="lazy" @error="dropShot(id)">
                                    <span class="ap-shot-mark" aria-hidden="true"></span>
                                    <span class="sr-only">Show screenshot {{ i + 1 }} on the product page</span>
                                    <button type="button" class="ap-shot-zoom" @click.prevent.stop="$refs.shotViewer.open(i)">
                                        <span class="sr-only">See screenshot {{ i + 1 }} bigger</span>
                                    </button>
                                </label>
                            </div>
                            <button type="button" class="ap-shot-all" @click="shotsShown = shotsShown.length === shots.length ? [] : [...shots]">
                                {{ shotsShown.length === shots.length ? 'Hide all' : 'Show all' }}
                            </button>
                            <gs-shot-viewer ref="shotViewer" :shots="shots" v-model:shown="shotsShown" :url="data.shotUrl"></gs-shot-viewer>
                        </fieldset>

                        <!-- IGDB trailers (YouTube): tick the ones the product page shows -->
                        <fieldset class="ap-field ap-shots" v-if="selected && videos.length">
                            <legend class="ap-label">Trailers <span class="field-optional">({{ videosShown.length }} of {{ videos.length }} shown on the product page)</span></legend>
                            <p class="ap-hint">From IGDB, they play from YouTube. Click one to show or hide it.</p>
                            <div class="ap-shot-grid">
                                <label :class="['ap-shot ap-video', { 'is-off': !videosShown.includes(v.id) }]" v-for="v in videos" :key="v.id">
                                    <input type="checkbox" class="ap-shot-check" :value="v.id" v-model="videosShown">
                                    <img :src="videoThumb(v.id)" alt="" loading="lazy">
                                    <span class="ap-shot-mark" aria-hidden="true"></span>
                                    <span class="ap-video-name">{{ v.name || 'Trailer' }}</span>
                                    <span class="sr-only">Show this trailer on the product page</span>
                                    <a class="ap-video-watch" :href="'https://www.youtube.com/watch?v=' + v.id" target="_blank" rel="noopener" @click.stop>
                                        <span class="sr-only">Watch {{ v.name || 'the trailer' }} on YouTube</span>
                                    </a>
                                </label>
                            </div>
                            <button type="button" class="ap-shot-all" @click="videosShown = videosShown.length === videos.length ? [] : videos.map((v) => v.id)">
                                {{ videosShown.length === videos.length ? 'Hide all' : 'Show all' }}
                            </button>
                        </fieldset>
                    </div>

                    <!-- Cover preview and optional manual upload -->
                    <div class="ap-form-cover">
                        <span class="ap-label" id="coverLabel">Cover Image <span class="ap-req" id="coverReq" aria-hidden="true" :hidden="!!(selected && selected.cover_url)">*</span></span>
                        <img class="ap-cover-preview" id="coverPreview" :src="coverSrc" :alt="coverAlt" @error="coverFallback" @load="coverLoaded">

                        <div :class="['ap-dropzone', { 'is-dragging': dragging }]" id="dropZone"
                             @dragenter.prevent="dragging = true" @dragover.prevent="dragging = true"
                             @dragleave.prevent="dragging = false" @drop.prevent="onDrop">
                            <img class="ap-dropzone-icon" src="<?= ICON_URL ?>upload.svg" alt="">
                            <p class="ap-dropzone-text" id="dropZoneText">Drag &amp; drop to override cover, or</p>
                            <input type="file" id="cover" name="cover" class="sr-only ap-file" ref="coverInput"
                                   accept="image/jpeg,image/png,image/webp" aria-describedby="coverError" @change="handleCoverFile">
                            <label for="cover" class="btn btn-secondary ap-browse">
                                Browse Files<span class="sr-only"> upload your own cover (JPG, PNG or WebP, up to 2 MB)</span>{{ ' ' }}
                            </label>
                            <p class="ap-hint" id="coverFileName" aria-live="polite">{{ coverFileName }}</p>
                            <button type="button" class="ap-link-btn" id="coverReset" :hidden="!uploadUrl" @click="resetCover">{{ selected && selected.cover_url ? 'Use the game cover instead' : 'Remove uploaded image' }}</button>
                        </div>
                        <p class="ap-error" id="coverError" role="alert"></p>
                    </div>
                </div>

                <hr class="ap-divider">

                <!-- 2 or more platforms: a price and a stock for each one (each platform is its own product) -->
                <fieldset class="ap-field ap-fieldset ap-pp" v-if="multiPrice">
                    <legend class="ap-label">Price, stock and condition for each platform <span class="ap-req" aria-hidden="true">*</span></legend>
                    <p class="ap-hint">Each platform is saved as its own product with its own price, stock and condition.
                        <button type="button" class="ap-link-btn ap-pp-copy" @click="copyFirstRow">Use the first row for all</button></p>
                    <table class="ap-pp-table">
                        <thead>
                            <tr><th scope="col">Platform</th><th scope="col">Price <img class="riyal-icon" src="<?= e(RIYAL_ICON) ?>" alt="(SAR)"></th><th scope="col">Stock Quantity</th><th scope="col">Condition</th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="(p, i) in tickedNames" :key="p">
                                <th scope="row">{{ p }}</th>
                                <td data-label="Price">
                                    <div class="ap-input-wrap" v-if="perPlatform[p]">
                                        <img class="ap-input-icon ap-riyal" src="<?= e(RIYAL_ICON) ?>" alt="">
                                        <input type="text" class="ap-input ap-has-icon ap-pp-input ap-pp-price" :id="'ppPrice' + i" :name="'prices[' + p + ']'"
                                               v-model="perPlatform[p].price" inputmode="decimal" placeholder="49.99" autocomplete="off"
                                               :aria-label="'Price for ' + p" aria-required="true" :aria-describedby="'ppPrice' + i + 'Error'" @input="clearError">
                                    </div>
                                    <p class="ap-error" :id="'ppPrice' + i + 'Error'" role="alert"></p>
                                </td>
                                <td data-label="Stock Quantity">
                                    <input type="text" class="ap-input ap-pp-input ap-pp-stock" :id="'ppStock' + i" :name="'stocks[' + p + ']'"
                                           v-if="perPlatform[p] && perPlatform[p].condition !== 'Digital'"
                                           v-model="perPlatform[p].stock" inputmode="numeric" placeholder="12" autocomplete="off"
                                           :aria-label="'Stock quantity for ' + p" aria-required="true" :aria-describedby="'ppStock' + i + 'Error'" @input="clearError">
                                    <span class="ap-pp-codes" v-else-if="perPlatform[p]">Redeem codes</span>
                                    <p class="ap-error" :id="'ppStock' + i + 'Error'" role="alert"></p>
                                </td>
                                <td data-label="Condition">
                                    <select class="ap-input ap-select ap-pp-input ap-pp-cond" :id="'ppCond' + i" :name="'conditions[' + p + ']'" v-if="perPlatform[p]"
                                            v-model="perPlatform[p].condition" :aria-label="'Condition for ' + p" aria-required="true"
                                            :aria-describedby="'ppCond' + i + 'Error'" @change="clearError">
                                        <option value="" v-if="conditionsFor(p).length > 1">Choose</option>
                                        <option v-for="c in conditionsFor(p)" :key="c" :value="c">{{ c }}</option>
                                    </select>
                                    <p class="ap-error" :id="'ppCond' + i + 'Error'" role="alert"></p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </fieldset>

                <div :class="['ap-details-grid', { 'is-two': multiPrice }]">
                    <div class="ap-field" v-if="!multiPrice">
                        <label class="ap-label ap-price-label" for="price">Price <img class="riyal-icon" src="<?= e(RIYAL_ICON) ?>" alt="(SAR)"> <span class="ap-req" aria-hidden="true">*</span></label>
                        <div class="ap-input-wrap">
                            <img class="ap-input-icon ap-riyal" src="<?= e(RIYAL_ICON) ?>" alt="">
                            <input type="text" id="price" name="price" class="ap-input ap-has-icon" ref="priceInput" v-model="form.price"
                                   inputmode="decimal" placeholder="49.99" autocomplete="off"
                                   aria-required="true" aria-describedby="priceError" @input="clearError">
                        </div>
                        <p class="ap-error" id="priceError" role="alert"></p>
                    </div>

                    <div class="ap-field" v-if="!multiPrice && form.condition === 'Digital'">
                        <span class="ap-label">Stock Quantity</span>
                        <p class="ap-hint ap-codes-note">Digital games are sold with redeem codes. The stock is the number of codes left, add them in Redeem Codes after saving.</p>
                    </div>

                    <div class="ap-field" v-else-if="!multiPrice">
                        <label class="ap-label" for="stock">Stock Quantity <span class="ap-req" aria-hidden="true">*</span></label>
                        <input type="text" id="stock" name="stock" class="ap-input" ref="stockInput" v-model="form.stock"
                               inputmode="numeric" placeholder="12" autocomplete="off"
                               aria-required="true" aria-describedby="stockError" @input="clearError">
                        <p class="ap-error" id="stockError" role="alert"></p>
                    </div>

                    <fieldset :class="['ap-field ap-fieldset', { 'is-locked': conditionLocked }]" id="conditionGroup" aria-describedby="conditionError" ref="conditionGroup"
                              v-if="!multiPrice">
                        <legend class="ap-label">Condition <span class="ap-req" aria-hidden="true">*</span></legend>
                        <div class="segmented ap-segmented">
                            <template v-for="(c, i) in data.conditions" :key="c">
                                <input type="radio" class="sr-only ap-seg-radio" name="condition_type" :disabled="conditionDisabled[c]"
                                       :id="'condition' + i" :value="c" v-model="form.condition" @change="clearGroupError('conditionGroup')">
                                <label class="segmented-btn ap-seg-btn" :for="'condition' + i">{{ c }}</label>
                            </template>
                        </div>
                        <p class="ap-hint" id="conditionHint">{{ conditionHint }}</p>
                        <p class="ap-error" id="conditionError" role="alert"></p>
                    </fieldset>

                    <div class="ap-field">
                        <label class="ap-label" for="ageRating">Age Rating <span class="ap-req" aria-hidden="true">*</span></label>
                        <select id="ageRating" name="age_rating" class="ap-input ap-select" ref="ageSelect" v-model="form.age"
                                aria-required="true" aria-describedby="ageRatingError" @change="clearError">
                            <option value="">Choose</option>
                            <option v-for="a in data.ageRatings" :key="a" :value="a">{{ a }}</option>
                        </select>
                        <p class="ap-error" id="ageRatingError" role="alert"></p>
                    </div>
                </div>

                <div class="ap-actions">
                    <button type="button" class="btn btn-secondary" id="cancelBtn" @click="cancel">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="saveBtn" :disabled="saving">{{ saving ? 'Saving…' : 'Save Product' }}</button>
                </div>
            </form>
        </section>
    </main>
<?php require __DIR__ . '/../components/page-data.php'; ?>
</div>

</body>
</html>
