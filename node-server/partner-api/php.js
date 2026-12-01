// calls backend/internal/partner.php, where php does the database work
// Name : NASSER TURKI WAHBU

const { sign } = require("./sign");
const { setting } = require("../env");

// php's internal address on this laptop
const phpUrl = () => setting("PHP_INTERNAL_URL", "http://127.0.0.1/GamingStore/backend/internal/partner.php");

// POST {action, ...data} to php, gives its JSON answer or throws
const askPhp = async (action, data = {}, timeoutMs = 4000) => {
  const body = JSON.stringify({ action, ...data });
  let res;
  let text;
  try {
    res = await fetch(phpUrl(), {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json", "X-GS-Signature": sign("to-php", body) },
      body,
      redirect: "error",
      signal: AbortSignal.timeout(timeoutMs),
    });
    text = await res.text();
  } catch (e) {
    throw Object.assign(new Error("PHP didn't answer (" + (e.name === "TimeoutError" ? "timeout" : e.message)
      + "). Is Apache running, and is PHP_INTERNAL_URL in .env right?"), { status: 0 });
  }
  let reply = null;
  try {
    reply = JSON.parse(text);
  } catch (e) {
    reply = null;
  }
  if (!res.ok || !reply || reply.ok !== true) {
    const why = reply && reply.error ? reply.error : "HTTP " + res.status + " " + String(text).slice(0, 120);
    throw Object.assign(new Error("PHP " + action + ": " + why), { status: res.status });
  }
  return reply;
};

module.exports = { askPhp };
