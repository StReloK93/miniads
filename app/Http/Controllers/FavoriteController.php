<?php

namespace App\Http\Controllers;

use App\Models\Favorite;
use Illuminate\Http\Request;
use App\Models\Product;
use Illuminate\Support\Carbon;

class FavoriteController extends Controller
{

    /**
     * Muddati tugagan (yoki "Sotildi" deb to'xtatilgan) e'lon ham sevimlilarda qoladi — ro'yxat oxirida,
     * ilova uni xira qilib "Muddati tugagan" / "Sotildi" deb ko'rsatadi. O'chirilgan (arxiv) e'lonlar chiqmaydi.
     */
    public function index(Request $request)
    {
        $now = now();

        return Product::query()
            ->whereHas(
                'favorites',
                fn($q) =>
                $q->where('user_id', $request->user()->id)
            )
            ->withExists([
                'favorites as is_favorite' => fn($q) =>
                    $q->where('user_id', $request->user()->id)
            ])
            ->orderByRaw('(expires_at IS NOT NULL AND expires_at < ?)', [$now])
            ->latest()
            ->get()
            ->each(fn (Product $product) => $product->setAttribute(
                'is_expired',
                $product->expires_at !== null && Carbon::parse($product->expires_at)->lt($now),
            ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
        ]);

        // Ikki marta bosilsa unique index xatosi chiqmasligi uchun
        return Favorite::firstOrCreate([
            'user_id' => $request->user()->id,
            'product_id' => $validated['product_id'],
        ]);
    }


    public function destroy($id, Request $request)
    {
        Favorite::where([
            ['user_id', '=', $request->user()->id],
            ['product_id', '=', $id]
        ])->delete();
        return response()->json(null, 204);
    }
}
