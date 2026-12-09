<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class PriceType extends Model
{
    use HasTranslations;

    /** Asosiy valyuta: narxlar shunga keltirilib solishtiriladi (products.price_uzs) */
    public const BASE = 'UZS';

    private const RATES_CACHE_KEY = 'price_types:rates';

    // "So'm" → "сум" / "sum"; "$" hamma tilda bir xil
    protected array $translatable = ['type'];

    protected $fillable = [
        'name',
        'type',
        'position',
        'translations',
    ];

    protected $casts = [
        'rate' => 'float',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::RATES_CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::RATES_CACHE_KEY));
    }

    /** 1 birlik necha so'm; narx turi yo'q yoki noma'lum — so'm deb olinadi */
    public static function rateFor(?int $priceTypeId): float
    {
        if (! $priceTypeId) {
            return 1.0;
        }

        $rates = Cache::remember(self::RATES_CACHE_KEY, 3600, fn () => self::query()->pluck('rate', 'id')->all());

        return (float) ($rates[$priceTypeId] ?? 1) ?: 1.0;
    }
}
