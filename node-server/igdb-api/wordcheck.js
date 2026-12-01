// checks texts for bad words with the same filter as the game search, used by php for the reviews
// Name : NASSER TURKI WAHBU 
// php sends a json list of texts on stdin, this prints {"ready": true, "bad": [false, true]}
const { isBlockedSearch, wordFilterReady } = require("./wordfilter");

let input = "";
process.stdin.setEncoding("utf8");
process.stdin.on("data", (chunk) => {
  input += chunk;
});
process.stdin.on("end", () => {
  let texts = [];
  try {
    texts = JSON.parse(input);
  } catch (e) {
    texts = [];
  }
  if (!Array.isArray(texts)) texts = [];
  const ready = wordFilterReady();
  process.stdout.write(JSON.stringify({ ready, bad: texts.map((t) => ready && isBlockedSearch(String(t))) }));
});
