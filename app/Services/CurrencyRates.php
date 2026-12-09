<?php

namespace App\Services;

use App\Models\PriceType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Valyuta kurslari — O'zbekiston Markaziy banki (cbu.uz) ochiq API'sidan, kalitsiz.
 * price_types.name — valyuta kodi (USD, EUR...); so'm (UZS) kursi doim 1.
 * API ishlamasa oxirgi saqlangan kurs qoladi.
 */
class CurrencyRates
{
    private const URL = 'https://cbu.uz/uz/arkhiv-kursov-valyut/json/%s/';

    /** @return array<string, float> yangilangan kurslar: kod => so'm */
    public function refresh(): array
    {
        $rates = [];
        $changed = false;

        foreach (PriceType::query()->where('name', '!=', PriceType::BASE)->get() as $type) {
            $rate = $this->fetch((string) $type->name);
            if ($rate === null) {
                continue;
            }

            $rates[$type->name] = $rate;
            if (abs((float) $type->rate - $rate) >= 0.0001) {
                $type->forceFill(['rate' => $rate])->save();
                $changed = true;
            }
        }

        if ($changed) {
            self::recalculate();
        }

        return $rates;
    }

    /** Barcha e'lonlarning so'mdagi narxi joriy kurs bo'yicha (hodisasiz, bitta so'rov) */
    public static function recalculate(): int
    {
        return DB::update(
            'UPDATE products SET price_uzs = ROUND(price * COALESCE((SELECT rate FROM price_types WHERE price_types.id = products.price_type_id), 1), 2)'
        );
    }

    private function fetch(string $code): ?float
    {
        if (! preg_match('/^[A-Z]{3}$/', $code)) {
            return null;
        }

        try {
            $response = Http::timeout(15)->retry(2, 1000, throw: false)->get(sprintf(self::URL, $code));
        } catch (\Throwable $e) {
            Log::warning("Valyuta kursi olinmadi ({$code}): {$e->getMessage()}");

            return null;
        }

        $rate = (float) $response->json('0.Rate', 0);
        // Ba'zi valyutalar 10 yoki 100 birlik uchun beriladi
        $nominal = max(1, (int) $response->json('0.Nominal', 1));

        if (! $response->successful() || $rate <= 0) {
            Log::warning("Valyuta kursi olinmadi ({$code}): HTTP {$response->status()}");

            return null;
        }

        return round($rate / $nominal, 4);
    }
}
