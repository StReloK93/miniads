<?php

namespace App\Services\Instagram;

use App\Models\Product;
use GdImage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * E'londan 1080×1920 Story rasmi (JPEG — Instagram webp qabul qilmaydi).
 * Tepada kategoriya belgisi, katta sarlavha, narx, shahar, sotuvchi bilan aloqa (telefon yoki Telegram username),
 * e'lon rasmi (bo'lsa), pastda kanal havolasi matn ko'rinishida.
 * Instagram tepa va pastki ~250px ni o'z tugmalari bilan yopadi — matn shu oraliqdan tashqarida turadi.
 * Yumaloq qirralar piksel qoplanishi bo'yicha silliqlanadi (katta kanvassiz — xotira ~10 MB).
 */
class StoryImage
{
    public const WIDTH = 1080;
    public const HEIGHT = 1920;

    private const PAD = 90;
    private const CONTENT = self::WIDTH - 2 * self::PAD;
    // Instagram UI yopmaydigan oraliq
    private const TOP = 220;
    private const BOTTOM = 1660;

    private const BACKGROUND = '#FFFFFF';
    private const ACCENT = '#2AABEE';
    private const ACCENT_SOFT = '#EAF6FD';
    private const TEXT = '#0F172A';
    private const MUTED = '#64748B';

    private ?GdImage $canvas = null;

    /**
     * @param string $directory public disk ichidagi papka ("instagram/stories")
     * @return string public diskka nisbatan yo'l ("instagram/stories/2026-11/uuid.jpg")
     */
    public function make(Product $product, string $label, string $directory): string
    {
        $this->canvas = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagealphablending($this->canvas, true);
        imagefilledrectangle($this->canvas, 0, 0, self::WIDTH - 1, self::HEIGHT - 1, $this->color(self::BACKGROUND));

        try {
            $this->draw($product, $label);

            ob_start();
            imagejpeg($this->canvas, null, 90);
            $jpeg = (string) ob_get_clean();
        } finally {
            // PHP 8 da imagedestroy hech narsa qilmaydi — havolani bo'shatamiz
            $this->canvas = null;
        }

        $path = trim($directory, '/') . '/' . now()->format('Y-m') . '/' . Str::uuid() . '.jpg';
        Storage::disk('public')->put($path, $jpeg);

        return $path;
    }

    /** Narx: "1 500 000 so'm" ("$ 300" — chapda turadigan valyuta). Narx yo'q — null (qator chiqmaydi) */
    public static function price(Product $product): ?string
    {
        if ($product->price === null) {
            return null;
        }

        $amount = number_format((float) $product->price, 0, '.', ' ');
        $type = trim((string) $product->price_type?->type);
        if ($type === '') {
            return $amount;
        }

        return $product->price_type->position === 'left' ? "{$type} {$amount}" : "{$amount} {$type}";
    }

    /**
     * Sotuvchi bilan aloqa — mini ilovadagi kabi: e'londagi telefon; "@nick" yozilgan bo'lsa yoki telefon yo'q bo'lsa —
     * Telegram username (kanal botining akkaunti emas). Hech biri yo'q — null (qator chiqmaydi).
     *
     * @return array{label: string, value: string}|null
     */
    public static function contact(Product $product): ?array
    {
        $phone = trim((string) $product->phone);
        if ($phone !== '' && ! str_starts_with($phone, '@')) {
            $digits = preg_replace('/\D/', '', $phone);
            $value = strlen($digits) === 9
                ? '+998 ' . substr($digits, 0, 2) . ' ' . substr($digits, 2, 3) . ' ' . substr($digits, 5, 2) . ' ' . substr($digits, 7, 2)
                : $phone;

            return ['label' => (string) config('instagram.stories.contact_phone_label'), 'value' => $value];
        }

        $username = ltrim($phone, '@');
        if ($username === '') {
            $owner = trim((string) $product->user?->username);
            $isBot = in_array(mb_strtolower($owner), ['telegramassistent', 'telegram_bot'], true);
            $username = $isBot ? '' : ltrim($owner, '@');
        }

        return $username !== ''
            ? ['label' => (string) config('instagram.stories.contact_telegram_label'), 'value' => "@{$username}"]
            : null;
    }

