// the store's chat assistant: a button at the bottom right of every store page, answers come from backend/customer/ai_chat.php
// the conversation stays while the visitor moves between pages (sessionStorage), and starts again in a new tab
// the button only shows when the assistant can answer (Ollama running, model installed)
// Name : NASSER TURKI WAHBU

(() => {
  const URL_ASK = "/GamingStore/backend/customer/ai_chat.php";
  const SAVE_KEY = "gsAiChat";
  const signedIn = !!GS.data("shellData").customer;   // page-data.php gives the signed-in account, null for a guest

  const load = () => {
    try {
      return JSON.parse(sessionStorage.getItem(SAVE_KEY)) || {};
    } catch (e) {
      return {};
    }
  };
  const box = document.createElement("div");
  box.id = "aiChat";
  document.body.appendChild(box);

  Vue.createApp({
    template: `
<div class="aic" v-if="ready">
  <button type="button" class="aic-open" ref="opener" v-show="!open" @click="show" aria-haspopup="dialog">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20.5l1.4-4.9A8 8 0 1 1 21 12Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><path d="M8.5 12h.01M12 12h.01M15.5 12h.01" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/></svg>
    <span>Ask us</span>
  </button>
  <section class="aic-panel" v-if="open" role="dialog" aria-modal="false" aria-labelledby="aicTitle" @keydown.esc="hide">
    <header class="aic-head">
      <div>
        <h2 class="aic-title" id="aicTitle">Store assistant</h2>
        <p class="aic-sub">Answers come from our games, reviews and store info.</p>
      </div>
      <button type="button" class="aic-icon-btn" @click="restart" v-if="messages.length" title="New chat" aria-label="Start a new chat">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 12a8 8 0 1 0 2.3-5.6M4 4v4h4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
      </button>
      <button type="button" class="aic-icon-btn" @click="hide" aria-label="Close the assistant">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
      </button>
    </header>
    <div class="aic-log" ref="log" aria-live="polite">
      <div class="aic-msg is-bot">
        <p>Hi! Ask me about our games, prices, what players think of a game, best sellers, delivery or your orders.</p>
      </div>
      <div class="aic-chips" v-if="!messages.length">
        <button type="button" class="aic-chip" v-for="s in suggestions" :key="s" @click="send(s)">{{ s }}</button>
      </div>
      <div v-for="(m, i) in messages" :key="i" :class="['aic-msg', m.from === 'me' ? 'is-me' : 'is-bot', { 'is-error': m.error }]" dir="auto">
        <p v-if="m.from === 'me' || m.error">{{ m.text }}</p>
        <div v-else class="aic-answer" v-html="format(m.text)"></div>
      </div>
      <div class="aic-msg is-bot aic-wait" v-if="busy" role="status">
        <span class="aic-dots" aria-hidden="true"><i></i><i></i><i></i></span>
        <span>{{ seconds < 8 ? 'Looking it up…' : 'Still working on it, the assistant runs on our own server…' }}</span>
      </div>
    </div>
    <form class="aic-form" @submit.prevent="send()">
      <label for="aicInput" class="sr-only">Your question</label>
      <textarea id="aicInput" ref="input" v-model="text" rows="1" maxlength="500" dir="auto" placeholder="Ask about a game, an order…"
                @keydown.enter.exact.prevent="send()" :disabled="busy"></textarea>
      <button type="submit" class="aic-send" :disabled="busy || !text.trim()" aria-label="Send">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 12h13M13 6l6 6-6 6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
      </button>
    </form>
    <p class="aic-note">The assistant can make mistakes. Prices and stock on the game page are always right.</p>
  </section>
</div>`,

    data() {
      const saved = load();
      return { ready: false, open: !!saved.open, text: "", busy: false, seconds: 0, timer: null,
               chatId: saved.chatId || null, messages: Array.isArray(saved.messages) ? saved.messages.slice(-30) : [] };
    },

    computed: {
      // on a game page the first suggestion is about that game
      suggestions() {
        const game = document.querySelector(".pd-title")?.textContent.trim();
        const list = ["What are your best sellers?", "Which games are coming soon?"];
        if (game) list.unshift("What do people say about " + game.slice(0, 60) + "?");
        list.push(signedIn ? "Where is my last order?" : "How long does delivery take?");
        return list;
      },
    },

    async mounted() {
      await this.checkReady(this.open);
      if (this.ready && this.open) this.scrollDown();
    },

    methods: {
      format: GS.aiFormat,
      // warm = start loading the model now, so the first answer is quicker
      async checkReady(warm) {
        const { data } = await GS.api(URL_ASK + "?status=1" + (warm ? "&warm=1" : ""), { method: "GET" });
        this.ready = !!(data && data.ready);
      },
      save() {
        try {
          sessionStorage.setItem(SAVE_KEY, JSON.stringify({ open: this.open, chatId: this.chatId, messages: this.messages.slice(-30) }));
        } catch (e) { /* private mode: the chat just isn't kept between pages */ }
      },
      show() {
        this.checkReady(true);
        this.open = true;
        this.save();
        this.$nextTick(() => { this.scrollDown(); this.$refs.input?.focus(); });
      },
      hide() {
        this.open = false;
        this.save();
        this.$nextTick(() => this.$refs.opener?.focus());
      },
      restart() {
        Object.assign(this, { chatId: null, messages: [], text: "" });
        this.save();
        this.$refs.input?.focus();
      },
      scrollDown() {
        this.$nextTick(() => { const log = this.$refs.log; if (log) log.scrollTop = log.scrollHeight; });
      },

      async send(question) {
        const q = (question || this.text).trim();
        if (!q || this.busy) return;
        this.messages.push({ from: "me", text: q });
        this.text = "";
        this.busy = true;
        this.seconds = 0;
        this.timer = setInterval(() => this.seconds++, 1000);
        this.scrollDown();
        const body = { message: q };
        if (this.chatId) body.chat_id = this.chatId;
        const { ok, data } = await GS.api(URL_ASK, { body });
        clearInterval(this.timer);
        this.busy = false;
        if (data.chat_id) this.chatId = data.chat_id;
        this.messages.push(ok && data.answer
          ? { from: "bot", text: data.answer }
          : { from: "bot", error: true, text: data.error || data.message || "The assistant is not available right now. Please try again later." });
        this.save();
        this.scrollDown();
        this.$nextTick(() => this.$refs.input?.focus());
      },
    },
  }).mount(box);
})();
