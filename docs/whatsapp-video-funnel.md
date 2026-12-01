# WhatsApp video funnel — plan

Decided 1 Dec 2026. Goal: people who check out (paid or not) see Deenu on WhatsApp in short
videos, so they feel they know him before Sunday and stay fans after it.

Sessions are every **Sunday 3–6 PM IST**. All times below are IST.

---

## The rules for every video message

- **One idea per video, 30–60 seconds.** Vertical 9:16, Deenu talking to camera, screen inserts where needed.
- **Never say a date, a price or a seat count in the video.** The videos are reused every week. Dates, prices
  and coupons go in the message text, which the system fills in.
- **"This Sunday" is fine** (sessions are always Sunday).
- **At most one funnel message a day** per person. The existing logistics reminders (day-before, 3-hour,
  15-minute, "we're live") don't count towards this.
- **Stops at once** when a lead pays, or anyone says STOP.
- **No marketing between 9 PM and 9 AM** (the system already holds these until 9 AM).
- Leads get **marketing** templates. Buyers get **utility** templates before the class (plain prep, no selling),
  so Meta keeps them in the cheap category.

---

## Leads: filled the pop-up, didn't pay — 4 messages at most

| # | When | Video | Message text does | Button |
|---|------|-------|-------------------|--------|
| L1 | 10 min after their last try | **"Hi, I'm Deenu"** (40s): who he is, what you'll make on Sunday, "I saw you started booking". | Gives the personal ₹200-off coupon, valid 2 hours (the existing checkout coupon, now with a video). | Finish my booking |
| L2 | 24 hours later | **"What you'll build in 3 hours"** (45s): raw clip → finished edit, the before/after. | Next session's date. | See the masterclass |
| L3 | 48 hours later | **"Never edited a video before? Good."** (45s): a student result, beginners welcome. | Next session's date. | Save my seat |
| L4 | Session day, 10 AM (5 hours before) | **"We start at 3 PM today"** (30s): last call, what they'll miss. | Today's time; sales close 2:45 PM. | Save my seat |

- A lead who missed one Sunday rolls on to the **next** Sunday; the sequence doesn't die at the old session.
- After **7 days** a lead leaves the automatic funnel. Only hand-sent broadcasts reach them after that.
- If L2 or L3 would land on session day, L4 goes instead (one a day).
- Cost: 4 × ₹0.86 = **₹3.44 per lead at most**.

---

## Buyers: paid — one video a day until Sunday, two after

Sent at **10 AM** each day, counted back from Sunday 3 PM, so whoever books late simply joins the series
part-way. The last ones (most useful) always arrive.

| # | When | Video | Category |
|---|------|-------|----------|
| B1 | 30 min after paying | **"Welcome to the batch"** (30s): thank you, join the community, what happens next. | utility |
| B2 | Tuesday 10 AM (125 h before) | **"Set up in 10 minutes"** (60s): the tools to install before Sunday. | utility |
| B3 | Wednesday 10 AM (101 h before) | **"One trick to try today"** (45s): a mini tutorial, a quick win. | utility |
| B4 | Thursday 10 AM (77 h before) | **"From zero to this"** (45s): a student story (same clip as L3 can be reused). | utility |
| B5 | Friday 10 AM (53 h before) | **"Sneak peek of Sunday"** (45s): the exact edit we'll build together. | utility |
| B6 | Saturday 10 AM (29 h before) | **"Tomorrow's checklist"** (30s): laptop charged, apps signed in, join 5 minutes early. | utility |
| — | Saturday 3 PM, Sunday 12 PM, 2:45 PM, 3 PM | Existing text reminders, unchanged. | utility |
| A1 | Sunday 8 PM (2 h after class) | **"Thank you"** (40s). Add-on buyers: the recording is on its way. Others: the text offers the recording. | marketing |
| A2 | Monday 10 AM (day after) | **"Your first challenge"** (40s): post your first AI edit, tag @neuraltech.ai, the best get reshared. Asks for feedback. | marketing |

- Cost: 6 × ₹0.15 + 2 × ₹0.86 ≈ **₹2.60 per buyer**.
- Optional by hand each week: a "Best edits from your batch" broadcast on Wednesday.

---

## Videos to record (one shoot, about 2 hours)

10 videos: L1, L2, L3 (= B4), L4, B1, B2, B3, B5, B6, A1, A2. Scripts, shot list and the Meta template wording
are written separately (`docs/whatsapp-video-funnel-scripts.md`).

**File rules for WhatsApp:** MP4, H.264 + AAC, under 16 MB (aim for 8 MB), 720×1280, `faststart`.
Hosted on Bunny under `whatsapp/`, and a changed video gets a **new filename** (Bunny caches 30 days).

---

## What has to be built

1. **Video headers on dashboard templates.** Today a template header can only be text. Add video
   (Meta needs a sample uploaded through its Resumable Upload API when the template is submitted; at send
   time the header carries the Bunny link).
2. **Longer lead triggers.** "Checkout not paid" now stops at 24 hours; it needs up to 7 days, and the rows
   must follow the lead to the next session instead of expiring at the old one.
3. **New trigger: a lead, X hours before the next session** (for L4).
4. **One funnel message a day** per person across rules.
5. **The funnel rules ready-made** (switched off), plus the video version of the checkout coupon.
6. **Results per step:** sent, read, and paid within 7 days after.
7. **An upload script** that turns a raw recording into a WhatsApp-safe MP4 and puts it on Bunny.

---

## Order of going live

1. Build and test locally (fake Meta). Deenu checks it, says "push it".
2. Deenu records the videos; they go to Bunny.
3. Templates submitted to Meta from the dashboard, wait for approval.
4. Test every step to Deenu's own number (test list on).
5. Switch the rules on one at a time: buyers first (B1–B6), then leads.

## Watch out for

- **Meta's daily limit** is 250 different people a day on the current tier. Funnel, reminders and broadcasts
  share it. Booking reminders always win; funnel rows wait.
- **Quality rating.** If people block or report, Meta lowers the number's rating. Watch the Overview's
  quality card for the first two weeks; drop L3 first if it turns yellow.
