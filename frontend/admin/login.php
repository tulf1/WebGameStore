<?php
// admin log in process 
// Name : NASSER TURKI WAHBU 

// session work before any HTML output.
require_once __DIR__ . '/../../backend/includes/functions.php';
start_session();

// if is loged in already go admin home page.
if (!empty($_SESSION['admin_logged_in'])) {
    header('Location: /GamingStore/frontend/admin/dashboard.php');
    exit;
}
// for e() error message
require_once __DIR__ . '/../../backend/includes/functions.php';   
require_once __DIR__ . '/../../backend/config/db_connect.php';
require_once __DIR__ . '/../../backend/includes/admin_accounts.php';

// message from login_process.php and logout.php.
$error     = $_GET['error'] ?? '';
$message   = '';
$isError   = false;
if ($error === '1') {
    $message = 'Incorrect email or password.';
    $isError = true;
} elseif ($error === 'empty') {
    $message = 'Please enter your email and password.';
    $isError = true;
} elseif ($error === 'expired' || $error === 'codelocked') {
    $message = $error === 'expired' ? 'This code has expired. Please log in again.' : 'Too many wrong codes. Please log in again.';
    $isError = true;
} elseif ($error === 'code') {
    $message = 'That code is not right. Check the email and try again.';
    $isError = true;
} elseif ($error === 'mail') {
    $message = 'The login code could not be emailed. Check the MAIL settings in .env and try again.';
    $isError = true;
} elseif ($error === 'locked') {
    $message = login_wait_message(max(1, min(LOGIN_LOCK_MINUTES, (int) ($_GET['m'] ?? LOGIN_LOCK_MINUTES))));
    $isError = true;
} elseif (isset($_GET['loggedout'])) {
    $message = 'You have been logged out.';
}

// re-fill the username after a failed attempt
$prefillUser = substr((string) ($_GET['u'] ?? ''), 0, 100);
$codeWaiting = !empty($_SESSION['admin_code']) && $_SESSION['admin_code']['expires'] > time();
$codeEmail   = $codeWaiting ? masked_email((string) $_SESSION['admin_code']['email']) : '';
$setupNeeded = admin_setup_needed($pdo);
$setupLogin  = !$setupNeeded && admin_setup_login_id($pdo) > 0;

$logo = '/GamingStore/frontend/icons/logos/';

$pageTitle = 'Admin Login';
$pageType  = 'admin';
$pageScript = 'login';

