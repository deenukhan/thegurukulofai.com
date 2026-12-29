<?php
/**
 * "Chat with Deenu" button in the Edit Desk Lab WhatsApp broadcast: /the-edit-desk-lab/chat/.
 *
 * Meta does not allow WhatsApp links (wa.me) inside template buttons, so the button
 * points here and this page opens a chat with the support number, first line typed in.
 * The number is the public one on contact.html.
 */
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Location: https://wa.me/918383840943?text=' . rawurlencode('Hi Deenu, I want to know about The Edit Desk Lab.'), true, 302);
exit;
