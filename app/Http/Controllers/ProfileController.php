<?php

namespace App\Http\Controllers;

use App\Models\Favorite;
use App\Models\Product;
use App\Models\SearchLog;
use App\Services\ActivityLog;
use App\Support\UzbekText;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    /** Profil sahifasi uchun hammasi bitta so'rovda: statistika, sozlamalar, kuzatuvlar */
    public function show(Request $request)
    {
        $user = $request->user();
        $products = Product::query()->setEagerLoads([])->where('user_id', $user->id);

        return response()->json([
            'stats' => [
                'active' => (clone $products)->active()->count(),
                'total' => (clone $products)->count(),
                'views' => (int) (clone $products)->sum('views_count'),
                'favorites' => Favorite::where('user_id', $user->id)->count(),
                // 2 kun ichida tugaydigan faol e'lonlar: pastki menyu va "E'lonlarim" plitkasidagi qizil nuqta
                'expiring' => (clone $products)->whereNotNull('expires_at')
                    ->whereBetween('expires_at', [now(), now()->addDays(2)])->count(),
            ],
            // "Vitrinalarim" plitkasi: nechtasi bor va holatlari (pending / approved / rejected)
            'vitrinas' => $user->vitrinas()->setEagerLoads([])->get(['id', 'slug', 'status']),
            'saved_searches' => $user->savedSearches()->latest()->get(),
            'support_username' => config('services.telegram.support_username'),
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'phone' => ['nullable', 'string', 'max:32'],
            'notify_saved_searches' => ['sometimes', 'boolean'],
            'notify_expiry' => ['sometimes', 'boolean'],
            'notify_price_drop' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        $user->fill($validated)->save();

        return $user->load('activeDistrict');
    }

    /** Ilovadagi "botga yozishga ruxsat" oynasi natijasi (web_app_request_write_access) */
    public function writeAccess(Request $request)
    {
        $validated = $request->validate(['allowed' => ['required', 'boolean']]);

        $user = $request->user();
        $user->forceFill(['bot_can_message' => $validated['allowed']])->save();

        return $user->load('activeDistrict');
    }

    /**
     * Qidiruv "o'rnashgan"da (foydalanuvchi yozishni to'xtatgan yoki Enter bosgan) — admin statistikasi uchun.
     * Har bir harf bo'yicha emas: ilova o'zi kutib yuboradi.
     */
    public function logSearch(Request $request)
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'max:120'],
            'results_count' => ['required', 'integer', 'min:0'],
        ]);

        $query = UzbekText::normalize($validated['query']);
        // Adminning qidiruvlari statistikaga kirmaydi
        if (mb_strlen($query) >= 2 && $request->user()?->role !== 'admin') {
            $userId = $request->user()?->id;
            $session = ActivityLog::session($request->header('X-Session'));
            $log = SearchLog::create([
                'query' => mb_substr($query, 0, 120),
                'results_count' => $validated['results_count'],
                'user_id' => $userId,
                // Kim qidirdi: bir odamning 10 ta so'rovi "qidirganlar" sonida bitta
                'visitor' => $userId ? "u{$userId}" : ($session ? "s{$session}" : null),
            ]);
            // Sessiyasiz mehmon — kimligi noma'lum, alohida kishi sanaladi
            if (! $log->visitor) {
                $log->update(['visitor' => "g{$log->id}"]);
            }
            // Foydalanuvchi yo'lida va "jarayon" voronkasida ham ko'rinsin
            ActivityLog::record([['e' => 'search', 'r' => $query]], $userId, $session, $request->header('X-Client'), app()->getLocale());
        }

        return response()->noContent();
    }
}
