<?php
// Author: Saud Alshahrani 

// customer navbar and the account and wishlist popups
if (!function_exists('e')) {
    require_once __DIR__ . '/../../backend/includes/functions.php';
}

?>

<header class="site-nav">
    <div class="container nav-inner">
        <a class="nav-logo" href="/GamingStore/index.php">
            <img src="/GamingStore/frontend/icons/logos/header-logo.svg" alt="GamingStore home" width="194" height="43">
        </a>

        <nav class="nav-main" aria-label="Main">
            <a :class="['nav-link', { 'is-active': activeNav === 'home' }]" href="/GamingStore/index.php"
                :aria-current="activeNav === 'home' ? 'page' : null">
                <img :src="icon + (activeNav === 'home' ? 'home-active' : 'home') + '.svg'" alt="">
                <span>Home</span>
            </a>
            <a :class="['nav-link', { 'is-active': activeNav === 'games' }]" href="/GamingStore/frontend/customer/games.php"
                :aria-current="activeNav === 'games' ? 'page' : null">
                <img :src="icon + (activeNav === 'games' ? 'all-games-active' : 'all-games') + '.svg'" alt="">
                <span>All Games</span>
            </a>
            <!-- platforms: a list that opens the all games page for one console -->
            <div class="nav-plat" ref="platMenuWrap" @focusout="platMenuBlur">
                <button type="button" class="nav-link nav-plat-btn" aria-haspopup="true" :aria-expanded="platMenuOpen ? 'true' : 'false'"
                    aria-controls="platMenu" @click="platMenuOpen = !platMenuOpen" @keydown.esc="platMenuOpen = false">
                    <img :src="icon + (platMenuOpen ? 'platforms-active' : 'platforms') + '.svg'" alt="">
                    <span>Platforms</span>
                    <img class="nav-plat-caret" :src="icon + 'chevron-down.svg'" alt="">
                </button>
                <ul class="nav-plat-menu" id="platMenu" v-show="platMenuOpen" @keydown.esc="closePlatMenu">
                    <?php foreach (PLATFORM_BOXES as $navPlatform): ?>
                        <li><a href="/GamingStore/frontend/customer/games.php?platform=<?= urlencode($navPlatform) ?>"><?= e($navPlatform) ?></a></li>
                    <?php endforeach; ?>
                    <li><a href="/GamingStore/frontend/customer/games.php?platform=retro">Retro <small>older consoles</small></a></li>
                    <li class="nav-plat-all"><a href="/GamingStore/frontend/customer/games.php">All games</a></li>
                </ul>
            </div>
            <a :class="['nav-link', { 'is-active': activeNav === 'contact' }]" href="/GamingStore/frontend/customer/contact.php"
                :aria-current="activeNav === 'contact' ? 'page' : null">
                <img :src="icon + (activeNav === 'contact' ? 'contact-us-active' : 'contact-us') + '.svg'" alt="">
                <span>Contact Us</span>
            </a>
        </nav>

        <div class="nav-tools">
            <form class="nav-search" id="navSearchForm" action="/GamingStore/frontend/customer/games.php" method="get" role="search" novalidate
                @submit="onNavSearch">
                <label class="sr-only" for="navSearch">Search games</label>
                <img src="<?= ICON_URL ?>search.svg" alt="">
                <input type="search" id="navSearch" name="q" placeholder="Search games..." maxlength="100" ref="navSearch"
                    v-model="navQuery" aria-describedby="navSearchError" autocomplete="off" @input="clearError" @blur="clearError">
                <p class="nav-search-error" id="navSearchError" role="alert"></p>
            </form>

            <button type="button" class="nav-icon-btn" id="wishlistBtn"
                :aria-label="'Wishlist, ' + store.wishlist.length + ' saved'" @click="showPopup('wishlistPopup', $event.currentTarget)">
                <img src="<?= ICON_URL ?>heart-empty.svg" alt="">
                <span class="nav-dot" id="wishlistCount" aria-hidden="true" :hidden="!store.wishlist.length">{{ store.wishlist.length }}</span>
            </button>

            <div class="relative" v-if="customer">
                <button type="button" class="nav-icon-btn" id="accountMenuBtn" aria-haspopup="menu" ref="accountMenuBtn"
                    aria-expanded="false" aria-controls="accountMenu" aria-label="My account"
                    @click="toggleAccMenu" @keydown="menuBtnKey">
                    <img src="<?= ICON_URL ?>user.svg" alt="">
                    <span class="nav-signed" aria-hidden="true"></span>
                </button>
                <div class="acc-menu" id="accountMenu" role="menu" aria-label="My account" ref="accountMenu"
                    :hidden="!accMenuOpen" @keydown="menuKey">
                    <p class="acc-menu-who" aria-hidden="true">{{ customer.name || customer.email }}</p>
                    <button type="button" :class="['acc-menu-item', { 'is-current': accMenuCurrent === 0 }]" role="menuitem" tabindex="-1"
                        @focus="accMenuCurrent = 0" @mousemove="hoverMenuItem" @click="openAccountPopup('accountPopup')">
                        <img src="<?= ICON_URL ?>user.svg" alt=""> My Account
                    </button>
                    <button type="button" :class="['acc-menu-item', { 'is-current': accMenuCurrent === 1 }]" role="menuitem" tabindex="-1"
                        @focus="accMenuCurrent = 1" @mousemove="hoverMenuItem" @click="openAccountPopup('orderHistoryPopup')">
                        <img src="<?= ICON_URL ?>order-history.svg" alt=""> Order History
                    </button>
                    <button type="button" :class="['acc-menu-item is-logout', { 'is-current': accMenuCurrent === 2 }]" role="menuitem" tabindex="-1"
                        id="accountLogout" @focus="accMenuCurrent = 2" @mousemove="hoverMenuItem" @click="logout">
                        <img src="<?= ICON_URL ?>logout.svg" alt=""> Log out
                    </button>
                </div>
            </div>
            <button type="button" class="nav-icon-btn" v-else
                aria-label="Sign in or create an account" @click="showPopup('accountPopup', $event.currentTarget)">
                <img src="<?= ICON_URL ?>user.svg" alt="">
            </button>

            <?php require __DIR__ . '/cart-icon.php'; ?>
        </div>
    </div>
