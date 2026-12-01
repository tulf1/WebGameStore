<?php
// AI Assistant: the admin asks about the store (sales, trends, stock, messages...) and reads what customers asked the store chat
// Name : NASSER TURKI WAHBU
require_once __DIR__ . '/../../backend/includes/admin_page.php';

$pageTitle  = 'AI Assistant';
$pageType   = 'admin';
$pageScript = 'ai-assistant';
$activeNav  = 'ai-assistant';

$pageData = [
    'actionUrl' => '/GamingStore/backend/admin/ai_action.php',
    'mailUrl'   => '/GamingStore/backend/admin/customer_action.php',
    'customersUrl' => '/GamingStore/frontend/admin/manage-customers.php',
    'enabled'   => strtolower((string) getenv('AI_CHAT')) !== 'off',
    'model'     => (string) (getenv('AI_MODEL') ?: 'qwen3:8b'),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../components/header.php'; ?>
</head>
<body class="admin-page ai-page">

<div class="app">
    <?php require __DIR__ . '/../components/admin-sidebar.php'; ?>

    <main class="content" id="main" v-cloak>
        <header class="page-header">
            <div>
                <h1>AI Assistant</h1>
                <p>Ask about sales, trends, stock, orders, reviews and messages. It reads the store's data and can write emails to customers for you to check and send; it changes nothing on its own. Runs on {{ model }} on this computer.</p>
            </div>
        </header>

        <div class="notice is-error ai-problem" role="status" v-if="status.state === 'problem'">
            <span class="ap-icon ap-icon-error" aria-hidden="true"></span>
            <p>{{ status.message }}</p>
            <button type="button" class="btn btn-secondary btn-sm" @click="checkStatus" :disabled="status.checking" v-if="status.problem !== 'off'">Check again</button>
        </div>

        <div class="ai-tabs" role="tablist" aria-label="AI Assistant">
            <button type="button" role="tab" :class="['ai-tab', { 'is-active': tab === 'ask' }]" :aria-selected="tab === 'ask' ? 'true' : 'false'" @click="tab = 'ask'">Ask</button>
            <button type="button" role="tab" :class="['ai-tab', { 'is-active': tab === 'chats' }]" :aria-selected="tab === 'chats' ? 'true' : 'false'" @click="openChats">Customer chats</button>
        </div>

        <!-- ask -->
        <section class="card ai-ask" v-show="tab === 'ask'" aria-label="Ask the assistant">
            <p :class="['ai-status', 'is-' + status.state]" role="status" v-if="status.state !== 'problem'">
                <span class="ai-status-dot" aria-hidden="true"></span>
                <template v-if="status.state === 'checking'">Checking the assistant…</template>
                <template v-else-if="status.state === 'loading'">Loading {{ model }} into memory. You can ask now, the first answer waits for it (up to a minute).</template>
                <template v-else>Ready</template>
            </p>
            <div class="ai-log" ref="log" aria-live="polite">
                <div class="ai-empty" v-if="!messages.length">
                    <h2>What would you like to know?</h2>
                    <div class="ai-chips">
                        <button type="button" class="ai-chip" v-for="s in suggestions" :key="s" :disabled="busy || !canAsk" @click="ask(s)">{{ s }}</button>
                    </div>
                </div>
                <template v-for="(m, i) in messages" :key="i">
                    <div :class="['ai-msg', m.from === 'me' ? 'is-me' : 'is-bot', { 'is-error': m.error }]" dir="auto">
                        <p v-if="m.from === 'me' || m.error">{{ m.text }}</p>
                        <div v-else class="ai-answer" v-html="format(m.text)"></div>
                    </div>
                    <!-- the email the assistant wrote: nothing goes out until the admin presses Send -->
                    <form class="ai-mail" v-if="m.draft && m.draft.state !== 'discarded'" @submit.prevent="sendDraft(m.draft)" :aria-label="'Email to ' + (m.draft.name || m.draft.email)">
                        <p class="ai-mail-head" v-if="m.draft.customer_id">
                            <strong>Email to {{ m.draft.name }}</strong> <span>&lt;{{ m.draft.email }}&gt;</span>
                            <a :href="customersUrl + '?customer=' + m.draft.customer_id" target="_blank" rel="noopener">Open customer</a>
                        </p>
                        <template v-if="m.draft.state !== 'sent'">
                            <template v-if="!m.draft.customer_id">
                                <label class="ap-label" :for="'mailTo' + i">To (email address)</label>
                                <input class="ap-input" type="email" :id="'mailTo' + i" v-model="m.draft.email" maxlength="100" required :disabled="m.draft.state === 'sending'" autocomplete="off">
                            </template>
                            <label class="ap-label" :for="'mailSubject' + i">Subject</label>
                            <input class="ap-input" :id="'mailSubject' + i" v-model="m.draft.subject" maxlength="150" required :disabled="m.draft.state === 'sending'">
                            <label class="ap-label" :for="'mailMessage' + i">Message</label>
                            <textarea class="ap-input" :id="'mailMessage' + i" v-model="m.draft.message" rows="7" maxlength="4000" required dir="auto" :disabled="m.draft.state === 'sending'"></textarea>
                            <p class="ai-mail-error" role="alert" v-if="m.draft.error">{{ m.draft.error }}</p>
                            <div class="ai-mail-actions">
                                <button type="button" class="btn btn-secondary" :disabled="m.draft.state === 'sending'" @click="m.draft.state = 'discarded'">Discard</button>
                                <button type="submit" class="btn btn-primary" :disabled="m.draft.state === 'sending' || !m.draft.email.trim() || !m.draft.subject.trim() || !m.draft.message.trim()">
                                    {{ m.draft.state === 'sending' ? 'Sending…' : 'Send email' }}</button>
                            </div>
                        </template>
                        <p class="ai-mail-done" role="status" v-else>{{ m.draft.note }}</p>
                    </form>
                </template>
                <div class="ai-msg is-bot ai-wait" v-if="busy" role="status">
                    <span class="ai-dots" aria-hidden="true"><i></i><i></i><i></i></span>
                    Reading the store data… {{ seconds }}s
                </div>
            </div>
            <form class="ai-form" @submit.prevent="ask()">
                <label for="aiInput" class="sr-only">Your question</label>
                <textarea id="aiInput" ref="input" class="ap-input" v-model="text" rows="2" maxlength="1000" dir="auto"
                          placeholder="e.g. How did sales go this week compared to last week?" @keydown.enter.exact.prevent="ask()" :disabled="busy || !canAsk"></textarea>
                <div class="ai-form-actions">
                    <button type="button" class="btn btn-secondary" v-if="messages.length" :disabled="busy" @click="restart">New chat</button>
                    <button type="submit" class="btn btn-primary" :disabled="busy || !text.trim() || !canAsk">Ask</button>
                </div>
            </form>
        </section>

        <!-- what customers asked the store chat -->
        <section class="ai-chats" v-show="tab === 'chats'" aria-label="Saved chats">
            <ul class="pill-row" aria-label="Which chats">
                <li v-for="f in filters" :key="f.key">
                    <button type="button" :class="['pill', { 'is-active': filter === f.key }]" :aria-pressed="filter === f.key ? 'true' : 'false'"
                            @click="loadChats(f.key)">{{ f.label }}</button>
                </li>
            </ul>
            <p class="ap-hint">Chats are kept for 30 days. "Refused" means the assistant turned a question down: off topic, an attempt to change its rules, or rude words.</p>
            <div class="ai-chat-grid">
                <section class="card ai-chat-list" aria-label="Chats">
                    <p class="mc-loading" v-if="chatsLoading">Loading…</p>
                    <div class="empty-state" v-else-if="!chats.length"><h3>No chats yet</h3><p>Chats show up here when someone uses the assistant.</p></div>
                    <ul v-else>
                        <li v-for="c in chats" :key="c.id">
                            <button type="button" :class="['ai-chat-item', { 'is-active': chat && chat.id === c.id }]" @click="openChat(c)">
                                <span class="ai-chat-title" dir="auto">{{ c.title || '(no question)' }}</span>
                                <span class="ai-chat-meta">{{ c.who }} · {{ c.last }} · {{ c.messages }} messages
                                    <span class="ai-refused" v-if="c.refused">{{ c.refused }} refused</span></span>
                            </button>
                        </li>
                    </ul>
                </section>
                <section class="card ai-chat-view" aria-label="Chat">
                    <div class="empty-state" v-if="!chat"><h3>Pick a chat</h3><p>Its questions and answers show here.</p></div>
                    <template v-else>
                        <h2 class="ai-view-title">{{ chat.who }} · {{ chat.last }}</h2>
                        <p class="mc-loading" v-if="chat.loading">Loading…</p>
                        <div class="notice is-error" role="alert" v-if="chat.error"><span class="ap-icon ap-icon-error" aria-hidden="true"></span><p>{{ chat.error }}</p></div>
                        <div v-for="(m, i) in chat.messages" :key="i" :class="['ai-msg', m.sender === 'user' ? 'is-me' : 'is-bot', { 'is-refused': m.blocked }]" dir="auto">
                            <p v-if="m.sender === 'user'">{{ m.body }}</p>
                            <div v-else class="ai-answer" v-html="format(m.body)"></div>
                            <span class="ai-msg-meta">{{ m.time }}<template v-if="m.seconds !== null"> · {{ m.seconds }}s</template><template v-if="m.tools"> · used {{ m.tools }}</template><template v-if="m.blocked"> · refused</template></span>
                        </div>
                    </template>
                </section>
            </div>
        </section>
    </main>
<?php require __DIR__ . '/../components/page-data.php'; ?>
</div>

</body>
</html>
