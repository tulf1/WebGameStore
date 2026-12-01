// for login the user input before go to php server
// Name : NASSER TURKI WAHBU 

const LOGIN = GS.data("pageData");

// send the user error if login fail
if (window.location.search && window.history.replaceState) {
  window.history.replaceState(null, "", window.location.pathname);
}

GS.mount({
  components: { "gs-code-boxes": GS.codeBoxes },
  data() {
    return {
      email: LOGIN.prefillUser || "",
      password: "",
      step: LOGIN.step || "login",
      codeEmail: LOGIN.codeEmail || "",
      code: "",
      password2: "",
      codeSetup: !!LOGIN.codeSetup,
      setupNeeded: !!LOGIN.setupNeeded,
      setupLogin: !!LOGIN.setupLogin,
      message: LOGIN.message || "",
      isError: !!LOGIN.isError,
      showPass: false,
      sending: false,
    };
  },

  methods: {
    // Validates Returns true if the form can submit.
    validateLoginForm() {
      const username = this.$refs.email;
      const password = this.$refs.password;
      const userOk =
        validateRequired(username, "Please enter your email.") &&
        validateMaxLength(username, 100, "Email must be 100 characters or fewer.") &&
        validateEmail(username);
      const passOk = validateRequired(password, "Please enter your password.");

      if (!userOk) username.focus();
      else if (!passOk) password.focus();
      return userOk && passOk;
    },

    // check if valid before go
    async login() {
      this.message = "";
      if (this.sending || !this.validateLoginForm()) return;
      this.sending = true;
      const { data } = await GS.api(LOGIN.loginUrl, { body: { email: this.email, password: this.password } });
      if (data.ok && data.redirect) {
        window.location.href = data.redirect;
        return;
      }
      this.sending = false;
      if (data.ok && data.step === "code") {
        this.showCodeStep(data.email);
        return;
      }
      if (data.ok && data.step === "setup") {
        this.setupLogin = true;
        this.step = "setup";
        this.email = "";
        this.password = "";
        this.password2 = "";
        this.message = data.message || "";
        this.isError = false;
        this.$nextTick(() => this.$refs.setupEmail?.focus());
        return;
      }
      if (data.setup) {
        this.setupNeeded = true;
        this.backToLogin(data.error);
        return;
      }
      this.message = data.error || data.message || "Something went wrong.";
      this.isError = true;
      this.$nextTick(() => this.$refs.password.focus());
    },

    showCodeStep(email) {
      this.step = "code";
      this.codeEmail = email || this.codeEmail;
      this.code = "";
      this.password = "";
      this.message = "";
      this.isError = false;
      this.$nextTick(() => document.getElementById("loginCode")?.focus());
    },

    backToLogin(message) {
      this.step = this.setupNeeded ? "setup" : "login";
      this.setupLogin = false;
      this.codeSetup = false;
      this.code = "";
      this.message = message || "";
      this.isError = !!message;
      this.$nextTick(() => (this.$refs.email || this.$refs.setupEmail)?.focus());
    },

    async setup() {
      const email = this.$refs.setupEmail;
      const pass = this.$refs.setupPassword;
      const pass2 = this.$refs.setupPassword2;
      this.message = "";
      const okEmail = validateRequired(email, "Please enter your email.") && validateEmail(email);
      let okPass = validateRequired(pass, "Please enter a new password.") && validateMinLength(pass, 8, "Password must be at least 8 characters.");
      if (okPass && !/[A-Z]/.test(pass.value)) {
        showFieldError(pass, "Password needs at least one capital letter (A–Z).");
        okPass = false;
      } else if (okPass && !/[^A-Za-z0-9\s]/.test(pass.value)) {
        showFieldError(pass, "Password needs at least one symbol, like ! @ # $ or %.");
        okPass = false;
      }
      let okPass2 = validateRequired(pass2, "Please type the password again.");
      if (okPass2 && pass2.value !== pass.value) {
        showFieldError(pass2, "The two passwords are not the same.");
        okPass2 = false;
      }
      const first = [okEmail || email, okPass || pass, okPass2 || pass2].find((x) => x !== true);
      if (first) {
        first.focus();
        return;
      }
      if (this.sending) return;
      this.sending = true;
      const { data } = await GS.api(LOGIN.loginUrl, { body: { action: "setup", email: this.email, password: this.password, password2: this.password2 } });
      this.sending = false;
      if (data.ok && data.step === "code") {
        this.password2 = "";
        this.codeSetup = true;
        this.showCodeStep(data.email);
        return;
      }
      if (data.restart) {
        this.setupNeeded = false;
        this.backToLogin(data.error);
        return;
      }
      const refs = { email, password: pass, password2: pass2 };
      Object.entries(data.fields || {}).forEach(([k, v]) => refs[k] && showFieldError(refs[k], v));
      this.message = data.error || data.message || "Something went wrong.";
      this.isError = true;
      const bad = Object.keys(data.fields || {}).map((k) => refs[k]).find(Boolean);
      (bad || email).focus();
    },

    async sendCode() {
      const box = document.querySelector('#codeForm input[name="code"]');
      this.message = "";
      if (this.sending) return;
      if (this.code.length !== 6) {
        showFieldError(box, "Enter the 6 numbers from the email.");
        document.getElementById("loginCode")?.focus();
        return;
      }
      this.sending = true;
      const { data } = await GS.api(LOGIN.loginUrl, { body: { action: "code", code: this.code } });
      if (data.ok && data.redirect) {
        window.location.href = data.redirect;
        return;
      }
      this.sending = false;
      if (data.restart) {
        this.backToLogin(data.error);
        return;
      }
      this.code = "";
      this.message = data.error || data.message || "Something went wrong.";
      this.isError = true;
      this.$nextTick(() => {
        showFieldError(box, "Wrong code.");
        document.getElementById("loginCode")?.focus();
      });
    },

    async resendCode() {
      if (this.sending) return;
      this.sending = true;
      const { data } = await GS.api(LOGIN.loginUrl, { body: { action: "resend" } });
      this.sending = false;
      if (data.restart) {
        this.backToLogin(data.error);
        return;
      }
      if (data.ok) {
        this.showCodeStep(data.email);
        this.message = "A new code was sent. The old one no longer works.";
        return;
      }
      this.message = data.error || data.message || "Something went wrong.";
      this.isError = true;
    },

    async startOver() {
      if (this.sending) return;
      await GS.api(LOGIN.loginUrl, { body: { action: "cancel" } });
      this.backToLogin("");
    },

    // Clear a field's error
    clearIfFilled(e) {
      if (!isBlank(e.target.value)) clearFieldError(e.target);
    },

    // Show or hide password
    togglePassword(e) {
      this.showPass = !this.showPass;
      (e?.currentTarget?.parentElement.querySelector("input") || this.$refs.password || this.$refs.setupPassword)?.focus();
    },
  },
});
