<?php

namespace App\Support;

/**
 * Qidiruvga e'lon matnini yozganlarni ajratish ("Nexia 2 sotiladi 93 123 45 67", "e'lon berish").
 * Admin "E'lon yozganlar" ro'yxatida ko'radi; ilova ham shunday so'rovda "E'lon joylash" kartasini chiqaradi
 * (o'sha qoidalar: resources/application/features/search/adIntent.ts).
 *
 * Matn UzbekText::normalize qilingan bo'lishi kerak (kichik harf, lotin, tinish belgilarisiz).
 */
class AdIntent
{
    /** Sotish / ijara / e'lon berish so'zlari (normalize qilingan ko'rinishda) */
    private const WORDS = '/\b(sotiladi|sotilyapti|sotilyapdi|sotaman|sotamiz|sotuvga|sotuvda|beriladi|beraman|'
        . 'ijaraga (beriladi|beraman|beramiz)|sotib olaman|olaman|prodayu|prodaetsya|prodayotsya|prodam|sdayu|sdaetsya|sdayotsya|'
        . 'elon (ber|joyla|qoy|qil|chiqar|tashla)\w*|elonni? (ber|joyla|qoy)\w*|reklama|obyavlen\w*|razmest\w*)\b/u';

    /** Telefon raqami: 93 123 45 67, 931234567, 998931234567 */
    private const PHONE = '/\b(998\s?)?\d{2}\s?\d{3}\s?\d{2}\s?\d{2}\b/u';

    /** Narx: "narxi 120", "120 ming", "15 mln", "300 dollar" */
    private const PRICE = '/\b(narxi?\s?\d|tsena\s?\d|\d+\s?(ming|mln|million|dollar|som|sum|usd|ye)\b)/u';

    public static function looksLikeAd(string $normalized): bool
    {
        if ($normalized === '') {
            return false;
        }

        // Odatdagi qidiruv 1–3 so'z; 7+ so'z yoki uzun matn — e'lon matni
        if (mb_strlen($normalized) >= 50 || count(preg_split('/\s+/u', $normalized)) >= 7) {
            return true;
        }

        return (bool) (preg_match(self::WORDS, $normalized)
            || preg_match(self::PHONE, $normalized)
            || preg_match(self::PRICE, $normalized));
    }
}
