/**
 * The Gurukul of AI — main.js
 * Handles: custom cursor, nav scroll state, scroll reveal, stat counters,
 *          course video loading, smooth anchor scroll
 */

(function () {
  'use strict';

  // =========================================================================
  // CUSTOM CURSOR
  // Only activates on devices with a precise pointer (mouse), not touch.
  // =========================================================================
  const cursor = document.getElementById('cursor');

  if (cursor && window.matchMedia('(pointer: fine)').matches) {
    let mouseX = 0;
    let mouseY = 0;

    document.addEventListener('mousemove', (e) => {
      mouseX = e.clientX;
      mouseY = e.clientY;
      cursor.style.left = mouseX + 'px';
      cursor.style.top  = mouseY + 'px';
    });

    // Elements that trigger the expanded cursor state
    const hoverTargets = document.querySelectorAll(
      'a, button, .stat-card, .learn-card, .course-card, .testimonial-card, .tool-pill'
    );

    hoverTargets.forEach((el) => {
      el.addEventListener('mouseenter', () => cursor.classList.add('hover'));
      el.addEventListener('mouseleave', () => cursor.classList.remove('hover'));
    });

  } else if (cursor) {
    // Touch device — hide the cursor element entirely
    cursor.style.display = 'none';
  }

  // =========================================================================
  // NAV SCROLL STATE
  // Adds .scrolled class when page scrolls past 40px, enabling the
  // frosted-glass blur effect and mist border.
  // =========================================================================
  const nav = document.getElementById('nav');

  function updateNav() {
    if (!nav) return;
    if (window.scrollY > 40) {
      nav.classList.add('scrolled');
    } else {
      nav.classList.remove('scrolled');
    }
  }

  window.addEventListener('scroll', updateNav, { passive: true });
  updateNav(); // Run once on load in case page is already scrolled

  // =========================================================================
  // SCROLL REVEAL
  // Uses IntersectionObserver to trigger .visible on .reveal elements.
  // Falls back to making everything visible on older browsers.
  // =========================================================================
  const revealEls = document.querySelectorAll('.reveal');

  if ('IntersectionObserver' in window && revealEls.length > 0) {
    const observer = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            entry.target.classList.add('visible');
            observer.unobserve(entry.target); // Fire once only
          }
        });
      },
      { threshold: 0.12, rootMargin: '0px 0px -40px 0px' }
    );

    revealEls.forEach((el) => observer.observe(el));

  } else {
    // Fallback: immediately show all elements
    revealEls.forEach((el) => el.classList.add('visible'));
  }

  // =========================================================================
  // STAT COUNTER ANIMATION
  // Counts up founder stat numbers when they scroll into view.
  // Parses the suffix (e.g. "K+", "+") and animates the numeric part.
  // =========================================================================
  const statNums = document.querySelectorAll('.founder-stat-num');

  function animateCounter(el) {
    const original = el.textContent.trim();
    const match = original.match(/^(\d+)(.*)/);
    if (!match) return;

    const target   = parseInt(match[1], 10);
    const suffix   = match[2];
    const duration = 1600;
    const start    = performance.now();

    el.textContent = '0' + suffix;

    function tick(now) {
      const progress = Math.min((now - start) / duration, 1);
      const eased    = 1 - Math.pow(1 - progress, 3); // ease-out cubic
      el.textContent = Math.round(eased * target) + suffix;
      if (progress < 1) requestAnimationFrame(tick);
    }

    requestAnimationFrame(tick);
  }

  if ('IntersectionObserver' in window && statNums.length > 0) {
    const counterObserver = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            animateCounter(entry.target);
            counterObserver.unobserve(entry.target);
          }
        });
      },
      { threshold: 0.6 }
    );
    statNums.forEach((el) => counterObserver.observe(el));
  }

  // =========================================================================
  // COURSE VIDEO
  // The YouTube player is about 1 MB, so it is not part of the first load.
  // It loads on the visitor's first scroll, tap or key press (or as soon as
  // the card is on screen), which is before they can reach the video. A tap
  // on the play button before then loads it and starts playing.
  // =========================================================================
  const videoBoxes = document.querySelectorAll('.course-video[data-embed]');

  function loadVideo(box, autoplay) {
    if (box.dataset.loaded) return;
    box.dataset.loaded = '1';
    const frame = document.createElement('iframe');
    frame.src = box.dataset.embed + (autoplay ? '?autoplay=1' : '');
    frame.title = box.dataset.title || '';
    frame.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
    frame.allowFullscreen = true;
    box.appendChild(frame);
    const btn = box.querySelector('.course-video-play');
    if (btn) btn.remove();
  }

  if (videoBoxes.length > 0) {
    const triggers = ['scroll', 'wheel', 'touchstart', 'pointerdown', 'keydown'];
    let videoObserver = null;

    const loadAll = (e) => {
      // A press on the play button is handled by its click (with autoplay).
      if (e && e.target && e.target.closest && e.target.closest('.course-video-play')) return;
      videoBoxes.forEach((box) => loadVideo(box, false));
      triggers.forEach((t) => window.removeEventListener(t, loadAll));
      if (videoObserver) videoObserver.disconnect();
    };

    videoBoxes.forEach((box) => {
      const btn = box.querySelector('.course-video-play');
      if (btn) btn.addEventListener('click', () => loadVideo(box, true));
    });
    triggers.forEach((t) => window.addEventListener(t, loadAll, { passive: true }));

    if ('IntersectionObserver' in window) {
      videoObserver = new IntersectionObserver((entries) => {
        if (entries.some((entry) => entry.isIntersecting)) loadAll();
      });
      videoBoxes.forEach((box) => videoObserver.observe(box));
    }
  }

  // =========================================================================
  // SMOOTH ANCHOR SCROLL
  // Accounts for fixed nav height so sections aren't hidden behind the nav.
  // =========================================================================
  document.querySelectorAll('a[href^="#"]').forEach((anchor) => {
    anchor.addEventListener('click', (e) => {
      const href = anchor.getAttribute('href');
      if (href === '#' || href === '#0') return;

      const target = document.querySelector(href);
      if (!target) return;

      e.preventDefault();

      const navHeight = nav ? nav.offsetHeight : 0;
      const targetTop = target.getBoundingClientRect().top + window.scrollY;
      const scrollTo  = targetTop - navHeight - 16; // 16px breathing room

      window.scrollTo({ top: scrollTo, behavior: 'smooth' });
    });
  });

})();
