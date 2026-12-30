<?php

use App\Support\FileSize;
use Illuminate\Support\Number;

test('sizes are readable', function (int $bytes, int $precision, string $text) {
    expect(FileSize::human($bytes, $precision))->toBe($text);
})->with([
    [0, 0, '0 B'],
    [1023, 0, '1 023 B'],
    [1536, 1, '1.5 KB'],
    [52_428_800, 0, '50 MB'],
    [128_849_018_880, 0, '120 GB'],
]);

// Serverdagi PHP'da intl bo'lmasligi mumkin: Number ishlatilsa sahifa faqat o'sha yerda yiqiladi
arch('the app does not depend on the intl extension')
    ->expect('App')
    ->not->toUse([Number::class, 'NumberFormatter', 'Collator', 'IntlDateFormatter', 'Transliterator']);
