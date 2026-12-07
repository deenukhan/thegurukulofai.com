/* ==========================================================================
   AI VIDEO EDITING page — behaviour that is only on this page.
   Prices, dates, count-ups, the booking bar and the checkout pop-up all
   come from js/masterclass.js (loaded first).
   ========================================================================== */
(function () {
  'use strict';

  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const saveData = !!(navigator.connection && navigator.connection.saveData);
  const still = reduceMotion || saveData;
  const $ = (s, root = document) => root.querySelector(s);
  const $$ = (s, root = document) => [...root.querySelectorAll(s)];
  const hasIO = 'IntersectionObserver' in window;
  const fmt = (t) => `${Math.floor(t / 60)}:${String(Math.floor(t % 60)).padStart(2, '0')}`;

  /* ---------- Video frames: blurred backdrop + poster + lazy muted loop ---------- */
  const frames = $$('.vframe[data-poster]');
  frames.forEach((f) => {
    const bg = document.createElement('img');
    bg.className = 'vf-bg';
    bg.alt = '';
    bg.loading = 'lazy';
    bg.decoding = 'async';
    bg.src = f.dataset.poster;
    const poster = bg.cloneNode();
    poster.className = 'vf-poster';
    const v = document.createElement('video');
    v.className = 'vf-video';
    v.muted = true;
    v.loop = true;
    v.playsInline = true;
    v.setAttribute('playsinline', '');
    v.preload = 'none';
    v.addEventListener('playing', () => f.classList.add('is-ready'));
    f.prepend(bg, poster, v);
    f.vfVideo = v;
  });
  const startFrame = (f) => {
    const v = f.vfVideo;
    if (!v || still) return;
    if (!v.src) v.src = f.dataset.src;
    v.play().catch(() => {});
  };
  const stopFrame = (f) => { if (f.vfVideo && f.vfVideo.src) f.vfVideo.pause(); };

  // Tap-to-play tiles (client reels) only load when tapped; the rest loop while on screen.
  const autoFrames = frames.filter((f) => !f.hasAttribute('data-play') && !f.closest('[data-carousel]') && !f.closest('[data-studio]'));
  if (hasIO) {
    const io = new IntersectionObserver((entries) => {
      entries.forEach((e) => (e.isIntersecting ? startFrame(e.target) : stopFrame(e.target)));
    }, { threshold: 0.2 });
    autoFrames.forEach((f) => io.observe(f));
  }

  $$('.vframe[data-play]').forEach((f) => {
    f.addEventListener('click', () => {
      const v = f.vfVideo;
      if (!v.src) v.src = f.dataset.src;
      if (v.paused) {
        // Only one reel plays with sound at a time
        $$('.vframe[data-play]').forEach((o) => { if (o !== f && o.vfVideo.src) { o.vfVideo.pause(); o.classList.remove('is-playing'); } });
        v.muted = false;
        v.loop = false;
        v.play().catch(() => {});
        f.classList.add('is-playing');
      } else {
        v.pause();
        f.classList.remove('is-playing');
      }
    });
  });

  /* ---------- VSL player (also on /masterclass-with-vsl/ and /masterclass-with-vsl-2/) ---------- */
  const film = $('[data-film]');
  if (film) {
    const v = $('video', film);
    const track = $('.film-track', film);
    const time = $('.film-time', film);
    const toggle = () => { if (v.paused) v.play().catch(() => {}); else v.pause(); };
    // First visit: plays muted. "Click for sound" turns it on and starts from the top.
    // With sound it plays once, so the pitch doesn't start over by itself.
    const soundOn = () => {
      v.muted = false;
      v.loop = false;
      v.currentTime = 0;
      v.play().catch(() => {});
    };
    film.classList.toggle('is-muted', v.muted);
    film.classList.toggle('is-playing', !v.paused); // autoplay can start before this script runs
    if (still) {
      v.removeAttribute('autoplay');
      v.pause();
    } else if (hasIO) {
      // The muted preview only runs (and only uses data) while it is on screen.
      let autoPaused = true;
      new IntersectionObserver(([e]) => {
        if (!v.muted) return;
        if (e.isIntersecting && autoPaused) { autoPaused = false; v.play().catch(() => {}); }
        else if (!e.isIntersecting && !v.paused) { autoPaused = true; v.pause(); }
      }, { threshold: 0.25 }).observe(film);
    } else {
      v.play().catch(() => {});
    }
    // Going to book, or starting another video with sound, pauses this one.
    document.addEventListener('click', (e) => { if (!v.muted && e.target.closest('.js-pay, a[href="#pricing"]')) v.pause(); });
    document.addEventListener('play', (e) => { if (e.target !== v && !e.target.muted && !v.muted) v.pause(); }, true);
    $('.film-sound', film).addEventListener('click', soundOn);
    $('.film-play', film).addEventListener('click', () => (v.muted ? soundOn() : toggle()));
    $('.film-toggle', film).addEventListener('click', toggle);
    v.addEventListener('click', () => (v.muted ? soundOn() : toggle()));
    v.addEventListener('play', () => film.classList.add('is-playing'));
    v.addEventListener('pause', () => film.classList.remove('is-playing'));
    v.addEventListener('volumechange', () => film.classList.toggle('is-muted', v.muted));
    v.addEventListener('loadedmetadata', () => { time.textContent = fmt(v.duration); });
    v.addEventListener('timeupdate', () => {
      if (!v.duration) return;
      track.style.setProperty('--p', `${(v.currentTime / v.duration) * 100}%`);
      time.textContent = fmt(v.currentTime);
    });
    $('.film-mute', film).addEventListener('click', () => { v.muted = !v.muted; if (!v.muted) v.loop = false; });
    $('.film-full', film).addEventListener('click', () => {
      // iPhones can only go full screen on the video itself
      if (document.fullscreenElement) document.exitFullscreen();
      else if (film.requestFullscreen) {
        film.requestFullscreen()
          .then(() => screen.orientation && screen.orientation.lock && screen.orientation.lock('landscape'))
          .catch(() => {});
      } else if (v.webkitEnterFullscreen) v.webkitEnterFullscreen();
    });
    track.addEventListener('click', (e) => {
      if (!v.duration) return;
      const r = track.getBoundingClientRect();
      v.currentTime = ((e.clientX - r.left) / r.width) * v.duration;
    });
  }

  /* ---------- Your AI Editor at Work ---------- */
  const editor = $('[data-editor]');
  if (editor) {
    const stage = $('.af-stage', editor);
    const steps = $$('.af-step', editor);
    const indicators = $$('.af-indicator', editor);
    const statusText = $('.af-status-text', editor);
    const statusPct = $('.af-status-pct', editor);
    const statusBar = $('.af-status-bar', editor);
    const playhead = $('.af-playhead', editor);
    const LABELS = ['', 'Importing footage', 'Reading transcript', 'Finding bad takes'];
    const STEP = 2200;
    const HOLD = 3600;
    let step = 0;
    let t0 = 0;
    let raf = 0;
    let running = false;

    const show = (n) => {
      step = n;
      stage.dataset.step = String(n);
      steps.forEach((li, i) => {
        li.classList.toggle('is-done', i + 1 < n || n === 8);
        li.classList.toggle('is-active', i + 1 === n);
      });
      if (LABELS[n]) statusText.textContent = LABELS[n];
      t0 = performance.now();
    };
    const frame = (now) => {
      const dur = step === 7 ? HOLD : step === 0 ? 900 : STEP;
      const p = Math.min(1, (now - t0) / dur);
      if (step >= 1 && step <= 7) indicators[step - 1].style.setProperty('--p', Math.min(1, (now - t0) / STEP).toFixed(3));
      if (step >= 1 && step <= 3) {
        statusPct.textContent = `${Math.round(p * 100)}%`;
        statusBar.style.setProperty('--sp', `${p * 100}%`);
      }
      // The playhead sweeps the whole timeline once per loop
      const loop = 900 + STEP * 6 + HOLD;
      const elapsed = step === 0 ? (now - t0) : 900 + (step - 1) * STEP + (now - t0);
      playhead.style.setProperty('--ph', Math.min(1, elapsed / loop).toFixed(4));
      if (p >= 1) show(step >= 7 ? 0 : step + 1);
      if (running) raf = requestAnimationFrame(frame);
    };
    const start = () => { if (running) return; running = true; t0 = performance.now(); raf = requestAnimationFrame(frame); };
    const stop = () => { running = false; cancelAnimationFrame(raf); };

    $$('[data-go]', editor).forEach((b) => b.addEventListener('click', () => show(Number(b.dataset.go))));

    if (reduceMotion) {
      show(7);
      steps.forEach((li) => { li.classList.add('is-done'); li.classList.remove('is-active'); });
    } else {
      show(0);
      if (hasIO) new IntersectionObserver(([e]) => (e.isIntersecting ? start() : stop()), { threshold: 0.25 }).observe(editor);
      else start();
    }
  }

  /* ---------- Terminal: types the prompt, then ticks off the log ---------- */
  const term = $('[data-term]');
  if (term && !reduceMotion && hasIO) {
    const typed = $('.term-typed', term);
    const full = typed.dataset.text;
    const lines = $$('.term-log li', term);
    term.classList.add('is-live');
    typed.textContent = '';
    const io = new IntersectionObserver(([e]) => {
      if (!e.isIntersecting) return;
      io.disconnect();
      typed.classList.add('is-typing');
      let i = 0;
      const type = () => {
        typed.textContent = full.slice(0, ++i);
        if (i < full.length) { setTimeout(type, 22); return; }
        typed.classList.remove('is-typing');
        lines.forEach((li, k) => setTimeout(() => li.classList.add('is-in'), 450 + k * 520));
      };
      setTimeout(type, 300);
    }, { threshold: 0.4 });
    io.observe(term);
  }

  /* ---------- Style carousel: a slow endless drift, the centre tile lit ---------- */
  const track = $('[data-carousel]');
  if (track) {
    const tiles = $$('.style-tile', track);
    const tileFrames = tiles.map((t) => $('.vframe', t));
    let visible = false;
    if (hasIO) {
      new IntersectionObserver(([e]) => {
        visible = e.isIntersecting;
        tileFrames.forEach((f) => (visible ? startFrame(f) : stopFrame(f)));
      }, { threshold: 0.1 }).observe(track);
    }
    if (!reduceMotion) {
      track.classList.add('is-looping');
      const GAP = () => (window.innerWidth <= 600 ? 18 : 24);
      let offset = 0;
      let last = performance.now();
      let paused = false;
      const pause = () => { paused = true; };
      const resume = () => { paused = false; last = performance.now(); };
      track.addEventListener('mouseenter', pause);
      track.addEventListener('mouseleave', resume);
      track.addEventListener('touchstart', pause, { passive: true });
      track.addEventListener('touchend', () => setTimeout(resume, 1500));
      const tick = (now) => {
        const dt = Math.min(64, now - last);
        last = now;
        const W = track.clientWidth;
        const tw = tiles[0].offsetWidth;
        const step = tw + GAP();
        const total = step * tiles.length;
        const speed = (window.innerWidth <= 600 ? 52 : 44) / 1000;
        if (!paused && visible) offset = (offset + dt * speed) % total;
        let best = null;
        let bestD = Infinity;
        tiles.forEach((tile, i) => {
          // Distance of this tile from the centre, wrapped onto an endless loop
          const pos = (((i * step - offset + total / 2) % total) + total) % total - total / 2;
          tile.style.transform = `translateX(${pos + (W - tw) / 2}px)`;
          const d = Math.abs(pos);
          if (d < bestD) { bestD = d; best = tile; }
        });
        tiles.forEach((t) => t.classList.toggle('is-featured', t === best));
        requestAnimationFrame(tick);
      };
      requestAnimationFrame(tick);
    }
  }

  /* ---------- Before / after slider: sweeps gently until someone touches it ---------- */
  const studio = $('[data-studio]');
  if (studio) {
    const slider = $('.studio-slider', studio);
    const [beforeF, afterF] = $$('.vframe', studio);
    let touched = false;
    const set = (v) => studio.style.setProperty('--split', `${v}%`);
    slider.addEventListener('input', () => { touched = true; set(slider.value); });
    if (hasIO) {
      new IntersectionObserver(([e]) => {
        [beforeF, afterF].forEach((f) => (e.isIntersecting ? startFrame(f) : stopFrame(f)));
      }, { threshold: 0.2 }).observe(studio);
    }
    // Keep the two clips in step: the finished reel is the clock
    const a = afterF.vfVideo;
    const b = beforeF.vfVideo;
    a.addEventListener('timeupdate', () => { if (b.src && Math.abs(b.currentTime - a.currentTime) > 0.15) b.currentTime = a.currentTime; });
    if (!reduceMotion) {
      const t0 = performance.now();
      const sweep = (now) => {
        if (touched) return;
        const v = 50 + Math.sin((now - t0) / 1400) * 22;
        set(v.toFixed(2));
        slider.value = v;
        requestAnimationFrame(sweep);
      };
      requestAnimationFrame(sweep);
    }
  }
})();
