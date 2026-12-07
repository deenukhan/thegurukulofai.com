/* AI EDITOR LIVE page (/ai-editor-live/): booking bar, "see more" and scroll reveal.
   Prices, dates and checkout come from js/masterclass.js; the VSL and looping clips from js/ai-video-editing.js. */
(function () {
  'use strict';
  const $ = (s) => document.querySelector(s);
  const hasIO = 'IntersectionObserver' in window;

  // Laptops: the bar shows once the first button is gone, and hides beside the price card. Phones always show it (CSS).
  const dock = $('.dock');
  if (hasIO) {
    let first = true;
    let price = false;
    const update = () => dock.classList.toggle('is-on', !first && !price);
    new IntersectionObserver(([e]) => { first = e.isIntersecting || e.boundingClientRect.top > 0; update(); }).observe($('#hero-cta'));
    new IntersectionObserver(([e]) => { price = e.isIntersecting; update(); }).observe($('#price-cta'));
  } else dock.classList.add('is-on');

  const more = $('.more-btn');
  const extra = $('.proof-more');
  more.addEventListener('click', () => {
    extra.hidden = !extra.hidden;
    more.setAttribute('aria-expanded', String(!extra.hidden));
    more.textContent = extra.hidden ? 'See more comments and reels ↓' : 'Show less ↑';
  });

  if (hasIO && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const io = new IntersectionObserver((entries) => entries.forEach((e) => {
      if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); }
    }), { rootMargin: '0px 0px -6% 0px' });
    document.querySelectorAll('.band > .wrap > *').forEach((el) => {
      // The sticky card and the price card must not sit inside a moving parent
      if (el.matches('.split, .proof-more')) return;
      el.classList.add('rise');
      io.observe(el);
    });
  }
})();
