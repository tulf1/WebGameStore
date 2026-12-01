// POST /ai/chat on the IGDB service (127.0.0.1:3000): one question to the local model (Ollama) with the store's data tools
// only php calls it, signed (X-GS-Signature); php also gives a ticket that says who asks (customer or admin) and is passed to every tool
// the model never sees the database: it asks for a tool, php (backend/internal/ai_tools.php) runs a fixed read-only lookup
// Name : NASSER TURKI WAHBU

const { verify, sign } = require("../partner-api/sign");
const { setting, freshSetting } = require("../env");
const { loggedFetch } = require("../apilog");
const { igdbRequest } = require("../igdb-api/igdb");
const { SYSTEM, TOOLS, REFUSE, toolNames } = require("./prompts");
const { checkQuestion, cleanAnswer, refusal } = require("./guard");

const MAX_ROUNDS = 4;          // tool rounds per question
const MAX_CALLS = 3;           // tool calls per round
const TOOL_RESULT_MAX = 6000;  // characters of one tool result the model sees
const HISTORY_MAX = 6;         // earlier messages sent with the question

// read from .env on each call, so a change there works without restarting node
const ollamaUrl = () => (freshSetting("OLLAMA_URL") || "http://127.0.0.1:11434").replace(/\/+$/, "");
const model = () => freshSetting("AI_MODEL") || "qwen3:8b";
const aiOff = () => (freshSetting("AI_CHAT") || "on").toLowerCase() === "off";
const phpToolsUrl = () => setting("PHP_AI_URL", setting("PHP_INTERNAL_URL", "http://127.0.0.1/GamingStore/backend/internal/partner.php")
  .replace(/partner\.php$/, "ai_tools.php"));

// one call to the model; tools = null for a last answer without tools
const askModel = async (messages, tools, format) => {
  const body = { model: model(), messages, stream: false, think: false, keep_alive: "30m", options: { temperature: 0.2, num_ctx: 8192 } };
  if (tools) body.tools = tools;
  if (format) body.format = format;
  let res;
  try {
    res = await loggedFetch("llm", ollamaUrl() + "/api/chat", {
      method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body), signal: AbortSignal.timeout(150000),
    }, { endpoint: "/api/chat", detail: model() });
  } catch (e) {
    throw new Error(e.name === "TimeoutError" ? "The AI model took too long to answer." : "Ollama is not running (" + ollamaUrl() + "). Start it, then try again.");
  }
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const why = String(data.error || "HTTP " + res.status);
    throw new Error(/not found|pull/i.test(why) ? "The model " + model() + " is not installed. Run: ollama pull " + model() : "Ollama: " + why);
  }
  return data.message || {};
};

// one tool from php, with the signed ticket php gave for this question
const phpTool = async (tool, args, ticket) => {
  const body = JSON.stringify({ tool, args, ticket });
  try {
    const res = await fetch(phpToolsUrl(), {
      method: "POST", body, redirect: "error", signal: AbortSignal.timeout(15000),
      headers: { "Content-Type": "application/json", Accept: "application/json", "X-GS-Signature": sign("to-php", body) },
    });
    const data = await res.json();
    return data.ok ? data.result : { error: data.error || "The store data could not be read." };
  } catch (e) {
    return { error: "The store data could not be read right now." };
  }
};

// what is popular in gaming now on IGDB, kept for an hour
const POPULAR = { 1: "most_visited", 2: "most_wanted", 3: "most_played_now" };
let worldCache = { at: 0, data: null };
const worldTrends = async () => {
  if (worldCache.data && Date.now() - worldCache.at < 60 * 60 * 1000) return worldCache.data;
  const lists = {};
  for (const [type, label] of Object.entries(POPULAR)) {
    const rows = await igdbRequest("popularity_primitives", "fields game_id, value; sort value desc; limit 8; where popularity_type = " + type + ";");
    lists[label] = (Array.isArray(rows) ? rows : []).map((r) => Number(r.game_id)).filter(Boolean);
  }
  const ids = [...new Set(Object.values(lists).flat())];
  const games = ids.length ? await igdbRequest("games", "fields name, first_release_date; where id = (" + ids.join(",") + "); limit 50;") : [];
  const nameOf = Object.fromEntries((Array.isArray(games) ? games : []).map((g) => [g.id, String(g.name || "").slice(0, 80)]));
  const data = { source: "IGDB popularity, updated hourly" };
  for (const [label, list] of Object.entries(lists)) data[label] = list.map((id) => nameOf[id]).filter(Boolean);
  worldCache = { at: Date.now(), data };
  return data;
};

