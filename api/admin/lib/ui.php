<?php
/**
 * The dashboard's building blocks. Every page is made only from these, so the
 * whole dashboard looks and behaves the same, and a new page is quick to add.
 *
 * Callers pass text already escaped with h() wherever a parameter says "html".
 *
 * Read-only accounts (lib/users.php) see no button that changes something: ui_post
 * shows a form's current values read-only (ui_read_only), or nothing for forms that
 * only make or send something new; ui_form, ui_tick and ui_confirm draw nothing; a
 * card left with nothing in it is dropped. The server refuses their POSTs anyway
 * (lib/actions.php); this keeps the pages honest without hiding any information.
 */

/** Line icons, 20px, drawn with the text colour. */
function icon(string $name): string
{
    $paths = [
        'home'     => '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
        'rupee'    => '<path d="M6 4h12M6 9h12M6 4h3a5 5 0 0 1 0 10H6l9 7"/>',
        'funnel'   => '<path d="M3 4h18l-7 9v6l-4 2v-8z"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18 14.2a6.5 6.5 0 0 1 3.5 5.8"/>',
        'mail'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'megaphone'=> '<path d="M3 10v4a1 1 0 0 0 1 1h3l9 5V4L7 9H4a1 1 0 0 0-1 1zM19 9a4 4 0 0 1 0 6"/>',
        'pulse'    => '<path d="M3 12h4l2-6 4 12 2-6h6"/>',
        'list'     => '<path d="M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>',
        'logout'   => '<path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4M10 17l5-5-5-5M15 12H3"/>',
        'download' => '<path d="M12 4v11M7 10l5 5 5-5M4 20h16"/>',
        'whatsapp' => '<path d="M4 20l1.3-3.9A8 8 0 1 1 8 18.8z"/><path d="M9 9.5c0 3 2.5 5.5 5.5 5.5l1.2-1.4-2-1-.9.8a4 4 0 0 1-2.2-2.2l.8-.9-1-2z"/>',
        'check'    => '<path d="m5 12 5 5 9-10"/>',
        'alert'    => '<path d="M12 3 2 20h20zM12 10v4M12 17h.01"/>',
        'x'        => '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>',
        'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
        'arrow'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'back'     => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
        'search'   => '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/>',
        'sliders'  => '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>',
        'send'     => '<path d="M21 3 10 14M21 3l-7 18-4-7-7-4z"/>',
        'video'    => '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3z"/>',
        'tag'      => '<path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9z"/><circle cx="8" cy="8" r="1.5"/>',
        'bolt'     => '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>',
        'chart'    => '<path d="M4 20V10M10 20V4M16 20v-7M21 20H3"/>',
        'layers'   => '<path d="m12 3 9 5-9 5-9-5zM3 12.5l9 5 9-5M3 17l9 5 9-5"/>',
        'menu'     => '<path d="M4 7h16M4 12h16M4 17h10"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">'
        . ($paths[$name] ?? '') . '</svg>';
}

/**
 * A row of headline numbers. Each item: label, value (html), and optional
 * note (text) with tone good, bad or warn, note2 (a second, stronger line of text), and trend: [chip text, good|bad|flat, caption].
 */
function ui_kpis(array $items): string
{
    $html = '<div class="kpis">';
    foreach ($items as $k) {
        $tone = isset($k['tone']) ? ' tone-' . $k['tone'] : '';
        $html .= '<div class="kpi"><div class="kpi-label">' . h($k['label']) . '</div>'
            . '<div class="kpi-value">' . $k['value'] . '</div>'
            . (isset($k['note']) && $k['note'] !== '' ? '<div class="kpi-note' . $tone . '">' . h($k['note']) . '</div>' : '')
            . (isset($k['note2']) && $k['note2'] !== '' ? '<div class="kpi-note kpi-note2">' . h($k['note2']) . '</div>' : '')
            . (isset($k['note3']) && $k['note3'] !== '' ? '<div class="kpi-note">' . h($k['note3']) . '</div>' : '')
            . (!empty($k['trend']) ? '<div class="kpi-trend"><span class="trend trend-' . h($k['trend'][1]) . '">' . h($k['trend'][0]) . '</span>'
                . h($k['trend'][2] ?? '') . '</div>' : '')
            . '</div>';
    }
    return $html . '</div>';
}

/**
 * A white card. Options: sub (text under the title), action (html on the right),
 * size (third, half, two-thirds or full; half by default), flush (no inner padding, for tables).
 * 'wide' => true is the same as size full.
 */
function ui_card(string $title, string $body, array $o = []): string
{
    if (admin_read_only() && trim(strip_tags($body, '<img><video><audio><table><input><select><textarea>')) === '') {
        return ''; // everything in it was a form a viewer can't use
    }
    $size = !empty($o['wide']) ? 'full' : ($o['size'] ?? 'half');
    $classes = 'card size-' . $size . (!empty($o['flush']) ? ' flush' : '');
    $id = !empty($o['id']) ? ' id="' . h($o['id']) . '"' : '';
    $head = '';
    if ($title !== '' || !empty($o['action'])) {
        $head = '<header class="card-head"><div><h2>' . h($title) . '</h2>'
            . (!empty($o['sub']) ? '<p>' . h($o['sub']) . '</p>' : '') . '</div>'
            . ($o['action'] ?? '') . '</header>';
    }
    return '<section class="' . $classes . '"' . $id . '>' . $head . '<div class="card-body">' . $body . '</div></section>';
}

/** Cards on a six-column grid (see ui_card sizes) that drops to one column on small screens. */
function ui_grid(string ...$cards): string
{
    return '<div class="grid">' . implode('', $cards) . '</div>';
}

/**
 * A table. $cols: list of [label, class] where class "num" right-aligns numbers.
 * $rows: list of lists of html cells. Options: empty (text when there are no rows), note (html under it).
 */
function ui_table(array $cols, array $rows, array $o = []): string
{
    if (!$rows) {
        return ui_empty($o['empty'] ?? 'Nothing here yet.');
    }
    $html = '<div class="table-wrap"><table><thead><tr>';
    foreach ($cols as [$label, $class]) {
        $html .= '<th' . ($class ? ' class="' . h($class) . '"' : '') . ' scope="col">' . h($label) . '</th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach ($rows as $cells) {
        $html .= '<tr>';
        foreach (array_values($cells) as $i => $cell) {
            $class = $cols[$i][1] ?? '';
            $html .= '<td' . ($class ? ' class="' . h($class) . '"' : '') . '>' . $cell . '</td>';
        }
        $html .= '</tr>';
    }
    $html .= '</tbody></table></div>';
    return $html . (!empty($o['note']) ? '<p class="table-note">' . $o['note'] . '</p>' : '');
}

/** A short status label. Tones: good, warn, bad, info, neutral. */
function ui_pill(string $text, string $tone = 'neutral'): string
{
    return '<span class="pill pill-' . h($tone) . '">' . h($text) . '</span>';
}

/** A quiet "nothing here" message, with an optional next step (html). */
function ui_empty(string $title, string $text = '', string $action = ''): string
{
    return '<div class="empty"><p class="empty-title">' . h($title) . '</p>'
        . ($text !== '' ? '<p>' . h($text) . '</p>' : '') . $action . '</div>';
}

/**
 * Columns over time. Each point: label, value, tip (text shown on hover).
 * $format turns a value into axis text.
 */
function ui_columns(array $points, callable $format): string
{
    $max = $points ? max(array_column($points, 'value')) : 0;
    if ($max <= 0) {
        return ui_empty('Nothing in this period yet.');
    }
    [$top, $step] = nice_scale((float) $max);
    $n = count($points);
    $every = max(1, (int) ceil($n / 7));

    $grid = '';
    for ($v = 0.0; $v <= $top + 1e-9; $v += $step) {
        $grid .= '<div class="cc-tick" style="bottom:' . round($v / $top * 100, 3) . '%"><span>' . h($format($v)) . '</span></div>';
    }
    $cols = '';
    $labels = '';
    $edge = max(3, (int) ceil($n * 0.35)); // bars this near a side open their label inwards, so it stays on the card
    foreach ($points as $i => $p) {
        $height = $p['value'] > 0 ? max(1.5, $p['value'] / $top * 100) : 0;
        $cols .= '<div class="cc-col' . ($i >= $n - $edge ? ' tip-r' : ($i < $edge ? ' tip-l' : '')) . '" tabindex="0" data-tip="' . h($p['tip']) . '" aria-label="' . h($p['tip']) . '">'
            . ($height > 0 ? '<span class="cc-bar" style="height:' . round($height, 3) . '%;--i:' . $i . '"></span>' : '') . '</div>';
        if ($i % $every === 0 || $i === $n - 1 && $n <= 14) {
            $labels .= '<span style="grid-column:' . ($i + 1) . '">' . h($p['label']) . '</span>';
        }
    }
    return '<div class="cc" style="--n:' . $n . '"><div class="cc-plot">' . $grid
        . '<div class="cc-cols">' . $cols . '</div></div><div class="cc-x">' . $labels . '</div></div>';
}

/** A clean axis top and step (1, 2 or 5 times a power of ten) with about four lines. */
function nice_scale(float $max): array
{
    $raw = $max / 4;
    $power = 10 ** floor(log10(max($raw, 1e-9)));
    foreach ([1, 2, 2.5, 5, 10] as $m) {
        if ($m * $power >= $raw) {
            $step = $m * $power;
            break;
        }
    }
    $step = max($step ?? 1, 1);
    return [ceil($max / $step) * $step ?: $step, $step];
}

/**
 * Horizontal bars, for comparing a few named things. Each row: label (text),
 * value (number), display (text at the end) and optional sub (text) and href.
 */
function ui_bars(array $rows, ?float $max = null): string
{
    if (!$rows) {
        return ui_empty('Nothing to show yet.');
    }
    $max ??= max(array_column($rows, 'value')) ?: 1;
    $html = '<div class="bars">';
    foreach ($rows as $r) {
        $width = $max > 0 ? $r['value'] / $max * 100 : 0;
        $label = h($r['label']);
        if (!empty($r['href'])) {
            $label = '<a href="' . h($r['href']) . '">' . $label . '</a>';
        }
        $html .= '<div class="bar-row"><div class="bar-label">' . $label
            . (!empty($r['sub']) ? '<small>' . h($r['sub']) . '</small>' : '') . '</div>'
            . '<div class="bar-track"><span style="width:' . round($width, 2) . '%"></span></div>'
            . '<div class="bar-value">' . h($r['display']) . '</div></div>';
    }
    return $html . '</div>';
}

/** Label and value pairs. Values are html. */
function ui_facts(array $pairs): string
{
    $html = '<dl class="facts">';
    foreach ($pairs as [$label, $value]) {
        $html .= '<div><dt>' . h($label) . '</dt><dd>' . $value . '</dd></div>';
    }
    return $html . '</dl>';
}

/** Filter chips: one link per option, the current one marked. $base holds the other query values. */
function ui_chips(array $options, string $current, string $param, array $base): string
{
    // Each link ends in #f-<param>, so the page reopens at these chips, not at the top.
    $html = '<nav class="chips" id="f-' . h($param) . '" aria-label="Filter">';
    foreach ($options as $key => $label) {
        $on = (string) $key === $current;
        $html .= '<a class="chip' . ($on ? ' on' : '') . '"' . ($on ? ' aria-current="true"' : '')
            . ' href="' . h(admin_url([$param => $key] + $base)) . '#f-' . h($param) . '">' . h($label) . '</a>';
    }
    return $html . '</nav>';
}

/** A search box that keeps the page's other filters. */
function ui_search(string $value, array $base, string $placeholder): string
{
    $hidden = '';
    foreach ($base as $k => $v) {
        if ($v !== '' && $v !== null) {
            $hidden .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
        }
    }
    return '<form class="search" id="search" action="./#search" method="get" role="search">' . $hidden . icon('search')
        . '<input type="search" name="q" value="' . h($value) . '" placeholder="' . h($placeholder) . '" aria-label="' . h($placeholder) . '">'
        . '</form>';
}

/** A button-styled link. Kinds: primary, quiet. */
function ui_button(string $label, string $href, string $kind = 'quiet', string $iconName = ''): string
{
    // A forward arrow reads after the words; every other icon goes before them.
    $after = $iconName === 'arrow';
    return '<a class="btn btn-' . h($kind) . '" href="' . h($href) . '">' . ($iconName && !$after ? icon($iconName) : '') . h($label)
        . ($after ? icon($iconName) : '') . '</a>';
}

/** A list of checks: each has level (ok, warn, bad), title, detail and an optional view to open. */
function ui_checks(array $checks): string
{
    $icons = ['ok' => 'check', 'warn' => 'alert', 'bad' => 'x', 'info' => 'info'];
    $here = (string) ($_GET['view'] ?? '');
    $html = '<ul class="checks">';
    foreach ($checks as $c) {
        $html .= '<li class="check check-' . h($c['level']) . '">' . icon($icons[$c['level']] ?? 'info')
            . '<div><p class="check-title">' . h($c['title']) . '</p>'
            . ($c['detail'] !== '' ? '<p class="check-detail">' . h($c['detail']) . '</p>' : '') . '</div>'
            . (!empty($c['view']) && $c['view'] !== $here ? '<a class="check-link" href="' . h(admin_url(['view' => $c['view']])) . '">Open' . icon('arrow') . '</a>' : '')
            . '</li>';
    }
    return $html . '</ul>';
}

/** One email as the reader sees it. $mail: subject, body, and optional to, from, note. */
function ui_mail(array $mail): string
{
    $meta = '';
    foreach (['From' => $mail['from'] ?? '', 'To' => $mail['to'] ?? '', 'Attached' => $mail['attached'] ?? ''] as $k => $v) {
        if ($v !== '') {
            $meta .= '<div><span>' . h($k) . '</span>' . h($v) . '</div>';
        }
    }
    $body = h(str_replace("\r\n", "\n", $mail['body']));
    $body = preg_replace('~(https?://[^\s<]+)~', '<span class="mail-link">$1</span>', $body);
    return '<article class="mail"><header><p class="mail-subject">' . h($mail['subject']) . '</p>'
        . ($meta !== '' ? '<div class="mail-meta">' . $meta . '</div>' : '') . '</header>'
        . '<pre class="mail-body">' . $body . '</pre></article>';
}

/**
 * This page's address, without one-time steps (a confirm box, a download, a quick reply
 * put in the box, an auto-refresh), to come back to after a change.
 */
function admin_here(): string
{
    return admin_url(array_diff_key($_GET, ['undo' => 1, 'resend' => 1, 'export' => 1, 'delete' => 1, 'qr' => 1, 'auto' => 1, 'ask' => 1, 'eqr' => 1]));
}

/**
 * A small form that changes something. $inner holds its fields (html). It always
 * carries the page token and comes back to the current page. $hidden['#'] names the
 * element id to come back to (a row or card), so the page doesn't jump to the top.
 */
function ui_post(string $action, array $hidden, string $inner, string $button, string $kind = 'quiet', string $class = ''): string
{
    if (admin_read_only() && !in_array($action, ADMIN_VIEWER_ACTIONS, true)) {
        return in_array($action, ADMIN_VIEWER_HIDDEN_FORMS, true) ? '' : ui_read_only($inner, $class);
    }
    $anchor = (string) ($hidden['#'] ?? '');
    unset($hidden['#']);
    $fields = '<input type="hidden" name="action" value="' . h($action) . '">'
        . '<input type="hidden" name="csrf" value="' . h(admin_token()) . '">'
        . '<input type="hidden" name="back" value="' . h(admin_here() . ($anchor !== '' ? '#' . $anchor : '')) . '">';
    foreach ($hidden as $k => $v) {
        $fields .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    }
    return '<form method="post" class="' . h(trim('post ' . $class)) . '">' . $fields . $inner
        . '<button type="submit" class="btn btn-' . h($kind) . '">' . h($button) . '</button></form>';
}

/** A labelled input. $attrs is html (type, value and so on, already escaped). */
function ui_field(string $label, string $name, string $attrs = '', string $hint = ''): string
{
    return '<label class="field"><span>' . h($label) . '</span><input name="' . h($name) . '" ' . $attrs . '>'
        . ($hint !== '' ? '<small>' . h($hint) . '</small>' : '') . '</label>';
}

/**
 * A row of choice chips (radio buttons): pick one. $options maps value => label.
 * A form can show or hide other fields by the choice with CSS alone (see .make in admin.css).
 */
function ui_choice(string $label, string $name, array $options, string $current): string
{
    $html = '<fieldset class="choice"><legend>' . h($label) . '</legend><div class="choice-opts">';
    foreach ($options as $value => $text) {
        $html .= '<label><input type="radio" name="' . h($name) . '" value="' . h($value) . '"'
            . ((string) $value === $current ? ' checked' : '') . '><span>' . h($text) . '</span></label>';
    }
    return $html . '</div></fieldset>';
}

/** Text picked up whole with one click or tap, ready to copy (no JavaScript on this dashboard). */
function ui_copy(string $text): string
{
    return '<span class="copy" title="Click once to select it all, then copy">' . h($text) . '</span>';
}

/** The authenticator code every settings change asks for. */
/** The code box on settings forms. Empty while two-step sign-in is off. */
function ui_code_input(): string
{
    if (!ADMIN_TWO_STEP) {
        return '';
    }
    return ui_field('Code from your app', 'code', 'inputmode="numeric" autocomplete="one-time-code" maxlength="7" required placeholder="123 456" class="code-input"');
}

/** A labelled box for longer text. $attrs is html (maxlength, required and so on, already escaped). */
function ui_textarea(string $label, string $name, string $value, string $attrs = '', string $hint = ''): string
{
    return '<label class="field"><span>' . h($label) . '</span><textarea name="' . h($name) . '" ' . $attrs . '>' . h($value) . '</textarea>'
        . ($hint !== '' ? '<small>' . h($hint) . '</small>' : '') . '</label>';
}

/** A labelled drop-down. $options maps value => label. */
function ui_select(string $label, string $name, array $options, string $current, string $hint = ''): string
{
    $html = '<label class="field"><span>' . h($label) . '</span><select name="' . h($name) . '">';
    foreach ($options as $value => $text) {
        $html .= '<option value="' . h($value) . '"' . ((string) $value === $current ? ' selected' : '') . '>' . h($text) . '</option>';
    }
    return $html . '</select>' . ($hint !== '' ? '<small>' . h($hint) . '</small>' : '') . '</label>';
}

/**
 * An ask-first card: what will happen (html), the form that does it (html, from ui_post),
 * and a way back. Opened by a link that adds a one-time step such as &ask=…, which
 * admin_here() drops again after the change.
 */
function ui_confirm(string $title, string $html, string $form, string $cancelHref): string
{
    if (admin_read_only()) {
        return ''; // a viewer can't confirm anything, so the ask-first card is not shown
    }
    return ui_card($title, $html . '<div class="confirm-actions">' . $form . ui_button('Cancel', $cancelHref, 'quiet') . '</div>',
        ['size' => 'full', 'id' => 'confirm']);
}

/**
 * Text with its web links made clickable (http and https only). Everything is escaped;
 * links open in a new tab and tell the site nothing about the dashboard.
 */
function ui_linkify(string $text): string
{
    $html = '';
    $parts = preg_split('~(https?://[^\s<>"\']+)~iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
    foreach ($parts as $i => $part) {
        if ($i % 2 === 0) {
            $html .= h($part);
            continue;
        }
        // A full stop or bracket right after a link is usually the sentence, not the link.
        $tail = '';
        while ($part !== '' && strpbrk(substr($part, -1), '.,;:!?)]}*_') !== false) {
            $tail = substr($part, -1) . $tail;
            $part = substr($part, 0, -1);
        }
        $html .= '<a class="chat-link" href="' . h($part) . '" target="_blank" rel="noopener noreferrer nofollow">' . h($part) . '</a>' . h($tail);
    }
    return $html;
}

/** A message's photo, video, voice note, document, sticker or location, or ''. */
function ui_chat_extra(array $extra, int $messageId): string
{
    if (is_array($extra['location'] ?? null)) {
        $l = $extra['location'];
        $map = 'https://www.google.com/maps?q=' . rawurlencode($l['lat'] . ',' . $l['lng']);
        $what = trim(($l['name'] ?? '') . (isset($l['name'], $l['address']) ? ', ' : '') . ($l['address'] ?? ''));
        return '<a class="chat-file" href="' . h($map) . '" target="_blank" rel="noopener noreferrer">' . icon('arrow')
            . '<span><strong>Location</strong><small>' . h($what !== '' ? $what : $l['lat'] . ', ' . $l['lng']) . ' · open in Google Maps</small></span></a>';
    }
    $media = is_array($extra['media'] ?? null) ? $extra['media'] : null;
    if ($media === null) {
        return '';
    }
    $url = admin_url(['view' => 'inbox', 'media' => $messageId]);
    $type = (string) ($media['type'] ?? '');
    $mime = (string) ($media['mime'] ?? '');
    $gone = '<small class="chat-note">Files stay at Meta for a limited time. If it doesn\'t open, Meta no longer has it.</small>';
    if (($type === 'image' || $type === 'sticker') && str_starts_with($mime, 'image/')) {
        return '<a class="chat-media" href="' . h($url) . '" target="_blank" title="Open full size"><img src="' . h($url) . '" loading="lazy" alt="'
            . ($type === 'sticker' ? 'Sticker' : 'Photo') . ' they sent (Meta no longer has it if it does not load)"'
            . ($type === 'sticker' ? ' class="chat-sticker"' : '') . '></a>';
    }
    if ($type === 'video') {
        return '<video class="chat-media chat-video" controls preload="none" src="' . h($url) . '"></video>'
            . '<a class="chat-open" href="' . h($url) . '" target="_blank">' . icon('video') . 'Open the video</a>' . $gone;
    }
    if ($type === 'audio') {
        return '<audio class="chat-audio" controls preload="none" src="' . h($url) . '"></audio>'
            . '<a class="chat-open" href="' . h($url) . '" target="_blank">' . icon('download') . (!empty($media['voice']) ? 'Download the voice note' : 'Download the audio') . '</a>' . $gone;
    }
    $label = match ($type) { 'image' => 'Photo', 'sticker' => 'Sticker', 'document' => 'Document', default => 'File' };
    return '<a class="chat-file" href="' . h($url) . '" target="_blank">' . icon('download') . '<span><strong>' . h((string) ($media['name'] ?? '') ?: $label)
        . '</strong><small>' . h($label . ($mime !== '' ? ' · ' . $mime : '')) . '</small></span></a>' . $gone;
}

/**
 * A sent template's buttons under the bubble, as WhatsApp shows them. $buttons as kept
 * when sent (text and link); $names, for older messages, the template's button names only.
 */
function ui_chat_buttons($buttons, array $names): string
{
    $html = '';
    if (is_array($buttons) && $buttons) {
        foreach ($buttons as $b) {
            $text = h((string) ($b['text'] ?? ''));
            $url = (string) ($b['url'] ?? '');
            $html .= $url !== ''
                ? '<a class="chat-button" href="' . h($url) . '" target="_blank" rel="noopener noreferrer" title="' . h($url) . '">' . icon('arrow') . $text . '</a>'
                : '<span class="chat-button">' . $text . '</span>';
        }
    } else {
        foreach ($names as $name) {
            $html .= '<span class="chat-button" title="Sent before links were kept, so the link is not shown">' . icon('arrow') . h((string) $name) . '</span>';
        }
    }
    return $html !== '' ? '<div class="chat-buttons">' . $html . '</div>' : '';
}

/**
 * A WhatsApp conversation, oldest first, in a box that opens scrolled to the newest
 * message (no JavaScript). Each message: direction (in or out), kind, body, body_gone,
 * template, sent_by, status, error, created_at, delivered_at, read_at. Text is escaped here.
 */
function ui_chat(array $messages, int $now): string
{
    if (!$messages) {
        return ui_empty('No messages kept yet.', 'New messages in and out show here.');
    }
    $by = ['admin' => 'You', 'system' => 'Booking message', 'auto' => 'Automatic answer', 'broadcast' => 'Broadcast', 'test' => 'Test'];
    $html = '';
    $day = '';
    foreach ($messages as $m) {
        $d = when($m['created_at'], 'D j M Y');
        if ($d !== $day) {
            $day = $d;
            $html .= '<p class="chat-day"><span>' . h(when($m['created_at'], 'D j M')) . '</span></p>';
        }
        $out = $m['direction'] === 'out';
        $extra = json_decode((string) ($m['extra'] ?? ''), true);
        $extra = is_array($extra) ? $extra : [];
        $body = (string) ($m['body'] ?? '');
        $shown = ui_chat_extra($extra, (int) $m['id']);
        if ($shown !== '' && !$out) {
            // The file or map is shown, so the label ("[a photo]") goes; a caption stays.
            $body = trim((string) preg_replace('/^\[a (photo|video|voice note|document|sticker|location)\]\s*/u', '', $body));
        }
        if ((int) $m['body_gone'] === 1) {
            $text = '<p class="chat-text chat-gone">Text removed after 30 days</p>';
        } elseif ($body === '') {
            $text = $shown !== '' ? '' : '<p class="chat-text chat-gone">No text kept</p>';
        } else {
            $text = '<p class="chat-text">' . ui_linkify($body) . '</p>';
        }
        $text = $shown . $text;
        $buttons = ui_chat_buttons($extra['buttons'] ?? null, $m['button_names'] ?? []);
        $label = [];
        if ($out) {
            $label[] = $by[$m['sent_by']] ?? ucfirst((string) $m['sent_by']);
        }
        if ($m['kind'] === 'template' && !empty($m['template'])) {
            $label[] = 'template ' . $m['template'];
        } elseif ($m['kind'] === 'stop' || $m['kind'] === 'start') {
            $label[] = $m['kind'] === 'stop' ? 'said STOP' : 'said START';
        }
        $meta = h(when($m['created_at'], 'g:i A'));
        if ($out) {
            $meta .= ' · ' . match ($m['status']) {
                'read'      => '<span class="chat-tick chat-tick-read">Read ' . h(when($m['read_at'], 'g:i A')) . '</span>',
                'delivered' => '<span class="chat-tick">Delivered</span>',
                'failed'    => '<span class="chat-tick chat-tick-bad">Failed</span>',
                default     => '<span class="chat-tick">Sent</span>',
            };
        }
        $error = $out && $m['status'] === 'failed' && !empty($m['error']) ? '<p class="chat-error">' . h($m['error']) . '</p>' : '';
        $html .= '<div class="chat-msg ' . ($out ? 'chat-out' : 'chat-in') . ($m['status'] === 'failed' ? ' chat-failed' : '') . '">'
            . ($label ? '<p class="chat-by">' . h(implode(' · ', $label)) . '</p>' : '')
            . $text . $error . '<p class="chat-meta">' . $meta . '</p>' . $buttons . '</div>';
    }
    return '<div class="chat-scroll" tabindex="0" aria-label="Conversation"><div class="chat">' . $html . '</div></div>';
}

/**
 * A form that changes something, with more than one button: each button sends its own
 * value in one field (such as op=add or op=remove). $inner holds the fields (html), which
 * may include a table of checkboxes. $buttons: list of [label, field, value, kind].
 * Like ui_post it carries the page token and comes back to this page ($hidden['#'] for an anchor).
 */
function ui_form(string $action, array $hidden, string $inner, array $buttons, string $class = ''): string
{
    if (admin_read_only()) {
        return '';
    }
    $anchor = (string) ($hidden['#'] ?? '');
    unset($hidden['#']);
    $fields = '<input type="hidden" name="action" value="' . h($action) . '">'
        . '<input type="hidden" name="csrf" value="' . h(admin_token()) . '">'
        . '<input type="hidden" name="back" value="' . h(admin_here() . ($anchor !== '' ? '#' . $anchor : '')) . '">';
    foreach ($hidden as $k => $v) {
        $fields .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    }
    $html = '';
    foreach ($buttons as [$label, $name, $value, $kind]) {
        $html .= '<button type="submit" class="btn btn-' . h($kind) . '" name="' . h($name) . '" value="' . h($value) . '">' . h($label) . '</button>';
    }
    return '<form method="post" class="' . h(trim('post ' . $class)) . '">' . $fields . $inner . '<div class="form-buttons">' . $html . '</div></form>';
}

/**
 * A form's fields for a read-only account: the same labels and current values, in a
 * disabled fieldset with no button. Fields with nothing in them (a box for a new value,
 * the authenticator code) and ask-first ticks are left out, unless their hint says
 * something, when they show "Not set"; '' if nothing is left.
 */
function ui_read_only(string $inner, string $class = ''): string
{
    $inner = (string) preg_replace_callback('~<label class="field">.*?</label>~s', static function (array $m): string {
        $f = $m[0];
        if (str_contains($f, '<select')) {
            return $f;
        }
        if (preg_match('~<textarea[^>]*>(.*?)</textarea>~s', $f, $t)) {
            return trim($t[1]) !== '' ? $f : '';
        }
        if (preg_match('~<input[^>]*\svalue="[^"]+"~', $f)) {
            return $f;
        }
        // Empty, but its hint says something (such as "No video yet"): show it as not set.
        return str_contains($f, '<small>')
            ? str_replace('<input ', '<input placeholder="Not set" ', (string) preg_replace('~\splaceholder="[^"]*"~', '', $f)) : '';
    }, $inner);
    $inner = (string) preg_replace('~<label class="tick[^"]*"><input type="checkbox" name="(live_ok|asked|confirm)"[^>]*>.*?</label>~s', '', $inner);
    if (!preg_match('~<select|<textarea|<input(?![^>]*type="hidden")|class="pill|<p|<ul|<table|<div~', $inner)) {
        return '';
    }
    $classes = trim('ro-form ' . str_replace('post', '', $class));
    return '<fieldset class="' . h($classes) . '" disabled>' . $inner . '</fieldset>';
}

/** $html for an owner, '' for a read-only account: for links and buttons that lead to a change. */
function ui_owner(string $html): string
{
    return admin_read_only() ? '' : $html;
}

/** A tick box for one row of a table inside ui_form. $label is read by screen readers only. */
function ui_tick(string $name, string $value, string $label): string
{
    if (admin_read_only()) {
        return '';
    }
    return '<label class="row-tick"><input type="checkbox" name="' . h($name) . '" value="' . h($value) . '"><span class="visually-hidden">' . h($label) . '</span></label>';
}

/**
 * "Newer" and "Older" links under a long table, with "Page 2 of 3". $base holds the page's
 * other query values; page 1 is the newest. $anchor is the element id to reopen at.
 */
function ui_pager(int $page, int $pages, array $base, string $anchor = ''): string
{
    if ($pages <= 1) {
        return '';
    }
    $hash = $anchor !== '' ? '#' . $anchor : '';
    return '<nav class="pager" aria-label="Pages">'
        . ($page > 1 ? ui_button('Newer', admin_url($base + ['p' => $page - 1 > 1 ? $page - 1 : '']) . $hash, 'quiet', 'back') : '<span></span>')
        . '<span class="muted">Page ' . $page . ' of ' . $pages . '</span>'
        . ($page < $pages ? ui_button('Older', admin_url($base + ['p' => $page + 1]) . $hash, 'quiet', 'arrow') : '<span></span>')
        . '</nav>';
}
