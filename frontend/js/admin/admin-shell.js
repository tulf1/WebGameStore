// Author: Faisal Abdulaziz Alhajri 

// sidebar
function initAdminSidebar() {
  const sidebar = document.getElementById("adminSidebar");
  if (!sidebar) return;

  const toggle = document.getElementById("sidebarToggle");
  const profile = document.getElementById("sidebarProfile");
  const profileBtn = document.getElementById("profileBtn");
  const menu = document.getElementById("profileMenu");
  const drawerBtn = document.getElementById("drawerBtn");
  const phone = window.matchMedia("(max-width: 860px)");
  const STORE_KEY = "gs-admin-sidebar-collapsed";

  let collapsed = false;
  try {
    collapsed = localStorage.getItem(STORE_KEY) === "1";
  } catch {
    collapsed = false;
  }

  function setCollapsed(value) {
    collapsed = value;
    sidebar.classList.toggle("is-collapsed", value);
    document.body.classList.toggle("sb-collapsed", value);
    toggle.setAttribute("aria-expanded", value ? "false" : "true");
    toggle.setAttribute("aria-label", value ? "Expand sidebar" : "Collapse sidebar");
    try {
      localStorage.setItem(STORE_KEY, value ? "1" : "0");
    } catch {
    }
  }

  let drawerEsc = null;
  function setDrawer(open, moveFocus = false) {
    if (drawerEsc) drawerEsc();
    drawerEsc = open && phone.matches ? onEscape(() => setDrawer(false, true)) : null;
    sidebar.classList.toggle("is-open", open);
    document.body.classList.toggle("drawer-open", open);
    if (drawerBtn) drawerBtn.setAttribute("aria-expanded", open ? "true" : "false");
    toggle.setAttribute("aria-expanded", open ? "true" : "false");
    if (!moveFocus) return;
    const target = open ? toggle : drawerBtn;
    requestAnimationFrame(() => target && target.focus());
  }

  function applyLayout() {
    if (phone.matches) {
      sidebar.classList.remove("is-collapsed");
      document.body.classList.remove("sb-collapsed");
      toggle.setAttribute("aria-label", "Close menu");
      setDrawer(false);
    } else {
      sidebar.classList.remove("is-open");
      document.body.classList.remove("drawer-open");
      setCollapsed(collapsed);
    }
  }
  applyLayout();
  phone.addEventListener("change", applyLayout);

  toggle.addEventListener("click", () => {
    if (phone.matches) setDrawer(false, true);
    else setCollapsed(!sidebar.classList.contains("is-collapsed"));
  });
  if (drawerBtn) drawerBtn.addEventListener("click", () => setDrawer(true, true));

  let menuEsc = null;
  function setMenu(open) {
    if (menuEsc) menuEsc();
    menuEsc = open ? onEscape(() => { setMenu(false); profileBtn.focus(); }) : null;
    menu.hidden = !open;
    profileBtn.setAttribute("aria-expanded", open ? "true" : "false");
  }
  profileBtn.addEventListener("click", (e) => {
    e.stopPropagation();
    setMenu(menu.hidden);
    if (!menu.hidden) menu.querySelector("a, button").focus();
  });
  document.addEventListener("click", (e) => {
    if (!menu.hidden && !profile.contains(e.target)) setMenu(false);
  });

}

// confirm popup
function confirmDialog({ title = "Are you sure?", message = "", confirmLabel = "Confirm", cancelLabel = "Cancel", danger = false } = {}) {
  return new Promise((resolve) => {
    const opener = document.activeElement;

    const backdrop = document.createElement("div");
    backdrop.className = "modal-backdrop";

    const box = document.createElement("div");
    box.className = "modal confirm-modal";
    box.setAttribute("role", "alertdialog");
    box.setAttribute("aria-modal", "true");
    box.setAttribute("aria-labelledby", "confirmTitle");
    box.setAttribute("aria-describedby", "confirmText");

    const h = document.createElement("h2");
    h.id = "confirmTitle";
    h.className = "modal-title";
    h.textContent = title;
    const p = document.createElement("p");
    p.id = "confirmText";
    p.className = "modal-text";
    p.textContent = message;

    const actions = document.createElement("div");
    actions.className = "modal-actions";
    const cancel = document.createElement("button");
    cancel.type = "button";
    cancel.className = "btn btn-secondary";
    cancel.textContent = cancelLabel;
    const ok = document.createElement("button");
    ok.type = "button";
    ok.className = "btn " + (danger ? "btn-danger" : "btn-primary");
    ok.textContent = confirmLabel;
    actions.append(cancel, ok);
    box.append(h, p, actions);
    backdrop.append(box);
    document.body.append(backdrop);

    const modal = GS.modal.open(() => done(false), opener);
    function done(answer) {
      document.removeEventListener("keydown", onKey, true);
      backdrop.remove();
      GS.modal.close(modal);
      resolve(answer);
    }
    function onKey(e) {
      if (e.key === "Tab") {
        e.preventDefault();
        (document.activeElement === ok ? cancel : ok).focus();
      }
    }
    document.addEventListener("keydown", onKey, true);
    cancel.addEventListener("click", () => done(false));
    ok.addEventListener("click", () => done(true));
    backdrop.addEventListener("click", (e) => {
      if (e.target === backdrop) done(false);
    });
    cancel.focus();
  });
}