</header>

<!-- wishlist popup -->
<div class="popup-backdrop" id="wishlistPopup" :hidden="openPopup !== 'wishlistPopup'" @click.self="hidePopup()">
    <div class="popup popup-wide" role="dialog" aria-modal="true" aria-labelledby="wishlistTitle">
        <button type="button" class="popup-close" data-popup-close aria-label="Close wishlist" @click="hidePopup()">
            <img src="<?= ICON_URL ?>close.svg" alt="">
        </button>
        <h2 class="popup-title" id="wishlistTitle">My Wishlist</h2>
        <p class="popup-sub">Games you've saved for later - tap the heart to remove.</p>
        <ul class="wish-list" id="wishlistItems">
            <li class="wish-item" v-for="it in store.wishlist" :key="it.id"><img :src="it.cover" :alt="it.name + ' - ' + it.platform + ' cover'" width="56" height="75">
                <div class="wish-info"><a :href="'/GamingStore/frontend/customer/product-detail.php?id=' + it.id">{{ it.name }}</a><span class="tag-row"><span class="tag tag-platform">{{ it.platform }}</span><span class="tag tag-cond">{{ it.condition }}</span></span><span class="wish-price" v-html="priceHtml(it.price)"></span></div>
                <div class="wish-actions">
                    <button type="button" class="btn btn-primary btn-sm" data-add-to-cart v-if="it.stock > 0" :data-product-id="it.id" :disabled="!!adding[it.id]" :aria-label="'Add ' + it.name + ' (' + it.platform + ') to cart'" @click="cardAddToCart(it.id, $event)">{{ adding[it.id] ? 'Adding…' : 'Add to Cart' }}</button>
                    <button type="button" class="btn btn-primary btn-sm" disabled v-else>Sold Out</button><button type="button" class="heart-btn is-saved" data-wishlist-toggle :data-product-id="it.id" aria-pressed="true" :disabled="!!heartBusy[it.id]" :aria-label="'Remove ' + it.name + ' (' + it.platform + ') from wishlist'" @click="toggleWishlist(it.id, $event)">
                        <img src="<?= ICON_URL ?>heart-red.svg" alt="">
                    </button>
                </div>
            </li>
        </ul>
        <p class="empty-note" id="wishlistEmpty" :hidden="store.wishlist.length > 0">Your wishlist is empty. Tap the heart on any game to save it here.</p>
    </div>
