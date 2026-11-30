<?php

/*
 * Instagram direkt bot matnlari va tugmalari. Bemalol o'zgartiring, keyin: php artisan config:clear
 * (serverda config:cache ishlatilsa — php artisan config:cache).
 *
 * Meta cheklovlari: quick reply tugmasi matni ko'pi bilan 20 belgi, tugmalar 13 tadan oshmaydi,
 * xabar matni 1000 belgigacha. Uzunroq bo'lsa bot o'zi qisqartiradi.
 *
 * Tugma payload'lari (o'zgartirmang, faqat title ni o'zgartiring):
 *   MENU — bosh menyu, POST_AD — e'lon joylash yo'riqnomasi, CAT:<kalit> — kategoriya e'lonlari
 *   (kalitlar: config/instagram.php → categories), OTHER — admin bilan bog'lanish, ADS_PRICE — reklama narxi.
 *
 * Matndagi :link — mini ilova havolasi (link quyida).
 */
return [

    // Mini ilova havolasi (Telegram)
    'link' => env('IG_BOT_LINK', 'https://t.me/NavoiyElonBot'),

    // "Boshqa savol" yoki erkin matndan keyin bot shu suhbatda shuncha soat jim turadi (admin javob beradi)
    'mute_hours' => 12,

    // Kategoriyada bir martada ko'rsatiladigan e'lonlar soni
    'per_page' => 3,

    'greeting' => "Assalomu alaykum! Navoiy E'lonlari 👋 Sizga nima kerak?",

    'menu' => [
        ['title' => "E'lon joylash", 'payload' => 'POST_AD'],
        ['title' => 'Ish izlayapman', 'payload' => 'CAT:ish'],
        ['title' => 'Ijara', 'payload' => 'CAT:ijara'],
        ['title' => 'Sotuv', 'payload' => 'CAT:sotuv'],
        ['title' => 'Boshqa savol', 'payload' => 'OTHER'],
    ],

    // Suhbat boshidagi tayyor savollar (Ice Breakers, 4 tagacha). O'rnatish: php artisan instagram:setup-profile
    'ice_breakers' => [
        ['question' => "E'lonni qanday joylayman?", 'payload' => 'POST_AD'],
        ['question' => "Ish e'lonlari", 'payload' => 'CAT:ish'],
        ['question' => "Ijara e'lonlari", 'payload' => 'CAT:ijara'],
        ['question' => 'Reklama narxi', 'payload' => 'ADS_PRICE'],
    ],

    'buttons' => [
        'more' => "Yana ko'rsat",
        'post_ad' => "E'lon joylash",
        'menu' => 'Bosh menyu',
    ],

    // Kategoriya e'lonlari. :label — kategoriya nomi; e'lon qatorida :n, :title, :price, :city, :url
    'category_heading' => ":label bo'limidagi oxirgi e'lonlar:",
    'category_item' => ":n. :title\n:price · :city\n:url",
    'category_footer' => "Barcha e'lonlar ilovada: :link",
    'category_empty' => "Hozircha bu bo'limda yangi e'lon yo'q. Barcha e'lonlarni ilovada ko'ring: :link",
    'category_no_more' => "Bu bo'limdagi boshqa e'lonlarni ilovada ko'ring: :link",
    'price_negotiable' => 'Kelishiladi',

    'post_ad' => "E'lon joylash bepul:\n"
        . "1. Telegramda :link ni oching\n"
        . "2. \"E'lon joylash\" tugmasini bosing\n"
        . "3. Sarlavha, narx, rasm va telefon raqamingizni kiriting\n"
        . "E'loningiz darhol ilovada va kanalimizda chiqadi.",

    'handoff' => 'Savolingizni yozing, admin tez orada javob beradi.',

    'ads_price' => "Reklama narxlari bo'yicha admin tez orada javob beradi. Qanday reklama kerakligini yozib qoldiring.",

    // Adminlarga Telegram xabari (HTML). :user — Instagram foydalanuvchisi, :text — yozgan xabari
    'admin_alert' => "<b>Instagramda yangi savol</b>\nFoydalanuvchi: :user\n:text\n\nJavob berish: https://www.instagram.com/direct/inbox/",
    // Bot jim turgan paytda kelgan xabarlar ham adminga yuboriladi, lekin bitta suhbatdan shuncha daqiqada bir marta
    'admin_forward_minutes' => 15,
];
