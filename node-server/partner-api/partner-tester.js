// a stand-in for the partner store while testing (not used by the store): send | check | listen
// node partner-api/partner-tester.js check
// Name : NASSER TURKI WAHBU

const http = require("http");
const { loadEnv, setting } = require("../env");

loadEnv();

const args = process.argv.slice(2);
const command = args[0] || "help";
const option = (name, fallback) => {
  const i = args.indexOf("--" + name);
  return i >= 0 && args[i + 1] !== undefined ? args[i + 1] : fallback;
};

const KEY = option("key", setting("PARTNER_KEY"));
const TO = option("to", "http://127.0.0.1:" + setting("API_SERVICE_PORT", "3001") + "/api/coupons");

const randomCode = () => "GAME-" + Array.from({ length: 6 }, () => "ABCDEFGHJKLMNPQRSTUVWXYZ23456789"[Math.floor(Math.random() * 32)]).join("");

const sampleCoupon = (code, item, email) => {
  const now = new Date();
  return {
    code,
    discount_percent: 15,
    expires_at: new Date(now.getTime() + 30 * 86400000).toISOString().replace(/\.\d+Z$/, "+00:00"),
    customer: { name: "Test Customer", email },
    order: { id: Math.floor(Math.random() * 9000) + 1000, date: now.toISOString().replace(/\.\d+Z$/, "+00:00"), items: [{ name: item, quantity: 1 }] },
    issued_by: "Prime Electronics",
  };
};

const post = async (body, key = KEY) => {
  const started = Date.now();
  try {
    const res = await fetch(TO, {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json", Authorization: "Bearer " + key },
      body: typeof body === "string" ? body : JSON.stringify(body),
      signal: AbortSignal.timeout(5000),   // Prime waits 5 seconds
    });
    return { status: res.status, text: await res.text(), ms: Date.now() - started };
  } catch (e) {
    return { status: 0, text: e.name === "TimeoutError" ? "no answer within 5 seconds" : e.message, ms: Date.now() - started };
  }
};

const send = async () => {
  const coupon = sampleCoupon(option("code", randomCode()), option("item", "PlayStation 5"), option("email", "test@example.com"));
  console.log("POST " + TO + "\n" + JSON.stringify(coupon, null, 2));
  const r = await post(coupon);
  console.log("\n-> HTTP " + r.status + " in " + r.ms + " ms: " + r.text);
  console.log(r.status >= 200 && r.status < 300 ? "OK, Prime would mark it \"sent\"." : "Prime would mark it \"failed\".");
};

const check = async () => {
  const code = randomCode();
  const coupon = sampleCoupon(code, "PlayStation 5", "test@example.com");
  const tests = [
    ["right key -> 201", () => post(coupon), (s) => s === 201],
    ["same code again -> 201, no second row", () => post(coupon), (s) => s === 201],
    ["wrong key -> 401", () => post(coupon, "wrong-key-123456789"), (s) => s === 401],
    ["no discount -> 422", () => post({ ...coupon, code: randomCode(), discount_percent: "15%" }), (s) => s === 422],
    ["expired -> 422", () => post({ ...coupon, code: randomCode(), expires_at: "2020-01-01T00:00:00+00:00" }), (s) => s === 422],
    ["not JSON -> 422", () => post("{not json"), (s) => s === 422],
  ];
  let failed = 0;
  for (const [name, run, ok] of tests) {
    const r = await run();
    const pass = ok(r.status);
    if (!pass) failed++;
    console.log((pass ? "PASS " : "FAIL ") + name + "   (HTTP " + r.status + ", " + r.ms + " ms) " + r.text.slice(0, 100));
  }
  console.log(failed ? "\n" + failed + " check(s) failed." : "\nAll checks passed. Code " + code + " is in partner_coupons.");
  process.exitCode = failed ? 1 : 0;
};

const listen = () => {
  const port = Number(option("port", "8100"));
  const key = setting("PARTNER_SEND_KEY", setting("PARTNER_KEY"));
  http.createServer((req, res) => {
    const url = new URL(req.url, "http://x");
    if (req.method === "GET" && url.pathname === "/checkout") {
      res.setHeader("Content-Type", "text/html; charset=utf-8");
      res.end("<h1>Partner tester: checkout page</h1><p>Code from the link: <strong>"
        + String(url.searchParams.get("coupon") || "(none)").replace(/[<>&"]/g, "") + "</strong></p>");
      return;
    }
    if (req.method === "GET" && url.pathname === "/api/health") {
      res.setHeader("Content-Type", "application/json");
      res.end('{"ok":true}');
      return;
    }
    if (req.method !== "POST" || url.pathname !== "/api/partner/coupons") {
      res.statusCode = 404;
      res.end();
      return;
    }
    let body = "";
    req.on("data", (c) => { body += c; });
    req.on("end", () => {
      res.setHeader("Content-Type", "application/json");
      if (req.headers.authorization !== "Bearer " + key) {
        console.log("REFUSED (wrong key) from " + req.socket.remoteAddress);
        res.statusCode = 401;
        res.end('{"error":"Wrong key"}');
        return;
      }
      let data = null;
      try {
        data = JSON.parse(body);
      } catch (e) {
        data = null;
      }
      if (!data || typeof data.code !== "string") {
        res.statusCode = 422;
        res.end('{"error":"Missing code"}');
        return;
      }
      console.log("\nReceived our gift code " + data.code + ":\n" + JSON.stringify(data, null, 2));
      res.statusCode = 201;
      res.end(JSON.stringify({ received: true, code: data.code }));
    });
  }).listen(port, "0.0.0.0", () => {
    console.log("Partner tester is listening on port " + port + ".");
    console.log("Put these in .env, then restart the node service (close it, open any admin page):");
    console.log("  PARTNER_SEND_URL=http://127.0.0.1:" + port + "/api/partner/coupons");
    console.log("  PARTNER_LINK=http://127.0.0.1:" + port + "/checkout");
  });
};

if (command === "send") send();
else if (command === "check") check();
else if (command === "listen") listen();
else {
  console.log("Usage: node partner-api/partner-tester.js send | check | listen   (see the top of this file)");
}
