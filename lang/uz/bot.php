<?php

// Bot xabarlari (foydalanuvchi tilida: users.language). HTML: <b>, <i> — Telegram parse_mode=HTML
return [
    'new_ads' => '🔔 <b>«:label»</b> bo\'yicha :count ta yangi e\'lon:',
    'more' => '…va yana :count ta',
    'show_all' => "Hammasini ko'rish (:count)",
    'expiring_one' => "⏳ <b>E'loningiz muddati tugayapti:</b>",
    'expiring_many' => "⏳ <b>:count ta e'loningiz muddati tugayapti:</b>",
    'expiring_hint' => "Uzaytirsangiz, e'lon yana lenta boshiga chiqadi.",
    // E'lon natijasi: ilovada va Telegram kanalda ko'rishlar, bog'langan odamlar
    'result_app' => "Ilovada ko'rildi: :count",
    'result_channel' => "Kanalda ko'rildi: :count",
    'result_contacts' => "Bog'landi: :count",
    'extend' => 'Uzaytirish',
    'welcome' => "<b>Xush kelibsiz!</b>\n\nNavoiy viloyati bo'yicha e'lonlarni qulay tarzda qidiring va joylashtiring.\n\n• E'lonni admin bilan bog'lanmasdan o'zingiz joylashtiring\n• E'lon joylashtirish — <b>bepul</b>\n• Telegramdan chiqmasdan foydalaning\n• Sotuvchi bilan bevosita bog'laning\n\n📢 Qo'ygan e'lonlaringiz <a href=\":channel_url\">:channel</a> kanaliga ham chiqadi.\n\n<b>👇 Ilovani oching yoki darhol e'lon qo'ying.</b>",
    'open_app' => "🚀 E'lonlar ilovasini ochish",
    // Xabar ostidagi tugma (bosilsa e'lon joylash sahifasi ochiladi)
    'post_ad' => "📢 E'lon qo'yish",
    'post_ad_prompt' => "Bo'limni tanlang va e'loningizni to'ldiring — bir daqiqa ham ketmaydi. 👇",

    // Kanaldagi qadalgan "jonli" post (ChannelLivePostService)
    'live_title' => "🔥 <b>Hozir faol e'lonlar</b>",
    'live_line' => ':emoji <b>:name</b> — :count ta',
    'live_today' => ' · bugun +:count',
    'live_total' => "Jami: <b>:count</b> ta faol e'lon",
    'live_updated' => '🕐 <i>Yangilandi: :time</i>',
    'live_post_ad' => "📢 E'lon berish",

    // Admin → e'lon muallifi (AdminMessageService)
    'admin_warning' => "⚠️ <b>Administratsiyadan ogohlantirish</b>",
    'admin_info' => "ℹ️ <b>Administratsiyadan xabar</b>",
    'admin_about_ad' => "E'lon: <b>:title</b>",
    'open_ad' => "E'lonni ochish",

    // Sevimlilardagi e'lon arzonladi (NotifyPriceDrop)
    // Vitrina tasdiqlandi / rad etildi (VitrinaController::adminUpdate)
    'vitrina_approved' => "✅ <b>Vitrinangiz tasdiqlandi!</b>\n\n«:name» endi hammaga ko'rinadi: bosh sahifada, vitrinalar katalogida va qidiruvda.",
    'vitrina_rejected' => "❌ <b>Vitrinangiz tasdiqlanmadi</b>\n\n«:name» hozircha boshqalarga ko'rinmaydi. Ma'lumotlarni tuzatib saqlasangiz, qayta ko'rib chiqamiz.",
    'vitrina_reason' => "Sababi: <i>:reason</i>",
    'vitrina_open' => "Vitrinani ochish",
    'vitrina_edit' => "Vitrinani tahrirlash",

    'price_drop' => "📉 <b>Sevimli e'loningiz arzonladi!</b>\n\n:title\n<s>:old</s> → <b>:new</b>",

    // Guruhda kanalga a'zolik nazorati (GroupSubscriptionGate)
    'gate_warning' => ":mention, guruhda yozish uchun :channel kanaliga a'zo bo'ling.",
];
