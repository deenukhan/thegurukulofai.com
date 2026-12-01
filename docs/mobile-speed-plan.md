# Home page mobile speed plan (thegurukulofai.com)

Plan only, written 2 Dec 2026. Nothing on the site has been changed, committed or pushed.

## Context

hPanel's Page Speed test (2 Dec 2026, mobile) scored the home page 75: LCP 4.9 s, Speed Index 3.9 s, TBT 240 ms, FCP 1.8 s, CLS 0.
Deenu wants the cause and a fix plan. Every fix must avoid making the page slower in some other way.

### What I measured
- **Lighthouse 12, mobile, two runs on this Mac:** scores 83 and 84. LCP was 3.5 s and 3.3 s, TBT 0 ms, total page weight 1.59 MB.
  - Hostinger's test runs on its own machines with heavier throttling, which explains its lower score. The causes are the same.
- **The live home page is the same as `main` and this working copy** (`index.html`, the CSS, the JS and `.htaccess`).
- **The LCP element is the hero card** (`div.hero-card`). Its CSS background is `hero-section.webp`.
  - Time to first byte: 0.67 s.
  - Load delay: 0.03 s.
  - **Load time: 2.35 s (67% of LCP).**
  - Render delay: 0.43 s.
- **Why the hero is slow:**
  - The image is 2752×1536 and 137 KB. On a phone it is shown about 380×553 CSS px, cropped to portrait by `cover`.
  - The `<link rel="preload">` has no `fetchpriority`, so Chrome fetched it at **Low** priority, behind 7 stylesheets, the logo and the founder photo.
  - Lighthouse fails "LCP request discovery" on exactly this point: "fetchpriority=high should be applied".
- **The YouTube embed weighs about 1 MB (two thirds of the page).** It has `loading="lazy"`, but on a phone the Courses card sits inside Chrome's lazy-load distance, so it loads during page load anyway. It brings:
  - about 900 KB of player JavaScript. This is the "unused JavaScript", and the likely source of Hostinger's 240 ms TBT and low Time to Interactive.
  - the Roboto font without `font-display`, which is the "font display" failure.
  - a thumbnail cached for only 2 hours, part of "cache lifetimes".
  - ad and tracking pings to `doubleclick.net`.
- **Render-blocking requests:**
  - The Google Fonts stylesheet costs about 1.4 s by Lighthouse's estimate: another domain to connect to, then a second hop to `fonts.gstatic.com`.
  - It asks for six **Lora** styles. The home page uses none of them, because `--font-serif` is defined but never used.
  - There are 6 local CSS files. They are small (about 10 KB compressed in total) and over HTTP/2 they cost little.
- **Redirects:**
  - `https://thegurukulofai.com/` returns 200 directly, so my runs passed this audit.
  - `http://` takes one redirect, and `http://www` takes two (http to https on www, then to the bare domain).
  - Hostinger's test probably starts from `http://`, which is why it reports a redirect failure.
- **Cache lifetimes:**
  - Images: 1 year. CSS: 30 days. HTML: no cache (deliberate).
  - JS: only 7 days. The server labels it `application/x-javascript`, which the `.htaccess` rule for `application/javascript` doesn't match.
  - `favicon.svg`: 7 days.
- **Image delivery and sizing:**
  - The logo PNG is 1667×512 (12 KB) and shown at 117×36. It has no `width`/`height`, which is the "unsized images" failure.
  - The founder photo is 896×1195 and shown at 306×408. It has `loading="eager"` although it is far below the fold, so it competes with the hero.
- **Compression:** fine. Text files come back Brotli-compressed.
- **Note: extra requests that come from this Mac, not the site.** In my local runs Chrome made 7 extra requests to long, scrambled paths on thegurukulofai.com (a 139 KB script, a 44 KB stylesheet, beacons).
  - The live server returns **404** for those paths, and they appear neither in the HTML nor in the page Chrome builds.
  - So something on this machine (security, VPN or content-filter software) serves them. They are not part of the site and need no fix.
  - They did make my local runs a little slower. I couldn't run Google's PageSpeed service as a check, because its keyless daily quota was used up.

## The plan, ordered by impact

The effect figures are estimates for Hostinger-style mobile throttling. Re-measure after each step.

### Quick wins (small, safe, about 1–2 hours in total)

**1. Fetch the hero image at high priority** — `index.html`
- **Change:** add `fetchpriority="high"` to the existing hero preload link.
- **Effect:** the hero stops queueing behind CSS and small images. Expected **LCP −0.5 to −1.0 s**. Fixes "LCP request discovery".
- **Effort:** 1 line. **Risk:** none. It only reorders requests that already happen.
- If step 3 is done, this link is replaced by the `<img>` in step 3.

