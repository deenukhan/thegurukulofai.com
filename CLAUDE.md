# The Gurukul of AI — Website

## Project Overview

Website for **The Gurukul of AI**, an AI education brand founded by **Deenu Khan** (ML Engineer, 7+ years, 300K+ Instagram followers at @neuraltech.ai).

**Target audience:** Indian creators, D2C brand owners, freelancers, social media managers, aged 22–38.

**Current scope:** Multi-file HTML/CSS/JS site — vanilla only, no frameworks.

---

## Brand Identity

### Colors (CSS variables)
```css
--ink:        #1A1A1A   /* Primary dark — headlines, backgrounds */
--teal:       #3ECFCF   /* Primary brand accent — bars, underlines, CTAs, glows */
--teal-light: #65DADA   /* Teal hover state */
--warm-white: #F5F5F7   /* Page background — NEVER pure white */
--white:      #FFFFFF   /* Cards, overlays */
--slate:      #4A4A4A   /* Body text */
--mist:       #E8E4DE   /* Borders, dividers */
--forest:     #2D4A3E   /* Card thumb backgrounds (coming soon cards) */
--forest-mid: #3D6454   /* Forest hover */
```

### Typography
- **All headlines (h1–h4):** Instrument Sans (Google Fonts) — 700, letter-spacing -0.03em
- **Body/UI:** Instrument Sans (Google Fonts) — 400, 500, 600
- **Lora** (Google Fonts) still loaded — used only for the `.quote-mark` decorative element

### Logo
- **Nav + footer:** `assets/images/logo-tgai.png` — TGAI circles-only logo (no text subtitle)
- **Favicon:** `assets/images/favicon.png` — G monogram in teal circle
- Footer logo uses `filter: brightness(0) invert(1)` to render white on dark background

