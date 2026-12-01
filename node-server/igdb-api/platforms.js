// igdb platform ids for the add product page
// Name : NASSER TURKI WAHBU 

// IGDB platform id 
const IGDB_PLATFORM_IDS = new Map([
  // PlayStation
  [167, "PS5"],
  [48, "PS4"],
  [9, "PS3"],
  [8, "PS2"],
  [7, "PS1"],
  [46, "PS Vita"],
  [38, "PSP"],
  // Xbox
  [169, "Xbox Series X|S"],
  [49, "Xbox One"],
  [12, "Xbox 360"],
  [11, "Xbox"],
  // Nintendo
  [508, "Switch 2"],
  [130, "Switch"],
  [41, "Wii U"],
  [5, "Wii"],
  [21, "GameCube"],
  [4, "N64"],
  [19, "SNES"],
  [58, "SNES"], // SNES
  [18, "NES"],
  [99, "NES"], // NES
  [37, "3DS"],
  [137, "3DS"], // New Nintendo 3DS
  [20, "DS"],
  [159, "DS"], // Nintendo DSi
  [24, "Game Boy Advance"],
  [22, "Game Boy Color"],
  [33, "Game Boy"],
  // Sega
  [23, "Dreamcast"],
  [32, "Saturn"],
  [29, "Mega Drive"],
  [64, "Master System"],
  [35, "Game Gear"],
  [6, "PC"],
]);

// keep the same as ADD_PLATFORMS in functions.php
const ADD_PLATFORMS = [
  "PS5", "PS4", "PS3", "PS2", "PS1", "PS Vita", "PSP",
  "Xbox Series X|S", "Xbox One", "Xbox 360", "Xbox",
  "Switch 2", "Switch", "Wii U", "Wii", "GameCube", "N64", "SNES", "NES",
  "3DS", "DS", "Game Boy Advance", "Game Boy Color", "Game Boy",
  "Dreamcast", "Saturn", "Mega Drive", "Master System", "Game Gear",
  "PC",
];

module.exports = { IGDB_PLATFORM_IDS, ADD_PLATFORMS };
