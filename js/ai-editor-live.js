/* AI EDITOR LIVE page (/ai-editor-live/): booking bar, "see more" and scroll reveal.
   Prices, dates and checkout come from js/masterclass.js; the VSL and looping clips from js/ai-video-editing.js. */
(function () {
  'use strict';
  const $ = (s) => document.querySelector(s);
  const hasIO = 'IntersectionObserver' in window;

  // The bar steps aside whenever one of the page's own buttons is on screen, so two never overlap.
  // Laptops also wait until the first button has been scrolled past, to keep the video clear.
  const dock = $('.dock');
  if (hasIO) {
    const hero = $('#hero-cta');
    const phone = window.matchMedia('(max-width: 720px)');
    const onScreen = new Set();
    const update = () => dock.classList.toggle('is-on', !onScreen.size && (phone.matches || hero.getBoundingClientRect().top < 0));
    const io = new IntersectionObserver((entries) => {
      entries.forEach((e) => onScreen[e.isIntersecting ? 'add' : 'delete'](e.target));
      update();
    }, { rootMargin: '0px 0px 20px 0px' });
    document.querySelectorAll('main .buy').forEach((b) => io.observe(b));
    phone.addEventListener('change', update);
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
