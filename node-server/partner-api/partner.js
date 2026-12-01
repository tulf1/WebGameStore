// partner store gift codes: receives theirs, sends ours (the contract is in the partner's API guide)
// Name : NASSER TURKI WAHBU

const crypto = require("crypto");
const { setting } = require("../env");
const { askPhp } = require("./php");
const { verify } = require("./sign");
const { loggedFetch } = require("../apilog");

const CODE_RE = /^[A-Z0-9][A-Z0-9-]{0,19}$/;          // GAME-7KQ2X9, at most 20 characters
const SEND_TIMEOUT = 5000;                              // the same 5 seconds the partner gives us
const RETRY_MINUTES = Number(setting("PARTNER_RETRY_MINUTES", "5"));


// compares two texts in the same time, so the key can't be guessed letter by letter
const sameText = (a, b) => {
  const x = Buffer.from(String(a));
  const y = Buffer.from(String(b));
  return x.length === y.length && crypto.timingSafeEqual(x, y);
};

// true when Authorization is exactly "Bearer <PARTNER_KEY>"
const keyOk = (header) => {
  const key = setting("PARTNER_KEY");
  return key.length >= 16 && sameText(String(header || ""), "Bearer " + key);
};


const LIMIT_PER_MINUTE = 120;   // per caller, so a loop on their side can't flood us
const hits = new Map();
// true when this caller sent too many requests this minute
const tooMany = (ip) => {
  const now = Date.now();
  const hit = hits.get(ip);
  if (!hit || now - hit.start > 60000) {
    hits.set(ip, { start: now, count: 1 });
    if (hits.size > 1000) hits.clear();
    return false;
  }
  hit.count++;
  return hit.count > LIMIT_PER_MINUTE;
};


// a text field with single spaces, cut to max
const text = (value, max) => (typeof value === "string" ? value.replace(/\s+/g, " ").trim().slice(0, max) : "");

// "2026-12-18T16:30:00+00:00" -> "2026-12-18 16:30:00" in UTC, or null
const utcDateTime = (value) => {
  if (typeof value !== "string" || !/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/.test(value)) return null;
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return null;
  return date.toISOString().slice(0, 19).replace("T", " ");
};

