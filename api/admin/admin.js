/*
  The dashboard's only script. Every menu click loads a new page, which would start the
  sidebar menu scrolled to the top again. This keeps the menu where it was, and makes sure
  the page you are on is visible in it. It runs straight after the sidebar is drawn, so the
  menu never shows at the top first. Without it, the dashboard works the same.
*/
(function () {
  var nav = document.querySelector('.side .nav');
  if (!nav) return;
  var KEY = 'tg-admin-nav';

  // Only when the menu scrolls on its own (not the phone menu, which is hidden or unrolled).
  function scrolls() { return nav.scrollHeight > nav.clientHeight + 1; }

  if (scrolls()) {
    try {
      var saved = sessionStorage.getItem(KEY);
      if (saved !== null) nav.scrollTop = parseInt(saved, 10) || 0;
    } catch (e) { /* private mode: start at the top */ }

    // The page you are on stays in view, with a little room around it.
    var on = nav.querySelector('.nav-item.on');
    if (on) {
      var box = nav.getBoundingClientRect(), item = on.getBoundingClientRect(), room = 24;
      if (item.top < box.top + room) nav.scrollTop -= box.top + room - item.top;
      else if (item.bottom > box.bottom - room) nav.scrollTop += item.bottom - (box.bottom - room);
    }
  }

  addEventListener('pagehide', function () {
    if (!scrolls()) return;
    try { sessionStorage.setItem(KEY, String(nav.scrollTop)); } catch (e) { /* nothing to keep */ }
  });
})();
