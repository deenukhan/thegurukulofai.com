/* ==========================================================================
   MICROSOFT CLARITY — heatmaps and session recordings, sales pages only
   Clarity draws click, scroll and attention heatmaps of the whole page, for
   phone, tablet and laptop separately, and keeps recordings of visits.

   The project ID is public by design (it sits in every page's source), like the
   Meta Pixel ID. Leave it empty and this file sends nothing.

   Privacy:
   - Only the live site reports. Local previews never load Clarity.
   - The booking pop-up (name, email, WhatsApp number) is masked, so Clarity never
     sees what a buyer types there. Razorpay's own window is a separate site and is
     never recorded.
   - Not loaded on the thank-you page, which shows the private community link.
   - Not loaded when the address carries ?coupon=. Personal codes are a first name
     plus 200 (PRIYA200) and Clarity records the full page address.
   ========================================================================== */

(function () {
  var PROJECT_ID = 'zrg45o2wpd';

  var live = /^(www\.)?thegurukulofai\.com$/.test(window.location.hostname);

  // A queue, so calls from other scripts never fail, even before or without Clarity.
  if (!window.clarity) {
    window.clarity = function () {
      (window.clarity.q = window.clarity.q || []).push(arguments);
    };
  }

  // Same rules as the dashboard (m_followup_sql, m_ad_sql, m_organic_sql in
  // api/admin/lib/metrics.php), checked in this order:
  //   followup  a WhatsApp or email link: brings back someone who already came
  //   meta_ad   Meta puts the campaign ID (6+ digits) in utm_campaign
  //   organic   any other link with a utm_campaign or utm_content (Deenu's own tags)
  //   other_tag only utm_source or utm_medium
  //   no_tag    nothing (typed address, plain shared link)
  // Sorted on the whole value, as the dashboard does; only the tags sent are cut to 50.
  var q = new URLSearchParams(window.location.search);
  var clean = function (v) { return String(v || '').trim(); };
  var campaign = clean(q.get('utm_campaign'));
  var content = clean(q.get('utm_content'));
  var medium = clean(q.get('utm_medium')).toLowerCase();
  var from = clean(q.get('utm_source')).toLowerCase();
  var source = 'no_tag';
  if (/^(funnel|broadcast|whatsapp|email)$/.test(medium) || /^(wa|email)$|^wa_|^whatsapp/.test(from)) source = 'followup';
  else if (/^\d{6,}$/.test(campaign)) source = 'meta_ad';
  else if (campaign || content) source = 'organic';
  else if (from || medium) source = 'other_tag';

  // Folder name of the page, e.g. "masterclass", "masterclass-with-vsl".
  var page = window.location.pathname.split('/').filter(Boolean)[0] || 'home';

  var tags = { page: page, source: source };
  if (campaign) tags.utm_campaign = campaign.slice(0, 50);
  if (content) tags.utm_content = content.slice(0, 50);

  // A personal coupon in the address would sit in every recording: skip those visits.
  if (q.has('coupon')) live = false;

  var ready = false;
  var maskPopup = function () {
    var boxes = document.querySelectorAll('dialog.mc-pay');
    for (var i = 0; i < boxes.length; i++) boxes[i].setAttribute('data-clarity-mask', 'True');
  };

  if (live && PROJECT_ID) {
    // Mask before Clarity reads the page. The script sits at the end of <body>, so the
    // pop-up already exists; the DOMContentLoaded pass covers any page where it doesn't.
    maskPopup();
    document.addEventListener('DOMContentLoaded', maskPopup);

    var s = document.createElement('script');
    s.async = true;
    s.src = 'https://www.clarity.ms/tag/' + PROJECT_ID;
    document.head.appendChild(s);
    ready = true;

    try {
      Object.keys(tags).forEach(function (k) { window.clarity('set', k, tags[k]); });
    } catch (e) { /* tracking must never break the page */ }
  }

  window.mcClarity = {
    ready: ready,
    tags: tags,
    // Marks a moment in the visit (shown as a filter in Clarity).
    event: function (name) {
      if (!ready) return;
      try { window.clarity('event', name); } catch (e) { /* never break the page */ }
    },
    // Keeps this visit's recording whatever Clarity's sampling does.
    keep: function (reason) {
      if (!ready) return;
      try { window.clarity('upgrade', reason); } catch (e) { /* never break the page */ }
    },
  };
})();