</div>

<!-- account popup -->
<div class="popup-backdrop" id="accountPopup" :hidden="openPopup !== 'accountPopup'" @click.self="hidePopup()">
    <div class="popup" role="dialog" aria-modal="true" aria-labelledby="accountTitle">
        <button type="button" class="popup-close" data-popup-close aria-label="Close account" @click="hidePopup()">
            <img src="<?= ICON_URL ?>close.svg" alt="">
        </button>

        <template v-if="customer">
            <h2 class="popup-title" id="accountTitle">My Account</h2>
            <p class="popup-sub">Signed in as {{ customer.email }}</p>

            <form class="acc-form" id="accountUpdateForm" data-account-action="update" novalidate @submit.prevent="submitAccount">
                <div class="field">
                    <label for="accName">Name <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" id="accName" required name="name" maxlength="50" autocomplete="name"
                        v-model="account.name" aria-describedby="accNameError" @input="clearError">
                    <p class="field-error" id="accNameError" role="alert"></p>
                </div>
                <div class="field">
                    <label for="accEmail">Email <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" id="accEmail" required name="email" type="email" maxlength="100" autocomplete="email"
                        v-model="account.email" aria-describedby="accEmailError" @input="clearError">
                    <p class="field-error" id="accEmailError" role="alert"></p>
                </div>
                <div class="field">
                    <label for="accPhone">Phone <span class="field-optional">(optional)</span></label>
                    <div class="phone-wrap">
                        <span class="phone-code" aria-hidden="true">+966</span>
                        <input class="input" id="accPhone" name="phone" type="tel" inputmode="numeric" maxlength="16" v-digits-only
                            autocomplete="tel-national" placeholder="5XXXXXXXX"
                            v-model="account.phone" aria-describedby="accPhoneError" @input="clearError">
                    </div>
                    <p class="field-error" id="accPhoneError" role="alert"></p>
                </div>
                <div class="field">
                    <label for="accAddress">National address <span class="field-optional">(optional)</span></label>
                    <input class="input na-short" id="accAddress" name="address" maxlength="12" autocomplete="off" spellcheck="false" placeholder="RAAA2919"
                        v-short-address v-model="account.address" aria-describedby="accAddressError accAddressHint" @input="clearError">
                    <p class="field-error" id="accAddressError" role="alert"></p>
                    <p class="field-hint" id="accAddressHint">Used at checkout. 4 letters and 4 numbers, from Absher or the SPL app.</p>
                </div>
                <p :class="['form-msg', formMsg.update.cls]" role="status">{{ formMsg.update.text }}</p>
                <div class="acc-actions">
                    <button type="submit" class="btn btn-primary" :disabled="formBusy.update">Save changes</button>
                </div>
            </form>

            <!-- change password: a 6-digit code to the account's email, then the new password -->
            <div class="acc-pass">
                <button type="button" class="link-btn acc-pass-toggle" aria-controls="passwordPanel" :aria-expanded="passOpen ? 'true' : 'false'"
                    @click="passOpen = !passOpen">
                    <img src="<?= ICON_URL ?>password.svg" alt=""> Change password
                </button>
                <div class="acc-pass-panel" id="passwordPanel" v-show="passOpen">
                    <template v-if="!changePass.sent">
                        <p class="field-hint acc-pass-hint">We’ll email you a 6-digit code. Type it here with your new password.</p>
                        <div class="acc-actions">
                            <button type="button" class="btn btn-primary" :disabled="formBusy.passcode" @click="sendPassCode">
                                {{ formBusy.passcode ? 'Sending…' : 'Send me a code' }}
                            </button>
                        </div>
                    </template>
                    <p :class="['form-msg', formMsg.passcode.cls]" role="status" tabindex="-1" ref="passCodeMsg">{{ formMsg.passcode.text }}</p>
                    <template v-if="changePass.sent">
                        <p class="form-msg is-ok" role="status" v-show="!changePass.checked">{{ changePass.sent }}</p>
                        <form class="acc-form" id="passwordForm" data-account-action="password" novalidate @submit.prevent="submitAccount">
                            <!-- a right code: the boxes hide (they still send the code with the form) -->
                            <div class="field" v-show="!changePass.checked">
                                <label for="accPassCode">Code from the email <span class="req" aria-hidden="true">*</span></label>
                                <gs-code-boxes id="accPassCode" describedby="accPassCodeError" v-model="changePass.code" :disabled="changePass.checking"
                                    @complete="checkCode('password')"></gs-code-boxes>
                                <p class="field-error" id="accPassCodeError" role="alert"></p>
                                <p class="field-hint" v-if="changePass.checking">Checking the code…</p>
                            </div>
                            <p class="form-msg is-ok" role="status" v-if="changePass.checked">The code is right. Now choose your new password.</p>
                            <template v-if="changePass.checked">
                                <div class="field">
                                    <label for="accNewPassword">New password <span class="req" aria-hidden="true">*</span> <span class="field-optional">(at least 8 characters, 1 capital letter and 1 symbol)</span></label>
                                    <div class="pass-wrap">
                                        <input class="input" id="accNewPassword" required name="password" :type="passShown.accNewPassword ? 'text' : 'password'" maxlength="72"
                                            v-model="changePass.password" autocomplete="new-password" aria-describedby="accNewPasswordError" @input="clearError">
                                        <button type="button" class="pass-toggle" @click="togglePass('accNewPassword')"
                                            :aria-label="passShown.accNewPassword ? 'Hide password' : 'Show password'" :aria-pressed="passShown.accNewPassword ? 'true' : 'false'">
                                            <img :src="icon + (passShown.accNewPassword ? 'show-pass' : 'hide-pass') + '.svg'" alt="">
                                        </button>
                                    </div>
                                    <p class="field-error" id="accNewPasswordError" role="alert"></p>
                                </div>
                                <div class="field">
                                    <label for="accNewPassword2">New password again <span class="req" aria-hidden="true">*</span></label>
                                    <div class="pass-wrap">
                                        <input class="input" id="accNewPassword2" required name="password2" :type="passShown.accNewPassword2 ? 'text' : 'password'" maxlength="72"
                                            v-model="changePass.password2" autocomplete="new-password" aria-describedby="accNewPassword2Error" @input="clearError">
                                        <button type="button" class="pass-toggle" @click="togglePass('accNewPassword2')"
                                            :aria-label="passShown.accNewPassword2 ? 'Hide password' : 'Show password'" :aria-pressed="passShown.accNewPassword2 ? 'true' : 'false'">
                                            <img :src="icon + (passShown.accNewPassword2 ? 'show-pass' : 'hide-pass') + '.svg'" alt="">
                                        </button>
                                    </div>
                                    <p class="field-error" id="accNewPassword2Error" role="alert"></p>
                                </div>
                                <div class="acc-actions">
                                    <button type="submit" class="btn btn-primary" :disabled="formBusy.password">Change password</button>
                                </div>
                            </template>
                            <p :class="['form-msg', formMsg.password.cls]" role="status">{{ formMsg.password.text }}</p>
                            <button type="button" class="link-btn acc-switch" :disabled="formBusy.passcode" @click="sendPassCode">Send me a new code</button>
                        </form>
                    </template>
                </div>
            </div>
        </template>
        <template v-else>
            <h2 class="sr-only" id="accountTitle">Account</h2>
            <div class="acc-tabs" role="tablist" aria-label="Account" v-show="accTab === 'signIn' || accTab === 'register'">
                <button type="button" :class="['acc-tab', { 'is-active': accTab === 'signIn' }]" role="tab" id="tabSignIn" ref="tabSignIn"
                    :aria-selected="accTab === 'signIn' ? 'true' : 'false'" :tabindex="accTab === 'signIn' ? null : -1"
                    aria-controls="panelSignIn" @click="selectTab('signIn')" @keydown="tabKey">
                    <img src="<?= ICON_URL ?>login.svg" alt=""> Sign In
                </button>
                <button type="button" :class="['acc-tab', { 'is-active': accTab === 'register' }]" role="tab" id="tabRegister" ref="tabRegister"
                    :aria-selected="accTab === 'register' ? 'true' : 'false'" :tabindex="accTab === 'register' ? null : -1"
                    aria-controls="panelRegister" @click="selectTab('register')" @keydown="tabKey">
                    <img src="<?= ICON_URL ?>create-account.svg" alt=""> Create Account
                </button>
            </div>

            <div class="acc-panel" id="panelSignIn" role="tabpanel" aria-labelledby="tabSignIn" :hidden="accTab !== 'signIn'">
                <p class="popup-title">Welcome Back</p>
                <p class="popup-sub">Sign in to keep your orders and wishlist on any device.</p>
                <form class="acc-form" id="signInForm" data-account-action="login" novalidate @submit.prevent="submitAccount">
                    <div class="field">
                        <label for="signInEmail">Email <span class="req" aria-hidden="true">*</span></label>
                        <input class="input" id="signInEmail" required name="email" type="email" maxlength="100" v-model="signIn.email"
                            autocomplete="email" aria-describedby="signInEmailError" @input="clearError">
                        <p class="field-error" id="signInEmailError" role="alert"></p>
                    </div>
                    <div class="field">
                        <label for="signInPassword">Password <span class="req" aria-hidden="true">*</span></label>
                        <div class="pass-wrap">
                            <input class="input" id="signInPassword" required name="password" :type="passShown.signInPassword ? 'text' : 'password'" maxlength="72"
                                v-model="signIn.password" autocomplete="current-password" aria-describedby="signInPasswordError" @input="clearError">
                            <button type="button" class="pass-toggle" @click="togglePass('signInPassword')"
                                :aria-label="passShown.signInPassword ? 'Hide password' : 'Show password'" :aria-pressed="passShown.signInPassword ? 'true' : 'false'">
                                <img :src="icon + (passShown.signInPassword ? 'show-pass' : 'hide-pass') + '.svg'" alt="">
                            </button>
                        </div>
                        <p class="field-error" id="signInPasswordError" role="alert"></p>
                    </div>
                    <button type="button" class="link-btn acc-forgot" @click="openForgot">Forgot password?</button>
                    <p :class="['form-msg', formMsg.login.cls]" role="status">{{ formMsg.login.text }}</p>
                    <button type="submit" class="btn btn-primary btn-block" :disabled="formBusy.login">Sign In</button>
                </form>
            </div>

            <!-- forgot password, step 1: the email gets a 6-digit code -->
            <div class="acc-panel" id="panelForgot" v-if="accTab === 'forgot'">
                <button type="button" class="link-btn acc-back" @click="selectTab('signIn')">
                    <img src="<?= ICON_URL ?>back.svg" alt=""> Back to sign in
                </button>
                <p class="popup-title">Forgot your password?</p>
                <p class="popup-sub">Type your account’s email and we’ll send you a 6-digit code to choose a new password.</p>
                <form class="acc-form" id="forgotForm" data-account-action="forgot" novalidate @submit.prevent="submitAccount">
                    <div class="field">
                        <label for="forgotEmail">Email <span class="req" aria-hidden="true">*</span></label>
                        <input class="input" id="forgotEmail" required name="email" type="email" maxlength="100" v-model="reset.email"
                            autocomplete="email" aria-describedby="forgotEmailError" @input="clearError">
                        <p class="field-error" id="forgotEmailError" role="alert"></p>
                    </div>
                    <p :class="['form-msg', formMsg.forgot.cls]" role="status">{{ formMsg.forgot.text }}</p>
                    <button type="submit" class="btn btn-primary btn-block" :disabled="formBusy.forgot">Send code</button>
                    <button type="button" class="link-btn acc-switch" @click="openReset">I already have a code</button>
                </form>
            </div>

            <!-- forgot password, step 2: the code and the new password -->
            <div class="acc-panel" id="panelReset" v-if="accTab === 'reset'">
                <button type="button" class="link-btn acc-back" @click="selectTab('signIn')">
                    <img src="<?= ICON_URL ?>back.svg" alt=""> Back to sign in
                </button>
                <p class="popup-title">Choose a new password</p>
                <p class="popup-sub">Type the code from the email, then your new password.</p>
                <p class="form-msg is-ok" role="status" v-if="reset.sent && !reset.checked">{{ reset.sent }}</p>
                <form class="acc-form" id="resetForm" data-account-action="reset" novalidate @submit.prevent="submitAccount">
                    <!-- a right code: the email and the boxes hide (they still go with the form) -->
                    <div class="acc-form-part" v-show="!reset.checked">
                        <div class="field">
                            <label for="resetEmail">Email <span class="req" aria-hidden="true">*</span></label>
                            <input class="input" id="resetEmail" required name="email" type="email" maxlength="100" v-model="reset.email"
                                autocomplete="email" aria-describedby="resetEmailError" @input="clearError">
                            <p class="field-error" id="resetEmailError" role="alert"></p>
                        </div>
                        <div class="field">
                            <label for="resetCode">Code from the email <span class="req" aria-hidden="true">*</span></label>
                            <gs-code-boxes id="resetCode" describedby="resetCodeError" v-model="reset.code" :disabled="reset.checking"
                                @complete="checkCode('reset')"></gs-code-boxes>
                            <p class="field-error" id="resetCodeError" role="alert"></p>
                            <p class="field-hint" v-if="reset.checking">Checking the code…</p>
                        </div>
                    </div>
                    <p class="form-msg is-ok" role="status" v-if="reset.checked">The code is right. Now choose your new password.</p>
                    <template v-if="reset.checked">
                        <div class="field">
                            <label for="resetPassword">New password <span class="req" aria-hidden="true">*</span> <span class="field-optional">(at least 8 characters, 1 capital letter and 1 symbol)</span></label>
                            <div class="pass-wrap">
                                <input class="input" id="resetPassword" required name="password" :type="passShown.resetPassword ? 'text' : 'password'" maxlength="72"
                                    v-model="reset.password" autocomplete="new-password" aria-describedby="resetPasswordError" @input="clearError">
                                <button type="button" class="pass-toggle" @click="togglePass('resetPassword')"
                                    :aria-label="passShown.resetPassword ? 'Hide password' : 'Show password'" :aria-pressed="passShown.resetPassword ? 'true' : 'false'">
                                    <img :src="icon + (passShown.resetPassword ? 'show-pass' : 'hide-pass') + '.svg'" alt="">
                                </button>
                            </div>
                            <p class="field-error" id="resetPasswordError" role="alert"></p>
                        </div>
                        <div class="field">
                            <label for="resetPassword2">New password again <span class="req" aria-hidden="true">*</span></label>
                            <div class="pass-wrap">
                                <input class="input" id="resetPassword2" required name="password2" :type="passShown.resetPassword2 ? 'text' : 'password'" maxlength="72"
                                    v-model="reset.password2" autocomplete="new-password" aria-describedby="resetPassword2Error" @input="clearError">
                                <button type="button" class="pass-toggle" @click="togglePass('resetPassword2')"
                                    :aria-label="passShown.resetPassword2 ? 'Hide password' : 'Show password'" :aria-pressed="passShown.resetPassword2 ? 'true' : 'false'">
                                    <img :src="icon + (passShown.resetPassword2 ? 'show-pass' : 'hide-pass') + '.svg'" alt="">
                                </button>
                            </div>
                            <p class="field-error" id="resetPassword2Error" role="alert"></p>
                        </div>
                        <button type="submit" class="btn btn-primary btn-block" :disabled="formBusy.reset">Save new password</button>
                    </template>
                    <p :class="['form-msg', formMsg.reset.cls]" role="status">{{ formMsg.reset.text }}</p>
                    <button type="button" class="link-btn acc-switch" @click="openForgot">Send me a new code</button>
                </form>
            </div>

            <div class="acc-panel" id="panelRegister" role="tabpanel" aria-labelledby="tabRegister" :hidden="accTab !== 'register'">
                <p class="popup-title">Create Account</p>
                <p class="popup-sub">Your past guest orders stay attached to your new account.</p>
                <form class="acc-form" id="registerForm" data-account-action="register" novalidate @submit.prevent="submitAccount">
                    <div class="field">
                        <label for="regName">Name <span class="req" aria-hidden="true">*</span></label>
                        <input class="input" id="regName" required name="name" maxlength="50" autocomplete="name" v-model="register.name"
                            aria-describedby="regNameError" @input="clearError">
                        <p class="field-error" id="regNameError" role="alert"></p>
                    </div>
                    <div class="field">
                        <label for="regEmail">Email <span class="req" aria-hidden="true">*</span></label>
                        <input class="input" id="regEmail" required name="email" type="email" maxlength="100" v-model="register.email"
                            autocomplete="email" aria-describedby="regEmailError" @input="clearError">
                        <p class="field-error" id="regEmailError" role="alert"></p>
                    </div>
                    <div class="field">
                        <label for="regPassword">Password <span class="req" aria-hidden="true">*</span> <span class="field-optional">(at least 8 characters, 1 capital letter and 1 symbol)</span></label>
                        <div class="pass-wrap">
                            <input class="input" id="regPassword" required name="password" :type="passShown.regPassword ? 'text' : 'password'" maxlength="72"
                                v-model="register.password" autocomplete="new-password" aria-describedby="regPasswordError" @input="clearError">
                            <button type="button" class="pass-toggle" @click="togglePass('regPassword')"
                                :aria-label="passShown.regPassword ? 'Hide password' : 'Show password'" :aria-pressed="passShown.regPassword ? 'true' : 'false'">
                                <img :src="icon + (passShown.regPassword ? 'show-pass' : 'hide-pass') + '.svg'" alt="">
                            </button>
                        </div>
                        <p class="field-error" id="regPasswordError" role="alert"></p>
                    </div>
                    <p :class="['form-msg', formMsg.register.cls]" role="status">{{ formMsg.register.text }}</p>
                    <button type="submit" class="btn btn-primary btn-block" :disabled="formBusy.register">Create Account</button>
                </form>
            </div>
        </template>
    </div>
