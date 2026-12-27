/* ==========================================================================
   THE EDIT DESK LAB, webinar look (/the-edit-desk-lab/): page behaviour.
   Same offer and payment as /edit-desk-lab/ (js/edit-desk-lab.js): prices here are
   display only, and payment happens on the Razorpay Payment Page in EDL.payUrl.
   The motion helpers follow js/webinar-lp.js, which this page does not load.
   ========================================================================== */

const EDL = {
  price: 19999,
  // The Razorpay Payment Page for the current batch (same link as /edit-desk-lab/).
  // While empty, the price card's button says booking opens soon.
  payUrl: 'https://pages.razorpay.com/editdesklab',
  // First call of Batch 1: Saturday 2 January 2027, 3 PM IST. The clocks count down to it.
  startsAt: '2027-01-02T15:00:00+05:30',
};

(function () {
  'use strict';

  const body = document.body;
  body.classList.add('js');
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
  const wait = (ms) => new Promise((res) => setTimeout(res, ms));

  $$('[data-edl="price"]').forEach((el) => { el.textContent = Number(EDL.price).toLocaleString('en-IN'); });
  $$('[data-edl="year"]').forEach((el) => { el.textContent = String(new Date().getFullYear()); });

  /* ---------- Buy buttons ---------- */
  // Only the price card's button pays. Every other button scrolls to #pricing first,
  // so nobody pays without seeing the price and "All sales are final".
  const payNow = $('.js-pay-now');
  if (payNow) {
    if (EDL.payUrl) {
      payNow.href = EDL.payUrl;
      $$('.edl-when-open').forEach((el) => { el.hidden = false; });
    } else {
      const soon = $('.edw-soon');
      payNow.addEventListener('click', (e) => {
        e.preventDefault();
        // Filled on click so screen readers announce it (the box is a live region)
        if (soon) soon.textContent = 'Booking opens soon. The payment link for the first batch is being set up.';
      });
    }
  }

  // The booking bar is always on screen, as on the webinar page. A tap anywhere on it,
  // the photo included, follows the bar's own link to the price card.
  const bar = $('.sticky');
  const barCta = bar && $('.cta', bar);
  if (bar && barCta) {
    // Once the price is in full view, scrolling to it again would look like a dead
    // button, so the bar pays instead. Anywhere else it scrolls to the price first.
    const toPrice = barCta.getAttribute('href');
    const inView = (el) => {
      const r = el && el.getBoundingClientRect();
      return !!r && r.top >= 0 && r.bottom <= bar.getBoundingClientRect().top;
    };
    barCta.addEventListener('click', () => {
      const atPrice = inView($('#price-card .tkt [data-edl="price"]')) || inView(payNow);
      barCta.href = EDL.payUrl && atPrice ? EDL.payUrl : toPrice;
      // Back to the price link right after the tap, so it never stays on Razorpay.
      setTimeout(() => { barCta.href = toPrice; }, 0);
    });
    bar.addEventListener('click', (e) => {
      if (!e.target.closest('.cta')) barCta.click();
    });
  }

  /* ---------- Countdown to Batch 1 ---------- */
  const start = new Date(EDL.startsAt).getTime();
  const pad = (n) => String(n).padStart(2, '0');
  const clockEls = $$('[data-cd]');
  // The price card's clock rolls its digits, like the webinar page's.
  const roll = (el, value) => {
    const old = el.dataset.value;
    if (old === value) return;
    el.dataset.value = value;
    if (old === undefined || reduce || !el.closest('.cdb, .tiles')) { el.textContent = value; return; }
    el.innerHTML = '<i class="cd-out">' + old + '</i><i class="cd-in">' + value + '</i>';
  };
  let timer = 0;
  const tick = () => {
    const left = start - Date.now();
    if (!(left > 0)) {
      // Batch 1 has started: hide the clocks and keep the fixed dates.
      body.classList.add('edw-started');
      const label = $('.js-tb-label');
      if (label) label.textContent = 'Batch 1 started on Saturday, 2 January 2027';
      clearInterval(timer);
      return;
    }
    const s = Math.floor(left / 1000);
    const v = { d: pad(Math.floor(s / 86400)), h: pad(Math.floor((s % 86400) / 3600)), m: pad(Math.floor((s % 3600) / 60)), s: pad(s % 60) };
    // Short form for the booking bar: "12d 04:11:09", or "04:11:09" on the day.
    const text = Number(v.d) > 0 ? v.d + 'd ' + v.h + ':' + v.m + ':' + v.s : v.h + ':' + v.m + ':' + v.s;
    clockEls.forEach((el) => {
      const k = el.dataset.cd;
      if (k === 'text') { if (el.textContent !== text) el.textContent = text; } else roll(el, v[k]);
    });
  };
  tick();
  timer = setInterval(tick, 1000);

  /* ---------- Rising dots in the hero ---------- */
  const dots = $('.bgfx .dots');
  if (dots && !reduce) {
    for (let i = 0; i < 18; i++) {
      const d = document.createElement('i');
      d.style.left = (Math.random() * 100).toFixed(1) + '%';
      d.style.setProperty('--sz', (3 + Math.random() * 5).toFixed(1) + 'px');
      d.style.setProperty('--d', (9 + Math.random() * 10).toFixed(1) + 's');
      d.style.setProperty('--dl', (-Math.random() * 18).toFixed(1) + 's');
      dots.appendChild(d);
    }
  }

  /* ---------- Helpers ---------- */
  const type = async (el, text, speed) => {
    el.textContent = '';
    for (let i = 1; i <= text.length; i++) {
      el.textContent = text.slice(0, i);
      await wait(speed + Math.random() * speed * 0.6);
    }
  };
  // Runs a loop only while its element is on screen, so off-screen demos cost nothing.
  const whenSeen = (el, loop) => {
    if (!el) return;
    let running = false;
    let seen = false;
    const go = async () => {
      if (running) return;
      running = true;
      while (seen) await loop();
      running = false;
    };
    if (!('IntersectionObserver' in window)) { seen = true; go(); return; }
    new IntersectionObserver((es) => {
      es.forEach((e) => { seen = e.isIntersecting; if (seen) go(); });
    }, { threshold: 0.2 }).observe(el);
  };

  /* ---------- Hero card: the content machine runs step by step ---------- */
  const run = $('.edw-run');
  if (run) {
    const items = $$('.tst', run);
    const setStep = (n) => {
      items.forEach((it, k) => {
        it.classList.toggle('wait', k >= n);
        it.classList.toggle('hot', k === n - 1);
        const em = $('em', it);
        if (em) em.textContent = k < n ? 'done' : 'next';
      });
    };
    if (reduce) setStep(items.length);
    else {
      whenSeen(run, async () => {
        setStep(0);
        await wait(700);
        for (let n = 1; n <= items.length; n++) {
          setStep(n);
          await wait(1100);
        }
        await wait(1800);
      });
    }
  }

  /* ---------- Hero card: the four weeks light up in turn ---------- */
  const r2 = $('.r2');
  if (r2) {
    const rows = $$('.dy', r2);
    const fill = $('.dprog i', r2);
    const show = (n) => {
      rows.forEach((row, i) => {
        row.classList.toggle('dn', i < n);
        row.classList.toggle('act', i === n);
      });
      if (fill) fill.style.width = Math.min(100, Math.round(((n + 1) / rows.length) * 100)) + '%';
    };
    if (reduce) show(rows.length);
    else {
      let n = 0;
      whenSeen(r2, async () => {
        show(n);
        await wait(n === rows.length ? 1800 : 1400);
        n = n >= rows.length ? 0 : n + 1;
      });
    }
  }

  /* ---------- The machine: five steps light up in turn ---------- */
  const flow = $('.edw-flow');
  if (flow) {
    const steps = $$('li', flow);
    const show = (n) => {
      steps.forEach((li, i) => {
        li.classList.toggle('dn', i < n);
        li.classList.toggle('act', i === n);
      });
      flow.style.setProperty('--p', String(Math.min(1, n / (steps.length - 1))));
    };
    if (reduce) show(steps.length);
    else {
      let n = 0;
      whenSeen(flow, async () => {
        show(n);
        await wait(n === steps.length ? 2000 : 1300);
        n = n >= steps.length ? 0 : n + 1;
      });
    }
  }

  /* ---------- Build call card: a prompt is typed, then the week's piece works ---------- */
  const build = $('.edw-build');
  const buildTxt = $('.edw-build-txt');
  if (build && buildTxt) {
    const lines = ['Set up my AI video editor', 'Connect my Google Drive folder', 'Post on my schedule, after I approve'];
    let li = 0;
    if (reduce) {
      buildTxt.textContent = lines[0];
      build.classList.add('s-done');
    } else {
      whenSeen(build, async () => {
        build.classList.remove('s-build', 's-done');
        build.classList.add('typing');
        await type(buildTxt, lines[li++ % lines.length], 42);
        await wait(400);
        build.classList.remove('typing');
        build.classList.add('s-build');
        await wait(1700);
        build.classList.remove('s-build');
        build.classList.add('s-done');
        await wait(3000);
      });
    }
  }

  /* ---------- Review call card: each part of the review lights up ---------- */
  const review = $('.edw-review');
  if (review && !reduce) {
    const items = $$('.tst', review);
    let i = 0;
    whenSeen(review, async () => {
      items.forEach((it, k) => it.classList.toggle('hot', k === i % items.length));
      i++;
      await wait(1300);
    });
  }

  /* ---------- WhatsApp card: question, typing, answer ---------- */
  const chat = $('.edw-chat');
  if (chat && !reduce) {
    whenSeen(chat, async () => {
      chat.classList.remove('s-t', 's-a');
      chat.classList.add('s-q');
      await wait(1400);
      chat.classList.replace('s-q', 's-t');
      await wait(1500);
      chat.classList.replace('s-t', 's-a');
      await wait(3600);
    });
  }

  /* ---------- Count-ups ---------- */
  const counters = $$('[data-wl-count]');
  const fmt = (n) => n.toLocaleString('en-IN');
  if (counters.length && 'IntersectionObserver' in window && !reduce) {
    counters.forEach((el) => { el.textContent = '0'; });
    const io = new IntersectionObserver((es) => {
      es.forEach((e) => {
        if (!e.isIntersecting) return;
        io.unobserve(e.target);
        const el = e.target;
        const to = Number(el.dataset.wlCount);
        const t0 = performance.now();
        const dur = 1600;
        const step = (t) => {
          const p = Math.min(1, (t - t0) / dur);
          el.textContent = fmt(Math.round(to * (1 - Math.pow(1 - p, 3))));
          if (p < 1) requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
      });
    }, { threshold: 0.5 });
    counters.forEach((el) => io.observe(el));
  }

  /* ---------- Reveal on scroll ---------- */
  const rv = $$('.rv');
  if ('IntersectionObserver' in window && !reduce) {
    const io = new IntersectionObserver((es) => {
      es.forEach((e) => {
        if (e.isIntersecting) { e.target.classList.add('vis'); io.unobserve(e.target); }
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
    rv.forEach((el) => io.observe(el));
  } else {
    rv.forEach((el) => el.classList.add('vis'));
  }
})();
