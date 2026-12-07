/* Sticky booking button (.mc-bar): steps aside while one of the page's own buttons is on
   screen, so two never sit on top of each other. Starts hidden (is-off in the HTML).
   Used by /ai-video-editing-masterclass/ and /masterclass-with-vsl/. Not on /masterclass/. */
(function () {
  'use strict';
  const bar = document.querySelector('.mc-bar');
  if (!bar) return;
  if (!('IntersectionObserver' in window)) { bar.classList.remove('is-off'); return; }
  const onScreen = new Set();
  const io = new IntersectionObserver((entries) => {
    entries.forEach((e) => onScreen[e.isIntersecting ? 'add' : 'delete'](e.target));
    bar.classList.toggle('is-off', onScreen.size > 0);
  });
  document.querySelectorAll('main .cta, main .mc-cta').forEach((b) => io.observe(b));
})();
