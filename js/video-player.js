/* ==========================================================================
   VSL player: muted preview, "Click for sound", and a seek bar you can drag.
   Used by /ai-video-editing-masterclass/, /masterclass-with-vsl/ and -2/.
   Markup: [data-vp] with data-len (seconds) and data-sheets (preview frames).
   While dragging, small frames (one per second) are drawn over the video, so
   the picture follows the finger without waiting for the network.
   ========================================================================== */
(function () {
  'use strict';

  const box = document.querySelector('[data-vp]');
  if (!box) return;
  const $ = (s) => box.querySelector(s);
  const v = $('video');
  const seekBar = $('.vp-seek');
  const tip = $('.vp-tip');
  const tipPic = $('.vp-tip canvas');
  const tipTime = $('.vp-tip span');
  const cover = $('.vp-cover');
  const clock = $('.vp-time');
  const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches || !!(navigator.connection && navigator.connection.saveData);
  const length = () => (isFinite(v.duration) && v.duration) || Number(box.dataset.len);
  const clamp = (n, a, b) => Math.min(b, Math.max(a, n));
  const fmt = (t) => `${Math.floor(t / 60)}:${String(Math.floor(t % 60)).padStart(2, '0')}`;
  const play = () => v.play().catch(() => {});

  let scrubbing = false;
  let resume = false;  // was it playing when the drag began?
  let moved = false;   // they picked a spot themselves, so sound doesn't restart it
  let target = 0;      // where the drag is
  let queued = null;   // next seek, once the current one is done
  let holdTimer = 0;
  let hideTimer = 0;
  let pointer = 'mouse';

  /* ---------- Preview frames, one per second ----------
     Sheet 0 is all of them, tiny (13 across), loaded once the video is running so the
     first drag always has a picture. Sheets 1 to 4 are sharper (8 x 5), loaded on first use. */
  const W = 384;
  const H = 216;
  const COLS = 8;
  const PER = 40;
  const count = Math.ceil(Number(box.dataset.len));
  const sheets = [];
  let mini = null;
  const loadMini = () => {
    if (mini) return;
    mini = new Image();
    mini.src = `${box.dataset.sheets}0.webp`;
  };
  let loading = false;
  const loadSheets = () => {
    if (loading) return;
    loading = true;
    loadMini();
    const here = Math.floor(v.currentTime / PER);
    const order = [...Array(Math.ceil(count / PER)).keys()].sort((a, b) => Math.abs(a - here) - Math.abs(b - here));
    order.reduce((wait, n) => wait.then(() => {
      const img = new Image();
      img.src = `${box.dataset.sheets}${n + 1}.webp`;
      return img.decode().then(() => { sheets[n] = img; }).catch(() => {});
    }), Promise.resolve());
  };
  const draw = (canvas, t) => {
    const i = clamp(Math.round(t), 0, count - 1);
    const img = sheets[Math.floor(i / PER)];
    const ctx = canvas.getContext('2d');
    if (!img) {
      if (!mini || !mini.naturalWidth) return false;
      ctx.drawImage(mini, (i % 13) * 176, Math.floor(i / 13) * 99, 176, 99, 0, 0, canvas.width, canvas.height);
      return true;
    }
    const n = i % PER;
    ctx.drawImage(img, (n % COLS) * W, Math.floor(n / COLS) * H, W, H, 0, 0, canvas.width, canvas.height);
    return true;
  };

  /* ---------- Bar and clock ---------- */
  let shown = -1;
  const paint = (t) => {
    seekBar.style.setProperty('--p', clamp(t / length(), 0, 1).toFixed(5));
    const s = Math.floor(t);
    if (s === shown) return;
    shown = s;
    clock.textContent = `${fmt(t)} / ${fmt(length())}`;
    seekBar.setAttribute('aria-valuenow', s);
    seekBar.setAttribute('aria-valuetext', `${fmt(t)} of ${fmt(length())}`);
  };
  let raf = 0;
  const tick = () => {
    if (!scrubbing) paint(v.currentTime);
    raf = v.paused ? 0 : requestAnimationFrame(tick);
  };
  const moveTip = (t) => {
    tipTime.textContent = fmt(t);
    const w = seekBar.clientWidth;
    const half = tip.offsetWidth / 2;
    tip.style.transform = `translateX(${clamp((t / length()) * w, half - 6, w - half + 6) - half}px)`;
  };

  /* ---------- Controls: show on touch or mouse, fade while it plays ---------- */
  const hide = () => { clearTimeout(hideTimer); box.classList.remove('is-active'); };
  const show = () => {
    box.classList.add('is-active');
    clearTimeout(hideTimer);
    hideTimer = setTimeout(() => { if (!scrubbing) hide(); }, 2600);
  };

  /* ---------- Seeking ---------- */
  const seek = (t) => {
    if (v.seeking) { queued = t; return; }
    queued = null;
    v.currentTime = t;
  };
  const scrubTo = (t) => {
    target = clamp(t, 0, length() - 0.2);
    paint(target);
    moveTip(target);
    clearTimeout(holdTimer);
    if (draw(cover, target)) {
      box.classList.add('is-covered');
      holdTimer = setTimeout(() => seek(target), 140); // resting on a spot brings in the sharp frame
    } else {
      seek(target);
    }
  };
  const beginScrub = () => {
    if (scrubbing) return;
    scrubbing = true;
    moved = true;
    resume = !v.paused;
    box.classList.add('is-scrubbing');
    v.pause();
  };
  const endScrub = () => {
    if (!scrubbing) return;
    scrubbing = false;
    clearTimeout(holdTimer);
    // Go straight there: don't wait for an earlier seek that is still loading
    queued = null;
    if (!(v.seeking && Math.abs(v.currentTime - target) < 0.05)) v.currentTime = target;
    if (resume) play();
    box.classList.remove('is-scrubbing');
    moveTip(target); // its width changes back
    show();
  };
  v.addEventListener('seeked', () => {
    if (queued !== null) seek(queued);
    else if (Math.abs(v.currentTime - target) < 0.3) box.classList.remove('is-covered');
  });

  // A finger that moves up or down still scrolls the page (touch-action: pan-y in the CSS).
  let down = null;
  const at = (x) => {
    const r = seekBar.getBoundingClientRect();
    return ((x - r.left) / r.width) * length();
  };
  seekBar.addEventListener('pointerdown', (e) => {
    if (e.button) return;
    loadSheets();
    const r = seekBar.getBoundingClientRect();
    const knob = r.left + (v.currentTime / length()) * r.width;
    // Grabbing the knob off-centre doesn't make it jump
    down = { id: e.pointerId, x: e.clientX, off: Math.abs(e.clientX - knob) < 22 ? knob - e.clientX : 0 };
    seekBar.setPointerCapture(e.pointerId);
    box.classList.add('is-held');
    show();
    if (e.pointerType === 'mouse') { beginScrub(); scrubTo(at(e.clientX + down.off)); }
  });
  seekBar.addEventListener('pointermove', (e) => {
    if (down && e.pointerId === down.id) {
      if (!scrubbing && Math.abs(e.clientX - down.x) < 3) return;
      beginScrub();
      scrubTo(at(e.clientX + down.off));
    } else if (e.pointerType === 'mouse') {
      loadSheets();
      const t = clamp(at(e.clientX), 0, length());
      tip.classList.toggle('has-pic', draw(tipPic, t));
      moveTip(t);
    }
  });
  const release = (e) => {
    if (!down || e.pointerId !== down.id) return;
    if (!scrubbing && e.type === 'pointerup') { beginScrub(); scrubTo(at(e.clientX + down.off)); }
    down = null;
    box.classList.remove('is-held');
    endScrub();
  };
  seekBar.addEventListener('pointerup', release);
  seekBar.addEventListener('pointercancel', release);
  seekBar.addEventListener('keydown', (e) => {
    const step = { ArrowLeft: -5, ArrowDown: -5, ArrowRight: 5, ArrowUp: 5 }[e.key];
    if (!step) return;
    e.preventDefault();
    moved = true;
    target = clamp((queued === null ? v.currentTime : queued) + step, 0, length() - 0.2);
    paint(target);
    seek(target);
    show();
  });

  /* ---------- Play, sound, full screen ---------- */
  const toggle = () => { if (v.paused) play(); else v.pause(); };
  // First visit plays muted. Turning the sound on starts from the top, and then it
  // plays once, so the pitch doesn't start over by itself.
  const soundOn = () => {
    v.muted = false;
    v.loop = false;
    if (!moved) v.currentTime = 0;
    play();
    loadSheets();
  };
  const press = () => (v.muted ? soundOn() : toggle());
  box.addEventListener('pointerdown', (e) => { pointer = e.pointerType; }, true);
  box.addEventListener('pointermove', (e) => { if (e.pointerType === 'mouse') show(); });
  box.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse' && !scrubbing) hide(); });
  v.addEventListener('click', () => {
    // On a phone a tap brings up the controls; a mouse click plays or pauses
    if (pointer === 'mouse' || v.muted || v.paused) press();
    else if (box.classList.contains('is-active')) hide();
    else show();
  });
  $('.vp-sound').addEventListener('click', soundOn);
  $('.vp-big').addEventListener('click', press);
  $('.vp-toggle').addEventListener('click', toggle);
  $('.vp-mute').addEventListener('click', () => { v.muted = !v.muted; if (!v.muted) v.loop = false; show(); });
  $('.vp-full').addEventListener('click', () => {
    // iPhones can only go full screen on the video itself
    if (document.fullscreenElement) document.exitFullscreen();
    else if (box.requestFullscreen) {
      box.requestFullscreen()
        .then(() => screen.orientation && screen.orientation.lock && screen.orientation.lock('landscape'))
        .catch(() => {});
    } else if (v.webkitEnterFullscreen) v.webkitEnterFullscreen();
  });

  const sync = () => {
    if (!scrubbing) box.classList.toggle('is-playing', !v.paused);
    if (!v.paused && !raf) raf = requestAnimationFrame(tick);
  };
  v.addEventListener('play', sync);
  v.addEventListener('pause', sync);
  v.addEventListener('volumechange', () => box.classList.toggle('is-muted', v.muted));
  v.addEventListener('loadedmetadata', () => { shown = -1; paint(v.currentTime); });
  v.addEventListener('waiting', () => box.classList.add('is-waiting'));
  ['playing', 'pause', 'canplay'].forEach((n) => v.addEventListener(n, () => box.classList.remove('is-waiting')));
  v.addEventListener('timeupdate', loadMini, { once: true });
  v.addEventListener('playing', () => { if (!scrubbing && !v.seeking) box.classList.remove('is-covered'); });
  box.classList.toggle('is-muted', v.muted);
  paint(0);
  sync(); // autoplay can start before this script runs

  /* ---------- Muted preview: only runs (and only uses data) while on screen ---------- */
  if (still) {
    v.removeAttribute('autoplay');
    v.pause();
  } else if ('IntersectionObserver' in window) {
    let autoPaused = true;
    new IntersectionObserver(([e]) => {
      if (!v.muted || scrubbing) return;
      if (e.isIntersecting && autoPaused) { autoPaused = false; play(); }
      else if (!e.isIntersecting && !v.paused) { autoPaused = true; v.pause(); }
    }, { threshold: 0.25 }).observe(box);
  } else {
    play();
  }
  // Going to book, or starting another video with sound, pauses this one.
  document.addEventListener('click', (e) => { if (!v.muted && e.target.closest('.js-pay, a[href="#pricing"]')) v.pause(); });
  document.addEventListener('play', (e) => { if (e.target !== v && !e.target.muted && !v.muted) v.pause(); }, true);
})();