// order details popup
function openOrderModal(href) {
  let box = document.getElementById("orderModal");
  if (!box) {
    box = document.createElement("div");
    box.id = "orderModal";
    box.className = "modal-backdrop om-backdrop";
    box.hidden = true;
    box.innerHTML = `
      <div class="modal om-modal" role="dialog" aria-modal="true" aria-labelledby="omTitle">
        <div class="om-head">
          <h2 class="modal-title" id="omTitle">Order details</h2>
          <div class="om-tools">
            <a class="link-arrow" id="omFull" href="#">Open full page<span class="ap-icon ap-icon-chevron" aria-hidden="true"></span></a>
            <button type="button" class="mp-edit-close" id="omClose" aria-label="Close order details">
              <span class="ap-icon ap-icon-close" aria-hidden="true"></span>
            </button>
          </div>
        </div>
        <iframe class="om-frame" id="omFrame" title="Order details" src="about:blank"></iframe>
      </div>`;
    document.body.append(box);
    box.querySelector("#omClose").addEventListener("click", closeOrderModal);
    box.addEventListener("click", (e) => {
      if (e.target === box) closeOrderModal();
    });
  }
  const url = new URL(href, window.location.href);
  url.searchParams.set("embed", "1");
  if (!openOrderModal.modal) openOrderModal.modal = GS.modal.open(closeOrderModal);
  box.querySelector("#omFull").href = href;
  box.querySelector("#omFrame").src = url.pathname + url.search;
  box.hidden = false;
  box.querySelector("#omClose").focus();
}

function closeOrderModal() {
  const box = document.getElementById("orderModal");
  if (!box || box.hidden) return;
  box.hidden = true;
  box.querySelector("#omFrame").src = "about:blank";
  GS.modal.close(openOrderModal.modal, !openOrderModal.changed);
  openOrderModal.modal = null;
  // status changed inside -> reload so the list is right
  if (openOrderModal.changed) {
    window.location.reload();
    return;
  }
}

// messages from the page inside the popup
window.addEventListener("message", (e) => {
  if (e.origin !== window.location.origin || !e.data) return;
  if (e.data.type === "orders-changed") openOrderModal.changed = true;
  if (e.data.type === "orders-close") closeOrderModal();
});

// links with data-order-modal open the popup
document.addEventListener("click", (e) => {
  const a = e.target.closest && e.target.closest("a[data-order-modal]");
  if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
  e.preventDefault();
  openOrderModal(a.getAttribute("href"));
});

// remove msg from url
function clearMessageFromUrl() {
  const url = new URL(window.location.href);
  if (!url.searchParams.has("msg")) return;
  ["msg", "id", "order", "to", "from", "n"].forEach((k) => url.searchParams.delete(k));
  window.history.replaceState(null, "", url.pathname + (url.search ? url.search : "") + url.hash);
}

GS.shotViewer = {
  props: { shots: { type: Array, required: true }, shown: { type: Array, required: true }, url: { type: String, required: true } },
  emits: ["update:shown"],
  data() {
    return { index: -1, back: null, stopEsc: null };
  },
  computed: {
    id() {
      return this.shots[this.index];
    },
    on() {
      return this.shown.includes(this.id);
    },
  },
  methods: {
    open(i) {
      this.back = document.activeElement;
      this.index = i;
      this.stopEsc = onEscape(() => this.close());
      this.$nextTick(() => {
        this.$refs.dialog.showModal();
        this.$refs.toggleBtn?.focus();
      });
    },
    close() {
      if (this.stopEsc) this.stopEsc();
      this.stopEsc = null;
      if (this.$refs.dialog.open) this.$refs.dialog.close();
      this.index = -1;
      this.back?.focus();
    },
    move(step) {
      const n = this.shots.length;
      this.index = (this.index + step + n) % n;
    },
    toggle() {
      this.$emit("update:shown", this.on ? this.shown.filter((s) => s !== this.id) : [...this.shown, this.id]);
    },
    key(e) {
      if (e.key === "ArrowRight") this.move(1);
      if (e.key === "ArrowLeft") this.move(-1);
    },
  },
  template: `
    <dialog ref="dialog" class="shot-viewer" aria-label="Screenshot preview" @keydown="key" @click.self="close" @cancel.prevent="close">
      <div class="shot-viewer-box" v-if="index >= 0">
        <img class="shot-viewer-img" :src="url + 't_screenshot_big/' + id + '.jpg'" :alt="'Screenshot ' + (index + 1) + ' of ' + shots.length">
        <div class="shot-viewer-bar">
          <button type="button" class="btn btn-secondary btn-sm" @click="move(-1)" :disabled="shots.length < 2">Previous</button>
          <span class="shot-viewer-count" aria-live="polite">{{ index + 1 }} / {{ shots.length }}</span>
          <button type="button" class="btn btn-secondary btn-sm" @click="move(1)" :disabled="shots.length < 2">Next</button>
          <button type="button" ref="toggleBtn" :class="['btn btn-sm shot-viewer-toggle', on ? 'btn-primary' : 'btn-secondary']" :aria-pressed="on ? 'true' : 'false'" @click="toggle">
            {{ on ? 'Shown on the product page' : 'Hidden, click to show' }}
          </button>
          <button type="button" class="btn btn-secondary btn-sm" @click="close">Close</button>
        </div>
      </div>
    </dialog>`,
};

document.documentElement.classList.add("js");

document.addEventListener("DOMContentLoaded", () => {
  initAdminSidebar();
  clearMessageFromUrl();
});

// Author: Faisal Abdulaziz Alhajri ID: 2250030073
