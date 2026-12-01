// manage the admin page js
// Name : NASSER TURKI WAHBU 

const MA = GS.data("pageData");

GS.mount({
  components: { "gs-code-boxes": GS.codeBoxes },
  data() {
    return {
      admins: MA.admins || [],
      myEmail: MA.myEmail || "",
      add: { email: "", password: "", password2: "" },
      emailForm: { email: "", code: "", sentTo: "" },
      emailStep: "email",
      pass: { current: "", password: "", password2: "" },
      busy: false,
      notice: null,
    };
  },

  methods: {
    clearError(e) {
      clearFieldError(e.target);
    },
    el(id) {
      return document.getElementById(id);
    },
    when(value) {
      if (!value) return "Never";
      const d = new Date(String(value).replace(" ", "T"));
      return isNaN(d) ? value : d.toLocaleString("en-GB", { day: "numeric", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" });
    },
    pageNotice(type, text) {
      this.notice = { type, text };
      this.$nextTick(() => this.$refs.notice?.focus());
    },
    newPasswordOk(passId, pass2Id) {
      const pass = this.el(passId);
      const pass2 = this.el(pass2Id);
      let ok = validateRequired(pass, "Please enter a password.") && validateMinLength(pass, 8, "Password must be at least 8 characters.");
      if (ok && !/[A-Z]/.test(pass.value)) {
        showFieldError(pass, "Password needs at least one capital letter (A–Z).");
        ok = false;
      } else if (ok && !/[^A-Za-z0-9\s]/.test(pass.value)) {
        showFieldError(pass, "Password needs at least one symbol, like ! @ # $ or %.");
        ok = false;
      }
      let ok2 = validateRequired(pass2, "Please type the password again.");
      if (ok2 && pass2.value !== pass.value) {
        showFieldError(pass2, "The two passwords are not the same.");
        ok2 = false;
      }
      return [ok || pass, ok2 || pass2];
    },
    focusFirst(results) {
      const bad = results.find((x) => x !== true);
      if (bad) bad.focus();
      return !bad;
    },
    async send(body, fieldIds) {
      this.busy = true;
      const { data } = await GS.api(MA.actionUrl, { body });
      this.busy = false;
      if (data.ok) {
        this.notice = null;
        if (data.admins) this.admins = data.admins;
        return data;
      }
      const bad = Object.entries(data.fields || {}).map(([k, v]) => {
        const input = fieldIds[k] && this.el(fieldIds[k]);
        if (input) showFieldError(input, v);
        return input;
      }).find(Boolean);
      if (bad) bad.focus();
      else this.pageNotice("error", data.error || "Nothing was changed.");
      return data;
    },

    async addAdmin() {
      const email = this.el("newEmail");
      const checks = [validateRequired(email, "Please enter an email.") && validateEmail(email) || email, ...this.newPasswordOk("newPassword", "newPassword2")];
      if (!this.focusFirst(checks)) return;
      const data = await this.send({ action: "add", ...this.add }, { email: "newEmail", password: "newPassword", password2: "newPassword2" });
      if (!data.ok) return;
      this.add = { email: "", password: "", password2: "" };
      this.pageNotice("success", data.message);
    },

    async removeAdmin(admin) {
      const yes = await confirmDialog({
        title: "Remove this admin?",
        message: admin.email + " will not be able to log in to the admin panel anymore.",
        confirmLabel: "Remove admin",
        danger: true,
      });
      if (!yes) return;
      const data = await this.send({ action: "remove", admin_id: admin.admin_id }, {});
      if (data.ok) this.pageNotice("success", data.message);
    },

    async sendEmailCode() {
      const email = this.el("myNewEmail");
      if (!this.focusFirst([validateRequired(email, "Please enter the new email.") && validateEmail(email) || email])) return;
      const data = await this.send({ action: "email_code", email: this.emailForm.email }, { email: "myNewEmail" });
      if (!data.ok) return;
      this.emailForm.sentTo = data.sentTo;
      this.emailForm.code = "";
      this.emailStep = "code";
      this.$nextTick(() => this.el("myEmailCode")?.focus());
    },

    async confirmEmail() {
      const box = document.querySelector('#me input[name="code"]');
      if (this.emailForm.code.length !== 6) {
        if (box) showFieldError(box, "Enter the 6 numbers from the email.");
        this.el("myEmailCode")?.focus();
        return;
      }
      if (this.busy) return;
      const data = await this.send({ action: "email_confirm", code: this.emailForm.code }, {});
      if (data.ok) {
        this.myEmail = data.email;
        this.cancelEmail();
        this.pageNotice("success", data.message);
        return;
      }
      if (data.restart) {
        this.cancelEmail();
        return;
      }
      this.emailForm.code = "";
      this.notice = null;
      this.$nextTick(() => {
        if (box) showFieldError(box, data.error || "That code is not right.");
        this.el("myEmailCode")?.focus();
      });
    },

    cancelEmail() {
      this.emailStep = "email";
      this.emailForm = { email: "", code: "", sentTo: "" };
    },

    async changePassword() {
      const current = this.el("myCurrent");
      const checks = [validateRequired(current, "Please enter your current password.") || current, ...this.newPasswordOk("myPassword", "myPassword2")];
      if (!this.focusFirst(checks)) return;
      const data = await this.send({ action: "password", ...this.pass }, { current: "myCurrent", password: "myPassword", password2: "myPassword2" });
      if (!data.ok) return;
      this.pass = { current: "", password: "", password2: "" };
      this.pageNotice("success", data.message);
    },
  },
});
