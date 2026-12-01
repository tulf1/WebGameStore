// manage customers: the customers and emails tables, the customer popup (details, block, email, password code)
// and the email popup, all through customer_action.php
// Author: Rakan Tawfiq 

const MC = GS.data("pageData");

GS.mount({
  data() {
    return {
      updated: MC.updated,
      tab: MC.tab || "customers",
      show: MC.show || "all",
      q: MC.q || "",
      mailShow: "all",
      week: MC.week || { emails: 0, failed: 0 },
      customers: MC.customers || [],
      emails: MC.emails || [],
      ordersUrl: MC.ordersUrl,
      notice: null,
      cust: null,   // the open customer popup
      mail: null,   // the open email popup
    };
  },

  computed: {
    counts() {
      const accounts = this.customers.filter((c) => c.is_account).length;
      return {
        all: this.customers.length,
        accounts,
        guests: this.customers.length - accounts,
        blocked: this.customers.filter((c) => c.is_account && !c.is_active).length,
      };
    },
    newThisMonth() {
      return this.customers.filter((c) => c.new_month).length;
    },
    showOptions() {
      return [
        { key: "all", label: "All", count: this.counts.all },
        { key: "accounts", label: "Accounts", count: this.counts.accounts },
        { key: "guests", label: "Guests", count: this.counts.guests },
        { key: "blocked", label: "Blocked", count: this.counts.blocked },
      ];
    },
    // the customers table after the filter and the search
    shown() {
      const words = this.q.trim().toLowerCase().split(/\s+/).filter(Boolean);
      return this.customers.filter((c) => {
        if (this.show === "accounts" && !c.is_account) return false;
        if (this.show === "guests" && c.is_account) return false;
        if (this.show === "blocked" && (!c.is_account || c.is_active)) return false;
        const text = (c.name + " " + c.email + " " + c.phone + " #" + c.customer_id).toLowerCase();
        return words.every((w) => text.includes(w));
      });
    },
    mailOptions() {
      return [
        { key: "all", label: "All", count: this.emails.length },
        { key: "contact", label: "Contact Us", count: this.emails.filter((m) => m.kind === "contact").length },
        { key: "failed", label: "Failed", count: this.emails.filter((m) => m.status === "failed").length },
      ];
    },
    shownEmails() {
      if (this.mailShow === "contact") return this.emails.filter((m) => m.kind === "contact");
      if (this.mailShow === "failed") return this.emails.filter((m) => m.status === "failed");
      return this.emails;
    },
  },

  watch: {
    tab() { this.saveUrl(); },
    show() { this.saveUrl(); },
    q() { this.saveUrl(); },
  },

  mounted() {
    if (MC.openId) this.openCustomer(MC.openId, null);
  },

  methods: {
    // the page address with the tab, filter and search, so refresh and back keep them
    pageUrl(extra = {}) {
      const p = { tab: this.tab, show: this.show, q: this.q.trim(), ...extra };
      const params = new URLSearchParams();
      if (p.tab === "emails") params.set("tab", "emails");
      if (p.show && p.show !== "all") params.set("show", p.show);
      if (p.q) params.set("q", p.q);
      if (p.customer) params.set("customer", p.customer);
      const qs = params.toString();
      return MC.self + (qs ? "?" + qs : "");
    },
    saveUrl() {
      history.replaceState(null, "", this.pageUrl(this.cust ? { customer: this.cust.id } : {}));
    },
    setTab(tab) {
      this.tab = tab;
    },
    mailLabel(status) {
      return { sent: "Sent", logged: "Saved only", failed: "Failed" }[status] || status;
    },
    mailClass(status) {
      return { sent: "is-delivered", logged: "is-shipped", failed: "is-cancelled" }[status] || "";
    },
    spentOf(orders) {
      return orders.filter((o) => o.status !== "Cancelled").reduce((sum, o) => sum + o.total, 0);
    },
    // a click anywhere on a row opens it (but not on its links and buttons)
    rowClick(item, e) {
      if (e.target.closest("a, button, input, select")) return;
      if (item.email_id) this.openEmail(item.email_id, null);
      else this.openCustomer(item.customer_id, null);
    },
    trapTab(e, ref) {
      GS.trapTab(e, this.$refs[ref]);
    },
    // a line at the top of the page for a change made in a popup
    pageNotice(type, text) {
      this.notice = { type, text };
    },
    // a sent email goes to the top of the emails table too, and counts in the 7 days card
    addEmailRow(row) {
      if (!row || this.emails.some((m) => m.email_id === row.email_id)) return;
      this.emails.unshift(row);
      this.week.emails++;
      if (row.status === "failed") this.week.failed++;
    },

    // the customer popup
    async openCustomer(id, trigger) {
      if (this.cust) return;
      this.cust = {
        id, loading: true, error: "", msg: null, busy: false, compose: false,
        data: null, form: { name: "", email: "", phone: "", address: "" }, mail: { subject: "", message: "" }, instruction: "", aiNote: "",
        orders: [], emails: [], wishlist: 0, cart: 0,
      };
      this.custModal = GS.modal.open(() => this.closeCustomer(), trigger || document.activeElement);
      this.saveUrl();
      this.$nextTick(() => this.$refs.custTitle?.focus());
      const { data } = await GS.api(MC.actionUrl + "?action=details&id=" + encodeURIComponent(id), { method: "GET" });
      if (!this.cust || this.cust.id !== id) return;
      this.cust.loading = false;
      if (!data.ok) {
        this.cust.error = data.error || "Could not load this customer.";
        return;
      }
      this.fillCustomer(data.customer);
      Object.assign(this.cust, { orders: data.orders || [], emails: data.emails || [], wishlist: data.wishlist, cart: data.cart });
    },
    fillCustomer(c) {
      this.cust.data = c;
      this.cust.form = { name: c.raw_name, email: c.email, phone: c.phone, address: c.address };
      // the table row shows the same
      const row = this.customers.find((r) => r.customer_id === c.customer_id);
      if (row) Object.assign(row, { name: c.name, email: c.email, phone: c.phone, is_active: c.is_active });
    },
    closeCustomer() {
      if (!this.cust || this.mail) return;
      this.cust = null;
      GS.modal.close(this.custModal);
      this.custModal = null;
      this.saveUrl();
    },
    // sends one action for the open customer, shows its answer in the popup
    async custAction(body) {
      const cust = this.cust;
      cust.busy = true;
      cust.msg = null;
      const { data } = await GS.api(MC.actionUrl, { body: { id: cust.id, ...body } });
      cust.busy = false;
      return data;
    },
    showCustMsg(type, text) {
      this.cust.msg = { type, text };
      this.$nextTick(() => this.$refs.custMsg?.focus());
    },
    // a problem with one box shows under that box, anything else at the top of the popup
    showError(form, data, fallback) {
      const field = data.field && form && form.elements[data.field];
      if (field) {
        showFieldError(field, data.error);
        field.focus();
      } else {
        this.showCustMsg("error", data.error || fallback);
      }
    },

    async saveCustomer(e) {
      const form = e.currentTarget;
      const f = (name) => form.elements[name];
      let ok = validateRequired(f("name"), "Please enter a name.");
      ok = (validateRequired(f("email"), "Please enter an email.") && validateEmail(f("email"))) && ok;
      if (!isBlank(f("phone").value) && !validatePhone(f("phone"))) ok = false;
      if (!validateShortAddress(f("address"), false)) ok = false;
      if (!ok) return focusFirstInvalid(form);
      const data = await this.custAction({ action: "update", ...this.cust.form });
      if (!data.ok) return this.showError(form, data, "The details weren't saved.");
      this.fillCustomer(data.customer);
      this.showCustMsg("success", "The details were saved.");
    },

    async toggleBlock() {
      const c = this.cust.data;
      const block = c.is_active;
      const yes = await confirmDialog({
        title: block ? "Block " + c.name + "?" : "Unblock " + c.name + "?",
        message: block
          ? "They can't sign in until you unblock the account, and they're signed out on their next page. Their orders stay."
          : "They can sign in again with their password.",
        confirmLabel: block ? "Block account" : "Unblock account",
        danger: block,
      });
      if (!yes || !this.cust) return;
      const data = await this.custAction({ action: block ? "block" : "unblock" });
      if (!data.ok) return this.showCustMsg("error", data.error || "Nothing was changed.");
      this.fillCustomer(data.customer);
      this.showCustMsg("success", block ? "The account is blocked." : "The account is active again.");
    },

    async sendCode() {
      const data = await this.custAction({ action: "send_code" });
      this.showCustMsg(data.ok ? "success" : "error", data.ok ? data.message : data.error || "The code wasn't sent.");
      this.reloadCustomerEmails();
    },

    toggleCompose() {
      this.cust.compose = !this.cust.compose;
      if (this.cust.compose) this.$nextTick(() => document.getElementById("composeSubject")?.focus());
    },
    // the admin's words -> a draft subject and message, which the admin edits before Send
    async writeWithAi() {
      const instruction = (this.cust.instruction || "").trim();
      if (instruction.length < 3) {
        this.cust.aiNote = "Write a few words about what the email should say.";
        return;
      }
      this.cust.aiNote = "Writing the email…";
      const data = await this.custAction({ action: "compose_email", instruction });
      if (!data.ok) {
        this.cust.aiNote = data.error || "The email wasn't written.";
        return;
      }
      Object.assign(this.cust.mail, { subject: data.subject, message: data.message });
      this.cust.aiNote = data.note;
    },
    async sendMessage(e) {
      const form = e.currentTarget;
      let ok = validateRequired(form.elements.subject, "Please write a subject.");
      ok = validateRequired(form.elements.message, "Please write the message.") && ok;
      if (!ok) return focusFirstInvalid(form);
      const data = await this.custAction({ action: "send_email", ...this.cust.mail });
      if (!data.ok && data.field) return this.showError(form, data, "");
      this.showCustMsg(data.ok ? "success" : "error", data.ok ? data.message : data.error || "The email wasn't sent.");
      if (data.ok) Object.assign(this.cust, { compose: false, mail: { subject: "", message: "" } });
      this.reloadCustomerEmails();
    },
    // the popup's email list and the page's emails table after something was sent
    async reloadCustomerEmails() {
      const id = this.cust && this.cust.id;
      if (!id) return;
      const { data } = await GS.api(MC.actionUrl + "?action=details&id=" + encodeURIComponent(id), { method: "GET" });
      if (!data.ok || !this.cust || this.cust.id !== id) return;
      this.cust.emails = data.emails || [];
      this.cust.emails.slice().reverse().forEach((m) => this.addEmailRow({ ...m, name: this.cust.data.name }));
    },

    // the email popup
    async openEmail(id, trigger) {
      if (this.mail) return;
      this.mail = { id, loading: true, error: "", msg: null, busy: false, data: null };
      this.mailModal = GS.modal.open(() => this.closeEmail(), trigger || document.activeElement);
      this.$nextTick(() => this.$refs.mailTitle?.focus());
      const { data } = await GS.api(MC.actionUrl + "?action=email&id=" + encodeURIComponent(id), { method: "GET" });
      if (!this.mail || this.mail.id !== id) return;
      this.mail.loading = false;
      if (!data.ok) {
        this.mail.error = data.error || "Could not load this email.";
        return;
      }
      this.mail.data = data.email;
    },
    closeEmail() {
      if (!this.mail) return;
      this.mail = null;
      GS.modal.close(this.mailModal);
      this.mailModal = null;
    },
    async resendEmail() {
      const mail = this.mail;
      mail.busy = true;
      mail.msg = null;
      const { data } = await GS.api(MC.actionUrl, { body: { action: "resend", id: mail.id } });
      mail.busy = false;
      mail.msg = { type: data.ok ? "success" : "error", text: data.ok ? data.message : data.error || "The email wasn't sent." };
      if (this.cust) this.reloadCustomerEmails();
      else this.pageNotice(data.ok ? "success" : "error", mail.msg.text + " Refresh the page to see it in the list.");
    },
  },
});

// Author: Rakan Tawfiq 