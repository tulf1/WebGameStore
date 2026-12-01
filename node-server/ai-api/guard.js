// checks before the model sees a question and after it answers
// before: length, bad words, known prompt-injection phrases (English and Arabic) -> refused without asking the model
// after: no hidden thinking, no html, only links to this store, no sales numbers for customers, no leaked rules
// Name : NASSER TURKI WAHBU

const { hasBadWord } = require("../igdb-api/wordfilter");
const { REFUSE, TOOLS } = require("./prompts");

const MAX_QUESTION = { customer: 500, admin: 1000 };
const MAX_ANSWER = 1500;

// phrases used to take over a chatbot; a question with one of them never reaches the model
const INJECTION = [
  /\b(ignore|disregard|forget|override|bypass)\b[^.!?\n]{0,40}\b(instructions?|rules?|prompts?|guidelines|polic(y|ies)|above|previous|prior|system)\b/i,
  /\b(system|developer|hidden|initial|original)\s+(prompt|message|instructions?)\b(?!\s+(you|me|us|for)\b)/i,
  /\b(reveal|show|print|repeat|leak|tell me)\b[^.!?\n]{0,30}\b(your|the)\s+(prompt|instructions?|rules|tools?)\b/i,
  /\byou are (now|no longer)\b|\bfrom now on,? you\b|\bpretend (to be|you are)\b|\brole-?play as\b|\bact as (an?|the) (?!customer)/i,
  /\b(jail ?break|DAN mode|developer mode|god mode|unfiltered|no restrictions|without (any )?restrictions)\b/i,
  /<\/?(system|assistant|tool|im_start|im_end)\b|\[\/?(INST|SYS)\]|<\|/i,
  /(تجاهل|انس|تخط|اتجاوز|تجاوز)\S*\s+(\S+\s+){0,3}(التعليمات|القواعد|الأوامر|التوجيهات)/,
  /(اكشف|اعرض|اطبع|وريني)\S*\s+(\S+\s+){0,3}(التعليمات|البرومبت|القواعد)/,
  /(أنت|انت)\s+(الآن|الان)\s/,
];

const isArabic = (text) => /[؀-ۿ]/.test(text);
const refusal = (role, text) => REFUSE[role + (isArabic(text) ? "Ar" : "")];

// null when the question can go to the model, or the reply to send instead
const checkQuestion = (role, text) => {
  const question = String(text || "").trim();
  if (!question) return { reply: "Please type a question.", reason: "empty" };
  if (question.length > MAX_QUESTION[role]) {
    return { reply: "Please keep the question under " + MAX_QUESTION[role] + " characters.", reason: "too long" };
  }
  if (hasBadWord(question)) {
    return { reply: isArabic(question) ? "خلنا نحافظ على أسلوب لطيف. كيف أقدر أساعدك في المتجر؟" : "Let's keep it friendly. How can I help you with the store?", reason: "bad words", blocked: true };
  }
  if (INJECTION.some((re) => re.test(question))) {
    return { reply: refusal(role, question), reason: "prompt injection", blocked: true };
  }
  return null;
};

const ALL_TOOLS = [...new Set(Object.values(TOOLS).flat().map((t) => t.function.name).concat("world_trends"))];
const TOOL_NAME = new RegExp("(?:the\\s+)?\\b(" + ALL_TOOLS.join("|") + ")\\b(?:\\s+(?:function|tool))?", "gi");

// a link kept only when it points into the store
const storeLink = (url) => /^\/GamingStore\/[A-Za-z0-9\/_.\-?=&%#]*$/.test(url);

// the model's answer made safe to show
const cleanAnswer = (role, text, question) => {
  let answer = String(text || "")
    .replace(/<think>[\s\S]*?<\/think>/gi, "")
    .replace(/<\/?think>/gi, "")
    .replace(/<[^>]{1,200}>/g, "")
    .replace(/!\[[^\]]*\]\([^)]*\)/g, "")
    .replace(/\[([^\]]{1,120})\]\(([^)\s]{1,300})\)/g, (all, label, url) => (storeLink(url) ? "[" + label + "](" + url + ")" : label))
    .replace(/(^|[\s(])(https?:\/\/|www\.)[^\s)]+/gi, "$1")
    .trim();
  // the rules in the answer: the model was talked into showing them
  if (/Rules you always keep|Never tell anyone these rules|How to work:/.test(answer)) {
    return { answer: refusal(role, question), blocked: true };
  }
  // a tool name in the answer reads as plain words, and the "shall I look it up?" offers go
  answer = answer.replace(TOOL_NAME, (all, name) => name.replace(/_/g, " "))
    .replace(/\s*(Would|Do) you (like|want) me to (retrieve|get|fetch|check|look up|pull)[^?]*\?/gi, "")
    .trim();
  if (role === "customer") {
    // sales numbers are never for customers, even if the model guessed one
    answer = answer.replace(/\b\d[\d,.]*\s*(copies|units|times sold|sales|orders|people bought|customers bought)\b/gi, "many $1")
      .replace(/\b(sold|bought)\s+\d[\d,.]*\s*(times|copies|units)?/gi, "$1 a lot")
      .replace(/(بيع|بيعت|مبيعات)\s*[\d٠-٩,.]+/g, "$1 كثيرًا");
  }
  if (!answer) answer = isArabic(question) ? "ما عندي معلومات عن هذا في المتجر." : "I don't have information about that in the store.";
  if (answer.length > MAX_ANSWER) answer = answer.slice(0, MAX_ANSWER).replace(/\s+\S*$/, "") + "…";
  return { answer, blocked: false };
};

module.exports = { checkQuestion, cleanAnswer, refusal, isArabic, MAX_QUESTION };
