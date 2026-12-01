<?php

/*
 * Instagram avtomatizatsiyasi: e'lonlardan avtomatik Story (rasmiy Instagram API with Instagram Login).
 * Maxfiy kalitlar faqat .env da. Matnlar va kategoriya navbati shu yerda — o'zingiz o'zgartirasiz.
 */
return [

    // false — Instagram butunlay o'chiq: story chiqmaydi, token yangilanmaydi, direkt bot javob bermaydi
    'enabled' => (bool) env('IG_ENABLED', true),

    'user_id' => env('IG_USER_ID'),
    // Boshlang'ich long-lived token. Avtomatik yangilangani bazada (settings, shifrlangan) saqlanadi:
    // .env dagi token o'zgartirilsa — yangisi ishlatiladi
    'access_token' => env('IG_ACCESS_TOKEN'),
    'app_secret' => env('META_APP_SECRET'),

    // Bo'sh bo'lsa token turiga qarab tanlanadi: IG... — graph.instagram.com, EAA... (Meta "единый вход") — graph.facebook.com
    'graph_url' => rtrim((string) env('IG_GRAPH_URL', ''), '/'),
    'api_version' => env('IG_API_VERSION', 'v23.0'),

    // true — rasm yasaladi va storage/app/public/instagram/dry-run ga saqlanadi, Instagramga chiqmaydi
    'dry_run' => (bool) env('IG_DRY_RUN', true),

    // Direkt bot webhooki: Meta "Verify token" maydoniga shu qiymat yoziladi
    'webhook_verify_token' => env('WEBHOOK_VERIFY_TOKEN'),

    /*
     * Kategoriya guruhlari (story navbati va direkt bot uchun umumiy). paths — kategoriya nomlari daraxt bo'yicha
     * ("Ota/Bola"), ichki bo'limlari ham kiradi. label — story belgisi va bot sarlavhasi.
     */
    'categories' => [
        'ish' => ['label' => 'Ish', 'paths' => ['Ish']],
        'ijara' => ['label' => 'Ijara', 'paths' => ['Uy-joy/Ijara']],
        'sotuv' => ['label' => 'Sotuv', 'paths' => [
            'Uy-joy/Sotuv', 'Texnika', 'Avto', 'Mebel', 'Shaxsiy buyumlar', 'Hayvonot olami',
        ]],
        'xizmatlar' => ['label' => 'Xizmatlar', 'paths' => ['Xizmatlar']],
    ],

    'stories' => [
        'timezone' => 'Asia/Tashkent',
        'daily_limit' => (int) env('IG_DAILY_STORY_LIMIT', 8),
        // Faqat shu oraliqda chiqadi (HH:MM, Toshkent vaqti)
        'window_start' => env('IG_STORY_WINDOW_START', '08:00'),
        'window_end' => env('IG_STORY_WINDOW_END', '22:00'),
        // Storylar orasidagi oraliq: kamida interval, ustiga 0..2*jitter (o'rtacha interval + jitter ± jitter)
        'interval_minutes' => (int) env('IG_STORY_INTERVAL_MINUTES', 90),
        'jitter_minutes' => (int) env('IG_STORY_JITTER_MINUTES', 15),
        // Faqat oxirgi shuncha kunda joylangan e'lonlar
        'fresh_days' => 3,
        // content_publishing_limit: 24 soatdagi chiqarishlar shu songa yetsa to'xtaydi (limit 50 ning yarmidan oldin)
        'quota_stop' => (int) env('IG_PUBLISH_QUOTA_STOP', 23),
        // Instagram rasmni qayta ishlashini kutish: urinishlar soni va oraligi (soniya)
        'status_checks' => 6,
        'status_check_delay' => 5,
        // Eski story rasmlari shuncha kundan keyin o'chiriladi
        'keep_images_days' => 14,

        // Kategoriya navbati (tartib bo'yicha aylanadi): pastdagi "categories" kalitlari
        'rotation' => ['ish', 'ijara', 'sotuv', 'xizmatlar'],

        // Rasm ichidagi matnlar (API orqali chiqqan storyga link stiker qo'yib bo'lmaydi)
        'brand' => "Navoiy E'lonlari",
        // Sotuvchi bilan aloqa: e'londagi telefon, bo'lmasa Telegram username (story'da havola bosilmaydi — matn)
        'contact_phone_label' => "Qo'ng'iroq qiling",
        'contact_telegram_label' => "Sotuvchiga Telegramda yozing",
        'footer_text' => "Bepul e'lon joylang — Telegram: Navoiy E'lonlari",
        'footer_channel' => env('IG_STORY_CHANNEL', '@navoiy_elonlaruz'),
        'footer_link' => env('IG_STORY_LINK', 't.me/NavoiyElonBot'),
        'price_negotiable' => 'Kelishiladi',
    ],
];
