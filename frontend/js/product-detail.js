// Author: Saud Alshahrani 
// product page: add to cart, help popup and the write a review popup

const PD = GS.data("pageData");
const REVIEW_URL = "/GamingStore/backend/customer/review_add.php";
const CHECKOUT_PAGE_URL = "/GamingStore/frontend/customer/checkout.php";

// global js shared obj from shared.js
GS.mount({
  data() {
    return {
      game: PD.game,
      versions: PD.versions || [],
      screenshots: PD.screenshots || [],   // IGDB codes of the shown screenshots
      brokenShots: [],                     // the ones IGDB couldn't load
      shotIndex: 0,
      view: -1,          // the big picture: -1 = the cover, else the screenshot's place in shownShots
      videos: PD.videos || [],   // YouTube trailers [{ id, name }]
      videoView: -1,             // the trailer in the big box, -1 = none
      videoPlaying: false,       // its player is loaded only after a click
      canHover: window.matchMedia("(hover: hover) and (pointer: fine)").matches,
      ratings: PD.ratings || null,
      criticLimit: 3,
      barShown: false,   // the bar at the bottom Buy Now scrolled out of view
      genres: PD.genres || [],
      related: PD.related || [],
      relatedMore: PD.relatedMore || "",
      reviews: PD.reviews || [],
      summary: PD.summary || { count: 0, average: 0 },
      reviewStatus: PD.reviewStatus || { can: false, reason: "not_bought" },
      conditionHelp: PD.conditionHelp || {},
      conditions: PD.conditions || [],
      reviewMax: PD.reviewMax || 1000,
      inCart: PD.inCart || 0,
      qty: "1",
      addBusy: false,
      buyBusy: false,
      cartMsg: { text: "", cls: "" },
      reviewLimit: 5,   // reviews shown, "Show more reviews" adds 5
      reviewFlash: null,
      // review form
      rating: 0,
      hoverStars: 0,
      ratingWords: ["", "Poor", "Fair", "Good", "Very good", "Excellent"],
      reviewer: PD.reviewName || "",
      comment: "",
      reviewMsg: { text: "", cls: "" },
      reviewSending: false,
    };
  },

  computed: {
    stock() {
      return this.game ? this.game.stock : 0;
    },
    canAdd() {
      return Math.max(0, this.stock - this.inCart);
    },
    // the blurred picture behind the big box
    mediaBackdrop() {
      if (this.videoView >= 0) return this.videoPoster(this.videos[this.videoView].id, "mqdefault");
      return this.view < 0 ? this.game.cover : this.shotSrc(this.shownShots[this.view], "t_screenshot_med");
    },
    // one line on how close critics and players are
    agreeText() {
      const gap = this.ratings.players.percent - this.ratings.critics.score;
      if (Math.abs(gap) <= 7) return "Critics and players agree on this one.";
      return gap > 0 ? "Players like it more than critics do." : "Critics like it more than players do.";
    },
    // the screenshots that loaded 
    shownShots() {
      return this.screenshots.filter((id) => !this.brokenShots.includes(id));
    },
    // one button per platform it opens the same condition on that platform 
    platformOptions() {
      const byName = new Map();
      this.versions.forEach((v) => byName.set(v.platform, [...(byName.get(v.platform) || []), v]));
      return [...byName].map(([name, list]) => {
        const inStock = list.filter((v) => v.stock > 0);
        const cheapest = (rows) => [...rows].sort((a, b) => a.price - b.price)[0];
        const target = name === this.game.platform ? this.game
          : list.find((v) => v.condition_type === this.game.condition_type && v.stock > 0) || cheapest(inStock.length ? inStock : list);
        const prices = new Set((inStock.length ? inStock : list).map((v) => v.price));
        return { name, id: target.product_id, current: name === this.game.platform, inStock: inStock.length > 0,
                 price: cheapest(inStock.length ? inStock : list).price, from: prices.size > 1 };
      });
    },
    // the conditions on this platform
    conditionOptions() {
      return this.versions.filter((v) => v.platform === this.game.platform)
        .map((v) => ({ id: v.product_id, name: v.condition_type, price: v.price, stock: v.stock, current: v.product_id === this.game.product_id }));
    },
    shownReviews() {
      return this.reviews.slice(0, this.reviewLimit);
    },
  },

  watch: {
    // a screenshot that failed back to the cover
    shownShots(list) {
      if (this.view >= list.length) this.view = -1;
    },
  },

  mounted() {
    // the bottom bar shows once the Buy Now button has scrolled up out of view
    const buy = document.getElementById("buyNowBtn");
    if (buy && "IntersectionObserver" in window) {
      new IntersectionObserver(([entry]) => {
        this.barShown = !entry.isIntersecting && entry.boundingClientRect.top < 0;
      }).observe(buy);
    }

    const url = new URL(window.location.href);
    // message after a no-js add to cart
    const cart = url.searchParams.get("cart");
    if (cart === "added") this.cartMsg = { text: "Added to your cart.", cls: "is-ok" };
    else if (cart === "stock") {
      this.cartMsg = {
        text: this.stock <= 0 ? "Sorry, this game is out of stock."
          : "Only " + this.stock + " left" + (this.inCart > 0 ? " - you already have " + this.inCart + " in your cart." : "."),
        cls: "is-error",
      };
    } else if (cart === "error") this.cartMsg = { text: "Please enter a valid quantity.", cls: "is-error" };

    if (url.searchParams.get("reviews") === "all") this.reviewLimit = Infinity;

    // message after writing
    const review = url.searchParams.get("review");
    this.reviewFlash = { added: { text: "Thanks! Your review was posted.", isError: false },
      error: { text: "Your review could not be posted. Please try again.", isError: true } }[review] || null;

    // after posting reviews list into view and tell screen readers
    if (url.searchParams.has("review") || url.searchParams.has("cart")) {
      if (url.searchParams.has("review") && this.$refs.reviews) this.$refs.reviews.focus({ preventScroll: false });
      url.searchParams.delete("review");
      url.searchParams.delete("cart");
      window.history.replaceState(null, "", url.pathname + url.search + url.hash);
    }
  },

  methods: {
    // what the big box shows, play starts the trailer at once
    pick(kind, i = -1, play = false) {
      this.videoView = kind === "video" ? i : -1;
      this.videoPlaying = kind === "video" && play;
      if (kind !== "video") this.view = kind === "shot" ? i : -1;
    },
    // on a computer, the mouse over a small picture shows it (not while a trailer plays)
    hoverPick(kind, i = -1) {
      if (this.canHover && !this.videoPlaying) this.pick(kind, i);
    },
    videoPoster(id, size) {
      return "https://i.ytimg.com/vi/" + encodeURIComponent(id) + "/" + size + ".jpg";
    },
    videoEmbed(id) {
      return "https://www.youtube-nocookie.com/embed/" + encodeURIComponent(id) + "?autoplay=1&rel=0&modestbranding=1&playsinline=1";
    },
    // a pin near the end of the 0-100 line keeps its label inside the box
    pinEdge(score) {
      return score >= 88 ? "is-end" : score <= 12 ? "is-start" : "";
    },
    // 85+ great, 70+ good, 50+ mixed, below 50 low
    scoreClass(score) {
      if (score === null || score === undefined) return "";
      return score >= 85 ? "is-great" : score >= 70 ? "is-good" : score >= 50 ? "is-mixed" : "is-low";
    },

    // https://images.igdb.com/igdb/image/upload/t_screenshot_med/sc6kzm.jpg
    shotSrc(id, size) {
      return PD.shotUrl + size + "/" + id + ".jpg";
    },
    openShot(i, trigger) {
      this.shotIndex = i;
      this.showPopup("shotPopup", trigger);
    },
    // next / previous, around the end
    moveShot(step) {
      const n = this.shownShots.length;
      if (n) this.shotIndex = (this.shotIndex + step + n) % n;
    },
    // the big picture failed: leave it out and show the next, close when none left
    moveShotAfterError() {
      const id = this.shownShots[this.shotIndex];
      this.brokenShots.push(id);
      if (!this.shownShots.length) this.hidePopup();
      else if (this.shotIndex >= this.shownShots.length) this.shotIndex = 0;
    },
    versionUrl(id) {
      return "/GamingStore/frontend/customer/product-detail.php?id=" + id;
    },
    // home page with every game by this developer or publisher
    companyUrl(name) {
      return "/GamingStore/frontend/customer/games.php?company=" + encodeURIComponent(name);
    },

    // buttons next to the quantity box
    stepQty(step) {
      const input = this.$refs.quantity;
      if (input.disabled) return;
      const max = Math.max(1, this.stock - this.inCart);
      const now = isWholeNumber(this.qty) ? parseInt(this.qty, 10) : 1;
      this.qty = String(Math.min(max, Math.max(1, now + step)));
      clearFieldError(input);
    },

    // product detail validates
    async submitAdd() {
      const input = this.$refs.quantity;
      this.cartMsg = { text: "", cls: "" };
      const left = this.stock - this.inCart;
      let tooMany;
      if (left <= 0) tooMany = "All " + this.stock + " copies are already in your cart.";
      else if (this.inCart > 0) tooMany = "Only " + this.stock + " left - you already have " + this.inCart + " in your cart, so you can add " + left + " more.";
      if (!validateQuantity(input, left, tooMany)) {
        if (this.barShown) showToast(tooMany || "Please enter a valid quantity.", true);
        else input.focus();
        return;
      }

      this.addBusy = true;
      const result = await this.addToCart(this.game.product_id, parseInt(this.qty, 10));
      this.addBusy = false;

      if (result.data.in_cart !== undefined) this.inCart = Number(result.data.in_cart);
      this.cartMsg = {
        text: result.data.message || (result.ok ? "Added to your cart." : "Could not add to cart."),
        cls: result.ok ? "is-ok" : "is-error",
      };
      if (this.barShown) showToast(this.cartMsg.text, !result.ok);   // from the bottom bar buttons is out of view
      if (result.ok) this.qty = "1";
    },

    // buy now: the cart gets at least the chosen quantity of this game checkout opens with it
    async buyNow() {
      const input = this.$refs.quantity;
      this.cartMsg = { text: "", cls: "" };
      if (this.stock <= 0 || this.buyBusy) return;
      if (this.canAdd <= 0) {
        window.location.href = CHECKOUT_PAGE_URL;
        return;
      }
      if (!validateQuantity(input, this.stock, "Only " + this.stock + " left.")) {
        input.focus();
        return;
      }
      const need = parseInt(this.qty, 10) - this.inCart;
      this.buyBusy = true;
      if (need > 0) {
        const result = await this.addToCart(this.game.product_id, need);
        if (result.data.in_cart !== undefined) this.inCart = Number(result.data.in_cart);
        if (!result.ok) {
          this.buyBusy = false;
          this.cartMsg = { text: result.data.message || "Could not add this game to your cart.", cls: "is-error" };
          return;
        }
      }
      window.location.href = CHECKOUT_PAGE_URL;
    },

    // 5 more reviews, the keyboard focus goes to the first new one
    showMore() {
      const first = this.reviewLimit;
      this.reviewLimit += 5;
      this.$nextTick(() => document.querySelectorAll(".rv-item")[first]?.focus());
    },

    // checks every review field
    validateReviewForm(form) {
      const rating = this.$refs.rvRating;
      const name = form.elements.reviewer_name;
      const comment = form.elements.comment;
      let ok = true;

      if (!this.rating) {
        showFieldError(rating, "Choose a rating from 1 to 5 stars.");
        ok = false;
      } else clearFieldError(rating);

      if (validateRequired(name, "Please enter the name to show on your review.")) {
        ok = validateMaxLength(name, 50, "Name must be 50 characters or fewer.") && ok;
      } else ok = false;

      if (!validateMaxLength(comment, 1000, "Your review must be 1,000 characters or fewer.")) ok = false;
      else clearFieldError(comment);

      if (!ok) {
        if (rating.getAttribute("aria-invalid") === "true") form.querySelector('input[name="rating"]').focus();
        else focusFirstInvalid(form);
      }
      return ok;
    },

    async submitReview() {
      const form = this.$refs.reviewForm;
      this.reviewMsg = { text: "", cls: "" };
      if (this.reviewSending || !this.validateReviewForm(form)) return;

      this.reviewSending = true;
      const { data } = await GS.api(REVIEW_URL, { body: new URLSearchParams(new FormData(form)) });

      if (data.ok) {
        // reload the reviews new one shows
        const url = new URL(window.location.href);
        url.searchParams.set("review", "added");
        url.searchParams.delete("reviews");
        url.hash = "reviews";
        window.location.href = url.toString();
        return;
      }

      this.reviewSending = false;
      const fields = { rating: this.$refs.rvRating, name: form.elements.reviewer_name, comment: form.elements.comment };
      Object.entries(data.fields || {}).forEach(([field, message]) => fields[field] && showFieldError(fields[field], message));
      this.reviewMsg = { text: data.error || "Something went wrong.", cls: "is-error" };
    },
  },
});

// Author: Saud Alshahrani 
