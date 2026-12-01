// checks the signed pass that php gives the add product page
// Name : NASSER TURKI WAHBU 

const crypto = require("crypto");

// true when "{expiry}.{signature}" is signed with the secret and not expired
const validPass = (pass) => {
  const secret = process.env.IGDB_SERVICE_SECRET || "";
  const match = /^(\d+)\.([a-f0-9]+)$/.exec(String(pass || ""));
  if (!secret || !match) return false;
  const expiry = match[1];
  if (Number(expiry) <= Math.floor(Date.now() / 1000)) return false;
  const want = Buffer.from(crypto.createHmac("sha256", secret).update("igdb|" + expiry).digest("hex"));
  const given = Buffer.from(match[2]);
  return want.length === given.length && crypto.timingSafeEqual(want, given);
};

// every route needs Authorization Bearer <pass>
const requirePass = (req, res, next) => {
  const header = String(req.get("Authorization") || "");
  const pass = header.startsWith("Bearer ") ? header.slice(7).trim() : "";
  if (!validPass(pass)) {
    res.status(401).json({ error: "Not logged in" });
    return;
  }
  next();
};

module.exports = { requirePass };