// the request body -> { coupon } or { error, field }
const readCoupon = (body) => {
  if (!body || typeof body !== "object" || Array.isArray(body)) return { error: "The body must be a JSON object." };

  const code = typeof body.code === "string" ? body.code.trim().toUpperCase() : "";
  if (!CODE_RE.test(code)) return { error: "code must be 1 to 20 capital letters, digits or dashes.", field: "code" };

  const discount = body.discount_percent;
  if (!Number.isInteger(discount) || discount < 1 || discount > 100) {
    return { error: "discount_percent must be a whole number from 1 to 100.", field: "discount_percent" };
  }

  const expires = utcDateTime(body.expires_at);
  if (!expires) return { error: "expires_at must be a date and time like 2026-12-18T16:30:00+00:00.", field: "expires_at" };
  if (new Date(expires.replace(" ", "T") + "Z").getTime() <= Date.now()) {
    return { error: "expires_at is already in the past.", field: "expires_at" };
  }

  const customer = body.customer && typeof body.customer === "object" ? body.customer : {};
  const email = text(customer.email, 150);
  if (email !== "" && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return { error: "customer.email is not an email address.", field: "customer.email" };

  const order = body.order && typeof body.order === "object" ? body.order : {};
  const items = (Array.isArray(order.items) ? order.items : []).slice(0, 30)
    .map((item) => ({
      name: text(item && item.name, 150),
      quantity: Number.isInteger(item && item.quantity) ? item.quantity : 1,
      platform: text(item && item.platform, 50),   // not in the guide, used when the partner adds it
    }))
    .filter((item) => item.name !== "" || item.platform !== "");

  return {
    coupon: {
      code,
      discount_percent: discount,
      expires_at_utc: expires,
      customer_name: text(customer.name, 100),
      customer_email: email,
      partner_order_id: Number.isInteger(order.id) ? order.id : null,
      items,
      issued_by: text(body.issued_by, 100),
    },
  };
};


const sending = new Set();   // an outbox row is never sent twice at the same time

// posts one of our codes to the partner and tells php the result

const sendGift = async (outboxId, payload) => {
  if (sending.has(outboxId)) return;
  sending.add(outboxId);
  const url = setting("PARTNER_SEND_URL");
  const key = setting("PARTNER_SEND_KEY", setting("PARTNER_KEY"));
  const result = { outbox_id: outboxId, ok: false, status: null, error: "" };
  try {
    if (url === "") {
      result.skipped = true;
      result.error = "PARTNER_SEND_URL is not set in .env.";
    } else {
      try {
        const res = await loggedFetch("partner", url, {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json", Authorization: "Bearer " + key },
          body: JSON.stringify(payload),
          redirect: "error",
          signal: AbortSignal.timeout(SEND_TIMEOUT),
        }, { detail: "send " + payload.code });
        const answer = (await res.text()).slice(0, 200);
        result.status = res.status;
        // 409: they have this code already (our last try reached them but their answer didn't reach us)
        result.ok = (res.status >= 200 && res.status < 300) || res.status === 409;
        if (!result.ok) result.error = "HTTP " + res.status + (answer ? ": " + answer : "");
      } catch (e) {
        result.error = e.name === "TimeoutError" ? "The partner didn't answer within 5 seconds." : "Could not reach the partner: " + e.message;
      }
    }
    const saved = await askPhp("outbox_result", result);
    console.log("gift " + payload.code + " -> partner: " + (result.ok ? "sent" : result.skipped ? "skipped" : "failed, " + result.error));
    if (saved.needs_email) await emailGift(outboxId);
  } catch (e) {
    console.error("gift " + payload.code + ": " + e.message);
  } finally {
    sending.delete(outboxId);
  }
};

// our customer's email with the code, once the partner has it (php sends it once)
const emailGift = (outboxId) => askPhp("email_gift", { outbox_id: outboxId }, 30000)
  .then((r) => console.log("gift " + outboxId + ": email " + (r.status || "done")))
  .catch((e) => console.error("gift " + outboxId + ": " + e.message));

// sends again the codes that weren't sent, and the emails that failed last time
const retryDue = async () => {
  try {
    const reply = await askPhp("outbox_due");
    for (const item of reply.items || []) {
      await sendGift(Number(item.outbox_id), item.payload);
    }
    for (const id of reply.gift_emails || []) await emailGift(Number(id));
    for (const code of reply.coupon_emails || []) {
      await askPhp("email_coupon", { code }, 30000).catch((e) => console.error("coupon " + code + ": " + e.message));
    }
  } catch (e) {
    console.error("retry: " + e.message);
  }
};

// first try 10 seconds after start, then every few minutes
const startRetries = () => {
  setTimeout(retryDue, 10 * 1000).unref();
  setInterval(retryDue, Math.max(1, RETRY_MINUTES) * 60 * 1000).unref();
};


// the partner's routes and php's internal ones
const partnerRoutes = (app) => {
  // the partner checks that it can reach us
  app.get("/api/health", (req, res) => {
    res.json({ ok: true });
  });

  // the partner sends a new gift code
  app.post("/api/coupons", async (req, res) => {
    if (tooMany(req.ip)) {
      req.log.error = "too many requests";
      res.status(429).json({ error: "Too many requests, try again in a minute." });
      return;
    }
    if (!keyOk(req.get("Authorization"))) {
      req.log.error = "wrong or missing key";
      res.status(401).json({ error: "Wrong key" });
      return;
    }
    if (req.bodyTooBig || req.jsonError) {
      req.log.error = req.bodyTooBig ? "body too big" : "not valid JSON";
      res.status(422).json({ error: req.bodyTooBig ? "The body is too big." : "The body is not valid JSON." });
      return;
    }
    const { coupon, error, field } = readCoupon(req.body);
    if (error) {
      req.log.error = error;
      res.status(422).json({ error, field });
      return;
    }
    req.log.detail = coupon.code;

    // reply only after php saved it
    let saved;
    try {
      saved = await askPhp("save_coupon", { coupon });
    } catch (e) {
      console.error("coupon " + coupon.code + ": " + e.message);
      req.log.error = e.message;
      // not saved: the partner sends it again later
      res.status(503).json({ error: "We could not save the code right now, please send it again later." });
      return;
    }
    res.status(201).json({ received: true, code: coupon.code });

    // our email to the customer, after the answer
    if (saved.needs_email) {
      askPhp("email_coupon", { code: coupon.code }, 30000)
        .then((r) => console.log("coupon " + coupon.code + ": email " + (r.status || "done")))
        .catch((e) => console.error("coupon " + coupon.code + ": " + e.message));
    }
  });

  // php sends an order's gift code (signed, this laptop only)
  app.post("/internal/partner/send", (req, res) => {
    if (!req.isLocal || !verify("to-node", req.get("X-GS-Signature"), req.rawBody)) {
      res.status(401).json({ error: "Not allowed" });
      return;
    }
    const outboxId = Number(req.body && req.body.outbox_id);
    const payload = req.body && req.body.payload;
    if (!Number.isInteger(outboxId) || outboxId < 1 || !payload || typeof payload.code !== "string") {
      res.status(422).json({ error: "outbox_id and payload are needed." });
      return;
    }
    // answer at once so the checkout stays fast
    res.status(202).json({ ok: true, queued: true });
    setImmediate(() => sendGift(outboxId, payload));
  });
};

module.exports = { partnerRoutes, startRetries, readCoupon, keyOk };
