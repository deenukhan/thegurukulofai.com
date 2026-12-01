#!/usr/bin/env python3
"""Build the colour variants of /ai-video-editing-masterclass/.

The base page (ai-video-editing-masterclass/index.html + css/ai-video-editing.css)
is the source of truth. This script recolours every colour in them by role and
writes, for each theme:

  css/ai-video-editing-<theme>.css
  ai-video-editing-masterclass-<theme>/index.html

Never hand-edit the generated files: change the base page, then run
  python3 scripts/ai-video-editing/make-themes.py

How a colour is recoloured
- Greys, white and black stay as they are.
- Colours that must not change stay as they are (KEEP: Instagram's colours,
  the yellow highlighter, the gold "add-on" pill, the window dots, stars, SFX clips).
- Greens (the buy button, ticks, audio waveforms) move to the theme's button hue.
- Everything else (navy bands, blues, lavenders, pinks) moves to the theme's main
  hue: new hue = hue + (old hue - 215) * spread. 215 is the base navy's hue, so the
  navy lands exactly on the theme hue and accents keep a little variety around it.
- Saturation is scaled per theme (dark and light colours separately), lightness and
  alpha are kept, so every surface keeps the same depth.
- Each theme then adds its own gradient words and any button overrides (EXTRA).
"""
import colorsys
import os
import re

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
BASE_CSS = os.path.join(ROOT, 'css', 'ai-video-editing.css')
BASE_HTML = os.path.join(ROOT, 'ai-video-editing-masterclass', 'index.html')
BASE_URL = 'https://thegurukulofai.com/ai-video-editing-masterclass/'
CSS_VERSION = 1  # bump when the generated CSS changes, so browsers fetch the new copy

KEEP = {
    # Instagram logo gradient and icon
    'feda75', 'd62976', '962fbf', '4f5bd5',
    # Yellow highlighter, captions clip, gold add-on pill
    'fff1a2', 'fff1b8', 'fff0ae', 'ffd54a', 'ffe795', 'fff5dc', 'e9d6a2', '855807',
    # Window dots, stars, SFX clips, focus ring
    'ff5f57', 'febc2e', '28c840', 'ffa526', 'c58b3e', '4a3517', 'f2b46a', 'd9a62c',
}

THEMES = {
    'teal': {
        'name': 'Midnight Teal',
        'hue': 186, 'spread': 0.45,
        'sat_dark': 0.95, 'sat_light': 0.85,
        'button_hue': 152, 'button_sat': 1.0,
        'extra': """
.cc .g-light { background-image: linear-gradient(100deg, #0b8f8f 0%, #0e9fae 30%, #1688c9 62%, #2f6be0 100%); }
.cc .g-dark { background-image: linear-gradient(100deg, #5fe0d8, #7fd8ff 38%, #b5c8ff 68%, #e6f2ff); }
""",
    },
    'violet': {
        'name': 'Royal Violet',
        'hue': 262, 'spread': 0.45,
        'sat_dark': 1.0, 'sat_light': 0.9,
        'button_hue': 336, 'button_sat': 1.0,
        'extra': """
.cc .g-light { background-image: linear-gradient(100deg, #6d28d9 0%, #9333ea 30%, #c026d3 60%, #e11d74 100%); }
.cc .g-dark { background-image: linear-gradient(100deg, #c4b5fd, #e3a6ff 35%, #f9a8d4 68%, #ffd0dc); }
.cc .cta { background: #db2777; box-shadow: 0 6px 18px #db277733; }
.cc .cta:hover { background: #be185d; }
""",
    },
    'gold': {
        'name': 'Black & Gold',
        'hue': 40, 'spread': 0.12,
        'sat_dark': 0.22, 'sat_light': 0.75,
        'button_hue': 40, 'button_sat': 1.0,
        'extra': """
.cc .g-light { background-image: linear-gradient(100deg, #8a5a0f 0%, #b07a1a 30%, #c9962f 60%, #9c6a14 100%); }
.cc .g-dark { background-image: linear-gradient(100deg, #f7e3a3, #e9c46a 40%, #ffe9b0 70%, #d9a441); }
/* Gold button with dark text: white on gold is too faint to read */
.cc .cta, .cc .cta:hover { color: #1b1405; }
.cc .cta .guarantee { color: #3a2c0c; }
.cc .cta { background: #e0aa34; box-shadow: 0 6px 18px #e0aa3433; }
.cc .cta:hover { background: #efbb45; }
.cc .film-bar, .cc .film-play, .cc .film-sound { color: #1b1405; }
""",
    },
}

