<?php

return [
    'new_ads' => '🔔 :count new ad for <b>«:label»</b>:|🔔 :count new ads for <b>«:label»</b>:',
    'more' => '…and :count more',
    'show_all' => 'View all (:count)',
    'expiring_one' => '⏳ <b>Your ad is about to expire:</b>',
    'expiring_many' => '⏳ <b>:count of your ads are about to expire:</b>',
    'expiring_hint' => 'Extend it to move the ad back to the top of the feed.',
    // E'lon natijasi: ilovada va Telegram kanalda ko'rishlar, bog'langan odamlar
    'result_app' => "App views: :count",
    'result_channel' => "Channel views: :count",
    'result_contacts' => "Contacted you: :count",
    'extend' => 'Extend',
    'welcome' => "<b>Welcome!</b>\n\nFind and post classified ads across Navoi region with ease.\n\n• Post ads yourself — no admin needed\n• Posting is <b>free</b>\n• Everything stays inside Telegram\n• Contact sellers directly\n\n📢 Your ads are also posted to the <a href=\":channel_url\">:channel</a> channel.\n\n<b>👇 Open the app or post an ad right away.</b>",
    'open_app' => '🚀 Open the ads app',
    'post_ad' => '📢 Post an ad',
    'post_ad_prompt' => 'Pick a category and fill in your ad — it takes a minute. 👇',

    // Pinned "live" channel post (ChannelLivePostService)
    'live_title' => '🔥 <b>Active right now</b>',
    'live_line' => ':emoji <b>:name</b> — :count',
    'live_today' => ' · today +:count',
    'live_total' => 'Total: <b>:count</b> active ads',
    'live_updated' => '🕐 <i>Updated: :time</i>',
    'live_post_ad' => '📢 Post an ad',

    // Admin → e'lon muallifi (AdminMessageService)
    'admin_warning' => '⚠️ <b>Warning from the administration</b>',
    'admin_info' => 'ℹ️ <b>Message from the administration</b>',
    'admin_about_ad' => 'Ad: <b>:title</b>',
    'open_ad' => 'Open the ad',

    // Showcase approved / rejected (VitrinaController::adminUpdate)
    'vitrina_approved' => "✅ <b>Your showcase is approved!</b>\n\n«:name» is now visible to everyone: on the home page, in the showcase catalog and in search.",
    'vitrina_rejected' => "❌ <b>Your showcase wasn't approved</b>\n\n«:name» isn't visible to others yet. Fix the details and save, and we'll review it again.",
    'vitrina_reason' => "Reason: <i>:reason</i>",
    'vitrina_open' => "Open the showcase",
    'vitrina_edit' => "Edit the showcase",

    'price_drop' => "📉 <b>A saved ad got cheaper!</b>\n\n:title\n<s>:old</s> → <b>:new</b>",

    // Channel subscription check in groups (GroupSubscriptionGate)
    'gate_warning' => ":mention, to write in this group, please subscribe to :channel.",
];