### Visual Signature
- Teal (`--teal`) is the sole brand accent — replaces all former clay usage
- Section eyebrow: 11px, Instrument Sans SemiBold, letter-spacing 0.35em, uppercase, teal
- 2px teal underline rule (`.clay-rule` class, color is now teal) after key headlines
- Animated teal radial glow on hero (`::after` pseudo-element, `heroGlow` keyframe)
- Teal glow `box-shadow` on all button and card hover states
- Page background: always `--warm-white` (#F5F5F7), never pure white

---

## Tone of Voice

- Plain English, short sentences (under 20 words)
- Lead with outcome or benefit
- No buzzwords, no exclamation marks in headlines
- Active voice only
- Warm but not casual; confident but not arrogant
- Prices in Indian Rupees (₹)
- Refer to audience as "creators," "brand builders," or "you" — never "users"

---

## Current Page Structure (`index.html`)

0. **Navigation** — fixed, scroll-aware, frosted-glass pill (backdrop-filter blur), teal CTA button
1. **Hero** — full-bleed photo card (`hero-section.webp`), dark overlay + animated teal radial glow, corner badges, headline with teal italic accent, white CTA button (teal on hover)
2. **Ticker** — scrolling tools marquee, rounded, ink background, pulsing teal dots
3. **Cards Stack** — wrapper div with rounded sections (border-radius: 20px), warm-white bg
4. **Courses** (`id="courses"`) — 3 cards: 100x GenAI Mastery (YouTube embed, ₹4,999) · AI Influencer Mastery (coming soon, ₹2,999) · AI UGC Mastery (coming soon, ₹2,999)
5. **Tools Strip** — pill grid of AI tools
6. **Founder** (`id="founder"`) — Deenu Khan bio, photo, animated stat counters, tool pills
7. **Testimonials** — 3 student quote cards
8. **CTA Banner** — ink background (not forest), teal italic accent
9. **Footer** — ink bg, 4-col grid, TGAI logo (white-filtered), social links

---

## Gallery (`gallery.html`)

Achievements gallery: 47 curated stills and clips from Google, Microsoft, Meta,
OpenAI, Xbox, Dubai's 1 Billion Followers Summit, stages, and event passes.

- **Generated file.** Edit `scripts/gallery/manifest.json`, then rebuild. Never hand-edit `gallery.html`.
- **Rebuild everything:** `python3 scripts/gallery/build-gallery.py`
  (needs `pip3 install --user pillow imageio-ffmpeg`; originals live in `Images for Website/`, which is gitignored)
- **Rebuild just the page:** `python3 scripts/gallery/build-gallery.py --html-only`
- **After a video change:** `scripts/bunny-upload-gallery.sh scripts/gallery/video-out`

**Where media lives**
- Stills: committed to `assets/gallery/` as AVIF + WebP at 800px (grid) and 1400px (lightbox)
- Videos: Bunny Storage at `https://tgai-cdn-2.b-cdn.net/gallery/`, never committed.
  Each has a full `<slug>.mp4` and a silent 4s `<slug>-loop.mp4` used for desktop hover previews.

**Performance choices**
- Grid tiles are lazy-loaded; the first six are eager and the first two get `fetchpriority="high"`
- Every tile carries an inline base64 blur placeholder, so there is no layout shift
- Videos are `preload="none"` and only fetched on hover or click
- Pure-CSS multicol masonry, so the layout needs no JavaScript to render

---

## Ads Portfolio (`portfolio/index.html`)

Sales page for the AI ad work: 22 spots covering D2C ads, UGC, product films,
and 3D/CGI. Built on the same pipeline as the gallery.

- **Generated file.** Edit `scripts/portfolio/manifest.json`, then rebuild. Never hand-edit `portfolio/index.html`.
- **Rebuild everything:** `python3 scripts/portfolio/build-portfolio.py`
  (needs `pip3 install --user pillow imageio-ffmpeg`; originals live in
  `thegurukulofai x ADS/Our Video Ads/` on Google Drive, outside the repo)
- **Rebuild just the page:** `python3 scripts/portfolio/build-portfolio.py --html-only`
- **After a video change:** `scripts/bunny-upload-portfolio.sh scripts/portfolio/video-out`

**Honest attribution — do not weaken this.** Every tile carries a `status`:
- `client` — paid work. Only these appear in the "Selected clients" wall.
- `spec` — a real brand's product, but unsolicited concept work.
- `concept` — an invented brand, used to show range.

Philips, Mars Cosmetics, Dot & Key, and Zipgo are `spec`, not clients. Never
promote a piece to `client` without Deenu confirming the engagement was real.

**Where media lives**
- Posters: committed to `assets/portfolio/` as AVIF + WebP at 800px and 1200px
- Videos: Bunny Storage at `https://tgai-cdn-2.b-cdn.net/portfolio/`, never committed.
  Each has a full `<slug>.mp4` (longest side 1280, CRF 24) and a silent 4s
  `<slug>-loop.mp4` at 540px for desktop hover previews.
- Source is ~2.1 GB and transcodes down to ~108 MB.

**Enquiry CTA:** every CTA points at `WHATSAPP` in `build-portfolio.py`
(+91 78278 76564, with a prefilled message). Change it there, then rebuild.

---

## File Structure

```
index.html
gallery.html          — generated, do not hand-edit (see Gallery below)
privacy-policy.html
css/
  base.css        — tokens, reset, typography, globals
  components.css  — logo, buttons, cards, pills, tags
  sections.css    — per-section layout styles
  animations.css  — keyframes, hero entry, scroll reveal, cursor
  responsive.css  — all breakpoints
  gallery.css     — gallery page shell, filter chips, masonry, lightbox
js/
  main.js         — cursor, nav scroll state, scroll reveal, stat counters, smooth scroll
  gallery.js      — gallery filters, hover previews, lightbox
assets/
  images/
    logo-tgai.png       — TGAI circles logo (nav + footer)
    favicon.png         — G monogram favicon
    founder/
      hero-section.webp — hero background photo
      deenu-khan.webp   — founder photo
  gallery/              — optimized gallery stills (AVIF + WebP, 800px and 1400px)
scripts/
  bunny-upload-images.sh   — blog media to Bunny Storage
  bunny-upload-video.sh    — video to Bunny Stream
  bunny-upload-gallery.sh  — gallery videos to Bunny Storage under gallery/
  gallery/
    manifest.json          — curation: source file, slug, tags, caption, place
    gallery-data.json      — generated: dimensions + blur placeholders
    gallery.template.html  — page shell with {{CHIPS}} / {{TILES}} placeholders
    build-gallery.py       — rebuilds images, videos, and gallery.html
```

---

## Key Design Decisions

- **Hero:** Animated teal radial glow (`::after`) breathes over the photo. Dark `::before` overlay for readability. Only `em` (italic) text uses teal. Hero headline max size bumped to 80px.
- **Nav pill:** Frosted glass — `rgba(255,255,255,0.80)` + `backdrop-filter: blur(20px)`. Becomes more opaque on scroll. CTA button is teal with ink text.
- **Cards Stack:** All sections below hero wrapped in `.cards-stack` with `border-radius: 20px` and `gap: 12px`.
- **Buttons:** Teal fill, ink text. All hover states add a teal `box-shadow` glow.
- **Stat counters:** `.founder-stat-num` elements animate from 0 to target value (ease-out cubic, 1.6s) on IntersectionObserver trigger.
- **Scroll offset:** `scroll-padding-top: 90px` on `html` to account for fixed nav.
- **CSS versioning:** `?v=N` on all stylesheet links — current version is **36**, increment on every change.

---

## Social Links (Live)
- Instagram: `https://instagram.com/neuraltech.ai`
- YouTube: `https://youtube.com/@neuraltechai`
- LinkedIn: `https://www.linkedin.com/in/deenu-khan-a4a33b356/`
- Facebook: `https://www.facebook.com/neuraltechai/`

## Course Links (Live)
- 100x GenAI Mastery enroll: `https://academy.thegurukulofai.com/l/1ca4e7af03`
- Waitlist (AI Influencer & UGC): Google Form link in index.html

---

## Technical Rules

- No frameworks — vanilla HTML/CSS/JS only
- External dependency: Google Fonts only (exceptions: Razorpay `checkout.js`, loaded only on the masterclass page when the pop-up opens; Meta's `fbevents.js`, loaded by `js/meta-pixel.js` on the masterclass and thank-you pages only; Microsoft Clarity, loaded by `js/clarity.js` on the seven masterclass sales pages only, see "Heatmaps")
- Semantic HTML: `nav`, `section`, `footer`, `h1`–`h3`, `p`, `ul`, `a`
- Smooth scroll + `scroll-padding-top: 90px` on `html`
- Target browsers: Chrome, Safari, Firefox
- CSS cache-busting via `?v=N` on all stylesheet links — increment on every change

---

## Hosting & Deployment

- **Live site:** `https://thegurukulofai.com`
- **Hosting:** Hostinger (hPanel)
- **Repo:** `https://github.com/deenukhan/thegurukulofai.com`
- **Auto-deploy:** GitHub webhook → Hostinger, triggers on push to `main`

### Git Workflow
- **`new_design` branch** — current experimental redesign (teal colors, sans headlines, logo, animations)
- **`dev` branch** — stable working branch, all non-experimental changes go here
- **To go live:** merge `dev` → `main` and push (say "push to live")
- Commit style: imperative, lowercase, max 72 chars
- No force pushes to `main`

---

## Poster Sections (portfolio page)

The ads portfolio opens and closes with AI-generated poster artwork that has
the headline **baked into the image** (`assets/images/poster/`):

- Hero — `no-shoot-day-{1400,2688}.{avif,webp}`
- Closing CTA — `ads-that-sell-{1400,2688}.{avif,webp}`

Both were generated with GPT Image 2 from Deenu's character sheet at 16:9.
Working set and the rest of the round lives in `hero-drafts/` (gitignored).

**These are portfolio-only.** The homepage keeps its original photo hero
(`hero-section.webp`). Do not move them back without asking.

**How the layout works.** The poster is a finished composition — type on the
left, subject on the right — so nothing is overlaid on it. It runs full width
of the card at its own 16:9 and the copy sits in a band directly beneath. Same
at every breakpoint on purpose: a 16:9 poster in a tall mobile card gets
cropped by `object-fit: cover`, and the headline, being on the left, is the
first thing lost.

**The live `h1`/`h2` stay in the markup** with `.visually-hidden` (defined in
`base.css`), so the page still has real headings for search engines and screen
readers even though the visible headline is pixels. Do not delete them.

**The page is styled to match the artwork:** warm paper (`#EDE9E1`), charcoal
type, cobalt accent (`#1B47D8`, sampled from the posters), the mug's ember
orange for small highlights, a film-grain overlay, and **Anton** for all
headings — the closest web face to the condensed grotesque burned into the
posters. Note this page deliberately drops the brand teal; it is the one page
that does.

Trade-off to remember: baked-in type does not reflow on mobile and cannot be
edited without regenerating the image.

---

## Masterclass Checkout (`masterclass/`, `api/razorpay/`)

The page follows the home page's language on purpose: warm-white page, white rounded section cards,
pale aqua panels, hairline borders, teal italic accents and forest buttons. No dark panels, no orange.

Every "Save my seat" button opens the pop-up in `masterclass/index.html`. The pop-up collects
name, email, WhatsApp number and the add-on. Razorpay's own window then takes the payment.

- **Prices that count live in the server config**, not in `js/masterclass.js`, which is display only.
- **Secrets never go in this repo.** Everything here is served publicly. The real config is
  `/home/u886151741/domains/thegurukulofai.com/private/razorpay-config.php`, based on
  `api/razorpay/config.sample.php`.
- `create-order.php` sets the price and saves the buyer's details in the order notes, so unpaid
  checkouts are visible in the Razorpay dashboard for manual follow-up.
- Coupons come from two places, and both lower the seat only (the add-on stays full price):
  - **Dashboard coupons** (the usual way): made on the dashboard's Coupons page and kept in the `coupons` table.
    Each has a ₹-off or %-off discount, an optional start, an end (1 hour, 24 hours, 7 days, never, or an exact
    IST time; it stops at that exact second), an optional use limit, and pause. Codes are stored in capitals
    with no spaces, so buyers can type them either way. `tg_coupon_claim` in `store.php` checks them.
  - **The config coupon** (`coupon` block in the server config, never in this repo): never expires, optional
    `max_uses`, counted in a file. Checked first. Remove the block to switch it off.
- The coupon field shows only on `/masterclass/?coupon`. A shared link `/masterclass/?coupon=CODE` also fills the
  code in and applies it when the pop-up opens. The Apply button calls `check-coupon.php`, which uses nothing up.
  A use is counted when the payment window opens: `create-order.php` takes it in the same database statement
  that checks the limit (so two buyers can't both take the last use) and gives it back if Razorpay fails.
  The seat price is always worked out on the server; the browser's number is display only. The seat never
  drops below ₹1 (Razorpay's minimum). A buyer who closes the payment window and tries again uses a second go.
  Each booking records which dashboard coupon it used (`bookings.coupon_id`); the code itself never goes to Razorpay.
- Session dates roll by themselves: every Sunday 3 PM IST from 22 Nov 2026 (the old Wednesday sessions stopped). Sales for a session
  close 15 minutes before it. The rule is in `rp_next_session` (`lib.php`, which decides) and `nextSession` (`js/masterclass.js`, display); change both
  together. Dates in `masterclass/index.html` are placeholders the script replaces, so never type a real date there.
- `verify.php` checks the payment signature and returns the WhatsApp community link for the
  thank-you page. The link is never in the public page source.
- `webhook.php` is the source of truth. It handles `order.paid`, ignores other products (the
  Razorpay account is shared), and emails the buyer and Deenu once per payment.
- A modal `<dialog>` sits above Razorpay's window, so the pop-up must close before `rzp.open()`.
- Emails go through the `mail_from` mailbox over SMTP (`smtp` in the server config). PHP `mail()` is
  only the backup: it fails DMARC here, because the sender is a shared Hostinger address.
- **Scheduled buyer emails on a big class day** (13 Dec 2026: with 60 buyers the mailbox took 26 reminders, then refused,
  and 59 of 60 "We're live" emails were missed). The 5-minute worker now signs in once per 30 emails (`RpMailer` in `lib.php`),
  sends WhatsApp first, and when the mail server refuses it waits (`outbox.wait_seconds`, 20) and goes on in the same run,
  up to `run_seconds`. A busy server costs an email one try a run and it stays in line until its window closes
  (`TG_MAX_TRIES_BUSY`); other failures still end after 4 tries. The server's own words are kept in the send log's note.
  `max_per_run` counts emails and WhatsApp messages separately.
- **Optional sending service** (`smtp_bulk` in the private config, say Resend): when filled in, the worker's reminders, recording
  and coupon emails go through it, with the mailbox as backup; confirmations, notes and the 9 AM summary stay on the mailbox.
  An email handed over without an answer is not given to the second server in the same run (a later run may send it again,
  as before: better twice than never). An address put off with a 4xx is asked twice a run at most. System health shows
  "Reminder emails go through the sending service" while it is on. Tests: `reminder_emails.py` (41) in the test kit.
- **Meta Pixel + Conversions API.** `js/meta-pixel.js` sends PageView, ViewContent, InitiateCheckout (pop-up opens),
  AddPaymentInfo (Razorpay opens) and Purchase (thank-you page). It only reports from the live domain, never from localhost.
  The server sends its own Purchase from `webhook.php` (`rp_meta_purchase` in `lib.php`) with the same event ID,
  `purchase_<payment id>`, so Meta keeps one. `create-order.php` saves the buyer's `_fbp`/`_fbc` cookies, IP and browser
  for the order in a private folder next to `sent_dir`, and the webhook deletes them after sending. The Pixel ID lives in
  `js/meta-pixel.js` and in the server config's `meta` block, so change both together. The access token lives only in
  the server config. Leave out the `meta` block, or leave a `PASTE` value, and the server sends nothing.
  `test_event_code` sends server events to Events Manager > Test events only, so remove it after testing.
- WhatsApp messages go straight through Meta's WhatsApp Cloud API: see "Masterclass WhatsApp" below.
- Media goes to Bunny under `masterclass/` with `scripts/bunny-upload-masterclass.sh`. It needs a
  local `.env`, which is gitignored.
- Page-sized copies live in `assets/images/masterclass/` (hero background, logo, avatar). Keep them small:
  the originals are far larger than this page needs. Compress real proof screenshots to WebP before adding them.
- Bunny caches for 30 days, so give changed media a new filename rather than overwriting it.
- The page's reels come from Bunny. Deenu confirmed permission for all creators shown (Nishant, Vishnu, Farhan,
  Achintya, Ankit, Nandini, Rishav) on 7 Nov 2026. `masterclass/placeholder-media/` holds local originals and is gitignored.

---

## Masterclass Dashboard (`api/admin/`)

Dashboard at `/api/admin/`.

**Named users and roles** (2 Dec 2026, `lib/users.php`). Each person signs in with a username and password from the
private config's `admin.users` block: `'deenu' => ['hash' => …, 'role' => 'owner'], 'rishav' => ['hash' => …,
'role' => 'viewer']` (sample in `config.sample.php`; hashes made with `password_hash`). Usernames are matched trimmed
and in any case (letters, digits, `.`, `_`, `-`, up to 40). A wrong username and a wrong password give the same
message, and an unknown name is checked against a real user's hash, so both take the same time.
- **No `users` key at all:** the old single `admin.password_hash` signs in, password only, as an owner, exactly as
  before. **Once the key exists** (even empty or broken) the single password never signs in and its sessions are
  signed out, so a pasting mistake can't quietly reopen it. Hashes and roles are trimmed, roles any case.
  Mistakes (a username with a space, a `PASTE` or malformed hash, an unknown role, no usable owner, an empty block)
  show on the sign-in page in general words without usernames, and in System health with names
  (`admin_users_problems`). The sample config keeps the block commented out for this reason.
- The role is read from the config on **every request**; a user removed from it is signed out on their next click
  ("Your sign-in changed"). Any role but `owner` is a viewer.
- **Viewer (Rishav) = sees everything, changes nothing** (Deenu confirmed he sees every page as Deenu does: emails,
  numbers, chat text, inbox media, CSV downloads). Enforced in three places: (1) `admin_handle_post` checks the page
  token, then refuses every POST from a viewer before any action runs ("Read-only account. Nothing changed.", audited
  as `readonly_refused`), except `ADMIN_VIEWER_ACTIONS` (only `backup_codes_new`, their own codes); signing out is
  handled earlier in `index.php`. (2) No change controls: `ui_post` shows a viewer the form's **current values
  read-only** (`ui_read_only`: a disabled fieldset, no button; empty boxes and the code box left out, an empty box
  with a hint shown as "Not set"), or nothing for forms that only make or send something (`ADMIN_VIEWER_HIDDEN_FORMS`
  in `lib/users.php`; add new create/send actions there). `ui_form`, `ui_tick`, `ui_confirm` draw nothing, a card
  left empty is dropped, and `ui_owner($html)` hides links that lead to a change (Edit, Delete, Undo, Resend, New
  broadcast, Send a test, Stop WhatsApp…). The inbox shows a read-only note instead of the reply box; Contacts has no
  tick column. Owner-only wording is swapped for viewers ("things need attention", "The rule", "The draft").
  (3) GET side effects: a viewer opening a conversation does not mark it read. The Templates page's 10-minute status sync with Meta still
  runs for a viewer (it mirrors Meta, it is not a change). New pages: build change controls only from those parts,
  or wrap them in `ui_owner`. The sidebar shows the signed-in name and a "Read-only" pill.
- **Audit names the person:** actor `admin:<username>` for sign-ins, failed sign-ins (the typed name, cleaned, at
  most 40 characters), downloads and every change; `admin` is the single password (shown as "Shared password" once
  named users exist). The Activity log shows people as `@username` and a failed sign-in as `Typed "name"`, so a typed
  "system" can't pass for the System. Filters: Everything, Dashboard (all people), one chip per user, Nightly check, System.

**Two-step sign-in is built but switched off** (Deenu's call, 21 Nov 2026): it turns on
only with `'two_step' => true` in that `admin` block (`ADMIN_TWO_STEP` in `index.php`). When on,
sign-in also needs a 6-digit code from an authenticator app (`lib/totp.php`, one key per person in
`admin_auth`, row `user` = username, `''` for the single password; 8 one-time backup codes each), every settings change needs a fresh code, and
password-only sessions are sent back to sign in. Each person's first sign-in after switching it on sets up their own key.
A viewer can sign in with their own code but cannot make new backup codes (that is a change). Lost phone and backup
codes: delete that person's row in `admin_auth` in phpMyAdmin and they set it up afresh. Health shows an info line while it is off.
Since schema 15 the keys are per username: if Deenu set two-step up under the single password, turning it on after
switching to named users means he sets it up again under `deenu` (the old `''` row is only for the single password).

**What it can change (and nothing else):**
- **Settings page:** the Zoom link, the WhatsApp community link, the AI Editor's Vault link, the coupon (pause, use limit), and a WhatsApp messages pause switch.
  Each change is checked (plus a fresh authenticator code when two-step is on), logged in `setting_changes` and `audit`,
  and can be undone from the history. Values are saved to the private `razorpay-settings.json`,
  which `rp_config()` lays over the config file (`rp_apply_settings` in `lib.php`), so every
  script sees them at once. The allowed names are `RP_DASHBOARD_SETTINGS` in `lib.php`.
  Prices, the schedule, email wording and secrets are deliberately not editable: change them in code.
- **Sale alerts** (Settings, Deenu 4 Dec 2026): the email addresses and WhatsApp numbers of team members (Rishav)
  who hear about every paid seat (`team.emails`, `team.whatsapp`, up to 5 each, or a `team` block in the private
  config). The payment webhook sends them, right after Deenu's own note, a copy of the "New seat" email and the
  WhatsApp template `mc_team_sale_alert` (utility, key `team_sale`: buyer's name, class, amount, add-on). WhatsApp
  follows the usual switches (enabled, not paused, test list, STOP) and writes one final outbox row (`source` 'team',
  dedupe `wa:team:<payment>:<number>`), so a Razorpay retry never sends twice and a failure reaches Deenu as an "ACTION:"
  email at the next worker run. Code: `api/razorpay/team_alerts.php`. Masterclass seats only: the 1:1 offer and
  recordings bought later on the Payment Page send no sale alert.
- **Add-on delivered:** marks a buyer's recording + Vault as sent (`bookings.addon_sent_at`), one
  at a time or a whole past session. Unsent ones from past sessions show as a health warning.
- **Send recording** (30 Nov 2026, Deenu presses it by hand because the recording's timing varies):
  once a class's recording is saved on the Recordings page, its class page offers "Send recording to N".
  It asks to confirm (showing both messages), then queues for each waiting add-on buyer one email
  (`template` `recording`) and, if they agreed to WhatsApp, never said STOP, and Meta has approved
  `mc_recording_ready`, one WhatsApp message. They are outbox rows due now (dedupe `email:recording:b<id>`,
  `wa:recording:b<id>`, 2-day expiry), so the 5-minute worker sends them with its retries and a second
  press sends nothing new. Each booking is marked add-on sent. A "stop reminders" click doesn't cancel it.
  Code: `admin_recording_send` in `api/admin/lib/recordings.php`; template `recording` in `tg_wa_templates`.
- **The Vault in the recording email** (Deenu, 13 Dec 2026): every recording email carries the AI Editor's Vault folder under the
  recording link, one link for everyone. It is the `vault_url` setting (Settings page, or the private config), checked by
  `tg_vault_url` (`emails.php`, a Google Drive folder link only). **This repo is public: never write the link in the code.** With none
  saved the email goes out without it, and the Send recording confirmation says so. The WhatsApp message has no Vault link
  (its approved wording can't change).
- **The recording link** `/recording/?t=<join token>` (`recording/index.php`): paid bookings with the add-on
  only (403 for a ticket-only seat, 404 for a bad token). It opens the newest recording saved for their
  class day: straight there without a passcode, or a page with the passcode and a button. Before one is
  saved it says "not ready yet". Messages never carry the real link, so a recording can be replaced and
  the same links follow it. Recordings bought later on the Payment Page join the list by themselves (next point).
- **Recordings bought later** (13 Dec 2026, Deenu's ask; `api/razorpay/recording_sales.php`): someone who booked without the
  recording buys it on the Razorpay Payment Page (`/recording/buy/`, ₹799). Its money is added to revenue and the buyer to
  the class's "Send recording" list, with nothing to do by hand.
  - **How a sale is spotted:** the page's own question "Class date you joined" (note `class_date_you_joined`) on the order or the
    payment, with no `product` note. **Never rename that question on the page**, or sales stop being seen. The 1:1 page has no
    such question, so it is never mixed in. Saved by the webhook (`order.paid`) at once, and by `tg_recording_sweep`, which reads
    Razorpay's last 3 days every 15 minutes (the worker) and nightly (reconcile), so a missed webhook loses nothing.
    Each payment is saved once (unique payment and order ids).
  - **Its own row, never a seat:** a `bookings` row with product `recording:<masterclass product>` (`tg_recording_product`), the real
    amount, fee, refund and payment time. Seats always mean `m_seat_sql()`; money uses both products (`m_products`). A new query on
    `bookings` must choose one: filter on the main product for seats, both for money.
  - **Matching:** seats under the paying email always win; seats found only by the last 10 digits of the phone come after
    (families share phones), with a look when the names differ, and `pay_email` keeps the email they paid with. Then the class date they typed, however typed
    (`tg_class_day`: "13-12-2026", "13dec", "Dec 13"; day before month). A seat on that day gets `addon = 1` and the sale's row
    remembers it (`for_booking_id`). No seat that day, but the day was a real class: the sale's own row goes on that class's list
    (`addon = 1`, its own `/recording/` link, which never opens the live class). Date not readable: their newest started class.
    Neither: held off every list until Deenu picks the class.
  - **Needs a look** (`look`, the reason in words): another class than their seat, no seat found, several classes to choose from, no
    email from Razorpay (held off the list: a message could not reach them), or paying twice for one class (nothing is sent twice). Shown on the Recordings page ("Bought later": Change class, It's fine), as a health warning, and emailed to
    Deenu. Sure matches send nothing.
  - A full refund takes the recording back, unless the same person paid twice for that class: then the other payment stands for it. A recording takes the first source of the person's
    masterclass booking (ads or a reel), so it counts in that revenue without adding a seat.
  - Someone who buys **after** Deenu pressed Send shows as "1 still to send" on the class page and in health: press Send again;
    only the new ones get it.
  - The five buyers folded in by hand before this (old Razorpay account, Nov 2026) are not touched.
  - Tests: `recording_sales.py` and the reviewer's `qa_recording_sales.py`, `qa_migrate.py` and `qa_round2.py` in the test kit's `dashboard/` folder.
- **Resend confirmation:** rebuilds the buyer's email exactly as the webhook does and sends it; it
  then counts as sent, so a late Razorpay retry won't send a second copy. Asks to confirm first.
- **Coupons page:** make one coupon with a typed code, or 2 to 200 random codes at once (a batch, such as
  INSTA-7KQ4MX, shown as one row that opens into its own list and CSV download of codes and links). Each row
  shows uses, paid seats, status (active, starts later, paused, used up, expired) and a ready link to copy
  (click once to select it). Pause, resume and delete (asks first) work on one code or a whole batch.
  Every change goes through `lib/actions.php` into `lib/coupons.php`, is logged in `audit`, and needs a
  fresh authenticator code when two-step is on. The config coupon stays on the Settings page.
- **Inbox:** answer WhatsApp messages from the business number, send the follow-up template after 24 hours,
  quick replies, tags, Mark done, and stop or restart WhatsApp for one number (see "Masterclass WhatsApp").
- **Templates (WhatsApp):** write, check, submit, duplicate and delete your own WhatsApp templates. The built-in
  booking templates stay in code and are shown locked (see "Masterclass WhatsApp").
- **Broadcasts (WhatsApp):** send one approved template to a group, tested first, with a typed confirmation of the
  count; cancel the rest; resend to people who did not read (see "Masterclass WhatsApp"). Settings has the daily
  limit (`whatsapp.daily_cap`) and your own test number (`whatsapp.my_number`).
- **Automations (WhatsApp):** rules that send a template (or, for a keyword, a short text) when something happens;
  switch each on or off, test, edit, delete. The built-in booking messages are shown locked, with the checkout
  coupon's on/off switch (see "Masterclass WhatsApp").
- **Contacts (WhatsApp):** add or remove a tag for the people ticked on one page of the list (up to 100), and
  download the list as CSV (see "Masterclass WhatsApp"). The WhatsApp **Overview** only shows.
- **Reels & links** (`views/reels.php`, menu Growth, 1 Dec 2026): sales from Deenu's own tagged links
  (any tagged link that isn't a Meta ad, `m_organic_sql`; older links said `utm_medium=social`), one row per
  `utm_campaign|utm_content` (`m_reel_key_sql`; the old campaign-less `link_in_bio` joins the `bio` row), built from whatever tags
  arrive, so a new reel's tag appears on its first visit or sale with nothing to set up. KPIs, a table (visits, sales
  with a click-open list of each sale's time and buyer, revenue, last sale), organic sales by day, and every sale.
  Counting is `m_by_tag` in `lib/metrics.php` (bookings plus `visit_sources`), shared with the Ads page, which now
  shows ads only. Sources read plainly everywhere (`m_source`: "Reel DM: Chhotu trial", "Meta ad …730111", "No tag").
  The reel's Instagram link is not shown: it would need a Zernio API key in the private config (Deenu chose to skip).
- **Profit** (`views/profit.php`, menu Business, 6 Dec 2026, Deenu's ask) and the Overview's money: revenue minus Razorpay fees,
  refunds, Meta ad spend and WhatsApp (our estimate) = profit, for the period and day by day (table, ad spend chart, CSV).
  The Overview's KPIs are Profit (the hero), Revenue, Ad spend (with-GST amount and ad return) and Seats sold (add-on and visit
  to sale in the note), plus a "Where the money went" card; the revenue chart's tips add ad spend and profit per day.
  Counting is `m_money_days` / `m_money_sum` in `lib/metrics.php`; ad spend is one Meta call per period for the whole
  ad account by day (`admin_meta_spend_daily` in `lib/checks.php`, `time_increment=1`, cached 30 minutes). Spend is
  Meta's figure **before GST** (Deenu claims the GST back, his call); a small "₹X with GST" line (`m_with_gst`, ×1.18,
  added 6 Dec on his ask) sits under ad spend on the Overview, Profit and Ads pages so it matches his bank, but profit ignores it.
  Organic split (6 Dec, Deenu's ask): `m_money_split` sorts the period's paid sales into ads (all-digit utm_campaign),
  organic (`m_organic_sql`) and no tag; the Profit hero keeps "After fees, refunds, ads and WhatsApp" and adds a bold line (`note2` in `ui_kpis`) that splits it,
  "L1 ₹X · L2 ₹Y · shared costs −₹Z" (`m_profit_note`, 2 Jan 2027), then "₹X from organic · N seats" (`note3`; Overview and Profit),
  and the Profit page has a "Where the profit came from" table. No-tag sales are never counted as organic (his call),
  ads profit subtracts all ad spend. Since 2 Jan 2027 the rows hold L1 and L2, and WhatsApp and running costs stay in the total only, so the three rows minus those = profit.
  Return on ad spend and spend per seat use **ad sales only** (`ads_gross` / `ads_seats` in `m_money_days`), everywhere,
  like the Ads page (Deenu, 6 Dec): all revenue ÷ ad spend flattered the ads. It runs a little low (some ad buyers lose the tag). Refunds sit on the day of the sale. Without Meta
  (not connected or no answer) profit is shown as "before ads". Not counted: the 1:1 calls and the 1:1 setup. Payment Page recordings are counted since 13 Dec 2026, as money but not as seats. "All time" starts at the first sale or `M_ADS_SINCE`.
- **L1, L2 and running costs** (2 Jan 2027, Deenu's ask): Revenue and Profit on the Overview and Profit pages are **L1**
  (the masterclass: seats, add-ons, recordings bought later) plus **L2** (The Edit Desk Lab), minus running costs such as
  Zoom. "Where the money came from" (bars on the Overview, a table on Profit) splits them: what each offer brought in, and
  what it left after its own fees, refunds, ads and costs; WhatsApp and costs marked Both come off the total only, so
  L1 left + L2 left − shared = profit (`m_money_offers` in `api/admin/lib/money.php`). All ad spend sits with L1, because
  every Meta campaign sells the masterclass: change that if an ad for the Lab ever runs.
  - **Where an L2 sale came from** (2 Jan 2027, Deenu's ask: L1 and L2 everywhere): the Lab's Razorpay pages carry no tags, so
    `m_lab_sales` in `lib/money.php` finds the buyer in `contacts` by email or number and credits the L2 payment to what first
    brought them to the masterclass: their first paid booking with a source, else their first paid one, else a form they
    filled; only bookings made by the day of their first L2 payment. Nobody found = "Not known" on the L2 page and No tag elsewhere.
    **Ad return** is shown twice, "L1 1.4× · with L2 1.6×" (`m_return_note`, `m_times`): L1 is masterclass sales from ads ÷ spend,
    with L2 adds what people an ad brought paid for L2, after refunds (`l2_ads_gross`), never organic or unknown buyers. It is on the Overview
    (Ad spend card, money card), Profit (money card, Day by day, CSV) and Ads. L2 revenue has its own column on Ads and Reels
    (`m_by_tag`, `m_lab_tagged`) and in "Where the profit came from"; the Funnel's last step is people who paid for L2; People and
    the Sales search show what a person paid for L2. Seats, visits to sale, cost per seat, Sessions, Recordings, Coupons and the
    Sales page's totals stay L1 only.
  - **L2 payments** (`api/razorpay/lab_sales.php`, table `offer_sales`, page `?view=lab`): the Lab sells on Razorpay Payment
    Pages that ask the same questions as the 1:1 setup page (email, phone, full_name) and carry no product note, so the
    **price** tells them apart: `TG_LAB_PRICES` (₹19,999, ₹18,499, and ₹10,000 for one of two parts) counts, `TG_SETUP_PRICE`
    (₹19,788) is left out, any other price waits on the L2 page (and in System health) for a yes or no, and so does a Lab price whose page
    questions are missing or renamed. A price whose order Razorpay won't show is retried for a day (30 days
    until the first run is through), then saved at what was paid. **A new Lab price
    needs a line in `TG_LAB_PRICES`; if the 1:1 setup price changes, change `TG_SETUP_PRICE`.** With no-cost EMI the
    buyer pays less than the price, so the order's amount decides and what was paid is counted. Brought in by the webhook,
    the worker (every 15 minutes) and the nightly check, which also refreshes fees and refunds; the first run goes back to
    19 Dec 2026 (audit `lab_first_run`). Money paid to Deenu directly is added by hand on the L2 page. L2 buyers never
    enter `bookings` or `contacts`, and nothing is sent to them.
  - **Running costs** (table `costs`, the card on the Profit page): monthly or once, for L1, L2 or both; add, stop, delete.
    Zoom (₹12,000 a month, both, from 8 Nov 2026) is put in once when the tables are made. A monthly cost is spread over the
    days of its month (`m_cost_on`), so a full month is exactly its amount. Nothing before 8 Nov 2026 can be added. Stop still counts that day, so after a
    price change the new cost starts tomorrow; adding the same cost from the same day again resumes a stopped one, and the
    same name for the same offer can't run twice on one day.
  - Both tables are made on first use (`tg_lab_db`), so `TG_DB_VERSION` did not change.
- **Where a sale came from: follow-ups credit the first source** (Deenu, 11 Dec 2026, after ad buyers brought back by the
  WhatsApp coupon showed as organic). A follow-up link brings back someone who already came, so it is never the source:
  `m_followup_sql` / `m_is_followup` = medium `funnel`, `broadcast`, `whatsapp` or `email`, or source `whatsapp…`, `wa`, `wa_…`
  or `email`, any case. **Tag every hand-typed WhatsApp or email link to our site this way** (a broadcast button, say
  `utm_source=whatsapp&utm_medium=broadcast&utm_campaign=<name>`), or its sales count as organic. Never give one of your
  own links an all-digit campaign (that is how a Meta ad is spotted, `m_ad_sql`; a follow-up never counts as an ad). A
  WhatsApp Channel or Status post that reaches new people is a first touch: tag it with a source that doesn't start with
  `wa`/`whatsapp` (say `wachannel`). A paid booking whose own
  link is an ad or one of Deenu's tagged links keeps it; one paid through a follow-up or with no tag is credited to the same
  person's (contact, so email) **earliest** checkout for the product in the 30 days before (`M_CREDIT_DAYS`) that came
  from an ad or a tagged link; with none it keeps its own (a follow-up then sits with "No tag", never organic or ads).
  So an untagged sale can now count as organic or ads when that person's earlier checkout was tagged. It is all in
  `m_credited_bookings()` (a derived table: `utm_*` credited, `via_*` the booking's own), used by the Overview and Profit
  money (`m_money_days`, `m_money_split`), `m_daily_revenue`, `m_by_tag` (Ads and Reels), the Ads page's "from ads" and the
  Sales list ("Meta ad …730111 · paid via WhatsApp: L1"; its CSV adds `came_from` and `utm_medium` at the end). People,
  Funnel and the 9 AM summary still show each checkout's own link. Visits are never credited, so the Reels page shows
  no WhatsApp rows. Tests: `first_source.py` (26) and the reviewer's `qa_first_source.py` (23), in the test kit's `dashboard/` folder (memory).
- **Find a buyer, Sales filters and a person's story** (12 Dec 2026, Deenu's ask; read only, nothing sent or changed):
  - **Search** on Sales looks through every sale ever, whatever period is picked, and a "Who is …?" card lists everyone
    matching (up to 20, buyers first) as **Buyer** (amount, last paid), **Not a buyer** (filled the form N×, never paid) or
    "No one found" (a fully refunded buyer says **Refunded**). Matching is `m_find_sql` in `lib/metrics.php`: part of a name or
    email, or a phone number however typed (+91, 0091, spaces, dashes, a leading 0, or a part with the country code; numbers are
    stored as 10 digits), plus payment ID and coupon code on Sales (the who-card too). The Settings coupon's code (config
    `coupon.code`) finds its sales, which have `coupon = 1` and no `coupon_id`. People's search uses `m_find_sql` too.
  - **Filters** under the chips (a plain GET form, `#payments`): amount from/to in rupees (swapped if reversed), coupon code
    (any case, the Settings coupon's too), came from (Meta ad / your reels and links / no tag, on the credited source as
    everywhere else), session (the 60 newest in the list; an older one by link still works), refunds.
    They change only the Payments list and its CSV, never the KPIs or chart. The CSV adds `coupon_code` as its last column.
  - **Their story** on a person's page: every form (each checkout try is a booking), each checkout coupon message (outbox
    `nudge` rows, with the code from the coupon whose note names that try), each payment (coupon code and discount, add-on,
    refund), the join link and the recording, oldest first. A payment says how long after the first form since their last
    payment it came, how long after the coupon was sent (when they paid with that coupon), and the number of tries.
    A lasting coupon's note moves to their newest try when resent, so an older message with no code of its own takes the
    person's only code. Bookings the webhook or reconcile made (`source`) read "Booking recorded from the payment", with no
    form gap. The Settings coupon reads "the Settings coupon (CODE)"; a deleted one "a coupon since deleted".
  - Tests: `buyer_search.py` (68) and the reviewer's `qa_buyer.py` (20) and `qa_buyer_round2.py` (14) in the test kit's `dashboard/` folder.
- CSV downloads (logged) and WhatsApp chat links.

**Adding a page:** one line in `api/admin/lib/sections.php` (menu label, icon, group, period picker)
and one file `api/admin/views/<key>.php` that returns a closure giving `body` (and optionally
`title`, `intro`, `actions`, `back`). Build pages only from `lib/ui.php` parts (KPIs, cards, tables,
pills, column chart, bars, facts, chips, checks, mail preview, `ui_post` forms, `ui_form` for a form with
several buttons, `ui_tick` row boxes, `ui_pager`), so every page looks the same. Every change goes through `lib/actions.php` (POST, page token, audit, message, back).

- **Layout rule:** one row of four KPIs, then cards on a six-column grid sized `third`, `half`,
  `two-thirds` or `full`. Styles live only in `api/admin/admin.css` (bump `ADMIN_CSS_VERSION` in
  `index.php` when it changes; 33 now). One small script only, `api/admin/admin.js` (2 Dec 2026, Deenu's call): it keeps
  the sidebar menu scrolled where it was between pages (sessionStorage), keeps the current page in view, and closes the
  month menu on Escape or a click elsewhere.
  The CSP allows `script-src 'self'` for it, nothing else. Everything else stays pure CSS: the chart
  tooltips, the phone menu (a `#nav-open` checkbox) and the toasts. Bump `ADMIN_JS_VERSION` when it changes.
- **Period picker** (pages with `range` in `sections.php`): Today, 7, 30, 90 days, All time, or any dates
  (3 Dec 2026, Deenu's ask). The From / To box is a plain GET form; `index.php` turns `from`/`to` into one
  `range=2026-11-20..2026-11-27` (both days counted, reversed dates swapped, days after today cut to today, bad
  dates refused with a message), so menu links and buttons carry picked dates like a preset. `admin_range`
  (`lib/helpers.php`) gives `from` and, for picked dates, `to` (midnight after the last day); `in_range` applies
  both ends, so every query that uses it follows. Charts show exactly the picked days (up to 180), trend chips
  compare with the same number of days before, and Meta ad spend is asked for the same days.
- **Months** (2 Jan 2027, Deenu's ask: "what we made in January, in December, in November"): the same picker has a
  "By month" menu (a plain `<details>`), with arrows once a month is picked. A month is `range=2026-12`; `admin_range`
  gives it `month`, and this month counts up to today ("January 2027 so far"). Months start at `ADMIN_FIRST_MONTH`
  (`2026-11`, the first sale); a new month appears by itself on the 1st. Trend chips compare a month with the month before
  it (`admin_range_before`), this month only with the same first days of it. "Month by month" tables (`m_months` in
  `lib/money.php`) list every month whatever period is picked: revenue on Overview (no Meta call), and costs, profit and
  ad return on Profit, where the months add up to All time. Revenue is the first column so a phone shows it. L1 and L2 sit on the day they were paid.
- **Design (redesign, 2 Dec 2026):** a light canvas, the sidebar as a floating white card (grouped, icon + label,
  the current page a filled pill), big white cards with a 24px radius and very soft shadows, large numbers, pill
  buttons, chips and period picker, soft status pills with a dot, rounded chart bars with today's bar hatched.
  Overview opens with a greeting ("Good evening, Deenu" + the date; the page's `heading` key) and its first KPI is
  the filled hero card; Revenue and Seats get trend chips against the previous period (`m_sales_before`, `trend`
  in `ui_kpis`); "things need you" shows the three most urgent and links to System health for the rest.
  Cards keep their own height (`align-items: start`). Chart bars are at least 3:1 against white in every set.
  Motion is CSS only and quick (about 0.25 s): the KPIs and first two cards rise in, bars grow, buttons glow on
  hover (cards don't lift), the toast slides in. Off under `prefers-reduced-motion`, on the inbox's 30-second
  auto-refresh (`auto=1` adds `is-auto`) and on the page after a change (`is-after`, when a toast shows).
  Keep KPI markup exactly `kpi` / `kpi-label` / `kpi-value` / `kpi-note` in that order: the test kit reads it.
  Widths: above 1180px the full sidebar; 861–1180px an icon rail (labels kept for screen readers, titles on hover)
  with four KPIs across; 860px and below a top bar with a Menu button. A page can add a body class with its `class`
  key (the conversation view uses `is-thread`, which hides its KPIs on a phone; the window state is a pill in the
  header). Tables show a soft edge shadow when they scroll sideways. Content is at most 1600px wide, centred.
- **No "ads" in class names:** ad blockers hide elements whose class says ads (the Ads page went blank behind one
  when the body was classed `view-ads`, 2 Dec 2026). The body class is `page-<key>`, with the Ads page as `page-campaigns`.
- **Colours:** the lime set, chosen by Deenu on 2 Dec 2026: `#B5EB6E` highlights with dark text, dark-green buttons
  and nav pill with lime text. One token block at the top of `admin.css`; every rule uses tokens only, and all text
  pairs pass WCAG AA (never white on lime). The forest and teal trial sets and their switcher were removed.
- **Health checks** (Overview, System health, the menu badge) are all in `admin_checks` in
  `lib/checks.php`. Add a new check there and it appears everywhere.
- **Data it reads:** the contact store; the webhook's sent markers (confirmation and Meta status per
  payment); `razorpay-worker.last` (the 5-minute task's heartbeat); the coupon counter; the private
  error log; Razorpay payouts (whole account, cached 15 minutes); Meta ad spend (cached 30 minutes,
  only when `meta.ad_account_id` and a read-only `meta.ads_token` are in the private config).
- **Funnel counts:** `js/masterclass.js` sends `view` (once per browser visit) and `popup` to
  `api/razorpay/track.php`, live domain only. Only day totals are kept (`events` table).
- **Fees and refunds:** the webhook saves Razorpay's fee; the nightly reconcile fills any missing fee
  and refreshes refunds (`fee_paise`, `tax_paise`, `refunded_paise` on `bookings`).
- Schema version 16 (5 added `coupons` and `bookings.coupon_id`; 6 added WhatsApp message ids, delivered/read times and `wa_inbound`;
  7 added the inbox: `wa_contacts`, `wa_messages`, `wa_tags`, `wa_quick_replies`; 8 added `wa_templates`; 9 added
  `wa_broadcasts`, `outbox.params`/`source`/`source_id` and `wa_contacts.marketing_off_at`; 10 added `wa_rules` with the two
  ready-made rules; 11 added the cleanup indexes `wa_messages (body_gone, created_at)` and `outbox params(1)`; 12 added
  `visit_sources`; 13 added `wa_messages.extra`, the media, location or buttons a message carried; 14 added the video funnel:
  `wa_templates.header_type`/`header_url` and `wa_rules.funnel`, and seeds the 12 funnel rules once; 15 added
  `admin_auth.user` (one two-step row per person) and widened `audit.actor` to 64; 16 added `bookings.for_booking_id`, `typed_class`, `pay_email` and `look` for recordings bought later). `api/admin/lib` and `api/admin/views` return 404 from the web (`.htaccess`).

## 1:1 calls (`/one-to-one-call/`, 15 Dec 2026)

Deenu's two SuperProfile sessions, moved to our own site: **Personalised 1:1 consultation** and **Grow on Instagram**. Both are
45 minutes on Google Meet, 10 PM and 11 PM IST every day, today to 30 days ahead, bookable until 60 minutes before. Both cost
a fixed ₹2,999 (Deenu, 15 Dec 2026; on SuperProfile it was pay what you like from ₹1,050). Separate from the ₹19,788 1:1 setup (`/masterclass/one-on-one/`). Deep link: `/one-to-one-call/?s=instagram`.
The page was `/book/` on its first evening; `.htaccess` sends those links on. Its files are still `css/book.css` and `js/book.js`.

- **All rules are constants at the top of `api/razorpay/calls.php`** (names, times, `TG_CALL_PRICE`, hold). `call-order.php` charges it
  and never reads an amount from the browser. A price change also needs the ₹2,999 typed in `one-to-one-call/index.html`, `js/book.js` and `pricing.html`.
- **One calendar for both calls.** `calls.slot_key` is UNIQUE, so the database refuses a second buyer. `call-order.php` holds the
  time for 15 minutes; Razorpay's window closes after 12 (`timeout`). A late payment for a time that is booked, closed or
  past by then is saved with `clash = 1`: the buyer is asked for a new time, Deenu gets an "ACTION:" email, and Move on the dashboard
  settles it. The same person paying twice for one time is `clash = 2` and shows as "Paid twice": refund it in Razorpay, then press Cancel.
- **A payment is never lost:** if both the webhook and the buyer's browser fail, the worker asks Razorpay about each unpaid try once its hold
  is over (`tg_calls_recheck`), and the nightly reconcile checks every paid `call:` order again (`tg_call_recover`).
- **Orders** carry the note `product = call:<kind>`, so no masterclass code counts them. `webhook.php` handles them before its product
  check; `call-verify.php` marks them paid too, for the thank-you page. If the database is down the webhook answers 500 and Razorpay retries.
- **Emails** (confirmation, new time, cancelled, reminder an hour before, each with a calendar file where it fits): the webhook sends
  first, the 5-minute worker (`tg_calls_run`) sends what did not go, up to 40 tries. Deenu's own note is tracked apart (`noted_at`). No WhatsApp messages: that needs templates Meta has approved.
- **Closed until a Google Meet link is saved** on the dashboard's 1:1 calls page (`calls.meet_url`, one link for every call).
  `calls.paused` stops new bookings. Days and times are closed in `call_blocks`. Cancelling never refunds: Deenu does that in Razorpay.
- The tables `calls` and `call_blocks` make themselves on first use (no schema version change). Call money is **not** in Overview,
  Sales or Profit. Unpaid tries are deleted after `keep_unpaid_days` (90). Somebody who paid for L2 is never deleted: their form says what first brought them.
- Tests: `calls/calls.py` in the test kit (`--serve` leaves a local preview on port 8080).

## AI Editor Live page (`/ai-editor-live/`)
- A long-form page for the same masterclass: warm paper, Fraunces headlines, orange 3D buttons. Layout modelled on a webinar page Deenu liked; all copy, drawings and proof are our own. `noindex`.
- Files: `ai-editor-live/index.html`, `css/ai-editor-live.css` (all scoped to `body.el`), `js/ai-editor-live.js` (booking bar, "see more", reveal).
- Shares the checkout pop-up, dates and prices (`js/masterclass.js`), the VSL player (`js/video-player.js`) and looping clips (`js/ai-video-editing.js`). If the pop-up markup changes on `/masterclass/`, copy it here too.
- Don't give a section `id="proof"`: `js/masterclass.js` hides it on pages without the proof wall.
- Copy promises what the session teaches and shows, not that people build along. No fake scarcity, refunds or made-up item values.

## AI Video Editing Webinar page (`/ai-video-editing-webinar/`, 19 Dec 2026)
- A webinar-style page for the same Sunday masterclass, laid out like a challenge page Deenu liked (blue, Figtree, photo in an arch,
  floating cards, countdown tiles, ticket-style offer). All copy, numbers and proof are ours. `noindex`.
- Files: `ai-video-editing-webinar/index.html`, `css/webinar-lp.css` (all scoped to `body.wl`), `js/webinar-lp.js` (countdown copies,
  hero and part demos, count-ups, reveal, sticky bar).
- Shares the checkout pop-up, dates and prices (`js/masterclass.js`). If the pop-up markup changes on `/masterclass/`, copy it here too.
  `masterclass.js` drives the hero tiles (`[data-countdown]`); every `[data-copy]` clock follows them.
- The booking bar stays on screen all the time, even next to other buy buttons (Deenu, 19 Dec 2026), with his cut-out
  pointing photo popping out of it. A tap anywhere on the bar, the photo included, opens the checkout (20 Dec 2026). The hero photo is a transparent cut-out standing in front of the arch (`assets/images/webinar/`).
- Left out on purpose: seat counts, "only X left", fake "just reserved" toasts, an entry pop-up, struck-through prices and made-up
  bonus values. The add-on is the real ₹499 recording + Vault, shown as optional.
- The registration pop-up uses real paid seats from `api/razorpay/recent-buyers.php`. It excludes refunds, payments below ₹500,
  other products and opt-outs (email addresses in the private config's `recent_buyers.exclude`). It draws from the last 7 days,
  expanding to 30 days if fewer than 4 distinct first names qualify. Fewer than 3 means no pop-up.
- The private cache holds up to 8 names for 2 minutes. Each visit gets up to 4 distinct names, shuffled within each group.
  Only bookings whose `session_at` matches `rp_next_session` say “registered for Sunday’s masterclass”. These appear first.
  Other bookings say “registered for the masterclass”. The cache resets at the Sunday sales cutoff. No purchase times are returned.
  The notice is masked in Clarity. Each pop-up lasts 5 seconds, starting at 3, 15, 30 and 55 seconds after page initialization.
  Slots during checkout or in a hidden tab are skipped. Run `php scripts/masterclass/recent_buyers_test.php` to test with local SQLite data.
- Never name a class with `.mc` (masterclass.css owns it) or give a section `id="proof"`.

## Masterclass VSL pages (7 Dec 2026)

- `/masterclass-with-vsl/` has the VSL right under the headline; `/masterclass-with-vsl-2/` keeps the main hero and shows the VSL
  straight after it. Both are `noindex` and generated: edit `masterclass/index.html`, then run
  `python3 scripts/masterclass/make-vsl.py`. Never hand-edit them. `/masterclass/` itself has no VSL and stays
  as it is until Deenu picks a version (decided 7 Dec 2026).
- The player's markup lives in `ai-video-editing-masterclass/index.html` (the script copies it), its behaviour in
  `js/video-player.js`, its look in `css/video-player.css`, and each page's colours in `--vp-accent` / `--vp-fill`.
  `/ai-editor-live/` has its own copy of the markup. The gold page still uses the older `[data-film]` player in `js/ai-video-editing.js`.
- From 1000px wide, the blue page, `/masterclass-with-vsl/` and `/ai-editor-live/` share one hero layout: headline, video left, price card right. One button only: the card's extra parts are hidden on phones and tablets.
- `js/sticky-button.js` hides the sticky booking button while a page button is on screen (blue page and `/masterclass-with-vsl/` only; `/ai-editor-live/` does it in its own script).
- Dragging the bar shows preview frames, one per second: `vsl-sheet-v1-0.webp` (all, tiny) and `-1` to `-4` (sharper), in the same
  Bunny folder. A new cut needs new sheets and a new `data-len`.
- Files on Bunny under `masterclass/`: `vsl-1080-v1.mp4` (H.264 CRF 21, original audio), `vsl-720-v1.mp4` (CRF 23, screens up to
  820px wide) and `vsl-poster-v1.webp`. A new cut needs new names (`-v2`).
- Muted preview plays only on screen; "Click for sound" restarts it (unless they have dragged to a spot) and plays once. Booking clicks pause it.

## Heatmaps (Microsoft Clarity, 11 Dec 2026)

Deenu asked for heatmaps of the whole landing page. Clarity (free, no traffic cap) draws click, scroll and attention
heatmaps of the full page for phone, tablet and laptop separately, and keeps recordings of visits. All viewing happens in
Clarity's own site (clarity.microsoft.com), not on our dashboard.

- `js/clarity.js` loads it, on the seven sales pages only: `/masterclass/`, `/masterclass-with-vsl/`, `/masterclass-with-vsl-2/`,
  the blue and gold `/ai-video-editing-masterclass*/` pages, `/ai-editor-live/` and `/ai-video-editing-webinar/`. It sits after `meta-pixel.js` and before
  `masterclass.js`. The VSL pages get it from `masterclass/index.html` through `make-vsl.py`; the gold page has it by hand
  (as the blue page has it, so a `make-themes.py` run keeps it). A new sales page needs the same script line.
- **The project ID** is `PROJECT_ID` at the top of the file: `zrg45o2wpd`, Clarity project "The Gurukul of AI" (made 11 Dec 2026
  under Deenu's Google sign-in, masking Balanced). It is public (it is in every page's source), like the Pixel ID.
  Empty means nothing is loaded or sent. Only `thegurukulofai.com` and `www.` report (no other subdomain); local
  previews never load Clarity.
- **Privacy:** the booking pop-up (`dialog.mc-pay`: name, email, WhatsApp number, coupon) carries `data-clarity-mask`, so
  what a buyer types is never recorded. Razorpay's window is another site and is never recorded. The thank-you page never
  loads Clarity, because it shows the private community link. **A visit whose address has `?coupon` is not recorded**:
  personal codes are a first name plus 200 (PRIYA200) and Clarity records the full address (QA, 11 Dec 2026). Never strip
  the parameter instead: `masterclass.js` reads it later. In Clarity's settings keep masking on "Balanced" or "Strict".
  The privacy policy's cookies section names Clarity, its cookies and the masked booking form; keep it in step.
- Visitors from the EEA, UK and Switzerland need a consent signal for Clarity's cookies; without one their visits split
  into pieces. Accepted for a mostly Indian audience.
- **Tags on every visit** (filters in Clarity): `page` (the folder name), `source` (`followup`, `meta_ad`, `organic`,
  `other_tag`, `no_tag`, the same rules and order as the dashboard's `m_followup_sql` / `m_ad_sql` / `m_organic_sql`; change
  both together; sorted on the whole value, as the dashboard does), `utm_campaign` and `utm_content` (cut to 50 characters). So a heatmap can show ad visitors only, or one reel.
- **Events:** `popup_open` (first pop-up open in a visit, which also asks Clarity to keep that recording) and
  `payment_window` (Razorpay opens), sent from `js/masterclass.js` through `window.mcClarity`, always behind
  `if (window.mcClarity)` so a blocked file never breaks checkout.
- Tests in the test kit's `heatmaps/` folder: `clarity_check.js` (`node clarity_check.js <repo>`, 109 checks: live,
  subdomain and look-alike hosts, coupon links, empty ID, every source rule, masking, tags, event shapes, which pages load
  it, the thank-you page) and the QA reviewer's `qa_clarity.js` (`node qa_clarity.js <repo> [metrics.php]`, 57 checks,
  compares the source rule with the dashboard's PHP).

## Masterclass WhatsApp (`api/razorpay/whatsapp.php`, `api/whatsapp/webhook.php`)

Sent directly through Meta's WhatsApp Cloud API (no AiSensy or other middleman), from
**+91 78278 76564**, which is **API only**: it has no WhatsApp app on any phone. Decided by
Deenu on 21 Nov 2026 (cheaper, data stays in our MySQL, one schedule for email and WhatsApp).
Deenu's setup steps are in `docs/whatsapp-setup.md`.

**Setup status (22 Nov 2026):** steps 1–5 are done. The Meta business portfolio is **Neuraltech AI**
(verified), not Black Sheep Media. The app is **Gurukul Website** (use case "Connect with customers through
WhatsApp"), still in Development mode with no webhook yet. The number shows **Registered**: Deenu did it in
Meta's guided Production setup, so the dashboard's Register form should stay hidden. Meta's newer screens call
the WABA ID the **Messaging Account ID**. The system user `website-whatsapp` has a never-expiring token with only
`whatsapp_business_messaging` and `whatsapp_business_management`. The private config has the `whatsapp` block
with `enabled => false` and `test_numbers` set. Still to do after "push it": the webhook, switching on
**Subscribe webhooks** in the app's Production setup, publishing the app, Submit to Meta, a real test, then
emptying `test_numbers`.

- **What goes out:** the seat confirmation (within 5 minutes of paying) and the same four reminders
  as the emails, as well as the emails, never instead of them. All five are "utility" templates.
  v1 has no failed-payment notice and no unpaid nudge (Deenu's call); add them only if he asks.
- **All the wording** is in `tg_wa_templates()` at the top of `whatsapp.php`. Approved wording can't be
  edited: change it under a **new template name**, then press Submit to Meta on the dashboard.
  Keep them free of anything promotional, or Meta moves them to the dearer marketing category.
  Meta did exactly that to `mc_class_live` (23 Nov 2026), so "We're live" is now `mc_class_started`.
  Template buttons can't link to WhatsApp (`chat.whatsapp.com` was refused as "Invalid parameter"), so the
  seat confirmation's community button goes to `/join/community/?t=<token>`, which forwards to the invite link.
- **Recording ready (`mc_recording_ready`, utility):** "Hi {{1}}, the recording of your {{2}} from {{3}} is ready.
  Tap the button below to watch it." with a "Watch the recording" button to `/recording/?t={{1}}`. Sent only from
  a class page's Send recording button (see the dashboard section). Submit it to Meta once from Messages > WhatsApp.
- **One confirmation, with the video (12 Dec 2026, Deenu: "just one message").** The seat confirmation now has Deenu's
  welcome video on top: built-in `confirm_video`, template `mc_seat_confirmed_video` (utility), the same words and community
  button as `mc_seat_confirmed` plus the laptop and Claude Pro line. The video is `TG_CONFIRM_VIDEO` in `whatsapp.php` (the clip
  B1 used, `whatsapp/mc-seat-confirm-5cfcce1f.mp4`), or `whatsapp.confirm_video` in the private config; a re-recorded clip needs a
  new file name. The outbox row stays template `confirm`; the worker sends it as `confirm_video` once Meta has approved it
  **as utility** (`tg_confirm_template`, from `tg_wa_known_states`, which now keeps the category too), else as the plain one. If
  Meta refuses the video one at send time, or its last try still gets a busy answer, the plain one goes in the same run; if Meta
  takes it and reports it failed later (say 131053, the video could not be fetched), the webhook queues the plain one once
  (`tg_wa_confirm_fallback`, dedupe `wa:confirm:b<id>:plain`, params `{"plain":1}`, never once the class has started, and it ends at the start). A rejected or paused video version is a
  warning in health, not an outage. The B1 welcome rule was switched off the same day, so buyers get one message. Press Submit
  to Meta once (WhatsApp tab) for the new template. Tests: `video_confirm.py` (44) in the test kit; a QA agent agreed.
- **Join button only in the last two WhatsApp messages** (15-minute and "We're live"), Deenu's call on 23 Nov 2026.
  The confirmation, day-before (`mc_reminder_day_before`) and 3-hour (`mc_reminder_3_hours`) messages say the
  joining link comes at 2:45 PM instead. The emails still carry the join link as before.
- **Video checkout coupon (L1, `nudge_video`, `mc_fv_l1_coupon`, marketing, 1 Dec 2026):** the coupon with Deenu's video
  on top; the button "Finish my booking" carries the funnel's tags
  before `coupon={{1}}` (the page reads `coupon` anywhere in the link). The worker sends it instead of `mc_checkout_coupon`
  only when Settings has its video (`whatsapp.coupon_video`, a Bunny link) and Meta approved it, as last read from Meta or
  heard by the webhook (`tg_wa_known_states`, private `whatsapp-template-states.json`); otherwise, or if Meta refuses it, the
  plain one goes in the same run, with its own 2-hour coupon. The outbox row stays template `nudge`. Submit to Meta skips it until its video is set;
  the health checks and the WhatsApp tab's count leave it out until then.
- **Checkout coupon (template `nudge`, `mc_checkout_coupon`, marketing):** someone who filled the pop-up but hasn't paid
  10 minutes after their **last** try gets one WhatsApp **and one email** (`tg_nudge_email` in `emails.php`, added 2 Dec 2026)
  with the same personal coupon named after them (whichever goes first makes it, `tg_nudge_coupon_made` finds it for the other).
  The email goes even when WhatsApp is off, paused, refused by Meta (131049) or the person said STOP; the pop-up's "we may send
  you a reminder" line covers it. A message whose shared code ends within 15 minutes is cancelled, not sent. The coupon card on
  Messages > WhatsApp shows one row per person with the WhatsApp and Email results. Each person gets a coupon (PRIYA200; PRIYA200B if
  taken; FRIEND200 without English letters), ₹200 off, made at send time in coupon batch `c0c0c200`. **Two kinds (8 Dec 2026):** with
  the video message it is **lasting**: no end date, one use (`max_uses` 1), counted when a seat is paid with it (`tg_coupon_paid`),
  not when the payment window opens, and the person keeps the same code until they use it. With the older plain message,
  whose approved words say 2 hours, it works 2 hours from sending with 3 uses (a failed retry takes a use). The email follows
  whichever kind goes. One per person per session; never if they paid since (same email or
  phone), said STOP (stops the WhatsApp one only), or the try is over 3 hours old. Off until switched on in Settings (`whatsapp.checkout_coupon`).
  Constants `TG_NUDGE_*` in `whatsapp.php`; the amount and hours are also in the template wording. The WhatsApp tab
  shows sent, paid with it and ₹ recovered. Checkout times are stamped from PHP's clock (`tg_save_lead`).
- **Meta's template rules learned the hard way:** a body can't start or end on a `{{n}}` (the 3-hour one was refused for ending "…at {{4}}."), and buttons can't link to WhatsApp. Refusals show Meta's detailed reason in the Activity log.
- **Who gets them:** paid buyers with a consent version (they saw the pop-up wording), a usable number,
  no STOP, and no "no more reminders" click. While `test_numbers` in the config has numbers, only those
  get anything. A buyer who paid before WhatsApp was on gets the reminders still ahead, but no late confirmation.
- **The outbox** plans WhatsApp rows next to the email rows (`channel = 'whatsapp'`, dedupe key `wa:<template>:b<id>:<time>`).
  Email and WhatsApp fail separately: three WhatsApp failures in a row pause WhatsApp for that run only.
  Meta's busy and rate-limit errors retry; anything else (bad number, unapproved template) fails at once and alerts Deenu.
  A run stops sending after 150 seconds (`outbox.run_seconds`) and leaves the rest queued, so it never outlives the
  5-minute cron. Before each WhatsApp row it reads the Settings file again (`tg_wa_paused_now`), so a pause set
  mid-run stops the rest of that batch. Test sends (WhatsApp tab, broadcast and rule tests) are outbox rows with
  `source = 'test'`, marked told from the start: never in the 9 AM summary's counts, never in an alert email.
- **The webhook** answers Meta's GET check with `verify_token`, refuses any POST whose `X-Hub-Signature-256` doesn't
  match `app_secret`, records delivered/read/failed on the outbox row (`provider_id` = Meta's message id), handles
  STOP/START (and Hinglish "band karo"), stores every other message in the inbox, and emails Deenu a copy with a
  link to answer it in the inbox (switch: `whatsapp.forward_replies`, on by default). The automatic STOP/START answers
  go only while WhatsApp is enabled, not paused and (in test mode) to a test number; the STOP itself is always recorded.
  `wa_inbound` keeps only id, number and kind, for good, so Meta's repeats are ignored and STOP is never forgotten.
  It also emails Deenu when a template is rejected, paused, moved to marketing or drops to red quality
  (`message_template_quality_update`), and keeps the status, category and quality of templates written on the dashboard.
  The email says "does not go out" only for rejected, paused or disabled; for quality and category news, "It still sends for now".
- **Message text is kept for 30 days, then deleted** (Deenu's decision, 23 Nov 2026). `wa_messages` holds every
  message in and out with its text; the worker's `tg_wa_retention` (`api/razorpay/wa_store.php`) empties `body` after
  30 days (and `extra` with it) and keeps the row, so counts, ticks and spend estimates don't change. `body_gone` is 1 (text removed) or 2
  (there was no text), so each old row is visited once; it runs before the sends in every worker run. Nightly, reconcile clears the profile
  name of WhatsApp-only conversations quiet for 90 days. Nothing WhatsApp is deleted by age. The privacy policy says so.
  Audit and error-log lines name the number and a length, never the words of a message.
- **Media, buttons and links in the inbox** (29 Nov 2026): an incoming photo, video, voice note, document or sticker
  keeps only Meta's media id (and type, file name) in `wa_messages.extra` (`tg_wa_extra_in`); a location keeps its
  coordinates. The file stays at Meta: `?view=inbox&media=<message id>` (`admin_inbox_media`) fetches it when the chat
  is opened, with the token sent only to Meta's own hosts, and serves it sandboxed with `nosniff`; only images, mp4/3gp,
  common audio and PDF show inline, anything else downloads as bytes. A copy waits in the private `wa-media-cache`
  folder for 15 minutes (for video seeking), then the worker deletes it. Sent templates keep their buttons (text and
  link) in `extra`; older ones show the button names from the template, without links. Links in message text are
  clickable (`ui_linkify`, http/https only). The dashboard's CSP allows `media-src 'self'` for the players.
- **Inbox** (dashboard > WhatsApp > Inbox, `views/inbox.php`, `lib/inbox.php`): every conversation (`wa_contacts`,
  one row per number, linked to the newest contact with that number). Free replies only inside Meta's 24-hour window
  from their last message; after it closes, only the approved `reopen` template (`gurukul_follow_up`, utility) can
  restart it. Who may get what is decided in one place, `tg_wa_can_message` (reply / template / marketing), after the
  switches: enabled, not paused, the test list, STOP. Quick replies, tags, Mark done, manual STOP/START (START needs a
  "they asked" tick), an unread badge in the menu, and a health warning when someone waited over 12 hours. The list
  reloads every 30 seconds with `auto=1`, which does not count as activity, so the 30-minute idle sign-out still works.
  Exception (18 Dec 2026): viewers in `ADMIN_KEEP_USERS` (`api/admin/lib/keep.php`, now Rishav) skip the idle sign-out and get
  a 400-day `tg_admin_keep` cookie (token hashed in the self-made `admin_keep` table) that signs them in again on that browser
  after the PHP session is gone. Signing out, a new password, leaving the users block, becoming an owner or turning two-step on ends it.
  It holds no forms but search: Quick replies and the reply emails switch live on `?view=inbox&manage=1`, which never
  reloads, and neither does a conversation. The default list is "Wrote to you" (sorted by their newest message), so
  session-day reminders don't bury questions; "All" adds everyone we only sent booking messages to.
  Every send form carries a one-time code (`admin_once` in `index.php`), so a double click sends once. The follow-up
  template is offered only to people who wrote first (its wording follows up on their message); a dashboard START
  never counts as "messaged us first". Inbox template sends write a final outbox row (dedupe `wa:inbox:...`) so they
  show in the send log.
  The dashboard's clock is `rp_now` (the test clock in tests); the idle sign-out stays on real time.
- **Templates** (dashboard > WhatsApp > Templates, `views/wa_templates.php`, `lib/wa_templates.php`; rules and Meta calls in
  `api/razorpay/wa_custom.php`; table `wa_templates`, schema 8): Deenu writes text templates (header, message with
  `{{1}}`-style variables, footer, up to 3 buttons: links or quick replies), utility or marketing, in the config's one
  language. `tg_wat_check` lists in plain English what Meta would refuse (name format, a built-in name, a name used or
  deleted in the last 30 days, a variable at the start or end even before a full stop, two variables together, a gap in
  the numbers, a missing example, a variable in the header or footer, header newlines or emoji, button text over 25, a
  WhatsApp link in a button, a link variable not at the very end) and warns on offer words in a utility template.
  Errors block submitting; warnings don't. Each variable is filled at send time from a field (`TG_WA_FIELDS`: first
  name, full name, their paid session, the next session, the event name, a lead's ₹200 coupon (filled only by rules for unpaid leads), or text typed when sending). Submitted
  templates are never edited: "Duplicate" makes `<name>_v2`. Deleting a draft just removes it; deleting a submitted
  one deletes it at Meta too and keeps the row, because Meta blocks the name for about 30 days. Status, category and
  quality come from the webhook and from reading Meta's list (all pages) when the page opens, at most every 10 minutes,
  or at once with "Refresh from Meta". The seven built-in templates are never rows here, so nothing on the page can
  change them. Approved templates show in the inbox (once the window has closed) for anyone whose details fill them;
  a send goes straight to Meta and writes a final outbox row with template `c:<id>`, so the worker never sends it again.
  A marketing one follows the marketing rules (not 9 PM to 9 AM, not to someone who turned off our marketing), and
  Meta's 131050 answer marks the number marketing-off. When Meta does not answer at all, the flash says to try again
  in a minute and to open System health if it keeps failing (`admin_wa_next_step`).
  **Video headers** (1 Dec 2026, the video funnel): the header is text or a video (`header_type` VIDEO, `header_url`), a
  Bunny link that `tg_wa_video_problem` accepts only as https on `tgai-cdn-2.b-cdn.net`, under `/whatsapp/`, ending `.mp4`.
  Submitting fetches the video (16 MB at most) and uploads it through Meta's Resumable Upload API (`POST /{app-id}/uploads`
  with file_name, file_length and file_type in the query and the token in the header, then `POST /upload:<session>` with
  `Authorization: OAuth <token>` and `file_offset: 0`), and sends `format: VIDEO` with `example.header_handle` (`tg_wa_upload_sample`).
  The app id comes from `whatsapp.app_id` in the private config, else from Meta (`GET /app` with the token). Every send of a dashboard template goes through `tg_wat_send`,
  which puts `{type: header, parameters: [{type: video, video: {link}}]}` first, so the inbox, broadcasts, rules and tests all
  carry it. An approved video template's link can be changed on its page ("Change video", `wat_video`) without a new review,
  for a re-recorded clip under a new file name. The preview shows a placeholder, never the video; the inbox stores "[a video]".
  Image and document headers are not built.
- **Broadcasts** (dashboard > WhatsApp > Broadcasts, `views/broadcasts.php`, `lib/broadcasts.php`; audience, limit and
  rules in `api/razorpay/wa_bulk.php`; sending in `tg_outbox_bulk` in `outbox.php`; table `wa_broadcasts`, schema 9):
  one approved template of your own to a group, in four steps. **Message:** the template, and what fills each variable.
  **Who:** paid buyers (optionally one session), add-on buyers, buyers without the add-on, checkouts not paid (7, 30 or
  90 days), people who messaged you (24 hours to ever), or everyone; then tag in, tag out, and "Only people who ticked
  the offers box". Always applied (`tg_wa_audience`): a valid number once each, consent (pop-up `consent_version`) **or**
  they messaged us first (`wa_inbound`), never STOP, the test list while it has numbers, and for marketing not
  `marketing_off_at` (Meta's 131050). The preview shows the count, who was left out and why, how many ticked the offers
  box, the first ten people with their own message, the estimated cost (count × ₹0.86 marketing or ₹0.15 utility) and the
  plan against the daily limit. **Test:** required, to a number on the test list while it is set, else to
  `whatsapp.my_number`; any change to steps 1–2 needs a new one (`test_hash`). **Send:** now or at a time (up to 30 days
  ahead), with the number of people typed; a count that changed since the preview is refused with the new number.
  - **Daily limit** (`whatsapp.daily_cap`, default 250, Meta's lowest tier): the most different people sent any template
    in a rolling 24 hours, the way Meta counts its messaging limit. Everything counts (booking messages, the checkout
    coupon, inbox templates, tests, broadcasts); free replies don't. Booking messages are never held; broadcast rows
    yield to them and to a reserve for booking messages queued in the next 24 hours. Confirming spreads the rows by day
    at the limit (day one gets today's room), each row expiring 48 hours after its own time; more than 7 days is refused.
    Inbox template sends are refused once the room is gone.
  - **Quiet hours:** no marketing between 9 PM and 9 AM IST. A time inside them is refused; "Send now" at night starts at
    9 AM; a held row waits until 9 AM. Utility may go any time.
  - **Bulk rows** (`source` broadcast, automation or inbox) never carry a `booking_id`, so the booking cancels never touch
    them; the values (and a first name) are in `params`, cleared 30 days after the row is final. The worker sends them
    after the booking messages, up to `outbox.wa_bulk_per_run` (200) a run, re-checking each: test list, STOP ("Said STOP
    before it was sent", which START never revives), consent and marketing-off, the broadcast still on, the template still
    APPROVED in `wa_templates` (PAUSED waits an hour; DISABLED, REJECTED or deleted fails the rest with one alert), quiet
    hours, then the limit. Meta errors about one person (131049, 131050, 131026, 131047, 131021) fail just that row with
    a plain reason, no alert email and no "WhatsApp is down" streak; anything else counts and alerts as for bookings.
    Rows still waiting when they expire show as "Not sent" on the page and in the 9 AM summary's own line.
  - **Results:** sent, delivered, read, replied (they wrote within 72 hours), failed and not sent, the reasons grouped,
    everyone listed, "Cancel the rest" while sending, and "Resend to people who did not read" 12 hours after it
    finished (a new draft, with its own test and confirmation). A template used by a scheduled or sending broadcast
    can't be deleted. The global pause stops broadcasts too; they carry on when switched back on.
  - **Marketing audience (Deenu's call, 23 Nov 2026):** marketing broadcasts may go to everyone who agreed to WhatsApp
    booking updates or messaged us; no extra permission is required, so the dashboard shows no warning about it.
    "Only people who ticked the offers box" stays as an optional filter. The pop-up's offers box stays **unticked**
    (a pre-ticked box isn't valid consent under India's DPDP Act or Meta's opt-in rules); consent version `v2` gave it
    friendlier wording: "Yes, send me early-bird prices and new session dates on WhatsApp and email."
- **Automations** (dashboard > WhatsApp > Automations, `views/automations.php`, `lib/automations.php`; planning and
  keyword replies in `api/razorpay/wa_rules.php`; table `wa_rules`, schema 10): a rule is a trigger, a wait (0 minutes
  to 7 days), one approved template with what fills each variable (as broadcasts), and an optional filter (tag in, tag
  out, add-on yes or no, ticked the offers box). Triggers: paid, paid with the add-on, a checkout still not paid after
  X minutes (10 to 10,080, 7 days), leads X hours before the next class (`lead_before`), X hours before the class (1 to 168; the wait must land before the start), X hours after the
  class ends (the class is 3 hours), joined (opened their join link) or did not join (both at the class end), a tag
  added, and a keyword in a message.
  - **Never reaches back:** only things that happen after the rule was switched on (`enabled_at`) and within the last
    24 hours count. Editing a rule that is on switches it off and cancels its waiting messages; switching off cancels
    them too. One message per rule per person and event (dedupe `wa:r<id>:<trigger><value>:b<booking>`,
    `wa:r<id>:unpaid<minutes>:c<contact>:<session>`, `:t<wa_contact>:<tag>`, `:m<message>`). The trigger is in the key, so
    after a trigger edit (say 1 day before becomes 3 hours before) the new moment is a new message. Booking triggers count only seats paid by the trigger's moment (like the
    reminders).
  - **Planning** (worker step 2c, `tg_rules_plan`, only while WhatsApp is on and not paused): each trigger becomes a bulk
    outbox row (`source` automation, `source_id` the rule, `booking_id` NULL, the booking in `params`). Someone who may
    not get it (no consent and never messaged us, STOP, the test list, marketing off, a field that can't be filled) gets a
    row already cancelled with the reason, so the rule's page says why. Sending is `tg_outbox_bulk`, as for broadcasts
    (quiet hours, daily limit, template status, one-person errors), plus: the rule still on, "Paid in the meantime" for
    not-paid rows, "The booking is no longer paid" for seat rows. Rows expire 24 hours after their time, a before-class row
    at the start and a not-paid row at the session it was for. A rule whose template is no longer approved plans nothing
    (health warning).
  - **Keyword rules** run in the webhook after Meta has its 200: the whole message or a whole word or phrase, any case,
    up to 10 keywords of 2 to 30 characters, never a STOP or START word. Only the first matching rule acts. A text reply
    is free (their window just opened) and is written as a final outbox row with template `text`, which the daily limit
    ignores; a template is planned for the worker. Never to a STOP number, once per rule per number in 6 hours, only
    while WhatsApp is on, not paused and the number allowed.
  - **Ready-made rules** (seeded off, can't be deleted): "Recording offer after class" (2 hours after the class, people
    without the add-on, marketing) and "Feedback request" (a day after the class, people who joined). "Make its template"
    writes a suggested draft with the link button empty, so it can't be submitted until Deenu adds his own page. A rule
    can be saved with its own draft, but switched on only once the template is approved.
  - **Tests** go to the test list while it is set, else to `whatsapp.my_number`, filled with the newest matching buyer
    (or "Priya"). A template used by a rule that is on can't be deleted.
  - A rule's template does not count as answering someone in the inbox's "Waiting for you"; a keyword text reply does.
  - **Leads** (1 Dec 2026): a "checkout not paid" row is no longer cut off at the session they tried for. It follows them
    to the next session (the `next_session` field fills at planning time) and ends at most 7 days and an hour after their
    last try (`TG_RULE_LEAD_SECONDS` + `TG_RULE_LEAD_GRACE`). `lead_before` sends X hours before the next session to each
    person whose latest checkout is unpaid, made in the 7 days before that moment, and who hasn't paid since; its row ends
    when sales close (15 minutes before) and the `session` field names that session.
  - **Funnel** (`wa_rules.funnel`, a tick on the form): at send time (`tg_rule_funnel_block`, in `tg_outbox_bulk`) a funnel
    rule's message is cancelled with a plain reason if the person got another funnel rule's message, or the checkout coupon,
    in the last 20 hours. Booking messages never count. For a paid seat only messages since they paid count, so a lead's last
    message never holds back the buyer's. On session day, before the class, a funnel "checkout not paid" message gives way
    ("Session day: the session-day message goes instead") while a funnel `lead_before` rule is on.
  - **The video funnel** (plan `docs/whatsapp-video-funnel.md`; wording `docs/whatsapp-video-funnel-scripts.md`): 12 ready-made
    rules (`TG_RULE_FUNNEL`, presets `funnel_*`), seeded off by schema 14 and deletable (the two older presets still aren't):
    L2 unpaid 1,440, L3 unpaid 2,880, L4 `lead_before` 5, B1 paid +30 minutes, B2 to B6 125/101/77/53/29 hours before,
    A1 2 hours after (one each for with and without the add-on), A2 16 hours after. B1 and both A1s are not marked funnel, so
    the welcome and the thank-you never push the next morning's video out. L1 is the built-in checkout coupon. L4 carries the lead's
    lasting coupon in its words and button link: the one they have not used, or a new one made at planning. "Make its
    template" writes the step's draft (`mc_fv_l2_build` ... `mc_fv_a2_challenge`) with the words, variables and buttons from
    the scripts doc and a video header whose link is pasted in once the video is on Bunny (the card names the file to
    record, `mc-fv-<step>-v1.mp4`). Lead steps' buttons link to `/masterclass/`, A1 without the add-on to `/recording/buy/`,
    all tagged `utm_source=whatsapp&utm_medium=funnel&utm_campaign=<step>`, so the Reels & links page counts them; A2 has three
    quick replies. Automations shows them as one "Video funnel" card, L1 to A2, with sent, read and,
    for lead steps, paid within 7 days of being sent (`admin_rule_paid_sql`: any paid seat under that number, 10 digits or
    with 91). Lead rules' own pages show the same in their KPIs.
  - **`/recording/buy/`** (`recording/buy/index.php`): a 302 to the recording's Razorpay Payment Page
    (`https://pages.razorpay.com/thegurukulofai`, or `recording_buy_url` in the private config), passing on only the link's
    utm_* tags. It exists because template buttons may link only to our own site.
  - **Videos:** `scripts/bunny-upload-whatsapp.sh [--no-upload] <video-or-folder>` makes 720x1280 H.264 Main (no B-frames)
    + AAC, about 8 MB and never over 16 MB, `+faststart`, named `<slug>-<8 hex of its hash>.mp4`, and uploads to Bunny under
    `whatsapp/` (the `.env` as for the masterclass script). Copies stay in `scripts/whatsapp/video-out/` (gitignored).
- **Contacts** (dashboard > WhatsApp > Contacts, `views/wa_contacts.php`, `lib/wa_contacts.php`; no schema change):
  one row per WhatsApp number, merging the contact store (numbers as typed, normalised with `tg_wa_number`) with
  `wa_contacts`; a number in both shows once, with the newest contact's name and email. Type: Buyer (a paid seat),
  Lead, or WhatsApp only. KPIs: Reachable (consent or messaged us, no STOP: the person part of the template rule),
  Said STOP, Marketing off, Tagged. Search (name, email, number) and chips (All, Buyers, Leads, Messaged us, STOP, one
  per tag, Ticked the offers box) narrow the list; 100 rows a page (`&p=N`). Tick rows, type a tag, then "Add tag to
  ticked" or "Remove tag from ticked" (`wac_tag`, at most 100 numbers, every one a valid WhatsApp number or nothing
  changes). Adding makes the `wa_contacts` row if there is none. A tag added here (`added_by` 'list') never starts a
  "tag is added" rule: that would message a page of people with no test and no typed confirmation. The form and the
  flash say so, naming the rule; only a tag added in someone's chat (`added_by` 'admin') starts it.
  Audited with counts ("tag vip added to 12 of 12 ticked"). "Download CSV" (logged) gives the current chip and search:
  name, number, email, type, tags, consent version, STOP, marketing off, last message time. Never message text.
- **Overview** (dashboard > WhatsApp > Overview, `views/wa_overview.php`, first in the WhatsApp menu, with a period
  picker): Conversations (numbers with a message in the period), Estimated spend (billable `wa_messages` not failed ×
  ₹0.86 marketing or ₹0.15 utility; always called an estimate, Meta's invoice is the truth), Quality (Meta's rating,
  green, yellow or red) and Messaging limit (Meta's tier, plus how many different people got a business-started
  template in the last 24 hours, the count the daily limit uses). Cards: messages per day, spend by category, best and
  weakest templates (read rate then reply rate, at least 10 sends in the period, test sends left out; Meta's template
  quality beside each), the Connection card (shared with the WhatsApp tab) and the WhatsApp health checks.
  - `admin_wa_meta` asks the number for `messaging_limit_tier` and `throughput` too; if Meta refuses those fields it asks
    again without them, then for the basics. Quality is read from `quality_rating`, or `quality_score.score` on newer
    Graph versions.
  - The webhook handles `phone_number_quality_update` (`tg_wa_number_event` in `wa_store.php`): it saves the news in the
    private `whatsapp-quality.last` (the overview falls back to that limit when Meta won't say), forgets the dashboard's
    saved copy so the next page reads Meta again, and emails Deenu when the number is flagged or its limit goes down
    ("ACTION: Meta lowered your WhatsApp number's rating") or changes. Subscribe the Meta app to that webhook field.
- **Config:** the private config's `whatsapp` block (see `config.sample.php`). Sending needs `'enabled' => true`
  and every key filled in. The token and app secret never leave the server; the token goes in an
  Authorization header, never a URL or a log.
- **Dashboard:** Messages (was Emails) > WhatsApp shows the number as Meta sees it, template approval,
  a WhatsApp-style preview, Submit to Meta, Connect webhook, Register number (only when Meta says it's needed)
  and Send a test (test numbers only). Settings has a WhatsApp pause switch (`whatsapp.paused`). Health checks
  are in `admin_wa_checks` (`api/admin/lib/whatsapp.php`).
- **Portfolio:** the ads portfolio's WhatsApp buttons point at this same number, so those enquiries now
  arrive in the inbox (and by email) through the webhook.

---

## Still To Do
1. Add Google Analytics
2. Update OG image for social sharing (`assets/og-image.jpg`)
3. Replace testimonials with real student quotes
4. Review `new_design` branch → merge to `dev` when approved
