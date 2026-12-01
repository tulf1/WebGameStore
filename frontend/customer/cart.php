<?php
// Author: <FAHAD ALGHAMDI> 

//  cart
require_once __DIR__ . '/../../backend/includes/customer_identity.php';
require_once __DIR__ . '/../../backend/includes/cart_lines.php';

$cart = cart_lines($pdo);
cart_sync_prices($cart['lines']);

$pageTitle  = 'Shopping Cart';
$pageType   = 'customer';
$pageNoindex = true;   // personal page, kept out of search results
$pageScript = 'cart';
$activeNav  = '';
$actionUrl  = '/GamingStore/backend/customer/cart_action.php';

$pageData = $cart;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../components/header.php'; ?>
</head>
<body class="store-page">
<div id="app" v-cloak>
<?php require __DIR__ . '/../components/navbar.php'; ?>

<main id="main" class="container store-section">
    <h1 class="page-title" id="cartTitle" tabindex="-1">Shopping Cart</h1>

    <p :class="['page-flash', { 'is-error': flash.isError }]" :role="flash.isError ? 'alert' : 'status'" v-if="flash">{{ flash.text }}</p>

    <div class="empty-state mt-2" id="cartEmpty" :hidden="rows.length > 0">
        <p class="empty-title">Your cart is empty</p>
        <p>Find your next game in the store and add it to your cart.</p>
        <a class="btn btn-primary" id="cartEmptyLink" href="/GamingStore/index.php" ref="cartEmptyLink">Back to the store</a>
    </div>

    <template v-if="rows.length">
    <div class="cart-layout" id="cartLayout">
        <div class="cart-main">
            <table class="cart-table" id="cartTable">
                <caption class="sr-only">Games in your cart</caption>
                <thead>
                    <tr>
                        <th scope="col">Game</th>
                        <th scope="col">Price</th>
                        <th scope="col">Quantity</th>
                        <th scope="col">Total</th>
                        <th scope="col"><span class="sr-only">Remove</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.id" :class="'cart-row is-' + rowState(row)" :data-product-id="row.id" :aria-busy="row.busy ? 'true' : null">
                        <td class="cart-game-cell">
                            <div class="cart-game">
                                <img :src="row.cover" :alt="row.name + ' - ' + row.platform + ' cover'" width="64" height="85">
                                <div class="grid gap-2 min-w-0">
                                    <span class="cart-name" v-if="row.state === 'gone'">{{ row.name }}</span>
                                    <a class="cart-name" :href="'/GamingStore/frontend/customer/product-detail.php?id=' + row.id" v-else>{{ row.name }}</a>
                                    <span class="tag-row">
                                        <span class="tag tag-platform">{{ row.platform }}</span>
                                        <span :class="'tag tag-cond tag-' + row.condition.toLowerCase()" v-if="row.condition !== ''">{{ row.condition }}</span>
                                    </span>
                                    <p class="cart-note" :id="'cartNote' + row.id" role="alert">{{ rowNote(row) }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="cart-unit"><span class="cell-label" aria-hidden="true">Price</span><span v-html="priceHtml(row.price)"></span></td>
                        <td class="cart-qty-cell">
                            <span class="cart-qty-plain" v-if="row.state === 'gone'">&times;{{ row.quantity }}</span>
                            <form class="cart-qty-form" method="post" action="<?= $actionUrl ?>" novalidate v-else @submit.prevent="saveRowQuantity(row)">
                                <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="product_id" :value="row.id">
                                    <label class="sr-only" :for="'qty' + row.id">Quantity of {{ fullName(row) }}</label>
                                    <div class="qty">
                                        <button type="button" class="qty-btn" :aria-controls="'qty' + row.id" :disabled="row.quantity <= 1"
                                                :aria-label="'One less ' + fullName(row)" @click="stepRow(row, -1)">&minus;</button>
                                        <input type="text" :id="'qty' + row.id" name="quantity" v-model="row.qtyInput"
                                               inputmode="numeric" maxlength="3" :aria-describedby="'qtyError' + row.id"
                                               @input="clearError" @change="saveRowQuantity(row)">
                                        <button type="button" class="qty-btn" :aria-controls="'qty' + row.id" :disabled="row.quantity >= row.stock"
                                                :aria-label="'One more ' + fullName(row)" @click="stepRow(row, 1)">+</button>
                                    </div>
                                    <button type="submit" class="link-btn cart-qty-save">Update</button>
                                    <p class="field-error" :id="'qtyError' + row.id" role="alert"></p>
                                </form>
                        </td>
                        <td class="cart-line-total"><span class="cell-label" aria-hidden="true">Total</span><span class="cart-not-charged" v-if="row.state === 'gone'">Not charged</span><span v-else v-html="priceHtml(row.price * row.quantity)"></span></td>
                        <td class="cart-remove-cell">
                            <form method="post" action="<?= $actionUrl ?>" class="cart-remove-form" @submit.prevent="removeRow(row)">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="product_id" :value="row.id">
                                <button type="submit" class="cart-remove" :aria-label="'Remove ' + fullName(row) + ' from cart'">
                                    <img src="<?= ICON_URL ?>remove.svg" alt="">
                                </button>
                            </form>
                        </td>
                    </tr>
                </tbody>
            </table>

            <form method="post" action="<?= $actionUrl ?>" class="mt-1" @submit.prevent>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="empty">
                <button type="submit" class="btn btn-danger" id="emptyCartBtn" @click.prevent="showPopup('emptyCartPopup', $event.currentTarget)">Empty Cart</button>
            </form>
        </div>

        <aside class="cart-summary" aria-labelledby="summaryTitle">
            <h2 class="summary-title" id="summaryTitle">Summary</h2>
            <dl class="summary-list">
                <div>
                    <dt>Subtotal (<span id="sumCount">{{ summary.count }}</span> <span id="sumItems">{{ summary.count === 1 ? 'item' : 'items' }}</span>)</dt>
                    <dd id="sumSubtotal" v-html="priceHtml(summary.total)"></dd>
                </div>
                <div>
                    <dt>Shipping</dt>
                    <dd>Free</dd>
                </div>
                <div class="summary-total">
                    <dt>Total</dt>
                    <dd id="sumTotal" v-html="priceHtml(summary.total)"></dd>
                </div>
            </dl>
            <p class="summary-warn" id="cartProblems" role="alert">{{ summary.problems ? 'Fix the games marked in red before you check out.' : '' }}</p>
            <a class="btn btn-primary btn-block" id="checkoutLink" href="/GamingStore/frontend/customer/checkout.php">Proceed to Checkout</a>
            <a class="summary-back" href="/GamingStore/index.php">Continue shopping</a>
        </aside>
    </div>

    <!-- confirm before emptying the whole cart -->
    <div class="popup-backdrop" id="emptyCartPopup" :hidden="openPopup !== 'emptyCartPopup'" @click.self="hidePopup()">
        <div class="popup" role="alertdialog" aria-modal="true" aria-labelledby="emptyCartTitle" aria-describedby="emptyCartText">
            <button type="button" class="popup-close" data-popup-close aria-label="Close" @click="hidePopup()">
                <img src="<?= ICON_URL ?>close.svg" alt="">
            </button>
            <h2 class="popup-title" id="emptyCartTitle">Empty your cart?</h2>
            <p class="popup-sub" id="emptyCartText">This removes every game from your cart. You can't undo it.</p>
            <div class="popup-actions">
                <button type="button" class="btn btn-outline" data-popup-close @click="hidePopup()">Keep my games</button>
                <button type="button" class="btn btn-danger" id="emptyCartConfirm" :disabled="emptying" @click="confirmEmpty">Empty Cart</button>
            </div>
        </div>
    </div>
    </template>
</main>

<?php require __DIR__ . '/../components/footer.php'; ?>
</div>
<?php require __DIR__ . '/../components/page-data.php'; ?>
</body>
</html>
<?php // Author: <FAHAD ALGHAMDI> ?>