HEX = re.compile(r'(#|%23)([0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{4}|[0-9a-fA-F]{3})\b')


def expand(h):
    if len(h) in (3, 4):
        h = ''.join(c * 2 for c in h)
    return h.lower()


def wrap(d):
    return (d + 180) % 360 - 180


def recolour(hexv, t):
    h6 = expand(hexv)
    rgb, alpha = h6[:6], h6[6:]
    if rgb in KEEP:
        return None
    r, g, b = (int(rgb[i:i + 2], 16) / 255 for i in (0, 2, 4))
    hh, ll, ss = colorsys.rgb_to_hls(r, g, b)
    hue = hh * 360
    if ss < 0.08 or ll > 0.985 or ll < 0.015:
        return None  # greys, white, black
    if 115 <= hue <= 172:  # greens: the button family
        nh = t['button_hue']
        ns = min(1.0, ss * t['button_sat'])
    else:
        nh = (t['hue'] + wrap(hue - 215) * t['spread']) % 360
        ns = min(1.0, ss * (t['sat_dark'] if ll < 0.4 else t['sat_light']))
    nr, ng, nb = colorsys.hls_to_rgb(nh / 360, ll, ns)
    out = ''.join(f'{round(c * 255):02x}' for c in (nr, ng, nb))
    return out + alpha


def transform(text, t):
    def sub(m):
        new = recolour(m.group(2), t)
        return m.group(0) if new is None else m.group(1) + new
    return HEX.sub(sub, text)


def main():
    css = open(BASE_CSS, encoding='utf-8').read()
    html = open(BASE_HTML, encoding='utf-8').read()
    base_link = re.search(r'\.\./css/ai-video-editing\.css\?v=\d+', html)
    assert base_link, 'base stylesheet link not found'
    for key, t in THEMES.items():
        out_css = os.path.join(ROOT, 'css', f'ai-video-editing-{key}.css')
        header = (f'/* GENERATED by scripts/ai-video-editing/make-themes.py from css/ai-video-editing.css.\n'
                  f'   Theme: {t["name"]}. Do not edit by hand. */\n')
        open(out_css, 'w', encoding='utf-8').write(header + transform(css, t) + '\n/* Theme extras */' + t['extra'])

        page = transform(html, t)
        page = page.replace(base_link.group(0), f'../css/ai-video-editing-{key}.css?v={CSS_VERSION}')
        url = BASE_URL.rstrip('/') + f'-{key}/'
        page = page.replace(f'href="{BASE_URL}"', f'href="{url}"').replace(f'content="{BASE_URL}"', f'content="{url}"')
        page = page.replace('<!DOCTYPE html>', f'<!DOCTYPE html>\n<!-- GENERATED by scripts/ai-video-editing/make-themes.py ({t["name"]}). Edit ai-video-editing-masterclass/index.html instead. -->', 1)
        out_dir = os.path.join(ROOT, f'ai-video-editing-masterclass-{key}')
        os.makedirs(out_dir, exist_ok=True)
        open(os.path.join(out_dir, 'index.html'), 'w', encoding='utf-8').write(page)
        print(f'{key}: css/ai-video-editing-{key}.css + ai-video-editing-masterclass-{key}/index.html')


if __name__ == '__main__':
    main()
