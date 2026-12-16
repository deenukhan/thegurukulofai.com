<?php
/**
 * Phone numbers, from any country. Loaded by lib.php.
 *
 * Kept two ways, and they must not be mixed up:
 *   - "stored" (contacts.phone, calls.phone, an order's phone note): an Indian number as its
 *     10 digits, as it always was; any other number in full, with a plus: +14155550123.
 *   - "WhatsApp" (wa_contacts, wa_inbound, outbox.to_addr): country code and digits, no plus,
 *     as Meta sends it: 919876543210, 14155550123.
 * The plus matters: 6591234567 is a Singapore number in full, and also looks like 10 Indian digits.
 * So a WhatsApp number going back into tg_wa_number() needs its plus put in front first.
 */

/** Every country calling code, longest first. */
const TG_DIAL_CODES = '/^(?:1|7|2[07]|3[0123469]|4[013456789]|5[12345678]|6[0123456]|8[1246]|9[0123458]'
    . '|2(?:1[12368]|[23]\d|4[0-689]|5[0-8]|6\d|9[01789])|3(?:5\d|7[0-8]|8[0-35-79])|42[013]'
    . '|5(?:0\d|9\d)|6(?:7[02-9]|8[0-35-9]|9[0-2])|8(?:5[02356]|80|86)|9(?:6[0-8]|7[0-7]|9[2-68]))/';

/**
 * A phone number as WhatsApp wants it: country code and digits, no plus. With a plus (or 00)
 * in front it is read as a full number; without one, 10 digits are Indian.
 * Returns null for anything that can't be a WhatsApp number.
 */
function tg_wa_number(string $phone): ?string
{
    $d = preg_replace('/\D+/', '', $phone) ?? '';
    if (preg_match('/^\D*(?:\+\D*|00)[1-9]/', $phone)) {
        $d = ltrim($d, '0');
        if (str_starts_with($d, '91')) {
            $d = '91' . ltrim(substr($d, 2), '0');
            return preg_match('/^91[6-9]\d{9}$/', $d) ? $d : null;
        }
        // The same mobile is written two ways in these three. Kept one way, so people match.
        $d = preg_replace(['/^521(\d{10})$/', '/^54(?!9)(\d{10})$/', '/^55(\d{2})([6-9]\d{7})$/'], ['52$1', '549$1', '55${1}9$2'], $d);
        return strlen($d) >= 8 && strlen($d) <= 15 ? $d : null;
    }
    if (strlen($d) === 11 && $d[0] === '0') {
        $d = substr($d, 1);
    }
    if (strlen($d) === 10) {
        return preg_match('/^[6-9]/', $d) ? '91' . $d : null;
    }
    if (strlen($d) === 12 && str_starts_with($d, '91')) {
        return preg_match('/^91[6-9]/', $d) ? $d : null;
    }
    // Another country: plausible length only.
    return strlen($d) >= 8 && strlen($d) <= 15 && !str_starts_with($d, '0') ? $d : null;
}

/** A WhatsApp number in the stored form. */
function tg_phone_from_wa(string $number): string
{
    return preg_match('/^91\d{10}$/', $number) ? substr($number, 2) : '+' . $number;
}

/** Any written number in the stored form, or '' when it can't be one. */
function tg_phone_store(string $phone): string
{
    $n = tg_wa_number($phone);
    return $n === null ? '' : tg_phone_from_wa($n);
}

/** A stored number in full: +919876543210. '' stays ''. */
function tg_phone_full(string $phone): string
{
    $n = tg_wa_number($phone);
    return $n === null ? $phone : '+' . $n;
}

/**
 * What a checkout form sent, in the stored form, or null when it must be typed again.
 * Pages with the country picker send +14155550123. An older copy of a page still open in
 * someone's browser sends 10 Indian digits (or 12 with the 91).
 */
function tg_phone_typed(mixed $phone): ?string
{
    $phone = is_scalar($phone) ? trim((string) $phone) : '';
    if (strlen($phone) > 40) {
        return null;
    }
    $n = tg_wa_number($phone);
    if ($n === null || (!str_starts_with($phone, '+') && !preg_match('/^91[6-9]\d{9}$/', $n)) || !preg_match(TG_DIAL_CODES, $n)) {
        return null;
    }
    if ($n[0] === '1' && !preg_match('/^1[2-9]\d{2}[2-9]\d{6}$/', $n)) { // US, Canada and their neighbours
        return null;
    }
    return tg_phone_from_wa($n);
}

/**
 * The two ways contacts.phone may hold a WhatsApp number, for "phone = ? OR phone = ?".
 * Never the last 10 digits of a foreign number: +1 98765 43210 is not 98765 43210.
 */
function tg_phone_forms(string $number): array
{
    return [$number, tg_phone_from_wa($number)];
}

/** The same in SQL: the stored form of a WhatsApp number in this column. */
function tg_phone_sql(string $column): string
{
    return "IF({$column} LIKE '91%' AND CHAR_LENGTH({$column}) = 12, RIGHT({$column}, 10), CONCAT('+', {$column}))";
}

/** A WhatsApp number for people to read: "+91 98765 43210", "+1 4155550123". */
function tg_wa_pretty(string $number): string
{
    $number = ltrim($number, '+');
    if (strlen($number) === 12 && str_starts_with($number, '91')) {
        return '+91 ' . substr($number, 2, 5) . ' ' . substr($number, 7);
    }
    return preg_match(TG_DIAL_CODES, $number, $m) ? '+' . $m[0] . ' ' . substr($number, strlen($m[0])) : '+' . $number;
}

/** A stored number for people to read, or as it is when it can't be one. */
function tg_phone_label(string $phone): string
{
    $n = tg_wa_number($phone);
    return $n === null ? $phone : tg_wa_pretty($n);
}

/**
 * A WhatsApp number with its plus unless it is Indian: for a setting or a form, so reading it
 * back never takes it for an Indian one, and for sending. Without the plus Meta may put our own
 * 91 in front, and the message reaches a stranger (its "phone number formats" page says so).
 */
function tg_wa_keep(string $number): string
{
    return preg_match('/^91\d{10}$/', $number) ? $number : '+' . $number;
}
