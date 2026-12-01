// AI Assistant page js: the admin's chat with the assistant, and the saved customer chats (backend/admin/ai_action.php)
// Name : NASSER TURKI WAHBU

const AI = GS.data("pageData");

GS.mount({
  data() {
    return {
      model: AI.model,
      customersUrl: AI.customersUrl,
      status: { state: AI.enabled ? "checking" : "problem", problem: AI.enabled ? "" : "off", checking: false,
                message: "The assistant is turned off. Set AI_CHAT=on in .env to use it." },
      statusTries: 0,
      tab: "ask",
      text: "",
      busy: false,
      seconds: 0,
      timer: null,
      chatId: null,
      messages: [],
      suggestions: [
        "What games are trending this week, in our store and in the world?",
        "How did sales go this month compared to last month?",
        "Which games are low on stock?",
        "Any contact messages or failed emails this week?",
        "Summarise the bad reviews from the last 30 days.",
        "How are the partner gift codes and APIs doing?",
        "Who are our top 5 customers this year?",
        "Write an email to the customer of our newest order to thank them.",
      ],
      filter: "customer",
      filters: [{ key: "customer", label: "Customer chats" }, { key: "refused", label: "With refused questions" }, { key: "admin", label: "Admin chats" }],
      chats: [],
      chatsLoading: false,
      chatsLoaded: false,
      chat: null,
    };
  },

  computed: {
    canAsk() {
      return this.status.state !== "problem";
    },
  },

  mounted() {
    if (this.status.problem !== "off") this.checkStatus();
  },

  methods: {
    format: GS.aiFormat,

    // starts the node service and the model when the page opens, and says what is missing if it can't
    async checkStatus() {
      this.status.checking = true;
      const { data } = await GS.api(AI.actionUrl + "?action=status&warm=1", { method: "GET" });
      this.status.checking = false;
      if (!data.ok || !data.ready) {
        Object.assign(this.status, { state: "problem", problem: data.problem || "", message: data.message || data.error || "The assistant can't be reached." });
        return;
      }
      this.status.state = data.loaded ? "ready" : "loading";
      if (!data.loaded && this.statusTries++ < 30) setTimeout(() => this.checkStatus(), 5000);
    },
    scrollDown() {
      this.$nextTick(() => { const log = this.$refs.log; if (log) log.scrollTop = log.scrollHeight; });
    },

    async ask(question) {
      const q = (question || this.text).trim();
      if (!q || this.busy) return;
      this.messages.push({ from: "me", text: q });
      this.text = "";
      this.busy = true;
      this.seconds = 0;
      this.timer = setInterval(() => this.seconds++, 1000);
      this.scrollDown();
      const body = { action: "ask", message: q };
      if (this.chatId) body.chat_id = this.chatId;
      const { ok, data } = await GS.api(AI.actionUrl, { body });
      clearInterval(this.timer);
      this.busy = false;
      if (data.chat_id) this.chatId = data.chat_id;
      if (ok) this.status.state = "ready";
      const draft = ok && data.draft ? { ...data.draft, state: "", error: "", note: "" } : null;
      this.messages.push(ok && data.answer ? { from: "bot", text: data.answer, draft }
        : { from: "bot", error: true, text: data.error || "The assistant didn't answer. Please try again." });
      this.scrollDown();
      this.$nextTick(() => this.$refs.input?.focus());
    },
    // the same "Send email" as Manage Customers, with what the admin checked in the form
    async sendDraft(draft) {
      draft.state = "sending";
      draft.error = "";
      const { ok, data } = await GS.api(AI.mailUrl, { body: { action: "send_email", id: draft.customer_id || 0, email: (draft.email || "").trim(), subject: draft.subject.trim(), message: draft.message.trim() } });
      if (ok) {
        Object.assign(draft, { state: "sent", note: data.message || "Email sent." });
      } else {
        Object.assign(draft, { state: "", error: data.error || "The email wasn't sent. Try again." });
      }
    },
    restart() {
      Object.assign(this, { chatId: null, messages: [], text: "" });
      this.$nextTick(() => this.$refs.input?.focus());
    },

    // the saved chats
    openChats() {
      this.tab = "chats";
      if (!this.chatsLoaded) this.loadChats(this.filter);
    },
    async loadChats(filter) {
      this.filter = filter;
      this.chatsLoading = true;
      this.chat = null;
      const { data } = await GS.api(AI.actionUrl + "?action=chats&filter=" + encodeURIComponent(filter), { method: "GET" });
      this.chatsLoading = false;
      this.chatsLoaded = true;
      this.chats = data.ok ? data.chats : [];
    },
    async openChat(c) {
      this.chat = { ...c, loading: true, error: "", messages: [] };
      const { data } = await GS.api(AI.actionUrl + "?action=chat&id=" + c.id, { method: "GET" });
      if (!this.chat || this.chat.id !== c.id) return;
      this.chat.loading = false;
      if (data.ok) this.chat.messages = data.messages;
      else this.chat.error = data.error || "Could not load this chat.";
    },
  },
});