    /**
     * Shriftda yo'q belgilar (emoji) olib tashlanadi; o' g' dagi tutuq belgisi to'g'ri oʻ gʻ (U+02BB) bo'ladi.
     */
    public static function normalize(?string $text): string
    {
        $text = (string) $text;
        $text = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE00}-\x{FE0F}\x{200D}\x{20E3}]/u', '', $text) ?? $text;
        $text = preg_replace("/([oOgG])['`‘’ʼ]/u", '$1ʻ', $text) ?? $text;
        // Qolgan tutuq belgisi (mas'ul, e'lon) — tipografik ʼ (U+02BC): oddiy ' Inter'da keng bo'shliq bilan chiqadi
        $text = preg_replace("/(\\p{L})['`’](\\p{L})/u", '$1ʼ$2', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * So'zlar bo'yicha qatorlarga bo'ladi; sig'magan oxirgi qator "…" bilan tugaydi.
     *
     * @return list<string>
     */
    public static function wrap(string $text, string $font, float $size, int $maxWidth, int $maxLines): array
    {
        $fits = fn (string $line) => self::measure($line, $font, $size) <= $maxWidth;
        $lines = [];
        $current = '';

        foreach (preg_split('/\s+/u', self::normalize($text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            // Bitta so'z qatorga sig'masa — harflar bo'yicha bo'linadi
            while (! $fits($word)) {
                $head = '';
                foreach (mb_str_split($word) as $char) {
                    if (! $fits($head . $char)) {
                        break;
                    }
                    $head .= $char;
                }
                if ($current !== '') {
                    $lines[] = $current;
                    $current = '';
                }
                $lines[] = $head;
                $word = mb_substr($word, mb_strlen($head));
            }

            $candidate = $current === '' ? $word : "{$current} {$word}";
            if ($fits($candidate)) {
                $current = $candidate;
            } else {
                $lines[] = $current;
                $current = $word;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        if (count($lines) <= $maxLines) {
            return $lines;
        }

        $lines = array_slice($lines, 0, $maxLines);
        $last = rtrim($lines[$maxLines - 1], ' ,.;:-—');
        while ($last !== '' && ! $fits($last . '…')) {
            $last = rtrim(mb_substr($last, 0, -1), ' ,.;:-—');
        }
        $lines[$maxLines - 1] = $last . '…';

        return $lines;
    }

    /** Matn eni (piksel) */
    public static function measure(string $text, string $font, float $size): int
    {
        $box = imagettfbbox($size, 0, self::font($font), $text);

        return (int) abs($box[2] - $box[0]);
    }

    public static function font(string $weight): string
    {
        return resource_path("fonts/Inter-{$weight}.ttf");
    }

    private function draw(Product $product, string $label): void
    {
        $y = self::TOP;

        // Brend: ko'k nuqta + nom
        $this->circle(self::PAD + 12, $y + 21, 12, self::ACCENT);
        $this->text((string) config('instagram.stories.brand'), 'SemiBold', 30, self::PAD + 40, $y, self::TEXT);
        $y += 84;

        // Kategoriya belgisi (pill)
        $y += $this->pill(mb_strtoupper(self::normalize($label), 'UTF-8'), self::PAD, $y) + 50;

        $footerTop = $this->footer();
        $price = self::price($product);
        $city = $product->district?->name ?: 'Navoiy viloyati';
        $contact = self::contact($product);

        // Matn bloki balandligi: sarlavha + narx + shahar + aloqa
        $textHeight = fn (int $titleLines) => $titleLines * self::step(56, 1.14)
            + ($price !== null ? 30 + self::step(50) : 0)
            + 24 + self::step(32)
            + ($contact ? 36 + self::step(28) + 4 + self::step(46) : 0);

        // Rasm bo'lsa — matndan qolgan joyni egallaydi (320..680 px), sarlavha kerak bo'lsa 2 qatorga qisqaradi
        $photo = $this->photoPath($product);
        $photoHeight = 0;
        $titleLines = 3;
        if ($photo) {
            $titleLines = count(self::wrap($product->title, 'ExtraBold', 56, self::CONTENT, 3));
            $available = $footerTop - 50 - $y - 50 - $textHeight($titleLines);
            if ($available < 320) {
                $titleLines = min($titleLines, 2);
                $available = $footerTop - 50 - $y - 50 - $textHeight($titleLines);
            }
            $photoHeight = max(320, min(680, $available));
            if (! $this->photo($photo, self::PAD, $y, self::CONTENT, $photoHeight)) {
                $photoHeight = 0;
            }
        }

        if ($photoHeight > 0) {
            $y += $photoHeight + 50;
            $y += $this->paragraph($product->title, 'ExtraBold', 56, self::TEXT, $y, $titleLines, 1.14);
        } else {
            // Rasmsiz: matn bloki bo'sh joyda biroz yuqoriroq (40%) joylashadi — pastda katta bo'shliq qolmasin
            $titleLines = count(self::wrap($product->title, 'ExtraBold', 78, self::CONTENT, 6));
            $block = $titleLines * self::step(78, 1.14) + $textHeight(0);
            $y += max(30, (int) (($footerTop - 50 - $y - $block) * 0.4));
            $y += $this->paragraph($product->title, 'ExtraBold', 78, self::TEXT, $y, 6, 1.14);
        }

        if ($price !== null) {
            $y += 30;
            $y += $this->paragraph($price, 'ExtraBold', 50, self::ACCENT, $y, 1);
        }

        $y += 24;
        $this->circle(self::PAD + 9, $y + 23, 9, self::ACCENT);
        $this->text($city, 'Regular', 32, self::PAD + 34, $y, self::MUTED);
        $y += self::step(32);

        if ($contact) {
            $y += 36;
            $this->text($contact['label'], 'SemiBold', 28, self::PAD, $y, self::MUTED);
            $y += self::step(28) + 4;
            $this->paragraph($contact['value'], 'ExtraBold', 46, self::TEXT, $y, 1);
        }
    }

    /** Pastki blok (kanal va havola). @return int blok tepasi */
    private function footer(): int
    {
        $inner = self::PAD + 44;
        $text = self::wrap((string) config('instagram.stories.footer_text'), 'Regular', 26, self::CONTENT - 88, 2);
        $height = 40 + count($text) * self::step(26) + 14 + self::step(40) + 6 + self::step(26) + 36;
        $top = self::BOTTOM - $height;

        $this->roundedRect(self::PAD, $top, self::CONTENT, $height, 36, self::ACCENT_SOFT);
        $y = $top + 40;
        foreach ($text as $line) {
            $this->text($line, 'Regular', 26, $inner, $y, self::TEXT);
            $y += self::step(26);
        }
        $y += 14;
        $this->text((string) config('instagram.stories.footer_channel'), 'ExtraBold', 40, $inner, $y, self::ACCENT);
        $y += self::step(40) + 6;
        $this->text((string) config('instagram.stories.footer_link'), 'SemiBold', 26, $inner, $y, self::MUTED);

        return $top;
    }

    /** Qator balandligi (piksel): GD o'lchami punktda (96 dpi) */
    private static function step(float $size, float $lineHeight = 1.2): int
    {
        return (int) round($size * 1.333 * $lineHeight);
    }

    /** @return int egallagan balandlik */
    private function paragraph(string $text, string $font, float $size, string $color, int $top, int $maxLines, float $lineHeight = 1.2): int
    {
        $lines = self::wrap($text, $font, $size, self::CONTENT, $maxLines);
        $step = self::step($size, $lineHeight);
        foreach ($lines as $index => $line) {
            $this->text($line, $font, $size, self::PAD, $top + $index * $step, $color);
        }

        return count($lines) * $step;
    }

    /** $top — qator tepasi; asosiy chiziq shrift o'lchamidan hisoblanadi */
    private function text(string $text, string $font, float $size, int $x, int $top, string $color): void
    {
        $baseline = $top + (int) round($size * 1.333 * 0.82);
        imagettftext($this->canvas, $size, 0, $x, $baseline, $this->color($color), self::font($font), self::normalize($text));
    }

    /** @return int balandligi */
    private function pill(string $label, int $x, int $y): int
    {
        $size = 30;
        $height = 76;
        $width = self::measure($label, 'ExtraBold', $size) + 2 * 36;
        $this->roundedRect($x, $y, $width, $height, $height / 2, self::ACCENT);
        $this->text($label, 'ExtraBold', $size, $x + 36, $y + 17, '#FFFFFF');

        return $height;
    }

    private function photo(string $path, int $x, int $y, int $width, int $height): bool
    {
        try {
            $image = ImageManager::usingDriver(Driver::class)
                ->decodePath($path)
                ->cover($width, $height)
                ->core()
                ->native();
        } catch (\Throwable $e) {
            Log::warning("Instagram story: e'lon rasmi o'qilmadi ({$path}): {$e->getMessage()}");

            return false;
        }

        imagecopy($this->canvas, $image, $x, $y, 0, 0, $width, $height);
        unset($image);

        // Burchaklar: tashqi qismi fon rangi bilan (qirrasi silliq) yopiladi
        $this->corners($x, $y, $width, $height, 40, self::BACKGROUND, outside: true);

        return true;
    }

    private function photoPath(Product $product): ?string
    {
        $src = $product->images->first()?->src;
        if (! $src) {
            return null;
        }
        $disk = Storage::disk('public');
        $src = ltrim($src, '/');

        return $disk->exists($src) ? $disk->path($src) : null;
    }

    private function roundedRect(int $x, int $y, int $width, int $height, float $radius, string $color): void
    {
        $r = (int) min(round($radius), intdiv($width, 2), intdiv($height, 2));
        $c = $this->color($color);

        if ($width > 2 * $r) {
            imagefilledrectangle($this->canvas, $x + $r, $y, $x + $width - $r - 1, $y + $height - 1, $c);
        }
        if ($height > 2 * $r) {
            imagefilledrectangle($this->canvas, $x, $y + $r, $x + $width - 1, $y + $height - $r - 1, $c);
        }
        $this->corners($x, $y, $width, $height, $r, $color, outside: false);
    }

    private function circle(int $cx, int $cy, int $radius, string $color): void
    {
        $this->roundedRect($cx - $radius, $cy - $radius, 2 * $radius, 2 * $radius, $radius, $color);
    }

    /**
     * To'rt burchakni piksel qoplanishi bo'yicha bo'yaydi: outside=false — doira ichi (shakl), true — tashqarisi (niqob).
     */
    private function corners(int $x, int $y, int $width, int $height, int $r, string $color, bool $outside): void
    {
        $centers = [
            [$x, $y, $x + $r, $y + $r],
            [$x + $width - $r, $y, $x + $width - $r, $y + $r],
            [$x, $y + $height - $r, $x + $r, $y + $height - $r],
            [$x + $width - $r, $y + $height - $r, $x + $width - $r, $y + $height - $r],
        ];

        foreach ($centers as [$left, $top, $cx, $cy]) {
            for ($px = $left; $px < $left + $r; $px++) {
                for ($py = $top; $py < $top + $r; $py++) {
                    $distance = sqrt(($px + 0.5 - $cx) ** 2 + ($py + 0.5 - $cy) ** 2);
                    $inside = max(0.0, min(1.0, $r - $distance + 0.5));
                    $coverage = $outside ? 1 - $inside : $inside;
                    if ($coverage > 0) {
                        imagesetpixel($this->canvas, $px, $py, $this->color($color, $coverage));
                    }
                }
            }
        }
    }

    /** @param float $opacity 0..1 (GD alfa teskari: 0 — to'liq, 127 — shaffof) */
    private function color(string $hex, float $opacity = 1.0): int
    {
        return imagecolorallocatealpha(
            $this->canvas,
            hexdec(substr($hex, 1, 2)),
            hexdec(substr($hex, 3, 2)),
            hexdec(substr($hex, 5, 2)),
            127 - (int) round($opacity * 127),
        );
    }
}
