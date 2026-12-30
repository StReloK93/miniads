<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductTelegramId;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sotuvchiga e'lon natijasi: ilovada va Telegram kanalda necha marta ko'rildi, necha kishi bog'landi.
 * "E'lonlarim" sahifasi va botning muddat eslatmasi shu yerdan oladi.
 */
class ProductResults
{
    /**
     * Har e'longa `channel_views` (kanalga chiqmagan bo'lsa null) va `contacts_count` qo'shadi.
     *
     * @param  Collection<int, Product>  $products
     */
    public static function attach(Collection $products): Collection
    {
        if ($products->isEmpty()) {
            return $products;
        }

        $ids = $products->pluck('id');
        $views = ProductTelegramId::whereIn('product_id', $ids)
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(views + views_archived) as total')
            ->pluck('total', 'product_id');

        $contacts = DB::table('contact_clicks')
            ->whereIn('target', $ids->map(fn ($id) => (string) $id)->all())
            ->get(['target', 'visitor', 'user_id'])
            ->groupBy('target');

        return $products->each(function (Product $product) use ($views, $contacts): void {
            $product->setAttribute('channel_views', $views->has($product->id) ? (int) $views[$product->id] : null);
            // Bir kishi ham qo'ng'iroq qilib, ham yozgan bo'lsa — baribir bitta kishi. Egasining o'zi sanalmaydi
            $product->setAttribute('contacts_count', ($contacts[$product->id] ?? collect())
                ->reject(fn ($click) => (int) $click->user_id === (int) $product->user_id)
                ->unique('visitor')
                ->count());
        });
    }
}