**2. Stop loading YouTube during page load** — `index.html`, `js/main.js`, `css/components.css`
- **Change:**
  - Put a light placeholder in `.course-video`: the video thumbnail, self-hosted as AVIF/WebP at about 640 px wide (about 25 KB), with a play button.
  - Switch the iframe from `src` to `data-src`.
  - In `main.js`, an IntersectionObserver with a generous margin (about 600 px) sets the real `src` as the card comes near the screen. So the player is normally ready before the visitor reaches it, and their tap still plays at once.
  - Use `youtube-nocookie.com` for the embed.
  - Drop the `preconnect` hints to `youtube.com` and `i.ytimg.com` from `<head>`, since nothing from those domains loads at first paint any more.
- **Effect:**
  - About 1 MB and about 900 KB of JS gone from the first load.
  - **TBT about 240 ms → near 0**, and better Time to Interactive and Max Potential FID.
  - Fixes "unused JavaScript", "font display" (YouTube's Roboto) and most of "cache lifetimes" (the YouTube thumbnail).
  - The hero gets the bandwidth to itself: **LCP −0.3 to −1.0 s**.
- **Effort:** about 1 hour.
- **Risk / trade-off:** visitors who scroll to the video still download the player, as they do today. So nothing gets slower for them; it just moves out of the first load.
- **Option I'm not recommending:** a "load only on tap" version would save more data, but it makes the video start about 1 s later. Some phones also need a second tap. That makes playback slower, which is outside your rule.

**3. A right-sized, phone-shaped hero image** — `index.html`, `css/sections.css`, new files in `assets/images/founder/`
- **Change:**
  - Make a portrait centre crop of the same photo, so the phone shows exactly what it shows today.
  - Make it at 800 and 1200 px wide, as AVIF and WebP, using the Pillow pipeline in `scripts/gallery/build-gallery.py` (AVIF q≈50, WebP q≈72).
  - Keep the landscape photo for desktop, adding AVIF/WebP at 1600 and 2400 wide.
  - Replace the CSS `background-image` with a `<picture>` and an `<img>` (`fetchpriority="high"`, `alt=""`, `decoding="async"`, `width`/`height`, `object-fit: cover`). Use a `media="(max-width: 900px)"` source for the portrait crop.
  - Place it under the existing `::before` dark overlay and `::after` teal glow using `isolation: isolate` and `z-index: -1`. The glow animation and the overlay stay untouched.
  - Remove the old preload link: the `<img>` is in the HTML from the start, so the browser finds it immediately.
- **Effect:** the mobile hero drops from 137 KB to roughly 40–60 KB. **LCP −0.7 to −1.5 s** (load time is 67% of LCP today). Partly fixes "image delivery".
- **Effort:** about 1.5 hours, including a visual check at 375, 768, 1024, 1440 and 1920 px.
- **Risk:** the crop must match today's framing. Check it side by side.
- **Trade-off:** adds 4–8 image files. No extra weight for any visitor, since each loads exactly one.

**4. Stop the Google Fonts request blocking the page** — `index.html`, `css/base.css`, new `assets/fonts/`
- **Change:**
  - Drop Lora from the font URL, since the home page never uses it.
  - Better: self-host Instrument Sans. The license (SIL OFL) allows it.
    - Download the Latin variable woff2, regular plus italic (the same files Chrome fetched: about 30 KB plus 11 KB).
    - Declare them with `@font-face` and `font-display: swap` in `base.css`.
    - Preload only the regular file, with `crossorigin`.
    - Remove both Google preconnects.
  - CLAUDE.md lists Google Fonts as the only allowed outside dependency. Self-hosting removes that dependency rather than adding one. Update the CLAUDE.md line when this lands.
- **Effect:** removes the costliest render-blocking request (about 1.4 s estimated) and two cross-domain connections. **FCP and Speed Index −0.3 to −0.8 s.** Fixes "render-blocking requests" and "network dependency tree".
- **Effort:** about 45 minutes.
- **Risk:** check that the bold 700 headline and the italic teal `em` look identical.
- **Trade-off:** the font no longer comes from a shared CDN cache, but browsers stopped sharing that cache between sites in 2020, so nothing is lost.

**5. Below-the-fold images and the logo** — `index.html`, new small logo files
- **Change:**
  - Founder photo: `loading="lazy"` and `decoding="async"`. Add 400 w and 640 w versions with `srcset`/`sizes`.
  - Logo: add a 240×74 PNG or WebP (2× of 117×36) and add `width="117" height="36"`.
  - Footer logo: `loading="lazy"` and its own width/height.
- **Effect:** about 45 KB less competing with the hero. Fixes "image delivery" and "unsized images".
- **Effort:** about 30 minutes. **Risk:** none. CLS is already 0 and stays 0.

**6. Cache JS as long as CSS** — `.htaccess`, `index.html`
- **Change:**
  - Add `ExpiresByType application/x-javascript "access plus 1 month"` (and `text/javascript`) next to the existing JavaScript line.
  - Add `image/svg+xml "access plus 1 year"`.
  - At the same time, change `js/main.js` to `js/main.js?v=2`. It is the only unversioned file, and the home page is the only page that loads it. Without a version, a code change could take a month to reach repeat visitors.
- **Effect:** fixes the remaining "cache lifetimes" items for our own files. This helps repeat visits more than the score.
- **Effort:** 10 minutes.
- **Risk:** only the forgotten-`?v=` trap above, which the version change prevents.

### Bigger changes (worth doing, with a decision attached)

**7. End the redirect failure for good — HSTS preload** — `.htaccess` plus a submission at hstspreload.org
- **Change:**
  - Set `Strict-Transport-Security "max-age=31536000; includeSubDomains; preload"` and submit the domain.
  - Browsers then go straight to https, so `http://` links never take a redirect.
  - Also make sure every link Deenu controls (Instagram bio, ads, WhatsApp templates) uses `https://thegurukulofai.com/` exactly.
- **Effect:** fixes "avoid multiple page redirects" for any test that starts from `http://`. Saves 0.3–0.6 s for real visitors who type or tap an `http://` link.
- **Effort:** 10 minutes, then weeks for browsers to pick it up.
- **Risk:**
  - Hard to undo: removal from the preload list takes months.
  - Every subdomain must keep working on HTTPS: `academy.`, mail-related hosts, any future ones.
  - **Needs Deenu's go-ahead.** The redirect checklist step needs no go-ahead.
- **Alternative, with no risk:** ask Hostinger's tool or PageSpeed to test `https://thegurukulofai.com/` directly.

**8. Not recommended, and why:**
- **Inline all CSS into the HTML.** It saves one round trip, but the HTML is never cached, so every visit would re-download the CSS. That is slower for repeat visitors and other pages.
- **Merge the 6 CSS files.** Little gain over HTTP/2, and it breaks the file layout that CLAUDE.md documents.
- **Remove the hero entry animations or the glow.** They are brand features. Their cost is small: the glow animates only opacity and transform.
- **Turn on Hostinger CDN now.** Server response is already about 120 ms from here. Edge-caching the HTML can hold back deploys, and its "optimisation" options rewrite assets. Revisit only if field data shows slow first-byte times outside India.
- **Load fonts asynchronously with the `media="print"` trick.** It causes a visible font swap and possible layout shift. Self-hosting (step 4) gets the gain without that.

## Expected result

- Steps 1–6 together should bring Hostinger's mobile score to about **90–97**.
  - LCP: about 2.0–2.5 s.
  - FCP: about 1.0–1.3 s.
  - TBT: about 0–50 ms.
  - Page weight: about 1.59 MB down to about 0.35 MB.
- I can't promise exact numbers, because lab scores move ±5 between runs.

## Files touched (when approved)

- `index.html`: hero `<picture>`, YouTube placeholder, font links, image attributes, `main.js?v=2`.
- `css/sections.css`: hero image layer. `css/components.css`: video placeholder and play button. `css/base.css`: `@font-face`.
- `js/main.js`: an IntersectionObserver that loads the iframe. The existing observer code in that file shows the pattern.
- `.htaccess`: JS and SVG cache lifetimes, plus HSTS only if step 7 is approved.
- New assets: hero crops in `assets/images/founder/`, the video thumbnail, the small logo, founder photo sizes, `assets/fonts/`.
- Bump `?v=N` on every changed stylesheet (house rule).

## How to check it

1. Before and after each step, run:
   `npx lighthouse https://thegurukulofai.com/ --preset=perf --form-factor=mobile` three times and take the median.
   - Also run hPanel Page Speed (mobile) and pagespeed.web.dev from Deenu's browser. Google's servers don't have this Mac's extra requests.
2. Check in Lighthouse that the LCP element is the hero `<img>`, its request priority is High, and nothing from `youtube.com` loads before scrolling.
3. Visual check at 375, 768, 1024, 1440 and 1920 px: same hero framing, glow animating, fonts identical, video plays on the first tap after scrolling.
4. `curl -sI` on `main.js?v=2` and an SVG: `cache-control: max-age=2592000` and `31536000` respectively.
5. Deploy through `dev` → `main` as usual, and re-run hPanel's test 10 minutes after the push.

## Status (2 Dec 2026)

Steps 1–6 are built on branch `home-mobile-speed` (step 1 is folded into step 3: the hero is an
`<img fetchpriority="high">`, so the preload link is gone). Step 7 (HSTS preload) is not done: it
needs Deenu's go-ahead. Fonts are self-hosted for the home page only (inline `@font-face` in
`index.html`); `css/base.css` and the masterclass pages are unchanged and still use Google Fonts.

Lighthouse mobile, median of 3 runs on this Mac:

| Run | Score | FCP | LCP | Speed Index | TBT | Page weight |
|---|---|---|---|---|---|---|
| Live site, before | 85 | 3.25 s | 3.25 s | 3.85 s | 0 ms | 1,590 KB |
| Local copy, before | 96 | 2.01 s | 2.45 s | 2.78 s | 0 ms | 1,425 KB |
| Local copy, after | 97 | 1.96 s | 2.04 s | 2.66 s | 0 ms | 221 KB |

The local server sends files uncompressed and has no network delay, so its scores run high and
understate the gain. Re-run hPanel's Page Speed (mobile) after deploying for the real number.