// runs a tool the model asked for, only from this role's list
const runTool = async (role, name, args, ticket) => {
  if (!toolNames(role).includes(name)) return { error: "No such tool." };
  if (name === "world_trends") {
    try {
      return await worldTrends();
    } catch (e) {
      return { error: "IGDB is not available right now." };
    }
  }
  return phpTool(name, args && typeof args === "object" ? args : {}, ticket);
};

// one question: checks, the model with tools (a few rounds), then the answer made safe
const EMAIL_ASK = /\b(e-?mail|mail|send|write|message|reply)\b|ايميل|إيميل|بريد|رسالة/i;

const answerQuestion = async ({ role, question, history, signedIn, ticket, hint = "" }) => {
  const stopped = checkQuestion(role, question);
  if (stopped) return { answer: stopped.reply, blocked: !!stopped.blocked, reason: stopped.reason, tools: [] };

  const messages = [{ role: "system", content: SYSTEM[role]({ today: new Date().toLocaleDateString("en-CA"), signedIn }) }];
  for (const m of (Array.isArray(history) ? history : []).slice(-HISTORY_MAX)) {
    if ((m.role === "user" || m.role === "assistant") && typeof m.content === "string") {
      messages.push({ role: m.role, content: m.content.slice(0, 800) });
    }
  }
  if (hint) messages.push({ role: "user", content: hint });
  messages.push({ role: "user", content: question });

  const used = [];
  let text = null;
  let nudged = false;
  let draft = null;
  for (let round = 0; round < MAX_ROUNDS && text === null; round++) {
    const reply = await askModel(messages, TOOLS[role]);
    const calls = Array.isArray(reply.tool_calls) ? reply.tool_calls.slice(0, MAX_CALLS) : [];
    if (!calls.length) {
      text = String(reply.content || "");
      // it told the person to use a tool instead of using it: one reminder, then it gets another try
      if (!nudged && round < MAX_ROUNDS - 1 && toolNames(role).some((n) => text.includes(n))) {
        nudged = true;
        messages.push({ role: "assistant", content: text }, { role: "user", content: "Don't tell me to use a tool. Use it yourself now and answer from the result." });
        text = null;
        continue;
      }
      break;
    }
    messages.push({ role: "assistant", content: String(reply.content || ""), tool_calls: calls });
    for (const call of calls) {
      const name = String((call.function && call.function.name) || "");
      let args = call.function && call.function.arguments;
      if (typeof args === "string") {
        try { args = JSON.parse(args); } catch (e) { args = {}; }
      }
      const result = await runTool(role, name, args, ticket);
      used.push(name);
      if (role === "admin" && name === "draft_email" && result.ready && result.draft) draft = result.draft;   // shown as a form, never sent here
      messages.push({ role: "tool", tool_name: name, content: JSON.stringify(result).slice(0, TOOL_RESULT_MAX) });
    }
  }
  if (text === null) {   // still asking for tools: one last answer from what it has
    messages.push({ role: "user", content: "Answer my question now from the tool results above." });
    text = String((await askModel(messages, null)).content || "");
  }
  const clean = cleanAnswer(role, text, question);
  const offTopic = !clean.blocked && (clean.answer === REFUSE[role] || clean.answer === REFUSE[role + "Ar"]);   // saved as refused, kept out of the history
  // an email request the model refused without trying draft_email: one more try, with a reminder
  if (offTopic && role === "admin" && !hint && EMAIL_ASK.test(question) && !used.includes("draft_email")) {
    return answerQuestion({ role, question, history, signedIn, ticket, hint: "This is an email request for the store. Write it with draft_email now, then answer from its result." });
  }
  return { answer: clean.answer, blocked: clean.blocked || offTopic, reason: clean.blocked ? "unsafe answer" : offTopic ? "off topic" : "",
           tools: [...new Set(used)], draft: clean.blocked ? null : draft };
};

