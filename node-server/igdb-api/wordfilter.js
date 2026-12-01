// the bad word filter obscenity library from npm, used by the game search, the game names and the reviews
// Name : NASSER TURKI WAHBU 

let wordMatcher = null;
try {
  const { RegExpMatcher, englishDataset, englishRecommendedTransformers } = require("obscenity");
  wordMatcher = new RegExpMatcher({ ...englishDataset.build(), ...englishRecommendedTransformers });
} catch (e) {
  wordMatcher = null;
}

// the search text and its hidden forms
const searchForms = (text) => {
  const forms = [text];
  const joined = text.replace(/\b(?:\w[\s.\-_]+){2,}\w\b/g, (m) => m.replace(/[\s.\-_]+/g, ""));
  if (joined !== text) forms.push(joined);
  for (const form of [...forms]) {
    if (/[*#?]/.test(form)) for (const v of "aeiou") forms.push(form.replace(/[*#?]/g, v));
  }
  return forms;
};

// true when the word filter IGDB is not asked then
const isBlockedSearch = (text) => wordMatcher !== null && searchForms(String(text)).some((form) => wordMatcher.hasMatch(form));

// false when obscenity is not installed
const wordFilterReady = () => wordMatcher !== null;

// true when the word filter finds a bad word in a game name
const hasBadWord = (text) => wordMatcher !== null && wordMatcher.hasMatch(String(text));

module.exports = { isBlockedSearch, hasBadWord, wordFilterReady };