</div>

<div class="popup-backdrop" id="orderHistoryPopup" v-if="customer" :hidden="openPopup !== 'orderHistoryPopup'" @click.self="hidePopup()">
    <div class="popup popup-wide" role="dialog" aria-modal="true" aria-labelledby="orderHistoryTitle">
        <button type="button" class="popup-close" data-popup-close aria-label="Close order history" @click="hidePopup()">
            <img src="<?= ICON_URL ?>close.svg" alt="">
        </button>
        <h2 class="popup-title" id="-rderHistoryTitle">Order History</h2>
        <p class="popup-sub">Every order on your account, newest first.</p>
        <div class="order-history" id="orderHistoryList" aria-live="polite">
            <p class="empty-note" v-if="history.loading">Loading your orders…</p>
            <p class="form-msg is-error" role="alert" v-else-if="history.error">{{ history.error }}</p>
            <div class="oh-empty" v-else-if="!history.orders.length">
                <p class="empty-title">You haven't ordered anything yet</p><a class="btn btn-primary" href="/GamingStore/index.php">Browse games</a>
            </div>
            <ul class="oh-list" v-else>
                <li :class="['oh-order', { 'is-latest': i === 0 }]" v-for="(o, i) in history.orders" :key="o.id">
                    <p class="oh-earlier" v-if="i === 1">Earlier orders</p>
                    <div class="oh-latest-head" v-if="i === 0"><span class="oh-latest-tag">Latest order</span>
                        <ol :class="['oh-steps', { 'is-cancelled': o.status === 'Cancelled' }]" :aria-label="'Order status: ' + o.status">
                            <li v-for="(step, s) in ['Processing', 'Shipped', 'Delivered']" :key="step" :class="{ 'is-done': o.status !== 'Cancelled' && ['Processing', 'Shipped', 'Delivered'].indexOf(o.status) >= s }">{{ step }}</li>
                        </ol><span class="oh-cancelled" v-if="o.status === 'Cancelled'">This order was cancelled</span>
                    </div>
                    <div class="oh-top">
                        <button type="button" class="oh-ref oh-open" :aria-label="'Order ' + o.ref + ', view details'" @click="openOrderDetails(o.id, $event.currentTarget)">{{ o.ref }}</button>
                        <span class="oh-date">{{ o.date }}</span>
                        <span :class="['status-badge', statusClass(o.status)]">{{ o.status }}</span>
                        <span class="oh-total" v-html="priceHtml(o.total)">
                        </span>
                    </div>
                    <ul class="oh-items">
                        <li v-for="(it, i) in o.items" :key="i"><img :src="it.cover" :alt="it.name + ' - ' + it.platform + ' cover'" width="36" height="48"><span>{{ it.name }}<small>{{ it.platform }} · ×{{ it.quantity }}</small></span></li>
                    </ul>
                    <p class="oh-address">Shipping address: {{ o.address }}</p>
                </li>
            </ul>
        </div>
    </div>
