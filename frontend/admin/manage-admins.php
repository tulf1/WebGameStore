<?php
// manage the admin 
// Name : NASSER TURKI WAHBU 

require_once __DIR__ . '/../../backend/includes/admin_page.php';

$admins = $pdo->query('SELECT admin_id, email, last_login FROM admin ORDER BY admin_id')->fetchAll();

$pageTitle  = 'Manage Admins';
$pageType   = 'admin';
$pageScript = 'manage-admins';
$activeNav  = 'manage-admins';

$pageData = [
    'actionUrl' => '/GamingStore/backend/admin/admin_action.php',
    'myEmail'   => (string) $_SESSION['admin_username'],
    'admins'    => array_map(fn($a) => [
        'admin_id'   => (int) $a['admin_id'],
        'email'      => $a['email'],
        'last_login' => (string) $a['last_login'],
        'me'         => (int) $a['admin_id'] === (int) $_SESSION['admin_id'],
    ], $admins),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../components/header.php'; ?>
</head>
<body class="admin-page ma-page">

<div class="app">
    <?php require __DIR__ . '/../components/admin-sidebar.php'; ?>

    <main class="content" id="main" v-cloak>
        <header class="page-header">
            <div>
                <h1>Manage Admins</h1>
                <p>The people who can log in to this admin panel. Each admin logs in with their email and password, then a code sent to that email.</p>
            </div>
        </header>

        <div :class="'notice is-' + notice.type" :role="notice.type === 'error' ? 'alert' : 'status'" id="pageNotice" tabindex="-1" ref="notice" v-if="notice">
            <span :class="'ap-icon ap-icon-' + (notice.type === 'error' ? 'error' : 'check')" aria-hidden="true"></span>
            <p>{{ notice.text }}</p>
        </div>

        <div class="ma-grid">
            <div class="ma-col">
                <section class="card table-card" aria-labelledby="adminsHeading">
                    <h2 class="ma-title" id="adminsHeading">Admins <span class="pill-count">({{ admins.length }})</span></h2>
                    <div class="table-scroll">
                        <table class="data-table ma-table">
                            <thead>
                                <tr><th scope="col">Email</th><th scope="col">Last login</th><th scope="col"><span class="sr-only">Actions</span></th></tr>
                            </thead>
                            <tbody>
                                <tr v-for="a in admins" :key="a.admin_id">
                                    <td class="strong ma-email">{{ a.email }} <span class="ma-you" v-if="a.me">You</span></td>
                                    <td class="dim mc-nowrap">{{ when(a.last_login) }}</td>
                                    <td>
                                        <button type="button" class="btn btn-danger btn-sm" v-if="!a.me && admins.length > 1" :disabled="busy" @click="removeAdmin(a)">
                                            Remove<span class="sr-only"> {{ a.email }}</span>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="card ma-card" aria-labelledby="addHeading">
                    <h2 class="ma-title" id="addHeading">Add an admin</h2>
                    <form class="ma-form" @submit.prevent="addAdmin" novalidate ref="addForm">
                        <div class="ap-field">
                            <label class="ap-label" for="newEmail">Email <span class="ap-req" aria-hidden="true">*</span></label>
                            <input type="email" id="newEmail" class="ap-input" maxlength="100" autocomplete="off" v-model="add.email"
                                   aria-describedby="newEmailError" @input="clearError">
                            <p class="ap-error" id="newEmailError" role="alert"></p>
                        </div>
                        <div class="ma-two">
                            <div class="ap-field">
                                <label class="ap-label" for="newPassword">Password <span class="ap-req" aria-hidden="true">*</span></label>
                                <input type="password" id="newPassword" class="ap-input" maxlength="72" autocomplete="new-password" v-model="add.password"
                                       aria-describedby="newPasswordError newPasswordHint" @input="clearError">
                                <p class="ap-hint" id="newPasswordHint">At least 8 characters, 1 capital letter and 1 symbol (like ! @ # $). Give it to the new admin.</p>
                                <p class="ap-error" id="newPasswordError" role="alert"></p>
                            </div>
                            <div class="ap-field">
                                <label class="ap-label" for="newPassword2">Type it again <span class="ap-req" aria-hidden="true">*</span></label>
                                <input type="password" id="newPassword2" class="ap-input" maxlength="72" autocomplete="new-password" v-model="add.password2"
                                       aria-describedby="newPassword2Error" @input="clearError">
                                <p class="ap-error" id="newPassword2Error" role="alert"></p>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary" :disabled="busy">Add admin</button>
                    </form>
                </section>
            </div>

            <section class="card ma-card" aria-labelledby="meHeading" id="me">
                <h2 class="ma-title" id="meHeading">My account</h2>
                <p class="ma-current">Logged in as <strong>{{ myEmail }}</strong></p>

                <form class="ma-form" @submit.prevent="emailStep === 'code' ? confirmEmail() : sendEmailCode()" novalidate>
                    <h3 class="ma-subtitle">Change my email</h3>
                    <div class="ap-field" v-if="emailStep === 'email'">
                        <label class="ap-label" for="myNewEmail">New email</label>
                        <input type="email" id="myNewEmail" class="ap-input" maxlength="100" autocomplete="email" v-model="emailForm.email"
                               aria-describedby="myNewEmailError myNewEmailHint" @input="clearError">
                        <p class="ap-hint" id="myNewEmailHint">We send a code to the new email to make sure it's yours.</p>
                        <p class="ap-error" id="myNewEmailError" role="alert"></p>
                    </div>
                    <div class="ap-field" v-else>
                        <label class="ap-label" for="myEmailCode">Code sent to {{ emailForm.sentTo }}</label>
                        <gs-code-boxes id="myEmailCode" describedby="myEmailCodeError" v-model="emailForm.code" :disabled="busy" @complete="confirmEmail"></gs-code-boxes>
                        <p class="ap-error" id="myEmailCodeError" role="alert"></p>
                    </div>
                    <div class="ma-actions">
                        <button type="submit" class="btn btn-primary" :disabled="busy">{{ emailStep === 'code' ? 'Confirm the new email' : 'Send the code' }}</button>
                        <button type="button" class="btn btn-secondary" v-if="emailStep === 'code'" :disabled="busy" @click="cancelEmail">Cancel</button>
                    </div>
                </form>

                <form class="ma-form ma-form-line" @submit.prevent="changePassword" novalidate>
                    <h3 class="ma-subtitle">Change my password</h3>
                    <div class="ap-field">
                        <label class="ap-label" for="myCurrent">Current password</label>
                        <input type="password" id="myCurrent" class="ap-input" maxlength="255" autocomplete="current-password" v-model="pass.current"
                               aria-describedby="myCurrentError" @input="clearError">
                        <p class="ap-error" id="myCurrentError" role="alert"></p>
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="myPassword">New password</label>
                        <input type="password" id="myPassword" class="ap-input" maxlength="72" autocomplete="new-password" v-model="pass.password"
                               aria-describedby="myPasswordError myPasswordHint" @input="clearError">
                        <p class="ap-hint" id="myPasswordHint">At least 8 characters, 1 capital letter and 1 symbol (like ! @ # $).</p>
                        <p class="ap-error" id="myPasswordError" role="alert"></p>
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="myPassword2">Type it again</label>
                        <input type="password" id="myPassword2" class="ap-input" maxlength="72" autocomplete="new-password" v-model="pass.password2"
                               aria-describedby="myPassword2Error" @input="clearError">
                        <p class="ap-error" id="myPassword2Error" role="alert"></p>
                    </div>
                    <button type="submit" class="btn btn-primary" :disabled="busy">Change password</button>
                </form>
            </section>
        </div>
    </main>
<?php require __DIR__ . '/../components/page-data.php'; ?>
</div>

</body>
</html>
