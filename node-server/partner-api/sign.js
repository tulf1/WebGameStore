// signed header between node and php (X-GS-Signature), checked the same way in api_service.php
// Name : NASSER TURKI WAHBU

const crypto = require("crypto");

const MAX_AGE = 60;   // seconds

// API_SERVICE_SECRET from .env
const secret = () => process.env.API_SERVICE_SECRET || "";

// sha256 of the body
const bodyHash = (body) => crypto.createHash("sha256").update(String(body || ""), "utf8").digest("hex");

// HMAC of "purpose|time|body hash"
const signature = (purpose, time, body) =>
  crypto.createHmac("sha256", secret()).update(purpose + "|" + time + "|" + bodyHash(body)).digest("hex");

// the header value for a body: "time.hmac"
const sign = (purpose, body) => {
  const time = Math.floor(Date.now() / 1000);
  return time + "." + signature(purpose, time, body);
};

// true when the header was made with our secret for this body in the last minute
const verify = (purpose, header, body) => {
  if (secret().length < 32) return false;
  const match = /^(\d{9,12})\.([a-f0-9]{64})$/.exec(String(header || ""));
  if (!match) return false;
  const time = Number(match[1]);
  if (Math.abs(Math.floor(Date.now() / 1000) - time) > MAX_AGE) return false;
  const want = Buffer.from(signature(purpose, time, body));
  const given = Buffer.from(match[2]);
  return want.length === given.length && crypto.timingSafeEqual(want, given);
};

module.exports = { sign, verify };
