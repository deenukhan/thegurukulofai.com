<?php
/**
 * The dashboard's pages, in menu order. Settings is the only page that changes
 * setup; the others show data and offer two small actions (add-on sent, resend
 * email). To add a page: add one line here and one file in views/ named after
 * its key. The menu, the page title and the period picker all come from this list.
 *
 * group: the menu heading it sits under. range: true if the page has a period picker.
 * intro: the line under the page title.
 */
return [
    'overview' => ['label' => 'Overview',      'icon' => 'home',      'group' => 'Business', 'range' => true,
                   'intro' => 'How sales are going, and anything that needs you.'],
    'sales'    => ['label' => 'Sales',         'icon' => 'rupee',     'group' => 'Business', 'range' => true,
                   'intro' => 'Every masterclass (L1) payment, the money after fees, and payouts to your bank.'],
    'profit'   => ['label' => 'Profit',        'icon' => 'chart',     'group' => 'Business', 'range' => true,
                   'intro' => 'What L1 and L2 bring in, and what you keep after every cost.'],
    'lab'      => ['label' => 'L2 Edit Desk Lab', 'icon' => 'layers', 'group' => 'Business', 'range' => false,
                   'intro' => 'Every payment for The Edit Desk Lab, from its payment pages and paid to you directly.'],
    'funnel'   => ['label' => 'Funnel',        'icon' => 'funnel',    'group' => 'Business', 'range' => true,
                   'intro' => 'From page visit to paid seat, and who stopped on the way.'],
    'sessions' => ['label' => 'Sessions',      'icon' => 'calendar',  'group' => 'Business', 'range' => false,
                   'intro' => 'Each Sunday class: seats, reminders and who opened their join link.'],
    'recordings' => ['label' => 'Recordings', 'icon' => 'video',     'group' => 'Business', 'range' => false,
                   'intro' => 'The recording link and passcode for each class, ready to share.'],
    'calls'    => ['label' => '1:1 calls',     'icon' => 'calendar',  'group' => 'Business', 'range' => false,
                   'intro' => 'Calls booked on your booking page, and the times people can pick.'],
    'people'   => ['label' => 'People',        'icon' => 'users',     'group' => 'Business', 'range' => false,
                   'intro' => 'Everyone who filled the booking form, buyers and leads.'],
    'emails'   => ['label' => 'Messages',      'icon' => 'mail',      'group' => 'Messages', 'range' => false,
                   'intro' => 'Every email and WhatsApp message the system sends, and what happened to each one.'],
    'wa_overview' => ['label' => 'Overview', 'icon' => 'chart', 'group' => 'WhatsApp', 'range' => true,
                   'intro' => 'How WhatsApp is doing: conversations, spend, quality and templates.'],
    'inbox'    => ['label' => 'Inbox',         'icon' => 'whatsapp',  'group' => 'WhatsApp', 'range' => false,
                   'intro' => 'Every WhatsApp conversation. Answer from the business number.'],
    'wa_templates' => ['label' => 'Templates', 'icon' => 'list', 'group' => 'WhatsApp', 'range' => false,
                   'intro' => 'Write WhatsApp templates, send them to Meta, and see which are approved.'],
    'broadcasts' => ['label' => 'Broadcasts', 'icon' => 'send', 'group' => 'WhatsApp', 'range' => false,
                   'intro' => 'Send one template to a group, with a test first.'],
    'automations' => ['label' => 'Automations', 'icon' => 'bolt', 'group' => 'WhatsApp', 'range' => false,
                   'intro' => 'Messages that send themselves when something happens.'],
    'wa_contacts' => ['label' => 'Contacts', 'icon' => 'users', 'group' => 'WhatsApp', 'range' => false,
                   'intro' => 'Everyone you can reach on WhatsApp, with tags.'],
    'ads'      => ['label' => 'Ads',           'icon' => 'megaphone', 'group' => 'Growth',   'range' => true,
                   'intro' => 'Which ads bring paying buyers, and what they cost.'],
    'reels'    => ['label' => 'Reels & links', 'icon' => 'video',     'group' => 'Growth',   'range' => true,
                   'intro' => 'Which of your reels and links bring visits and sales, and when.'],
    'coupons'  => ['label' => 'Coupons',       'icon' => 'tag',       'group' => 'Growth',   'range' => false,
                   'intro' => 'Make discount codes, see how often each is used, and stop them.'],
    'settings' => ['label' => 'Settings',      'icon' => 'sliders',   'group' => 'System',   'range' => false,
                   'intro' => 'The few things that change often.'],
    'health'   => ['label' => 'System health', 'icon' => 'pulse',     'group' => 'System',   'range' => false,
                   'intro' => 'Settings, automatic tasks and recent server errors.'],
    'activity' => ['label' => 'Activity log',  'icon' => 'list',      'group' => 'System',   'range' => false,
                   'intro' => 'Every sign-in, download and automatic run.'],
];
