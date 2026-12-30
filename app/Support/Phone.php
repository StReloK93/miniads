<?php

namespace App\Support;

/**
 * O'zbek telefon raqamlari yagona ko'rinishda: 93-123-45-67 (+998 / 998 / 8 old qo'shimchasisiz).
 * Mini app formasi va profil ham shu ko'rinishda ishlaydi.
 */
class Phone
{
    /**
     * Matn ichidagi raqam: +998 90 123 45 67, 998901234567, (90) 123-45-67, 90 123 4567, 901234567.
     * Ortidan valyuta kelsa (narx) — tegilmaydi.
     */
    private const IN_TEXT = '/(?<![\d+])(?:(?:\+\s?)?998[\s.\-]*)?\(?([2-9]\d)\)?[\s.\-]?(\d{3})[\s.\-]?(\d{2})[\s.\-]?(\d{2})(?!\d)(?!\s*(?:\$|usd|dollar|so[\'’`ʻ]?m|sum|сум|сўм|ming|минг|mln|млн|y\.?e\b|у\.?е))/ui';

    /** Bazadagi "phone" ustunining solishtirish kaliti: oxirgi 9 raqam (har qanday yozilishda bir xil) */
    public const KEY_SQL = "SUBSTR(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(phone, ''), '-', ''), ' ', ''), '+', ''), '(', ''), ')', ''), -9)";

    /** KEY_SQL bilan bir xil kalit, PHP'da: 9 raqamdan kam bo'lsa — null */
    public static function key(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) >= 9 ? substr($digits, -9) : null;
    }

    /** Bitta qiymatni formatlaydi. "@nick" o'zgarmaydi; tanilmagan qiymat o'zicha qoladi. */
    public static function format(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (str_starts_with($value, '@')) {
            return $value;
        }

        $digits = preg_replace('/\D/', '', $value);
        if (strlen($digits) === 12 && str_starts_with($digits, '998')) {
            $digits = substr($digits, 3);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '8')) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) !== 9) {
            return $value;
        }

        return substr($digits, 0, 2).'-'.substr($digits, 2, 3).'-'.substr($digits, 5, 2).'-'.substr($digits, 7, 2);
    }

    /** Matndagi (masalan e'lon tavsifidagi) barcha raqamlarni 93-123-45-67 ko'rinishiga keltiradi. */
    public static function formatInText(string $text): string
    {
        return preg_replace_callback(self::IN_TEXT, fn (array $m) => "{$m[1]}-{$m[2]}-{$m[3]}-{$m[4]}", $text) ?? $text;
    }

    /** Matndagi har bir raqamni (93-123-45-67 ko'rinishida) $replace natijasiga almashtiradi. */
    public static function replaceInText(string $text, callable $replace): string
    {
        return preg_replace_callback(self::IN_TEXT, fn (array $m) => $replace("{$m[1]}-{$m[2]}-{$m[3]}-{$m[4]}"), $text) ?? $text;
    }

    /**
     * Matndagi barcha raqamlar, 93-123-45-67 ko'rinishida.
     *
     * @return string[]
     */
    public static function allInText(string $text): array
    {
        preg_match_all(self::IN_TEXT, $text, $matches, PREG_SET_ORDER);

        return array_map(fn (array $m) => "{$m[1]}-{$m[2]}-{$m[3]}-{$m[4]}", $matches);
    }

    /** Raqam matnda bormi — har qanday ko'rinishda (+998 93 123 45 67, 931234567, 93-123-45-67) */
    public static function inText(string $phone, string $text): bool
    {
        $digits = substr(preg_replace('/\D/', '', $phone), -9);

        return strlen($digits) === 9 && str_contains(preg_replace('/\D/', '', $text), $digits);
    }
}
