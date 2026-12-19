/* ==========================================================================
   THE EDIT DESK LAB — page behaviour (/edit-desk-lab/)
   Prices here are display only. Payment happens on a Razorpay Payment Page
   (EDL.payUrl), the same way as the 1:1 setup.
   ========================================================================== */

const EDL = {
  price: 19999,
  // The Razorpay Payment Page for the current batch. While empty, the buy buttons
  // scroll to the price card and say booking opens soon.
  payUrl: 'https://pages.razorpay.com/editdesklab',
};

(function () {
  'use strict';

  document.documentElement.classList.add('js');
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const $ = (s, root = document) => root.querySelector(s);
  const $$ = (s, root = document) => [...root.querySelectorAll(s)];

  $$('[data-edl="price"]').forEach((el) => { el.textContent = Number(EDL.price).toLocaleString('en-IN'); });
  $$('[data-edl="year"]').forEach((el) => { el.textContent = String(new Date().getFullYear()); });

  /* ---------- Buy buttons ---------- */
  if (EDL.payUrl) {
    /* Only the price card's button pays. The others scroll to #pricing first,
       so nobody pays without seeing the price and "All sales are final". */
    $$('a.js-pay').forEach((a) => { a.href = EDL.payUrl; });
    $$('.edl-when-open').forEach((el) => { el.hidden = false; });
  } else {
    const soon = $('.edl-soon');
    $$('.js-pay').forEach((a) => {
      a.addEventListener('click', (e) => {
        e.preventDefault();
        /* Filled on click so screen readers announce it (the box is a live region) */
        if (soon) soon.textContent = 'Booking opens soon. The payment link for the first batch is being set up.';
      });
    });
  }

  /* ---------- Stats count up when they scroll into view ---------- */
  if (!reduceMotion && 'IntersectionObserver' in window) {
    $$('[data-count]').forEach((el) => {
      const target = Number(el.dataset.count);
      const finalText = el.textContent;
      el.setAttribute('aria-label', finalText);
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
  const revealEls = $$([
    '.mc-block > *', '.mc-stats li', '.mc-final > *', '.oo-call', '.oo-call-steps li',
    '.edl-builds article', '.edl-earn article', '.edl-week', '.edl-opt-grid article', '.edl-stack li', '.edl-fit > div',
  ].join(', '));
  if ('IntersectionObserver' in window && !reduceMotion) {
    revealEls.forEach((el) => el.classList.add('mc-reveal'));
    const io = new IntersectionObserver((entries) => {
      entries.forEach((e) => {
        if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); }
      });
    }, { rootMargin: '0px 0px 15% 0px' });
    revealEls.forEach((el) => io.observe(el));
  }

  /* ---------- Scroll progress ---------- */
  const progress = $('.mc-progress');
  const onScroll = () => {
    const h = document.documentElement;
    const p = h.scrollTop / Math.max(1, h.scrollHeight - h.clientHeight);
    if (progress) progress.style.setProperty('--p', p.toFixed(4));
  };
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  /* ---------- Booking bar: shown only while no other buy button is on screen ---------- */
  const bar = $('.mc-bar');
  const pageButtons = $$('.mc-cta').filter((b) => !b.closest('.mc-bar'));
  if (bar && pageButtons.length && 'IntersectionObserver' in window) {
    const onScreen = new Set();
    const io = new IntersectionObserver((entries) => {
      entries.forEach((e) => { if (e.isIntersecting) onScreen.add(e.target); else onScreen.delete(e.target); });
      const on = onScreen.size === 0;
      bar.classList.toggle('is-on', on);
      /* Keep the hidden bar out of the Tab order and away from screen readers */
      bar.setAttribute('aria-hidden', on ? 'false' : 'true');
      $$('a, button', bar).forEach((el) => {
        if (on) el.removeAttribute('tabindex'); else el.setAttribute('tabindex', '-1');
      });
    });
    pageButtons.forEach((b) => io.observe(b));
  } else if (bar) {
    bar.classList.add('is-on');
  }
}());
