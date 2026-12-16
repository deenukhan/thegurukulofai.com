/* ==========================================================================
   COUNTRY CODE PICKER for the checkout pop-ups (masterclass, 1:1 setup, 1:1 call).
   Load it before the page's own script, which calls:
     const phone = window.tgPhone && window.tgPhone.attach(form);
     phone.problem()  why the number can't be used, or ''
     phone.value()    { phone: '+14155550123', country: 'US' } for the server
   It turns the fixed "+91" into a list of every country. India is the default, unless the
   device's clock is set to another country's. The server checks again (api/razorpay/phone.php).
   ========================================================================== */
(function () {
  'use strict';

  // Country:calling code:digits after the code (a range, or left out where it varies).
  // Every +1 country is plain "1": the next three digits are part of the number people type.
  const DATA = 'AF:93:9 AL:355:9 DZ:213:9 AS:1:10 AD:376:6-9 AO:244:9 AI:1:10 AG:1:10 AR:54:10-11 AM:374:8 AW:297:7 AU:61:9 AT:43:7-13 AZ:994:9 '
    + 'BS:1:10 BH:973:8 BD:880:10 BB:1:10 BY:375:9 BE:32:8-9 BZ:501:7 BJ:229:8-10 BM:1:10 BT:975:8 BO:591:8 BQ:599:7-8 BA:387:8-9 BW:267:8 BR:55:10-11 IO:246:7 VG:1:10 BN:673:7 BG:359:8-9 BF:226:8 BI:257:8 '
    + 'KH:855:8-9 CM:237:9 CA:1:10 CV:238:7 KY:1:10 CF:236:8 TD:235:8 CL:56:9 CN:86:11 CO:57:10 KM:269:7 CG:242:9 CD:243:9 CK:682:5 CR:506:8 CI:225:10 HR:385:8-9 CU:53:8 CW:599:7-8 CY:357:8 CZ:420:9 '
    + 'DK:45:8 DJ:253:8 DM:1:10 DO:1:10 EC:593:9 EG:20:10 SV:503:8 GQ:240:9 ER:291:7 EE:372:7-8 SZ:268:8 ET:251:9 FK:500:5 FO:298:6 FJ:679:7 FI:358:6-12 FR:33:9 GF:594:9 PF:689:8 GA:241:7-8 GM:220:7 GE:995:9 DE:49:10-12 '
    + 'GH:233:9 GI:350:8 GR:30:10 GL:299:6 GD:1:10 GP:590:9 GU:1:10 GT:502:8 GG:44:10 GN:224:9 GW:245:7-9 GY:592:7 HT:509:8 HN:504:8 HK:852:8 HU:36:9 IS:354:7-9 IN:91:10 ID:62:9-12 IR:98:10 IQ:964:10 IE:353:9 IM:44:10 IL:972:9 IT:39:9-11 '
    + 'JM:1:10 JP:81:10 JE:44:10 JO:962:9 KZ:7:10 KE:254:9 KI:686:8 XK:383:8 KW:965:8 KG:996:9 LA:856:9-10 LV:371:8 LB:961:7-8 LS:266:8 LR:231:7-9 LY:218:9 LI:423:7-9 LT:370:8 LU:352:6-11 MO:853:8 MG:261:9 MW:265:7-9 MY:60:9-10 MV:960:7 ML:223:8 MT:356:8 '
    + 'MH:692:7 MQ:596:9 MR:222:8 MU:230:8 YT:262:9 MX:52:10-11 FM:691:7 MD:373:8 MC:377:8-9 MN:976:8 ME:382:8-9 MS:1:10 MA:212:9 MZ:258:9 MM:95:7-10 NA:264:8-9 NR:674:7 NP:977:10 NL:31:9 NC:687:6 NZ:64:8-10 NI:505:8 NE:227:8 NG:234:10 NU:683:5-7 NF:672:6 '
    + 'KP:850:8-10 MK:389:8 MP:1:10 NO:47:8 OM:968:8 PK:92:10 PW:680:7 PS:970:9 PA:507:7-8 PG:675:8 PY:595:9 PE:51:9 PH:63:10 PL:48:9 PT:351:9 PR:1:10 QA:974:8 RE:262:9 RO:40:9 RU:7:10 RW:250:9 BL:590:9 SH:290:5 KN:1:10 LC:1:10 MF:590:9 PM:508:6-9 VC:1:10 WS:685:5-10 '
    + 'SM:378:6-10 ST:239:7 SA:966:9 SN:221:9 RS:381:8-10 SC:248:7 SL:232:8 SG:65:8 SX:1:10 SK:421:9 SI:386:8 SB:677:7 SO:252:7-9 ZA:27:9 KR:82:9-10 SS:211:9 ES:34:9 LK:94:9 SD:249:9 SR:597:6-7 SE:46:7-9 CH:41:9 SY:963:9 TW:886:9 TJ:992:9 TZ:255:9 TH:66:9 TL:670:7-8 TG:228:8 '
    + 'TK:690:5-7 TO:676:5-7 TT:1:10 TN:216:8 TR:90:10 TM:993:8 TC:1:10 TV:688:5-7 UG:256:9 UA:380:9 AE:971:9 GB:44:10 US:1:10 UY:598:8 UZ:998:9 VU:678:5-7 VA:39:9-11 VE:58:10 VN:84:9 VI:1:10 WF:681:6 YE:967:9 ZM:260:9 ZW:263:9';
  const POPULAR = ['IN', 'US', 'GB', 'AE', 'CA', 'AU', 'SG', 'SA', 'QA', 'NP', 'BD'];
  // Where several countries share a code, the one a pasted +number is taken for.
  const MAIN = { 1: 'US', 7: 'RU', 39: 'IT', 44: 'GB', 262: 'RE', 590: 'GP', 599: 'CW' };
  // Here the first 0 is part of the number, so it stays.
  const KEEP_ZERO = ['IT', 'VA', 'SM', 'CI', 'CG', 'BJ', 'GA'];
  // Long and short numbers are both real here, so 628123456789 would pass as it is. No mobile
  // there starts with the country's own code, so the code comes off first.
  const CODE_FIRST = ['ID', 'DE', 'AT', 'FI', 'NZ', 'AD', 'PM', 'WS'];
  // Clock settings of the places most buyers abroad live in. Anywhere else starts on India.
  const ZONES = {
    US: 'America/New_York America/Detroit America/Chicago America/Denver America/Phoenix America/Los_Angeles America/Anchorage Pacific/Honolulu America/Indiana/Indianapolis America/Kentucky/Louisville America/Boise',
    CA: 'America/Toronto America/Vancouver America/Edmonton America/Winnipeg America/Halifax America/Regina America/St_Johns America/Montreal',
    GB: 'Europe/London', IE: 'Europe/Dublin', FR: 'Europe/Paris', DE: 'Europe/Berlin', NL: 'Europe/Amsterdam', BE: 'Europe/Brussels',
    IT: 'Europe/Rome', ES: 'Europe/Madrid', PT: 'Europe/Lisbon', CH: 'Europe/Zurich', AT: 'Europe/Vienna', SE: 'Europe/Stockholm',
    NO: 'Europe/Oslo', DK: 'Europe/Copenhagen', FI: 'Europe/Helsinki', PL: 'Europe/Warsaw', CZ: 'Europe/Prague', GR: 'Europe/Athens',
    RO: 'Europe/Bucharest', TR: 'Europe/Istanbul', RU: 'Europe/Moscow', UA: 'Europe/Kiev Europe/Kyiv', AE: 'Asia/Dubai', SA: 'Asia/Riyadh',
    QA: 'Asia/Qatar', KW: 'Asia/Kuwait', BH: 'Asia/Bahrain', OM: 'Asia/Muscat', IL: 'Asia/Jerusalem', PK: 'Asia/Karachi',
    NP: 'Asia/Kathmandu Asia/Katmandu', BD: 'Asia/Dhaka', LK: 'Asia/Colombo', BT: 'Asia/Thimphu', MV: 'Indian/Maldives', SG: 'Asia/Singapore',
    MY: 'Asia/Kuala_Lumpur', TH: 'Asia/Bangkok', ID: 'Asia/Jakarta', PH: 'Asia/Manila', VN: 'Asia/Ho_Chi_Minh Asia/Saigon', HK: 'Asia/Hong_Kong',
    CN: 'Asia/Shanghai', TW: 'Asia/Taipei', JP: 'Asia/Tokyo', KR: 'Asia/Seoul', AU: 'Australia/Sydney Australia/Melbourne Australia/Brisbane Australia/Perth Australia/Adelaide Australia/Hobart Australia/Darwin',
    NZ: 'Pacific/Auckland', ZA: 'Africa/Johannesburg', NG: 'Africa/Lagos', KE: 'Africa/Nairobi', EG: 'Africa/Cairo', TZ: 'Africa/Dar_es_Salaam',
    UG: 'Africa/Kampala', GH: 'Africa/Accra', MU: 'Indian/Mauritius', BR: 'America/Sao_Paulo', MX: 'America/Mexico_City',
  };

  let names = null;
  try { names = new Intl.DisplayNames(['en'], { type: 'region' }); } catch (e) { /* an old browser shows the two letters */ }
  const C = {};
  DATA.split(' ').forEach((row) => {
    const [iso, dial, digits] = row.split(':');
    const [min, max] = digits.split('-').map(Number);
    C[iso] = { iso, dial, min, max: max || min, name: (names && names.of(iso)) || iso };
  });
  const flag = (iso) => String.fromCodePoint(...[...iso].map((l) => 0x1F1A5 + l.charCodeAt(0)));

  const startCountry = () => {
    let zone = '';
    try { zone = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) { /* India */ }
    return Object.keys(ZONES).find((iso) => ZONES[iso].split(' ').includes(zone)) || 'IN';
  };

  const fits = (c, d) => {
    if (c.dial === '91') return /^[6-9]\d{9}$/.test(d);
    if (c.dial === '1') return /^[2-9]\d{2}[2-9]\d{6}$/.test(d);
    return d.length >= c.min && d.length <= c.max;
  };

  // What was typed, without the code or the 0 people dial first at home. '' if it can't be a number there.
  const national = (c, typed) => {
    const d = typed.replace(/\D/g, '');
    const home = (n) => {
      if (c.iso === 'HU' && n.startsWith('06')) return n.slice(2);
      if (c.dial === '7' && n.length === 11 && n.startsWith('8')) return n.slice(1);
      return KEEP_ZERO.includes(c.iso) ? n : n.replace(/^0+/, '');
    };
    const tries = [home(d)];
    if (d.startsWith(c.dial)) tries[CODE_FIRST.includes(c.iso) ? 'unshift' : 'push'](home(d.slice(c.dial.length)));
    return tries.find((n) => fits(c, n)) || '';
  };

  const attach = (form) => {
    const input = form.elements.phone;
    const box = input && input.closest('.mc-pay-phone');
    const fixed = box && box.querySelector('b');
    if (!fixed) return null;

    const select = document.createElement('select');
    select.setAttribute('aria-label', 'Country code');
    const group = (label, list) => {
      const g = document.createElement('optgroup');
      g.label = label;
      list.forEach((c) => g.append(new Option(`${c.name} (+${c.dial})`, c.iso)));
      select.append(g);
    };
    group('Popular', POPULAR.map((iso) => C[iso]));
    group('All countries', Object.values(C).sort((a, b) => a.name.localeCompare(b.name, 'en')));

    const shown = document.createElement('span');
    shown.className = 'mc-pay-code-text';
    shown.setAttribute('aria-hidden', 'true');
    const code = document.createElement('span');
    code.className = 'mc-pay-code';
    code.append(shown, select);
    fixed.replaceWith(code);

    // The label holds two controls now, so it must name the number box itself.
    if (!input.id) input.id = 'pay-phone';
    const label = input.closest('label');
    if (label) label.htmlFor = input.id;
    input.maxLength = 22; // room for a pasted "+971 50 123 4567"
    input.inputMode = 'tel';

    const country = () => C[select.value] || C.IN;
    const draw = () => {
      const c = country();
      shown.textContent = `${flag(c.iso)} +${c.dial}`;
      input.placeholder = c.min === c.max ? `${c.min}-digit number` : 'Mobile number';
    };
    const pick = (iso) => { select.value = iso; draw(); };
    pick(startCountry());
    // Sure of the country: they picked it or typed the code. If not, they are asked once per number (below).
    let sure = select.value === 'IN';
    let askedFor = '';
    select.addEventListener('change', () => { sure = true; draw(); say(''); });

    // The pop-up's own message sits far below on a phone, so this one is right under the box.
    const note = document.createElement('span');
    note.className = 'mc-pay-phone-note';
    note.id = `${input.id}-note`;
    note.hidden = true;
    box.after(note);
    const say = (text) => {
      note.textContent = text;
      note.hidden = !text;
      if (text) input.setAttribute('aria-describedby', note.id);
      else input.removeAttribute('aria-describedby');
      return text;
    };
    input.addEventListener('input', () => say(''));

    // A full number (+971 50... or 0097150...) sets the country by itself, however it got there.
    const readCode = () => {
      const typed = input.value.trim();
      if (!/^(\+|00)/.test(typed)) return;
      const d = typed.replace(/\D/g, '').replace(/^00/, '');
      const now = country();
      const dial = [4, 3, 2, 1].map((n) => d.slice(0, n)).find((p) => Object.values(C).some((c) => c.dial === p));
      if (!dial) return;
      const c = now.dial === dial ? now : C[MAIN[dial]] || Object.values(C).find((x) => x.dial === dial);
      const rest = national(c, d.slice(dial.length));
      if (!rest) return;
      pick(c.iso);
      sure = true;
      input.value = rest;
    };
    input.addEventListener('change', readCode);

    return {
      problem() {
        readCode();
        const c = country();
        const plus = /^\s*(\+|00)/.test(input.value); // a code we could not use: never guess around it
        if (!plus && national(c, input.value)) {
          // Their clock chose the country, but an Indian number abroad looks the same. Ask once.
          if (!sure && askedFor !== input.value && national(C.IN, input.value)) {
            askedFor = input.value;
            return say(`Is this a ${c.name} number (+${c.dial}) or an Indian one (+91)? Please check the country code, then press Pay again.`);
          }
          return say('');
        }
        return say(c.iso === 'IN' ? 'Please enter a 10-digit Indian mobile number, or pick your country code.'
          : `That doesn't look like a mobile number for ${c.name} (+${c.dial}). Please check the number and the country code.`);
      },
      value() {
        readCode();
        const c = country();
        return { phone: `+${c.dial}${national(c, input.value)}`, country: c.iso };
      },
    };
  };

  window.tgPhone = { attach };
})();
