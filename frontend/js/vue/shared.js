// Author: all team
// vue helpers for every page, admin and store (loaded after common.js)

const GS = {
  mounted: false,
  vm: null,
};

// reads a json script tag that php printed
GS.data = (id) => {
  const tag = document.getElementById(id);
  if (!tag) return {};
  try {
    return JSON.parse(tag.textContent || "{}") || {};
  } catch (e) {
    return {};
  }
};

// an assistant answer as safe html: everything escaped first, then only **bold**, links into the store, "- " lists and line breaks
GS.aiFormat = (text) => {
  const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
  const inline = (t) => esc(t)
    .replace(/\*\*([^*]{1,200})\*\*/g, "<strong>$1</strong>")
    .replace(/\[([^\]]{1,120})\]\((\/GamingStore\/[A-Za-z0-9\/_.\-?=&;%#]{0,300})\)/g, '<a href="$2">$1</a>');
  const html = [];
  let list = [];
  const endList = () => {
    if (list.length) html.push("<ul>" + list.map((li) => "<li>" + li + "</li>").join("") + "</ul>");
    list = [];
  };
  String(text || "").split(/\n/).forEach((line) => {
    const item = /^\s*(?:[-*•]|\d+[.)])\s+(.*)$/.exec(line);
    if (item) {
      list.push(inline(item[1]));
    } else {
      endList();
      if (line.trim()) html.push("<p>" + inline(line.trim()) + "</p>");
    }
  });
  endList();
  return html.join("");
};

// admin pages mount on #main, store pages on #app
GS.isAdmin = () => !document.getElementById("app");

// fetch to php, same reply shape as postCart {ok, status, data}
GS.api = async (url, { method = "POST", body } = {}) => {
  // the csrf code from header.php goes with every request, php refuses a POST without it
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || "";
  const options = { method, headers: { "X-Requested-With": "fetch", "X-CSRF-Token": csrf }, credentials: "same-origin" };
  if (body !== undefined && method !== "GET") {
    options.body = body instanceof FormData || body instanceof URLSearchParams ? body : new URLSearchParams(body);
  }
  let res;
  try {
    res = await fetch(url, options);
  } catch (e) {
    const message = "Can't reach the store. Check your connection and try again.";
    return { ok: false, status: 0, data: { message, error: message } };
  }
  // logged out admin goes back to the login page
  if (res.status === 401 && GS.isAdmin() && !window.location.pathname.endsWith("/login.php")) {
    window.location.href = "/GamingStore/frontend/admin/login.php";
  }
  let data = {};
  try {
    data = (await res.json()) || {};
  } catch (e) {
    data = { message: "Unexpected reply from the server.", error: "Unexpected reply from the server." };
  }
  return { ok: res.ok && data.ok === true, status: res.status, data };
};

// the admin's line after Update ratings: yellow when OPENCRITIC_KEY or a match needs fixing
GS.ratingsMessage = (notes = []) => {
  const list = notes.map((n) => (typeof n === "string" ? { text: n, problem: false } : n));
  const warn = list.some((n) => n.problem);
  return { text: warn ? "Ratings saved, but something is missing:" : "Ratings saved.", error: false, warn, notes: list.map((n) => n.text) };
};

// state shared by the navbar, cards and page apps
GS.store = Vue.reactive({
  cartCount: 0,
  cartTotal: 0,
  wishlist: [],
});

// popups: open id is reactive, focus moves are the same as popups.js
const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

GS.popup = {
  trigger: null,
  esc: null,

  // visible, focusable controls inside a popup
  items(el) {
    return [...el.querySelectorAll(FOCUSABLE)].filter((item) => item.offsetParent !== null);
  },

  current() {
    return GS.vm && GS.vm.openPopup ? document.getElementById(GS.vm.openPopup) : null;
  },

  // shows a popup and moves focus into it
  async open(id, triggerEl) {
    if (!GS.vm) return;
    if (GS.vm.openPopup && GS.vm.openPopup !== id) GS.popup.close(false);
    GS.popup.trigger = triggerEl || document.activeElement;
    GS.vm.openPopup = id;
    document.body.classList.add("popup-open");
    if (GS.popup.esc) GS.popup.esc();
    GS.popup.esc = onEscape(() => GS.popup.close());
    if (triggerEl) triggerEl.setAttribute("aria-expanded", "true");
    await Vue.nextTick();
    const el = document.getElementById(id);
    if (!el) return;
    const items = GS.popup.items(el);
    const field = items.find((item) => item.matches("input, select, textarea"));
    const first = field || items.find((item) => !item.matches(".popup-close")) || items[0];
    if (first) first.focus();
  },

  // hides the open popup and returns focus to its trigger
  close(returnFocus = true) {
    if (!GS.vm || !GS.vm.openPopup) return;
    if (GS.popup.esc) GS.popup.esc();
    GS.popup.esc = null;
    GS.vm.openPopup = "";
    document.body.classList.remove("popup-open");
    const trigger = GS.popup.trigger;
    if (trigger) {
      trigger.setAttribute("aria-expanded", "false");
      if (returnFocus && document.body.contains(trigger)) trigger.focus();
    }
    GS.popup.trigger = null;
  },
};

// keeps tab inside a popup or dialog: after the last control it goes back to the first, shift+tab the other way
GS.trapTab = (e, container, items = GS.popup.items(container)) => {
  if (e.key !== "Tab" || !items.length) return;
  const first = items[0];
  const last = items[items.length - 1];
  if (e.shiftKey && document.activeElement === first) {
    e.preventDefault();
    last.focus();
  } else if (!e.shiftKey && document.activeElement === last) {
    e.preventDefault();
    first.focus();
  } else if (!container.contains(document.activeElement)) {
    e.preventDefault();
    first.focus();
  }
};

// one listener for esc and keeping tab inside the open popup
document.addEventListener("keydown", (e) => {
  const popup = GS.popup.current();
  if (popup) GS.trapTab(e, popup);
});

// admin dialogs: the page behind stops scrolling, esc closes the newest one, the focus goes back to what opened it
GS.modal = {
  count: 0,
  open(close, trigger = document.activeElement) {
    GS.modal.count++;
    document.body.classList.add("modal-open");
    return { trigger, releaseEsc: onEscape(close), closed: false };
  },
  close(handle, returnFocus = true) {
    if (!handle || handle.closed) return;
    handle.closed = true;
    handle.releaseEsc();
    GS.modal.count = Math.max(0, GS.modal.count - 1);
    if (!GS.modal.count) document.body.classList.remove("modal-open");
    const trigger = handle.trigger;
    if (returnFocus && trigger && trigger.focus && document.body.contains(trigger)) trigger.focus();
  },
};

// small helpers every page app gets, so the page scripts don't write them again
GS.helpers = {
  methods: {
    priceHtml(n) {
      return priceHtml(n);
    },
    formatCurrency(n) {
      return formatCurrency(n);
    },
    clearError(e) {
      clearFieldError(e.target);
    },
    clearGroupError(ref) {
      clearFieldError(this.$refs[ref]);
    },
    // breaks text on new lines like nl2br
    lines(text) {
      return String(text ?? "").split(/\r\n|\r|\n/);
    },
    // status badge colour, same as status_class() in functions.php
    statusClass(status) {
      return "is-" + String(status).toLowerCase();
    },
  },
};

// the code from the email
// the hidden input sends the code with the form and holds its error for validation.js
GS.codeBoxes = {
  props: { modelValue: { type: String, default: "" }, id: String, describedby: String, disabled: Boolean },
  emits: ["update:modelValue", "complete"],
  computed: {
    digits() {
      return Array.from({ length: 6 }, (_, i) => this.modelValue[i] || "");
    },
  },
  methods: {
    box(i) {
      return this.$el.querySelectorAll(".code-box")[i];
    },
    // the new code, then the cursor on box
    set(code, at) {
      code = code.replace(/\D+/g, "").slice(0, 6);
      this.$emit("update:modelValue", code);
      clearFieldError(this.$refs.hidden);
      this.$nextTick(() => {
        this.$el.querySelectorAll(".code-box").forEach((el, i) => { el.value = this.digits[i]; });
        this.box(Math.min(at ?? code.length, 5))?.focus();
        if (code.length === 6) this.$emit("complete", code);
      });
    },
    // the boxes fill from the left: a click on an empty box further on goes to the first empty one
    onFocus(i) {
      if (i > this.modelValue.length) this.box(this.modelValue.length)?.focus();
      else this.box(i)?.select();
    },
    onKey(i, e) {
      const code = this.modelValue;
      if (/^\d$/.test(e.key)) {
        e.preventDefault();
        this.set(code.slice(0, i) + e.key + code.slice(i + 1), i + 1);
      } else if (e.key === "Backspace") {
        e.preventDefault();
        if (code[i]) this.set(code.slice(0, i) + code.slice(i + 1), i);
        else if (i > 0) this.set(code.slice(0, i - 1) + code.slice(i), i - 1);
      } else if (e.key === "ArrowLeft" && i > 0) {
        e.preventDefault();
        this.box(i - 1).focus();
      } else if (e.key === "ArrowRight" && i < code.length) {
        e.preventDefault();
        this.box(Math.min(i + 1, 5)).focus();
      }
    },
    onPaste(i, e) {
      e.preventDefault();
      this.set(this.modelValue.slice(0, i) + (e.clipboardData || window.clipboardData).getData("text"));
    },
    // phones and the code autofill type without key names
    onInput(i, e) {
      this.set(this.modelValue.slice(0, i) + e.target.value.replace(/\D+/g, "") + this.modelValue.slice(i + 1));
    },
  },
  template: `<div class="code-boxes" role="group" aria-label="Code from the email, 6 numbers" :aria-describedby="describedby">
    <input v-for="(d, i) in digits" :key="i" class="input code-box" type="text" inputmode="numeric" :value="d" :id="i === 0 ? id : null"
           :autocomplete="i === 0 ? 'one-time-code' : 'off'" :aria-label="'Number ' + (i + 1) + ' of 6'" :disabled="disabled"
           @keydown="onKey(i, $event)" @paste="onPaste(i, $event)" @input="onInput(i, $event)" @focus="onFocus(i)">
    <input type="hidden" name="code" :value="modelValue" ref="hidden" :aria-describedby="describedby">
  </div>`,
};

// starts the page app: store pages get the shell, admin pages mount on #main
GS.mount = (options, selector) => {
  const store = !!GS.shell && !GS.isAdmin();
  const app = Vue.createApp({ mixins: store ? [GS.helpers, GS.shell] : [GS.helpers], ...options });
  // keep the spaces between tags like the php markup
  app.config.compilerOptions.whitespace = "preserve";
  if (store && GS.installShell) GS.installShell(app);
  GS.mounted = true;
  GS.vm = app.mount(selector || (store ? "#app" : "#main"));
  return GS.vm;
};

// Author: all team shared
