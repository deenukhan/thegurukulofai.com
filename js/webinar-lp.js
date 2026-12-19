/* /ai-video-editing-webinar/ — page motion.
   The checkout pop-up, prices, dates and the hero countdown come from js/masterclass.js.
   This file only copies that countdown into the other clocks and runs the small demos. */
(function () {
  'use strict';

  const body = document.body;
  body.classList.add('js');
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
  const wait = (ms) => new Promise((res) => setTimeout(res, ms));

  /* ---------- Countdown copies ---------- */
  // masterclass.js drives the hero tiles ([data-cd]) and keeps each value in data-value.
  // Every [data-copy] element follows them; the offer clock rolls its digits the same way.
  const src = {};
  ['d', 'h', 'm', 's'].forEach((k) => { src[k] = $('[data-countdown] [data-cd="' + k + '"]'); });
  const copies = $$('[data-copy]');
  const roll = (el, value) => {
    const old = el.dataset.value;
    if (old === value) return;
    el.dataset.value = value;
    if (old === undefined || reduce || !el.closest('.cdb')) { el.textContent = value; return; }
    el.innerHTML = '<i class="cd-out">' + old + '</i><i class="cd-in">' + value + '</i>';
  };
  const syncClocks = () => {
    if (!src.s) return;
    const v = {};
    ['d', 'h', 'm', 's'].forEach((k) => { v[k] = (src[k] && src[k].dataset.value) || '00'; });
    const hours = String(Number(v.d) * 24 + Number(v.h)).padStart(2, '0');
    copies.forEach((el) => {
      const k = el.dataset.copy;
      if (k === 'text') {
        // Short form for the ticker and the sticky bar: "2d 04:11:09", or "04:11:09" on the day.
        const t = Number(v.d) > 0 ? v.d + 'd ' + v.h + ':' + v.m + ':' + v.s : hours + ':' + v.m + ':' + v.s;
        if (el.textContent !== t) el.textContent = t;
      } else {
        roll(el, v[k]);
      }
    });
  };
  syncClocks();
  setInterval(syncClocks, 250);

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

  /* ---------- Typing helper ---------- */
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

  /* ---------- Hero card: you type, Claude edits ---------- */
  const r1 = $('.r1');
  const r1txt = $('.r1-txt');
  const prompts = [
    'Cut the bad takes and add captions in my style',
    'Add B-roll wherever I mention a tool',
    'Make the hook punchier and add sound effects'
  ];
  let pi = 0;
  if (r1 && r1txt) {
    if (reduce) {
      r1txt.textContent = prompts[0];
      r1.classList.add('done');
    } else {
      whenSeen(r1, async () => {
        r1.classList.remove('building', 'done');
        await type(r1txt, prompts[pi++ % prompts.length], 38);
        await wait(500);
        r1.classList.add('building');
        await wait(1600);
        r1.classList.remove('building');
        r1.classList.add('done');
        await wait(2600);
      });
    }
  }

  /* ---------- Hero card: the three parts light up in turn ---------- */
  const r2 = $('.r2');
  if (r2) {
    const rows = $$('.dy', r2);
    const bar = $('.dprog i', r2);
    const show = (n) => {
      rows.forEach((row, i) => {
        row.classList.toggle('dn', i < n);
        row.classList.toggle('act', i === n);
      });
      if (bar) bar.style.width = Math.min(100, Math.round(((n + 1) / rows.length) * 100)) + '%';
    };
    if (reduce) {
      show(rows.length);
    } else {
      let n = 0;
      whenSeen(r2, async () => {
        show(n);
        await wait(n === rows.length ? 1800 : 1500);
        n = n >= rows.length ? 0 : n + 1;
      });
    }
  }

  /* ---------- Part 01 demo: prompt, then the rough cut ---------- */
  const dm1 = $('.dm1');
  const dm1txt = $('.dm1-txt');
  if (dm1 && dm1txt) {
    const line = 'Cut my bad takes and the dead air';
    if (reduce) {
      dm1txt.textContent = line;
      dm1.classList.add('s-done');
    } else {
      whenSeen(dm1, async () => {
        dm1.classList.remove('s-build', 's-done');
        dm1.classList.add('typing');
        await type(dm1txt, line, 42);
        await wait(400);
        dm1.classList.remove('typing');
        dm1.classList.add('s-build');
        await wait(1700);
        dm1.classList.remove('s-build');
        dm1.classList.add('s-done');
        await wait(3200);
      });
    }
  }

  /* ---------- Part 02 demo: each style note lights up as it is saved ---------- */
  const dm2 = $('.dm2');
  if (dm2) {
    const items = $$('.tst', dm2);
    let i = 0;
    if (!reduce) {
      whenSeen(dm2, async () => {
        items.forEach((it, k) => it.classList.toggle('hot', k === i % items.length));
        i++;
        await wait(1300);
      });
    }
  }

  /* ---------- Part 03 demo: steps finish one by one while the render counts up ---------- */
  const dm3 = $('.dm3');
  if (dm3) {
    const items = $$('.tst', dm3);
    const pct = $('.dm3-pct', dm3);
    const setStep = (n) => {
      items.forEach((it, k) => {
        it.classList.toggle('wait', k >= n);
        it.classList.toggle('hot', k === n - 1);
        const em = $('em', it);
        if (em) em.textContent = k < n ? 'done' : 'next';
      });
    };
    const countTo = async (from, to) => {
      for (let v = from; v <= to; v += 2) {
        if (pct) pct.textContent = v + '%';
        await wait(28);
      }
      if (pct) pct.textContent = to + '%';
    };
    if (reduce) {
      setStep(items.length);
      if (pct) pct.textContent = '100%';
    } else {
      whenSeen(dm3, async () => {
        setStep(0);
        if (pct) pct.textContent = '0%';
        await wait(600);
        for (let n = 1; n <= items.length; n++) {
          await countTo(Math.round(((n - 1) / items.length) * 100), Math.round((n / items.length) * 100));
          setStep(n);
          await wait(500);
        }
        await wait(2400);
      });
    }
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

  // The booking bar is always on screen (Deenu, 19 Dec 2026): it carries class="on" in the HTML, so no script is needed.

  /* ---------- Recent paid masterclass registrations ---------- */
  const bk = $('.bk');
  if (bk && window.fetch) {
    const firstAt = performance.now() + 3000;
    const SHOW = 5000, MAX = 6;
    const gap = () => 15000 + Math.random() * 5000;
    const checkout = $('dialog.mc-pay');
    const hide = () => bk.classList.remove('on');
    checkout?.addEventListener('mc:open', hide);
    document.addEventListener('visibilitychange', hide);

    fetch('/api/razorpay/recent-buyers.php', { credentials: 'omit', cache: 'no-store' })
      .then((r) => (r.ok ? r.json() : null))
      .then((data) => {
        if (!Array.isArray(data?.buyers)) return;
        const buyers = data.buyers.filter((b) => typeof b?.name === 'string' && b.name.trim());
        if (buyers.length < 3) return;
        const received = Date.now();
        const timeLabel = ({ minutes, hours, days }) => {
          const elapsed = Math.floor((Date.now() - received) / 60000);
          const initial = minutes ?? (hours != null ? hours * 60 : days * 1440);
          if (!Number.isInteger(initial) || initial < 0) return '';
          const age = initial + elapsed;
          if (age < 1) return '<1 min ago';
          if (age <= 120 && minutes != null) return age + ' min ago';
          if (age < 1440) return Math.floor(age / 60) + ' hours ago';
          const count = Math.floor(age / 1440);
          return count === 1 ? '1 day ago' : count + ' days ago';
        };
        let shown = 0;
        const next = () => {
          if (shown >= Math.min(MAX, buyers.length)) return;
          if (checkout?.open || document.hidden || $('.razorpay-container iframe')) {
            setTimeout(next, 3000);
            return;
          }
          const buyer = buyers[shown++];
          $('b', bk).textContent = buyer.name;
          $('em', bk).textContent = timeLabel(buyer);
          bk.classList.add('on');
          setTimeout(() => {
            hide();
            setTimeout(next, gap());
          }, SHOW);
        };
        // Count the network wait toward the initial three seconds.
        setTimeout(next, Math.max(0, firstAt - performance.now()));
      })
      .catch(() => {});
  }
})();
