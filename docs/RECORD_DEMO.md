# Recording the demo

How to make the demo video that sits at the top of the README, with [Recordly](https://github.com/webadderallorg/Recordly) (free and open source, Windows / macOS / Linux).

## 1. Get ready

1. Start the store (see the README) with the demo data imported, so the pages are full.
2. Open the store in a clean browser window (no bookmarks bar, no other tabs), zoom to 100%.
3. Sign in to the admin in a second window, so you can switch without typing passwords on camera.
4. Turn on `AI_CHAT=on` and make sure Ollama is running, or skip the AI shots.
5. Never show `.env`, phpMyAdmin with real data, or your email inbox.

## 2. Record

1. Install Recordly from its [Releases page](https://github.com/webadderallorg/Recordly/releases).
2. Choose the browser window (or the whole display) and press record.
3. Follow this shot list, about 60 to 90 seconds in total:

| # | Shot | Length |
|---|------|--------|
| 1 | Home page, scroll, search a game | 8 s |
| 2 | Game page: trailer, ratings, add to cart | 10 s |
| 3 | Ask us chat: "what is the best selling game?" | 10 s |
| 4 | Cart, checkout, receipt | 12 s |
| 5 | Admin dashboard | 6 s |
| 6 | Manage Orders: change a status | 8 s |
| 7 | Manage Customers: Write with AI, send email | 12 s |
| 8 | Admin AI assistant: "Who are our top 5 customers?" | 10 s |
| 9 | API Log page | 6 s |

## 3. Edit

In the Recordly editor: add zoom on the clicks (automatic suggestions work well), trim the pauses, pick a plain dark background, and keep the cursor smoothing on.

## 4. Export and add to the README

Recordly exports MP4 and GIF.

- **GIF for the README** (works everywhere, no hosting): export a GIF at a small size preset, around 800 px wide and 10 to 12 frames per second, and keep it under about 10 MB. Save it as `docs/demo/demo.gif`, then in `README.md` change the demo image line to:

  ```md
  <img src="docs/demo/demo.gif" alt="GamingStore demo" width="100%">
  ```

- **MP4 for full quality**: on GitHub open the README (or an issue) in the editor and drag the MP4 into it. GitHub uploads it and gives you a link that plays inline. Paste that link on its own line in the README.

Then delete `docs/img/demo-placeholder.png` if you no longer use it.
