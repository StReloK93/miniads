<?php

namespace App\Support;

/** Hajmni o'qiladigan qilib yozadi. Laravel'ning Number klassi intl kengaytmasini talab qiladi, serverda u yo'q bo'lishi mumkin */
class FileSize
{
    private const UNITS = ['B', 'KB', 'MB', 'GB', 'TB'];

    public static function human(int|float $bytes, int $precision = 0): string
    {
        $unit = 0;
        while ($bytes >= 1024 && $unit < count(self::UNITS) - 1) {
            $bytes /= 1024;
            $unit++;
        }

        return number_format($bytes, $precision, '.', ' ') . ' ' . self::UNITS[$unit];
    }
}
