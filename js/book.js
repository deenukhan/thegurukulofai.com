/* ==========================================================================
   1:1 CALLS — page behaviour (/one-to-one-call/)
   Free times and the price come from api/razorpay/call-slots.php. Booking holds the
   time on the server for 15 minutes (call-order.php) and Razorpay takes the payment.
   /one-to-one-call/?s=instagram opens with that call picked.
   ========================================================================== */

(function () {
  'use strict';

  const CALLS = { consultation: 'Personalised 1:1 consultation', instagram: 'Grow on Instagram' };
  const $ = (s, root = document) => root.querySelector(s);
  const $$ = (s, root = document) => [...root.querySelectorAll(s)];
  const query = new URLSearchParams(window.location.search);
  const isLocal = window.location.hostname === 'localhost';
  // A local preview talks to the server files named in ?api=, or to its own.
  const api = (isLocal && query.get('api')) || '/api/razorpay/';
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const inr = (n) => `₹${Number(n).toLocaleString('en-IN')}`;

  document.documentElement.classList.add('js');
  $('.js-year').textContent = String(new Date().getFullYear());

  /* ---------- Dates: every slot is a Unix time, shown in IST ---------- */
  const IST = 'Asia/Kolkata';
  const fmt = (at, options, timeZone = IST) => new Intl.DateTimeFormat('en-GB', { timeZone, ...options }).format(new Date(at * 1000));
  const dayKey = (at, timeZone = IST) => new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(at * 1000));
  const clock = (at, timeZone = IST) => new Intl.DateTimeFormat('en-US', { timeZone, hour: 'numeric', minute: '2-digit' })
    .format(new Date(at * 1000)).replace(':00', '').replace(/\u202f/g, ' ');
  const longDay = (at) => fmt(at, { weekday: 'long', day: 'numeric', month: 'long' });
  let myZone = Intl.DateTimeFormat().resolvedOptions().timeZone || IST;
  try { new Intl.DateTimeFormat('en', { timeZone: myZone }); } catch (e) { myZone = IST; } // "Etc/Unknown" on some phones
  // "4:30 PM your time", with the day when it is another day there; '' inside India.
  const mine = (at) => {
    if (clock(at, myZone) === clock(at) && dayKey(at, myZone) === dayKey(at)) return '';
    const day = dayKey(at, myZone) === dayKey(at) ? '' : `${fmt(at, { weekday: 'short' }, myZone)} `;
    return `${day}${clock(at, myZone)} your time`;
  };

  /* ---------- What is picked ---------- */
  const post = async (file, body) => {
    const r = await fetch(api + file, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}) });
    return r.json();
  };
  const picked = { call: CALLS[query.get('s')] ? query.get('s') : 'consultation', day: '', slot: 0 };
  let offer = { slots: [], price: 2999 };
  let loadedAt = 0;

  const state = $('.js-state');
  const when = $('.js-when');
  const book = $('.js-book');
  const bookLabel = $('.js-book-label');

  const setCall = (call) => {
    picked.call = call;
    $(`.bk-switch input[value="${call}"]`).checked = true;
  };
  setCall(picked.call);
  $$('.bk-switch input').forEach((el) => el.addEventListener('change', () => setCall(el.value)));
  $$('[data-pick]').forEach((a) => a.addEventListener('click', () => setCall(a.dataset.pick)));

  const drawBook = () => {
    book.disabled = !picked.slot;
    if (!picked.slot) { bookLabel.textContent = 'Pick a time first'; return; }
    bookLabel.textContent = `Book ${fmt(picked.slot, { day: 'numeric', month: 'short' })}, ${clock(picked.slot)}`;
    const small = document.createElement('small');
    small.textContent = `${inr(offer.price)} (no upsell)`;
    bookLabel.append(small);
  };

  const drawTimes = () => {
    const times = offer.slots.filter((at) => dayKey(at) === picked.day);
    if (!times.includes(picked.slot)) picked.slot = 0;
    $('.js-day').textContent = times.length ? longDay(times[0]) : '';
    $('.js-times').replaceChildren(...times.map((at) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'bk-t';
      b.textContent = `${clock(at)} IST`;
      b.setAttribute('aria-pressed', String(at === picked.slot));
      if (mine(at)) {
        const small = document.createElement('small');
        small.textContent = mine(at);
        b.append(small);
      }
      b.addEventListener('click', () => {
        picked.slot = at;
        $$('.bk-t').forEach((el) => el.setAttribute('aria-pressed', String(el === b)));
        drawBook();
      });
      return b;
    }));
    $('.js-zone').textContent = '45 minutes on Google Meet. Times are in Indian time (IST).';
    drawBook();
  };

  const drawDays = () => {
    const free = new Set(offer.slots.map((at) => dayKey(at)));
    const first = offer.slots[0];
    const last = offer.slots[offer.slots.length - 1];
    if (!free.has(picked.day)) picked.day = dayKey(first);
    const days = [];
    for (let at = first; dayKey(at) <= dayKey(last); at += 86400) days.push(at);
    const month = (at, style) => fmt(at, { month: style });
    $('.js-months').textContent = month(first, 'long') === month(last, 'long') ? month(first, 'long') : `${month(first, 'long')} and ${month(last, 'long')}`;
    $('.js-days').replaceChildren(...days.map((at, i) => {
      const key = dayKey(at);
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'bk-d';
      b.disabled = !free.has(key);
      b.setAttribute('aria-pressed', String(key === picked.day));
      b.setAttribute('aria-label', longDay(at) + (free.has(key) ? '' : ', fully booked'));
      b.textContent = fmt(at, { day: 'numeric' });
      if (i === 0) {
        const weekday = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].indexOf(fmt(at, { weekday: 'short' }));
        b.style.gridColumnStart = String(weekday + 1);
      }
      if (i === 0 || b.textContent === '1') {
        const small = document.createElement('small');
        small.textContent = month(at, 'short');
        b.append(small);
      }
      b.addEventListener('click', () => {
        picked.day = key;
        $$('.bk-d').forEach((el) => el.setAttribute('aria-pressed', String(el === b)));
        drawTimes();
      });
      return b;
    }));
    drawTimes();
  };

  const show = (text, retry) => {
    when.hidden = true;
    state.hidden = false;
    state.textContent = text;
    if (retry) {
      const b = document.createElement('button');
      b.type = 'button';
      b.textContent = 'Try again';
      b.addEventListener('click', () => { state.textContent = 'Loading free times…'; load(); });
      state.append(' ', b);
    }
  };

  async function load() {
    let data;
    try { data = await post('call-slots.php'); } catch (e) { data = { ok: false }; }
    if (!data.ok) { show("We couldn't load the free times.", true); return; }
    if (!data.open) { show('Bookings are closed right now. Please check back soon.'); return; }
    if (!data.slots.length) { show('Every time is booked right now. New times open every day.'); return; }
    offer = data;
    loadedAt = Date.now();
    drawPay();
    drawDays();
    state.hidden = true;
    when.hidden = false;
  }

  // A tab left open shows old times, so they are read again when the visitor comes back.
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden && loadedAt && Date.now() - loadedAt > 120000 && !payBox.open && !paying) load();
  });

  /* ---------- Checkout pop-up + Razorpay ---------- */
  const payBox = $('.mc-pay');
  const form = $('.mc-pay-form', payBox);
  const msg = $('.mc-pay-msg', payBox);
  const submit = $('.js-pay-submit', payBox);
  const label = $('.js-pay-label', payBox);
  let busy = false;
  let paying = false; // Razorpay's window is open, or the payment is being confirmed

  let sdk = null;
  const loadRazorpay = () => {
    sdk = sdk || new Promise((resolve, reject) => {
      if (window.Razorpay) { resolve(); return; }
      const s = document.createElement('script');
      s.src = 'https://checkout.razorpay.com/v1/checkout.js';
      s.onload = resolve;
      s.onerror = () => { sdk = null; s.remove(); reject(new Error('sdk')); };
      document.head.append(s);
    });
    return sdk;
  };

  function drawPay() {
    $('.mc-pay-order-price', payBox).textContent = inr(offer.price);
    if (!busy) label.textContent = `Pay ${inr(offer.price)}`;
  }

  const say = (text, tone) => {
    msg.textContent = text || '';
    msg.hidden = !text;
    msg.classList.toggle('is-info', tone === 'info');
    if (text) msg.scrollIntoView({ block: 'nearest' });
  };
  const setBusy = (on, text) => {
    busy = on;
    submit.disabled = on;
    if (on) label.textContent = text;
    else drawPay();
  };

  book.addEventListener('click', () => {
    if (!picked.slot) return;
    say('');
    $('.js-order-name').textContent = CALLS[picked.call];
    $('.js-order-when').textContent = `${longDay(picked.slot)}, ${clock(picked.slot)} IST${mine(picked.slot) ? ` (${mine(picked.slot)})` : ''}`;
    drawPay();
    payBox.showModal();
    loadRazorpay().catch(() => {});
  });
  $('.mc-pay-x', payBox).addEventListener('click', () => { if (!busy) payBox.close(); });
  payBox.addEventListener('click', (e) => { if (e.target === payBox && !busy) payBox.close(); });
  payBox.addEventListener('cancel', (e) => { if (busy) e.preventDefault(); });

  // The country picker (phone.js). If that file did not load, the box takes Indian numbers as before.
  const phoneBox = window.tgPhone ? window.tgPhone.attach(form) : null;
  const check = (d) => {
    if (d.name.length < 2) return ['name', 'Please enter your full name.'];
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(d.email)) return ['email', 'Please enter a valid email.'];
    const wrong = phoneBox ? phoneBox.problem() : (/^[6-9]\d{9}$/.test(d.phone) ? '' : 'Please enter a 10-digit Indian mobile number.');
    if (wrong) return ['phone', wrong];
    return null;
  };
  const trouble = {
    invalid_details: 'Please check your name, email and number.',
    too_many_attempts: 'Too many attempts. Please wait a few minutes and try again.',
    not_open: 'Bookings are closed right now. Please try again later.',
  };

  // The money is taken by now. The server marks the call paid and gives the time and Meet link.
  const finish = async (response) => {
    paying = true;
    if (!payBox.open) payBox.showModal();
    setBusy(true, 'Confirming your time…');
    say('Payment received. Please keep this page open for a moment.', 'info');
    let data = {};
    for (let i = 0; i < 2 && !data.ok; i += 1) {
      try {
        data = await post('call-verify.php', {
          razorpay_order_id: response.razorpay_order_id,
          razorpay_payment_id: response.razorpay_payment_id,
          razorpay_signature: response.razorpay_signature,
        });
      } catch (e) { data = {}; }
    }
    try {
      sessionStorage.setItem('bk_paid', JSON.stringify({ ...data, payment_id: response.razorpay_payment_id }));
    } catch (e) { /* private mode: the page then points to the email */ }
    window.location.href = 'thank-you/';
  };

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (busy) return;
    const fields = new FormData(form);
    const details = {
      name: String(fields.get('name') || '').trim(),
      email: String(fields.get('email') || '').trim(),
      ...(phoneBox ? phoneBox.value()
        : { phone: String(fields.get('phone') || '').replace(/\D/g, '').replace(/^(?:91|0)(?=\d{10}$)/, '') }),
    };
    const problem = check(details);
    if (problem) {
      say(problem[1]);
      form.elements[problem[0]].focus();
      return;
    }

    say('');
    setBusy(true, 'Opening secure payment…');
    let data;
    try {
      await loadRazorpay();
      const utm = {};
      ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'].forEach((k) => { if (query.get(k)) utm[k] = query.get(k); });
      data = await post('call-order.php', { ...details, call: picked.call, slot: picked.slot, utm });
    } catch (err) {
      data = { ok: false };
    }
    setBusy(false);
    if (data.error === 'slot_taken') {
      payBox.close();
      picked.slot = 0;
      await load();
      $('.js-zone').textContent = 'That time was just taken. Please pick another one.';
      return;
    }
    if (!data.ok) {
      say(trouble[data.error] || "We couldn't start the payment. Please try again. If it keeps failing, see the Contact link at the bottom of this page.");
      return;
    }

    const rzp = new window.Razorpay({
      key: data.key,
      order_id: data.order_id,
      amount: data.amount,
      currency: 'INR',
      name: 'The Gurukul of AI',
      description: `${data.name}, ${data.when}`,
      image: new URL('/assets/images/favicon.png', window.location.href).href,
      prefill: { name: details.name, email: details.email, contact: data.contact || `+91${data.phone}` },
      theme: { color: '#023C44' },
      timeout: data.timeout, // closes before the 15-minute hold ends
      handler: finish,
      modal: {
        confirm_close: true,
        ondismiss: () => {
          paying = false;
          payBox.showModal();
          say("Your payment wasn't completed. You can try again. If money left your account, check your email first, then see the Contact link at the bottom of this page.", 'info');
        },
      },
    });
    // A modal <dialog> sits above everything, so it must close first or Razorpay's window is hidden behind it.
    paying = true;
    payBox.close();
    rzp.open();
  });

  load();

  /* ---------- Scroll reveal and progress line, as on the masterclass page ---------- */
  const revealEls = $$('.mc-block > *:not(.bk-box), .bk-call');
  if ('IntersectionObserver' in window && !reduceMotion) {
    revealEls.forEach((el) => el.classList.add('mc-reveal'));
    const io = new IntersectionObserver((entries) => {
      entries.forEach((e) => { if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); } });
    }, { rootMargin: '0px 0px 15% 0px' });
    revealEls.forEach((el) => io.observe(el));
  }
  const progress = $('.mc-progress');
  const onScroll = () => {
    const h = document.documentElement;
    progress.style.setProperty('--p', (h.scrollTop / Math.max(1, h.scrollHeight - h.clientHeight)).toFixed(4));
  };
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();
})();