// the message and username go to vue as json
$pageData = [
    'loginUrl'    => '/GamingStore/backend/admin/login_process.php',
    'message'     => $message,
    'isError'     => $isError,
    'prefillUser' => $prefillUser,
    'step'        => $codeWaiting ? 'code' : ($setupNeeded || $setupLogin ? 'setup' : 'login'),
    'codeEmail'   => $codeEmail,
    'codeSetup'   => $codeWaiting && isset($_SESSION['admin_code']['setup']),
    'setupNeeded' => $setupNeeded,
    'setupLogin'  => $setupLogin,
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../components/header.php'; ?>
</head>
<body class="login-page">

<main class="login-card" id="main" v-cloak>
    <img class="login-logo" src="<?= $logo ?>normal-logo.svg" alt="GamingStore">

    <h1 class="login-title">Admin Login</h1>
    <p class="login-subtitle">Sign in to manage GamingStore</p>

    <form id="loginForm" action="/GamingStore/backend/admin/login_process.php" method="post" novalidate ref="form" @submit.prevent="login"
          v-if="step === 'login'">
        <?= csrf_field() ?>

        <div class="login-field">
            <label class="login-label" for="email">Email <span class="login-req" aria-hidden="true">*</span></label>
            <div class="login-input-wrap">
                <img class="login-input-icon" src="<?= ICON_URL ?>user.svg" alt="">
                <input class="login-input" type="email" id="email" required name="email" ref="email"
                       placeholder="admin@example.com" autocomplete="username" maxlength="100"
                       v-model="email" @input="clearIfFilled"
                       aria-describedby="emailError" required
                       >
            </div>
            <p class="login-field-error" id="emailError" role="alert"></p>
        </div>

        <div class="login-field">
            <label class="login-label" for="password">Password <span class="login-req" aria-hidden="true">*</span></label>
            <div class="login-input-wrap">
                <img class="login-input-icon" src="<?= ICON_URL ?>password.svg" alt="">
                <input class="login-input" :type="showPass ? 'text' : 'password'" id="password" required name="password" ref="password"
                       placeholder="••••••••" autocomplete="current-password"
                       v-model="password" @input="clearIfFilled"
                       aria-describedby="passwordError" required
                       >
                <button type="button" class="login-toggle" id="togglePassword" @click="togglePassword"
                        :aria-label="showPass ? 'Hide password' : 'Show password'" :aria-pressed="showPass ? 'true' : 'false'" aria-controls="password"
                        data-icon-masked="<?= ICON_URL ?>hide-pass.svg"
                        data-icon-visible="<?= ICON_URL ?>show-pass.svg">
                    <img id="togglePasswordIcon" :src="showPass ? '<?= ICON_URL ?>show-pass.svg' : '<?= ICON_URL ?>hide-pass.svg'" alt="">
                </button>
            </div>
            <p class="login-field-error" id="passwordError" role="alert"></p>
        </div>

        <p :class="['login-message', isError ? 'is-error' : 'is-success']" id="loginMessage"
           :role="isError ? 'alert' : 'status'">{{ message }}</p>

        <button type="submit" class="login-btn" :disabled="sending">Log In</button>
    </form>

    <form id="setupForm" action="/GamingStore/backend/admin/login_process.php" method="post" novalidate @submit.prevent="setup"
          v-else-if="step === 'setup'">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="setup">
        <p class="login-code-text" v-if="setupLogin">This account still uses the example email. Enter your real email (it gets the login codes) and a new password.</p>
        <p class="login-code-text" v-else>First time here: set up the admin account. Enter the email that will get the login codes and a new password.</p>

        <div class="login-field">
            <label class="login-label" for="setupEmail">Admin email <span class="login-req" aria-hidden="true">*</span></label>
            <div class="login-input-wrap">
                <img class="login-input-icon" src="<?= ICON_URL ?>user.svg" alt="">
                <input class="login-input" type="email" id="setupEmail" name="email" ref="setupEmail" autocomplete="username" maxlength="100"
                       placeholder="you@gmail.com" v-model="email" @input="clearIfFilled" aria-describedby="setupEmailError" required>
            </div>
            <p class="login-field-error" id="setupEmailError" role="alert"></p>
        </div>

        <div class="login-field">
            <label class="login-label" for="setupPassword">New password <span class="login-req" aria-hidden="true">*</span></label>
            <div class="login-input-wrap">
                <img class="login-input-icon" src="<?= ICON_URL ?>password.svg" alt="">
                <input class="login-input" :type="showPass ? 'text' : 'password'" id="setupPassword" name="password" ref="setupPassword"
                       autocomplete="new-password" maxlength="72" v-model="password" @input="clearIfFilled"
                       aria-describedby="setupPasswordError setupPasswordHint" required>
                <button type="button" class="login-toggle" @click="togglePassword"
                        :aria-label="showPass ? 'Hide password' : 'Show password'" :aria-pressed="showPass ? 'true' : 'false'" aria-controls="setupPassword">
                    <img :src="showPass ? '<?= ICON_URL ?>show-pass.svg' : '<?= ICON_URL ?>hide-pass.svg'" alt="">
                </button>
            </div>
            <p class="login-hint" id="setupPasswordHint">At least 8 characters, 1 capital letter and 1 symbol (like ! @ # $).</p>
            <p class="login-field-error" id="setupPasswordError" role="alert"></p>
        </div>

        <div class="login-field">
            <label class="login-label" for="setupPassword2">Type the password again <span class="login-req" aria-hidden="true">*</span></label>
            <div class="login-input-wrap">
                <img class="login-input-icon" src="<?= ICON_URL ?>password.svg" alt="">
                <input class="login-input" :type="showPass ? 'text' : 'password'" id="setupPassword2" name="password2" ref="setupPassword2"
                       autocomplete="new-password" maxlength="72" v-model="password2" @input="clearIfFilled" aria-describedby="setupPassword2Error" required>
                <button type="button" class="login-toggle" @click="togglePassword"
                        :aria-label="showPass ? 'Hide password' : 'Show password'" :aria-pressed="showPass ? 'true' : 'false'" aria-controls="setupPassword2">
                    <img :src="showPass ? '<?= ICON_URL ?>show-pass.svg' : '<?= ICON_URL ?>hide-pass.svg'" alt="">
                </button>
            </div>
            <p class="login-field-error" id="setupPassword2Error" role="alert"></p>
        </div>

        <p :class="['login-message', isError ? 'is-error' : 'is-success']" id="setupMessage"
           :role="isError ? 'alert' : 'status'">{{ message }}</p>

        <button type="submit" class="login-btn" :disabled="sending">Send the code</button>
        <div class="login-code-links" v-if="setupLogin">
            <button type="button" class="login-link" :disabled="sending" @click="startOver">Use another account</button>
        </div>
    </form>

    <form id="codeForm" action="/GamingStore/backend/admin/login_process.php" method="post" novalidate @submit.prevent="sendCode" v-else>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="code">
        <p class="login-code-text">We emailed a 6-digit code to <strong>{{ codeEmail }}</strong>. Enter it to finish {{ codeSetup ? 'setting up the admin account' : 'logging in' }}.</p>

        <div class="login-field">
            <label class="login-label" for="loginCode">Code from the email <span class="login-req" aria-hidden="true">*</span></label>
            <gs-code-boxes id="loginCode" describedby="loginCodeError" v-model="code" :disabled="sending" @complete="sendCode"></gs-code-boxes>
            <p class="login-field-error" id="loginCodeError" role="alert"></p>
        </div>

        <p :class="['login-message', isError ? 'is-error' : 'is-success']" id="codeMessage"
           :role="isError ? 'alert' : 'status'">{{ message }}</p>

        <button type="submit" class="login-btn" :disabled="sending">Verify</button>
        <div class="login-code-links">
            <button type="button" class="login-link" :disabled="sending" @click="resendCode">Send a new code</button>
            <button type="button" class="login-link" :disabled="sending" @click="startOver">Use another account</button>
        </div>
    </form>

    <a class="login-back" href="/GamingStore/index.php">
        <img src="<?= ICON_URL ?>back.svg" alt="">
        <span>Back to store</span>
    </a>
</main>
<?php require __DIR__ . '/../components/page-data.php'; ?>

</body>
</html>
