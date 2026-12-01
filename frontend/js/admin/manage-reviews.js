// manage reviews: the reviews table with its search and filters, hide / show and delete through review_action.php
// Author: Saud Alshahrani 

const MR = GS.data("pageData");

GS.mount({
  data() {
    return {
      updated: MR.updated,
      show: MR.show || "all",
      stars: MR.stars || 0,
      q: MR.q || "",
      reviews: MR.reviews || [],
      productUrl: MR.productUrl,
      ordersUrl: MR.ordersUrl,
      open: {},      // reviews with their whole text shown (review_id => true)
      busy: null,    // the review being changed
      notice: null,
    };
  },

  computed: {
    counts() {
      const hidden = this.reviews.filter((r) => r.is_hidden).length;
      return { all: this.reviews.length, hidden, shown: this.reviews.length - hidden };
    },
    newThisMonth() {
      return this.reviews.filter((r) => r.new_month).length;
    },
    // the average of what the store shows: not hidden, not from a cancelled order
    average() {
      const live = this.reviews.filter((r) => !r.is_hidden && !r.cancelled);
      return live.length ? live.reduce((sum, r) => sum + r.rating, 0) / live.length : 0;
    },
    showOptions() {
      return [
        { key: "all", label: "All", count: this.counts.all },
        { key: "shown", label: "Shown", count: this.counts.shown },
        { key: "hidden", label: "Hidden", count: this.counts.hidden },
      ];
    },
    starOptions() {
      return [0, 5, 4, 3, 2, 1].map((key) => ({
        key, count: key ? this.reviews.filter((r) => r.rating === key).length : this.reviews.length,
      }));
    },
    // the table after the filters and the search
    shown() {
      const words = this.q.trim().toLowerCase().split(/\s+/).filter(Boolean);
      return this.reviews.filter((r) => {
        if (this.show === "shown" && r.is_hidden) return false;
        if (this.show === "hidden" && !r.is_hidden) return false;
        if (this.stars && r.rating !== this.stars) return false;
        const text = [r.game, r.version, r.reviewer, r.customer, r.email, r.comment, r.order_ref].join(" ").toLowerCase();
        return words.every((w) => text.includes(w));
      });
    },
  },

  watch: {
    show() { this.saveUrl(); },
    stars() { this.saveUrl(); },
    q() { this.saveUrl(); },
  },

  methods: {
    // the page address with the filters and the search, so refresh and back keep them
    pageUrl() {
      const params = new URLSearchParams();
      if (this.show !== "all") params.set("show", this.show);
      if (this.stars) params.set("stars", this.stars);
      if (this.q.trim()) params.set("q", this.q.trim());
      const qs = params.toString();
      return MR.self + (qs ? "?" + qs : "");
    },
    saveUrl() {
      history.replaceState(null, "", this.pageUrl());
    },
    pageNotice(type, text) {
      this.notice = { type, text };
      this.$nextTick(() => this.$refs.notice?.focus());
    },
    async send(review, action) {
      this.busy = review.review_id;
      const { data } = await GS.api(MR.actionUrl, { body: { action, id: review.review_id } });
      this.busy = null;
      if (!data.ok) this.pageNotice("error", data.error || "Nothing was changed.");
      return data;
    },

    async toggleHidden(review) {
      const data = await this.send(review, review.is_hidden ? "show" : "hide");
      if (!data.ok) return;
      review.is_hidden = data.is_hidden;
      showToast(data.message);
    },

    async remove(review) {
      const yes = await confirmDialog({
        title: "Delete this review?",
        message: review.reviewer + "’s review of " + review.game + " is deleted for good. To only take it off the store, use Hide.",
        confirmLabel: "Delete review",
        danger: true,
      });
      if (!yes) return;
      const data = await this.send(review, "delete");
      if (!data.ok) return;
      this.reviews = this.reviews.filter((r) => r.review_id !== review.review_id);
      this.pageNotice("success", data.message);
    },
  },
});

// Author: Saud Alshahrani 