</div>

<div class="popup-backdrop is-blur" id="orderDetailPopup" :hidden="openPopup !== 'orderDetailPopup'" @click.self="hidePopup()">
    <div class="popup popup-receipt" role="dialog" aria-modal="true" aria-labelledby="orderDetailTitle">
        <button type="button" class="popup-close" data-popup-close aria-label="Close order details" @click="hidePopup()">
            <img src="<?= ICON_URL ?>close.svg" alt="">
        </button>
        <h2 class="popup-title" id="orderDetailTitle">Order details</h2>
        <div id="orderDetailBody" aria-live="polite">
            <p class="empty-note" v-if="orderDetail.loading">Loading the order…</p>
            <p class="form-msg is-error" role="alert" v-else-if="orderDetail.error">{{ orderDetail.error }}</p>
            <div v-else v-html="orderDetail.html"></div>
        </div>
        <div class="confirm-actions">
            <button type="button" class="btn btn-outline" id="orderDetailBack" :hidden="!orderDetail.fromHistory" @click="orderDetailBack">
                <img src="<?= ICON_URL ?>back.svg" alt=""> Back to Order History
            </button>
            <button type="button" class="btn btn-primary" data-print-receipt :disabled="!orderDetail.html" @click="printFromPopup">
                <img src="<?= ICON_URL ?>receipt.svg" alt=""> Print Receipt
            </button>
        </div>
    </div>
</div>
<?php // Author: Saud Alshahrani ?>