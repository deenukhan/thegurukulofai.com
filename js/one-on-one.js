/* ==========================================================================
   1:1 SETUP — page behaviour (/masterclass/one-on-one/)
   The price here is for display only. What the buyer pays is set in the
   private server config's `oneone` block and charged by api/razorpay/create-order.php.
   ========================================================================== */

const OO = {
  price: 19788,
  apiPath: '/api/razorpay/',
  // While set, every Book button goes straight to this Razorpay Payment Page (Black Sheep
  // Media account, 30 Nov 2026) and the site's own pop-up checkout below stays off.
  payUrl: 'https://rzp.io/rzp/1on1withdeenu',
};

(function () {
  'use strict';

  document.documentElement.classList.add('js');
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const inr = (n) => Number(n).toLocaleString('en-IN');
  const $ = (s, root = document) => root.querySelector(s);
  const $$ = (s, root = document) => [...root.querySelectorAll(s)];

  $$('[data-oo="price"]').forEach((el) => { el.textContent = inr(OO.price); });
  $$('[data-oo="year"]').forEach((el) => { el.textContent = String(new Date().getFullYear()); });

  /* ---------- Book buttons: the Razorpay Payment Page ---------- */
  if (OO.payUrl) {
    $$('a.mc-cta[href="#pricing"], .js-pay').forEach((a) => { a.href = OO.payUrl; });
  }

  /* ---------- Checkout pop-up + Razorpay (off while OO.payUrl is set) ---------- */
  const payBox = $('.mc-pay');
  if (!OO.payUrl && payBox && payBox.showModal) {
    const form = $('.mc-pay-form', payBox);
    const msg = $('.mc-pay-msg', payBox);
    const submit = $('.js-pay-submit', payBox);
    const label = $('.js-pay-label', payBox);
    const labelHtml = label.innerHTML;
    const query = new URLSearchParams(window.location.search);

    // A local preview on "localhost" talks to the live site's server files, or to ?api=.
    const isLocal = window.location.hostname === 'localhost';
    const api = isLocal ? (query.get('api') || `https://thegurukulofai.com${OO.apiPath}`) : OO.apiPath;

    let sdk = null;
    const loadRazorpay = () => {
      sdk = sdk || new Promise((resolve, reject) => {
        if (window.Razorpay) { resolve(); return; }
        const s = document.createElement('script');
        s.src = 'https://checkout.razorpay.com/v1/checkout.js';
        s.onload = resolve;
        s.onerror = () => { sdk = null; reject(new Error('sdk')); };
        document.head.append(s);
      });
      return sdk;
    };

    const say = (text, tone) => {
      msg.textContent = text || '';
      msg.hidden = !text;
      msg.classList.toggle('is-info', tone === 'info');
    };
    let busy = false;
    const setBusy = (on, text) => {
      busy = on;
      submit.disabled = on;
      if (on) label.textContent = text;
      else label.innerHTML = labelHtml;
    };

    const openPay = () => {
      say('');
      if (!payBox.open) payBox.showModal();
      loadRazorpay().catch(() => {});
    };
    $$('a.mc-cta[href="#pricing"], .js-pay').forEach((a) => {
      a.addEventListener('click', (e) => { e.preventDefault(); openPay(); });
    });
    $('.mc-pay-x', payBox).addEventListener('click', () => payBox.close());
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
      not_open: "Bookings aren't open right now. Please try again later.",
    };

    // Razorpay already has the money by now. The thank-you page needs no secret link,
    // so it opens straight away; the team finds the buyer's details in the order.
    let phone = '';
    const finish = (response) => {
      try {
        sessionStorage.setItem('oo_paid', JSON.stringify({ phone, payment_id: response.razorpay_payment_id }));
      } catch (e) { /* private mode: the page still makes sense without it */ }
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
      setBusy(true, 'Opening secure payment...');
      let data;
      try {
        await loadRazorpay();
        const utm = {};
        ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'].forEach((k) => {
          if (query.get(k)) utm[k] = query.get(k);
        });
        const r = await fetch(`${api}create-order.php`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ ...details, product: 'oneone', utm }),
        });
        data = await r.json();
      } catch (err) {
        data = { ok: false };
      }
      setBusy(false);
      if (!data.ok) {
        say(trouble[data.error] || "We couldn't start the payment. Please try again. If it keeps failing, see the Contact link at the bottom of this page.");
        return;
      }

      phone = data.contact || data.phone;
      const rzp = new window.Razorpay({
        key: data.key,
        order_id: data.order_id,
        amount: data.amount,
        currency: 'INR',
        name: 'The Gurukul of AI',
        description: '1:1 Setup: Your Own AI Video Editor in Claude Code',
        image: new URL('/assets/images/favicon.png', window.location.href).href,
        prefill: { name: details.name, email: details.email, contact: data.contact || `+91${data.phone}` },
        theme: { color: '#023C44' },
        handler: finish,
        modal: {
          confirm_close: true,
          ondismiss: () => {
            payBox.showModal();
            say("Your payment wasn't completed. You can try again. If money left your account, see the Contact link at the bottom of this page.", 'info');
          },
        },
      });
      // A modal <dialog> sits above everything, so it must close first or Razorpay's window is hidden behind it.
      payBox.close();
      rzp.open();
    });
  }

  /* ---------- Stats count up when they scroll into view ---------- */
  if (!reduceMotion && 'IntersectionObserver' in window) {
    $$('[data-count]').forEach((el) => {
      const target = Number(el.dataset.count);
      const finalText = el.textContent;
      el.textContent = '0+';
      const io = new IntersectionObserver(([e]) => {
        if (!e.isIntersecting) return;
        io.disconnect();
        const startedAt = performance.now();
        const step = (now) => {
          const p = Math.min(1, (now - startedAt) / 1800);
          const eased = 1 - (1 - p) ** 3;
          if (p < 1) {
            el.textContent = `${Math.round(target * eased).toLocaleString('en-IN')}+`;
            requestAnimationFrame(step);
          } else {
            el.textContent = finalText;
          }
        };
        requestAnimationFrame(step);
      }, { threshold: 0.5 });
      io.observe(el);
    });
  }

  /* ---------- Scroll reveal (fires before the element reaches the screen) ---------- */
  const revealEls = $$('.mc-block > *, .mc-stats li, .mc-final > *, .oo-call, .oo-call-steps li, .oo-flow li');
  if ('IntersectionObserver' in window && !reduceMotion) {
    revealEls.forEach((el) => el.classList.add('mc-reveal'));
    const io = new IntersectionObserver((entries) => {
      entries.forEach((e) => {
        if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); }
      });
    }, { rootMargin: '0px 0px 15% 0px' });
    revealEls.forEach((el) => io.observe(el));
  }

  /* ---------- Scroll progress + booking bar ---------- */
  const progress = $('.mc-progress');
  const onScroll = () => {
    const h = document.documentElement;
    const p = h.scrollTop / Math.max(1, h.scrollHeight - h.clientHeight);
    if (progress) progress.style.setProperty('--p', p.toFixed(4));
  };
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  const bar = $('.mc-bar');
  const heroCta = $('#hero-cta');
  const pricing = $('#pricing');
  if (bar && heroCta && pricing && 'IntersectionObserver' in window) {
    let ctaVisible = true;
    let pricingVisible = false;
    const update = () => bar.classList.toggle('is-on', !ctaVisible && !pricingVisible);
    new IntersectionObserver(([e]) => { ctaVisible = e.isIntersecting; update(); }).observe(heroCta);
    new IntersectionObserver(([e]) => { pricingVisible = e.isIntersecting; update(); }, { threshold: 0.15 }).observe(pricing);
  }
})();