// the route
const aiChatRoute = async (req, res) => {
  if (!verify("to-node", req.get("X-GS-Signature"), req.rawBody)) {
    res.status(401).json({ error: "Bad or old signature." });
    return;
  }
  const body = req.body || {};
  const role = body.role === "admin" ? "admin" : "customer";
  if (aiOff()) {
    res.status(503).json({ error: "The assistant is turned off (AI_CHAT=off in .env)." });
    return;
  }
  const started = Date.now();
  try {
    const out = await answerQuestion({ role, question: String(body.question || ""), history: body.history,
      signedIn: !!body.signed_in, ticket: String(body.ticket || "") });
    req.log.detail = role + (out.blocked ? " refused: " + out.reason : out.tools.length ? " used " + out.tools.join(", ") : "");
    res.json({ ...out, ms: Date.now() - started });
  } catch (e) {
    console.error("ai: " + e.message);
    res.status(503).json({ error: e.message, fallback: refusal(role, String(body.question || "")) });
  }
};

// is the model in memory; with warm it starts loading it, so the first question doesn't wait for it
let warming = 0;
const aiStatusRoute = async (req, res) => {
  if (!verify("to-node", req.get("X-GS-Signature"), req.rawBody)) {
    res.status(401).json({ error: "Bad or old signature." });
    return;
  }
  let loaded = false;
  try {
    const ps = await fetch(ollamaUrl() + "/api/ps", { signal: AbortSignal.timeout(3000) }).then((r) => r.json());
    loaded = (ps.models || []).some((m) => m.name === model() || m.model === model() || m.name === model() + ":latest");
  } catch (e) {
    res.json({ ok: true, service: "ai", loaded: false, problem: "ollama" });
    return;
  }
  if (!loaded && req.body && req.body.warm && Date.now() - warming > 120000) {
    warming = Date.now();
    loggedFetch("llm", ollamaUrl() + "/api/generate", { method: "POST", headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ model: model(), keep_alive: "30m" }) }, { detail: "load the model" })
      .catch((e) => console.error("ai: loading the model failed: " + e.message))
      .finally(() => { warming = 0; });
  }
  res.json({ ok: true, service: "ai", loaded, loading: !loaded && warming > 0 });
};

// the admin's "Write with AI": a subject and the body of one email, no tools, no store data
const COMPOSE_SYSTEM = `You write one short, polite email from the GamingStore team to a customer, for the store admin to check and send.
Reply with JSON only, no other text: {"subject": "...", "message": "..."}.
The subject is under 10 words. The message is plain words, 2 to 6 short sentences, no links, no greeting and no sign-off (both are added for you).
Write only what the admin asked for. Don't invent order numbers, dates, prices or promises the admin did not give.`;

const composeEmailRoute = async (req, res) => {
  if (!verify("to-node", req.get("X-GS-Signature"), req.rawBody)) {
    res.status(401).json({ error: "Bad or old signature." });
    return;
  }
  const body = req.body || {};
  const instruction = String(body.instruction || "").trim().slice(0, 500);
  const name = String(body.name || "").trim().slice(0, 60);
  if (aiOff() || !instruction) {
    res.json({ ok: false, error: "AI is off or nothing was asked." });
    return;
  }
  try {
    const reply = await askModel([
      { role: "system", content: COMPOSE_SYSTEM },
      { role: "user", content: "Customer name: " + (name || "(unknown)") + "\nWhat the email should say: " + instruction },
    ], null, "json");
    const text = String(reply.content || "").replace(/<think>[\s\S]*?<\/think>/gi, "").replace(/<[^>]{1,200}>/g, "");
    const match = text.match(/\{[\s\S]*\}/);
    const parsed = match ? JSON.parse(match[0]) : null;
    const subject = parsed && typeof parsed.subject === "string" ? parsed.subject.replace(/\s+/g, " ").trim().slice(0, 150) : "";
    const message = parsed && typeof parsed.message === "string" ? parsed.message.replace(/https?:\/\/\S+|www\.\S+/gi, "").trim().slice(0, 4000) : "";
    if (!subject || !message) {
      res.json({ ok: false, error: "The AI did not write a usable email." });
      return;
    }
    res.json({ ok: true, subject, message });
  } catch (e) {
    res.json({ ok: false, error: e.message });
  }
};

module.exports = { aiChatRoute, aiStatusRoute, answerQuestion, worldTrends, composeEmailRoute };
