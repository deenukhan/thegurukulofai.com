<?php
/**
 * Sample only. Do NOT put real keys in this file: this repo is served publicly.
 *
 * On the server, copy this to:
 *   /home/u886151741/domains/thegurukulofai.com/private/razorpay-config.php
 * That folder sits next to public_html, so visitors can never open it.
 */
return [
    // Test keys first (rzp_test_...). Swap to rzp_live_... when going live.
    'key_id'         => 'PASTE_KEY_ID_HERE',
    'key_secret'     => 'PASTE_KEY_SECRET_HERE',
    'webhook_secret' => 'PASTE_WEBHOOK_SECRET_HERE',

    // Prices in paise. The browser cannot change these.
    'price_paise' => 149900,
    'addon_paise' => 49900,

    // Optional. The 1:1 setup page (/masterclass/one-on-one/). Its own price and its own product tag,
    // so the webhook and the masterclass dashboard ignore these orders. No coupons, no emails:
    // the buyer's name, email and number are in each order's notes in Razorpay.
    // Leave the block out and that page refuses orders.
    // 'oneone' => [
    //     'product'     => 'oneone-setup',
    //     'price_paise' => 1978800,
    // ],

    // Optional. Lowers the seat price only; the add-on stays full price.
    // Leave this out to switch coupons off. Razorpay's minimum is 100 paise.
    // It never expires. To cap it, add 'max_uses' => 100; a new code starts a fresh count.
    'coupon' => [
        'code'       => 'PASTE_A_LONG_RANDOM_CODE_HERE',
        'seat_paise' => 100,
    ],

    // Tags each order, so the webhook ignores payments for other products.
    'product' => 'masterclass-2026-11-12',

    // Optional off switch: no new orders after this moment. Leave it out to keep selling.
    // Session dates roll forward by themselves (rp_next_session in lib.php).
    // 'sales_stop_at' => '2027-01-01T00:00:00+05:30',

    // TODO: dummy link. Replace with the real WhatsApp community invite.
    'community_url' => 'https://chat.whatsapp.com/REPLACE_WITH_REAL_INVITE',

    // The AI Editor's Vault folder (Google Drive), in every recording email. Easier to set on the
    // dashboard's Settings page. Never write the real link in this public repo.
    // 'vault_url' => 'https://drive.google.com/drive/folders/PASTE_FOLDER_ID',

    'event' => [
        'name' => 'AI Video Editing Masterclass',
    ],

    'mail_from'   => 'deenu@thegurukulofai.com',
    'mail_notify' => 'deenu@thegurukulofai.com',

    // Sends through the mail_from mailbox, so emails pass SPF, DKIM and DMARC.
    // The password is that mailbox's own. Leave it empty to use PHP mail() instead.
    'smtp' => [
        'host'     => 'ssl://smtp.hostinger.com',
        'port'     => 465,
        'password' => 'PASTE_MAILBOX_PASSWORD_HERE',
    ],

    // Optional. A sending service (such as Resend) for the scheduled buyer emails: reminders, the
    // recording and the checkout coupon. A mailbox slows down after about 25 emails in a row, a
    // service does not. Its domain must be verified there for mail_from's domain. The mailbox
    // above stays the backup, and still sends confirmations and notes. Leave it out, or leave
    // a PASTE value, and everything goes through the mailbox.
    'smtp_bulk' => [
        'host'     => 'ssl://smtp.resend.com',
        'port'     => 465,
        'username' => 'resend',
        'password' => 'PASTE_API_KEY_HERE',
    ],

    // Optional. Meta Conversions API: the server's copy of each Purchase.
    // pixel_id must match PIXEL_ID in js/meta-pixel.js. Leave this block out to switch it off.
    // test_event_code: from Events Manager > Test events, only while testing. Remove it after.
    'meta' => [
        'pixel_id'        => 'PASTE_PIXEL_ID_HERE',
        'access_token'    => 'PASTE_ACCESS_TOKEN_HERE',
        'test_event_code' => '',
        'graph_version'   => 'v25.0',
        // Optional, for the dashboard's Ads page: spend, cost per seat and return on ad spend.
        // A system user token with only the ads_read permission. Leave out to hide spend.
        'ad_account_id'   => 'PASTE_AD_ACCOUNT_ID_HERE',
        'ads_token'       => 'PASTE_READ_ONLY_ADS_TOKEN_HERE',
    ],

    // The contact store: every lead and buyer, in MySQL on this same server.
    // Create the database and user in hPanel > Databases > Management, then paste them here.
    // Leave this block out, or leave a PASTE value, and checkout works exactly as before.
    'db' => [
        'host'     => 'localhost',
        'name'     => 'PASTE_DATABASE_NAME_HERE',     // looks like u886151741_something
        'user'     => 'PASTE_DATABASE_USER_HERE',     // looks like u886151741_something
        'password' => 'PASTE_DATABASE_PASSWORD_HERE',
        // Unpaid leads who did not tick the offers box are deleted after this many days.
        // Must match the privacy policy. Leave it out to keep everyone.
        'keep_unpaid_days' => 90,
    ],

    // The private admin page at /api/admin/. Only the password's hash goes here,
    // never the password. Make the hash on your own computer (see the setup steps).
    'admin' => [
        'password_hash' => 'PASTE_PASSWORD_HASH_HERE',
        // Named users: each person signs in with their own username and password.
        // 'owner' can change things; 'viewer' sees every page (emails, numbers, chats,
        // downloads) but changes nothing. Make each hash on your own computer with
        //   php -r 'echo password_hash("their password", PASSWORD_DEFAULT), PHP_EOL;'
        // Usernames: letters, numbers, dot, dash, underscore, no spaces; any case.
        // As soon as a 'users' key is here (even a broken one), password_hash above no
        // longer signs in, so paste real hashes before uncommenting. Mistakes show on the
        // sign-in page and in System health. Remove a person's line and they are signed
        // out on their next click.
        // 'users' => [
        //     'deenu' => ['hash' => 'PASTE_PASSWORD_HASH_HERE', 'role' => 'owner'],
        //     'rishav'     => ['hash' => 'PASTE_PASSWORD_HASH_HERE', 'role' => 'viewer'],
        // ],
        // Two-step sign-in: true asks for a code from an authenticator app at sign-in
        // and on every settings change. Leave it out (or false) for password only.
        // 'two_step' => true,
    ],

    // Reminder emails (Phase 2). The Zoom link lives ONLY here. Buyers get a personal
    // /join/?t=... link that sends them on to it, so it can change at any time.
    // Until a real https://...zoom.us link is pasted, the join page says the room isn't open yet.
    'zoom' => [
        'join_url' => 'PASTE_ZOOM_INVITE_LINK_HERE',
    ],
    // Shown in every buyer email and on the join pages. Never the personal number.
    'support_whatsapp' => '+91 83838 40943',
    // Most emails sent per 5-minute run, and a short pause between them.
    'outbox' => [
        'max_per_run'     => 60, // emails, and as many WhatsApp messages
        'pause_ms'        => 200,
        // WhatsApp broadcast rows sent per 5-minute run, after the booking messages.
        'wa_bulk_per_run' => 200,
        // Seconds a run may spend sending; the rest wait for the next run.
        'run_seconds'     => 150,
        // How long a run waits when the mail server starts refusing, before it asks again.
        'wait_seconds'    => 20,
    ],

    // WhatsApp messages through Meta's WhatsApp Cloud API: the seat confirmation and the
    // four reminders, sent as well as the emails. Leave this block out, leave a PASTE
    // value, or set 'enabled' => false, and nothing goes out on WhatsApp.
    // All values come from Meta (see docs/whatsapp-setup.md). Paste them here only.
    'whatsapp' => [
        'enabled'         => false,
        'phone_number_id' => 'PASTE_PHONE_NUMBER_ID_HERE',   // WhatsApp > API Setup in the Meta app
        'waba_id'         => 'PASTE_WHATSAPP_BUSINESS_ACCOUNT_ID_HERE',
        // A system user's token that never expires, with whatsapp_business_messaging
        // and whatsapp_business_management. Never paste it anywhere else.
        'access_token'    => 'PASTE_SYSTEM_USER_TOKEN_HERE',
        'app_secret'      => 'PASTE_APP_SECRET_HERE',        // App settings > Basic. Checks Meta's signature.
        // Any long random text. Type the same text into the Meta app's webhook setup.
        'verify_token'    => 'PASTE_A_LONG_RANDOM_TEXT_HERE',
        // The Meta app's id (App settings > Basic). Needed only to submit templates with a
        // video header: the sample video is uploaded to Meta under the app. Not a secret.
        'app_id'          => 'PASTE_META_APP_ID_HERE',
        'api_version'     => 'v25.0',
        'language'        => 'en',
        // While this list has numbers in it, ONLY these numbers get messages. Empty it to go live.
        'test_numbers'    => ['91PASTE_YOUR_OWN_NUMBER'],
        // Replies to the business number show in the dashboard's Inbox, and a copy is emailed
        // to mail_notify. false turns the emails off. The Inbox page can also switch it.
        'forward_replies' => true,
        // Broadcasts: the most different people who may get a template in any 24 hours
        // (Meta's lowest messaging tier is 250), and your own number for broadcast tests
        // once test_numbers is empty. Both can be changed on the dashboard's Settings page.
        'daily_cap'       => 250,
        'my_number'       => '',
        // Video on the checkout coupon (mc_fv_l1_coupon), a Bunny link under whatsapp/.
        // Usually set on the dashboard's Settings page instead.
        'coupon_video'    => '',
        // Where the "send it by hand" email goes when a checkout coupon WhatsApp fails.
        // Empty sends it to mail_notify. Usually set on the dashboard's Settings page.
        'coupon_fail_email' => '',
    ],

    // Marker files that stop a buyer being emailed twice.
    'sent_dir' => __DIR__ . '/razorpay-sent',
];
