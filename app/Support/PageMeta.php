<?php

namespace App\Support;

use App\Models\Product;
use App\Models\Vitrina;
use Illuminate\Support\Str;

/**
 * Sahifa sarlavhasi va havola kartasi (Open Graph). Havola Telegram yoki boshqa joyda ulashilganda
 * rasm, sarlavha va narx bilan chiroyli karta bo'lib chiqadi. Sayt — SPA, shuning uchun meta server tomonda qo'yiladi.
 */
class PageMeta
{
    public const SITE_NAME = "Navoiy e'lonlari";

    /** @return array{title: string, description: string, image: ?string, url: string, type: string} */
    public static function default(): array
    {
        return [
            'title' => self::SITE_NAME,
            'description' => "Navoiy viloyati bo'yicha e'lonlar: uy-joy, avto, ish, xizmatlar va boshqalar. E'lon joylash bepul.",
            'image' => null,
            'url' => url()->current(),
            'type' => 'website',
        ];
    }

    /** Faol e'lon uchun; o'chirilgan yoki muddati o'tgan bo'lsa — umumiy sayt kartasi (yopiq e'lon ma'lumoti chiqmasin) */
    public static function forProduct(int $id): array
    {
        $product = Product::active()->with(['images', 'price_type', 'district'])->find($id);
        if (! $product) {
            return self::default();
        }

        $price = $product->price === null
            ? null
            : number_format((float) $product->price, 0, '.', ' ') . ($product->price_type?->type ? ' ' . $product->price_type->type : '');
        $summary = collect([$price, $product->district?->name])->filter()->implode(' · ');
        $description = trim($summary . ($product->description ? ' — ' . Str::limit(Str::squish($product->description), 160) : ''));

        $image = $product->images->first();

        return [
            'title' => Str::limit($product->title, 90) . ' — ' . self::SITE_NAME,
            'description' => $description,
            'image' => $image ? url('storage/' . ltrim($image->src, '/')) : null,
            'url' => url("product/{$product->id}"),
            'type' => 'product',
        ];
    }

    /**
     * Vitrina havolasi: nomi, turi, tavsifi va rasmi (muqova, bo'lmasa logo, bo'lmasa birinchi mahsulot rasmi).
     * Tasdiqlanmagan vitrina — umumiy sayt kartasi.
     */
    public static function forVitrina(string $slug): array
    {
        $vitrina = Vitrina::approved()->withCount('items')->where('slug', $slug)->first();
        if (! $vitrina) {
            return self::default();
        }

        $type = __("messages.vitrina_types.{$vitrina->type}");
        $summary = collect([
            $vitrina->items_count ? trans_choice('messages.vitrina_items', $vitrina->items_count, ['count' => $vitrina->items_count]) : null,
            $vitrina->district?->name,
        ])->filter()->implode(' · ');
        $about = $vitrina->description ? Str::limit(Str::squish($vitrina->description), 160) : null;

        $image = $vitrina->cover ?: $vitrina->logo ?: $vitrina->items()->whereNotNull('images')->limit(20)->get()
            ->map(fn ($item) => $item->images[0]['src'] ?? null)->filter()->first();

        return [
            'title' => Str::limit($vitrina->name, 80) . " — {$type}",
            'description' => trim($summary . ($about ? ($summary ? ' — ' : '') . $about : '')),
            'image' => $image ? url('storage/' . ltrim($image, '/')) : null,
            'url' => url("v/{$vitrina->slug}"),
            'type' => 'website',
        ];
    }
}
