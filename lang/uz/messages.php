<?php

// Foydalanuvchiga ko'rinadigan server xabarlari. Yangisini uchala tilda qo'shing: uz, ru, en
return [
    'ad_created' => "E'lon joylandi!",
    'ad_updated' => "E'lon yangilandi!",
    'bump_too_soon' => "E'lonni kuniga bir marta ko'tarish mumkin.",
    'ad_activated' => "E'lon faollashtirildi!",
    'ad_deactivated' => "E'lon to'xtatildi.",
    'ad_deleted' => "E'lon o'chirildi.",
    'ad_not_found' => "Ushbu e'lon mavjud emas yoki muddati tugagan.",
    'blocked' => "Hisobingiz administrator tomonidan bloklangan. E'lon joylash va tahrirlash imkoni yo'q.",
    'contact_blocked' => "Bu raqam yoki username bilan e'lon joylab bo'lmaydi. Xato deb hisoblasangiz, administratorga yozing.",
    'image_invalid' => "Rasm formati qo'llab-quvvatlanmaydi (JPG, PNG yoki WEBP).",
    'vitrina_not_found' => 'Vitrina topilmadi.',
    'vitrina_too_many_images' => 'Bitta mahsulotga ko‘pi bilan :max ta rasm.',
    'vitrina_limit' => 'Ko‘pi bilan :max ta vitrina ochish mumkin.',
    // Vitrina havolasi kartasi (PageMeta::forVitrina)
    'vitrina_types' => ['shop' => "Do'kon", 'menu' => 'Menyu', 'portfolio' => 'Portfolio', 'pricelist' => 'Xizmatlar', 'realty' => "Ko'chmas mulk"],
    'vitrina_items' => ':count ta mahsulot',
    'report_sent' => "Shikoyat yuborildi. Rahmat, ko'rib chiqamiz.",
    'report_own' => "O'z e'loningiz ustidan shikoyat qilib bo'lmaydi.",
    'saved_search_limit' => "Ko'pi bilan :max ta kuzatuv. Keraksizini profildan o'chiring.",
    'city_not_found' => 'Tanlangan shahar topilmadi.',
    'all_cities' => 'Barcha shaharlar',
    'logged_out' => 'Tizimdan chiqildi',
    'ai_draft_limit' => "Bugun matn bilan :max ta e'lon tayyorladingiz. Ertaga yana mumkin, hozir esa shakl orqali joylang.",

    'reasons' => [
        'fraud' => 'Firibgarlik',
        'sold' => 'Sotilgan / dolzarb emas',
        'wrong_category' => "Noto'g'ri bo'lim",
        'wrong_info' => "Noto'g'ri narx yoki ma'lumot",
        'spam' => 'Spam / takroriy',
        'prohibited' => 'Taqiqlangan mahsulot',
        'other' => 'Boshqa',
    ],
];
