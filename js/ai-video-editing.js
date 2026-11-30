/* ==========================================================================
   AI VIDEO EDITING page — behaviour that is only on this page.
   Prices, dates, the countdown, the reel strip, the booking bar and the
   checkout pop-up all come from js/masterclass.js (loaded first).
   ========================================================================== */
(function () {
  'use strict';

  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const saveData = navigator.connection && navigator.connection.saveData;
  const $ = (s, root = document) => root.querySelector(s);
  const $$ = (s, root = document) => [...root.querySelectorAll(s)];
  const hasIO = 'IntersectionObserver' in window;

  /* ---------- Hero reel: muted loop, tap for sound ---------- */
  const player = $('[data-player]');
  if (player) {
    const video = $('video', player);
    const sound = $('.cc-player-sound', player);
    if (reduceMotion || saveData) { video.removeAttribute('autoplay'); video.pause(); }
    const label = $('span', sound);
    sound.addEventListener('click', () => {
      video.muted = !video.muted;
      if (!video.muted) {
        video.currentTime = 0;
        video.play().catch(() => {});
      }
      sound.setAttribute('aria-pressed', String(!video.muted));
      label.textContent = video.muted ? 'Tap for sound' : 'Sound on';
    });
    if (hasIO) {
      new IntersectionObserver(([e]) => {
        if (e.isIntersecting) { if (!reduceMotion && !saveData) video.play().catch(() => {}); }
        else video.pause();
      }, { threshold: 0.25 }).observe(player);
    }
  }

  /* ---------- Raw vs edited: load and loop only while on screen ---------- */
  const pairVideos = $$('.cc-pair video');
  if (pairVideos.length && hasIO && !reduceMotion && !saveData) {
    const pair = $('.cc-pair');
    new IntersectionObserver(([e]) => {
      pairVideos.forEach((v) => {
        if (e.isIntersecting) {
          if (!v.src) v.src = v.dataset.src;
          v.play().catch(() => {});
        } else if (v.src) v.pause();
      });
    }, { threshold: 0.2 }).observe(pair);
  }

  /* ---------- Your AI editor at work: steps play by themselves ---------- */
  const editor = $('[data-editor]');
  if (editor) {
    const buttons = $$('.cc-steps button', editor);
    const tracks = $$('.cc-track', editor);
    const stepsList = $('.cc-steps', editor);
    const STEP_MS = 2400;
    const LAST = buttons.length - 1;
    let at = 0;
    let timer = null;
    let started = 0;
    let raf = null;

    // Clip delays so each lane fills from left to right
    tracks.forEach((t) => $$('i', t).forEach((clip, i) => clip.style.setProperty('--i', i)));

    const show = (n) => {
      at = n;
      editor.dataset.at = String(n);
      buttons.forEach((b, i) => {
        b.classList.toggle('is-active', i === n);
        b.classList.toggle('is-done', i < n);
        b.setAttribute('aria-selected', String(i === n));
      });
      // Track k turns on at step k (transcript at 1 … sound at 5)
      tracks.forEach((t) => t.classList.toggle('is-on', Number(t.dataset.track) <= n));
      // Keep the active step visible on phones, where the list scrolls sideways
      const active = buttons[n];
      if (stepsList.scrollWidth > stepsList.clientWidth) {
        stepsList.scrollTo({ left: active.parentElement.offsetLeft - 14, behavior: reduceMotion ? 'auto' : 'smooth' });
      }
    };

    const ring = () => {
      const p = Math.min(1, (performance.now() - started) / STEP_MS);
      const active = buttons[at];
      if (active) active.style.setProperty('--p', p.toFixed(3));
      if (p < 1) raf = requestAnimationFrame(ring);
    };

    const schedule = () => {
      clearTimeout(timer);
      cancelAnimationFrame(raf);
      started = performance.now();
      if (!reduceMotion) raf = requestAnimationFrame(ring);
      // Hold the finished state a little longer, then start again
      timer = setTimeout(() => {
        show(at >= LAST ? 0 : at + 1);
        schedule();
      }, at === LAST ? STEP_MS * 2.2 : STEP_MS);
    };

    const stop = () => { clearTimeout(timer); cancelAnimationFrame(raf); timer = null; };

    buttons.forEach((b, i) => b.addEventListener('click', () => {
      show(i);
      if (!reduceMotion) schedule();
    }));

    show(0);
    if (reduceMotion) {
      show(LAST);
    } else if (hasIO) {
      new IntersectionObserver(([e]) => {
        if (e.isIntersecting) { if (!timer) schedule(); }
        else stop();
      }, { threshold: 0.35 }).observe(editor);
    } else {
      schedule();
    }
  }

  /* ---------- Small counters (Vault numbers) count up once ---------- */
  if (!reduceMotion && hasIO) {
    $$('[data-up]').forEach((el) => {
      const target = Number(el.dataset.up);
      el.textContent = '0';
      const io = new IntersectionObserver(([e]) => {
        if (!e.isIntersecting) return;
        io.disconnect();
        const t0 = performance.now();
        const step = (now) => {
          const p = Math.min(1, (now - t0) / 1400);
          el.textContent = String(Math.round(target * (1 - (1 - p) ** 3)));
          if (p < 1) requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
      }, { threshold: 0.6 });
      io.observe(el);
    });
  }

  /* ---------- Scroll reveal ---------- */
  const revealEls = $$([
    '.cc-block > *', '.cc-band > .cc-wrap > .cc-h2', '.cc-enroll', '.cc-quotes--three .cc-quote',
    '.cc-wall .cc-quote', '.cc-plan li', '.cc-vault li', '.cc-faq details', '.cc-letter > *',
    '.cc-teacher-photo', '.cc-teacher-strip li', '.cc-promise', '.cc-seam-card',
  ].join(','));
  if (hasIO && !reduceMotion) {
    revealEls.forEach((el) => el.classList.add('cc-reveal'));
    const io = new IntersectionObserver((entries) => {
      entries.forEach((e) => {
        if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); }
      });
    }, { rootMargin: '0px 0px 12% 0px' });
    revealEls.forEach((el) => io.observe(el));
  }
})();
