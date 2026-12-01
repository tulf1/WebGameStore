// contact us: the message form, sent to contact_send.php (which emails it to the store)
// Author: <FAHAD ALGHAMDI> 

const CONTACT_URL = "/GamingStore/backend/customer/contact_send.php";
const CONTACT = GS.data("pageData");

GS.mount({
  data() {
    return {
      topics: CONTACT.topics || [],
      msg: { name: CONTACT.name || "", email: CONTACT.email || "", topic: "", order: "", message: "", website: "" },
      sentText: CONTACT.flash || "",
      sentIsError: !!CONTACT.flashIsError,
      formError: "",
      sending: false,
    };
  },

  methods: {
    // checks the form with validation.js before it is sent
    validateContact(form) {
      const f = (name) => form.elements[name];
      let ok = validateRequired(f("name"), "Please enter your name.");
      ok = (validateRequired(f("email"), "Please enter your email.") && validateEmail(f("email"))) && ok;
      ok = validateChoice(f("topic"), "Please choose a topic.") && ok;
      if (!isBlank(f("order").value) && !/^(ORD-?)?\d{1,8}$/i.test(f("order").value.trim())) {
        showFieldError(f("order"), "Order numbers look like ORD-00012.");
        ok = false;
      }
      if (validateRequired(f("message"), "Please write your message.") && f("message").value.trim().length < 10) {
        showFieldError(f("message"), "Please write a little more (at least 10 characters).");
        ok = false;
      }
      if (!ok) focusFirstInvalid(form);
      return ok;
    },

    async sendMessage(e) {
      const form = e.currentTarget;
      this.formError = "";
      if (!this.validateContact(form) || this.sending) return;
      this.sending = true;
      const { data } = await GS.api(CONTACT_URL, { body: new URLSearchParams(new FormData(form)) });
      this.sending = false;
      if (!data.ok) {
        const field = data.field && form.elements[data.field];
        if (field) {
          showFieldError(field, data.error);
          field.focus();
        } else {
          this.formError = data.error || "Your message wasn't sent. Please try again.";
        }
        return;
      }
      // sent: the message box empties, name and email stay for another message
      Object.assign(this.msg, { topic: "", order: "", message: "" });
      this.sentText = data.message;
      this.sentIsError = false;
      this.$nextTick(() => this.$refs.sentMsg?.focus());
    },
  },
});
