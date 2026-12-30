<?php

namespace App\Http\Controllers;

use App\Models\SavedSearch;
use App\Models\User;
use App\Services\ActivityLog;
use App\Support\AdIntent;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Admin tahlili "necha marta" emas, "necha kishi" va "kim" bo'yicha:
 * qidiruvlar (kim nima qidirdi, kim qidiruvga e'lon matnini yozdi), kuzatuvlar, jarayon voronkasi,
 * qaysi soatlarda kirishadi va sodiq foydalanuvchilar.
 */
class AdminInsightsController extends Controller
{
    /** Sodiq: 2 kundan ko'p kirgan va bugun yoki kecha kirgan */
    private const LOYAL_MIN_DAYS = 3;

    /**
     * Davr: ?date=YYYY-MM-DD — bitta kun, aks holda ?days — bugun bilan tugaydigan oxirgi kunlar.
     *
     * @return array{0: Carbon, 1: Carbon, 2: int, 3: ?string}
     */
    private function period(Request $request, array $allowedDays = [1, 7, 30]): array
    {
        $validated = $request->validate([
            'days' => ['nullable', 'integer', Rule::in($allowedDays)],
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        if (filled($validated['date'] ?? null)) {
            $day = Carbon::parse($validated['date']);

            return [$day->copy()->startOfDay(), $day->copy()->endOfDay(), 1, $day->toDateString()];
        }
        $days = (int) ($validated['days'] ?? 7);

        return [now()->subDays($days - 1)->startOfDay(), now()->endOfDay(), $days, null];
    }

    /* ================= Qidiruvlar ================= */

    public function searchStats(Request $request)
    {
        [$from, $to, $days, $date] = $this->period($request);
        $logs = fn () => DB::table('search_logs')->whereBetween('created_at', [$from, $to]);

        // So'z bo'yicha: necha KISHI qidirdi (asosiy), necha marta — ikkinchi darajali
        $byQuery = fn ($query) => $query
            ->selectRaw('query, COUNT(DISTINCT visitor) as people, COUNT(*) as searches, MAX(created_at) as last_at')
            ->groupBy('query')
            ->orderByDesc('people')
            ->orderByDesc('last_at')
            ->limit(40)
            ->get()
            ->map(fn ($row) => [
                'query' => $row->query,
                'people' => (int) $row->people,
                'searches' => (int) $row->searches,
                'avg_results' => isset($row->avg_results) ? (int) $row->avg_results : null,
                'last_at' => self::iso($row->last_at),
            ]);

        $daily = $days > 1 ? $logs()
            ->selectRaw('DATE(created_at) as d, COUNT(DISTINCT visitor) as people, COUNT(*) as searches')
            ->groupBy('d')
            ->get()
            ->keyBy('d') : collect();

        $adLike = $this->adLikeSearches($logs());

        return response()->json([
            'days' => $days,
            'date' => $date,
            'total' => $logs()->count(),
            'people' => $logs()->distinct()->count('visitor'),
            'people_registered' => $logs()->whereNotNull('user_id')->distinct()->count('visitor'),
            'people_empty' => $logs()->where('results_count', 0)->distinct()->count('visitor'),
            'daily' => $days > 1 ? collect(range($days - 1, 0))->map(function (int $ago) use ($daily) {
                $key = now()->subDays($ago)->toDateString();

                return [
                    'date' => $key,
                    'people' => (int) ($daily[$key]->people ?? 0),
                    'searches' => (int) ($daily[$key]->searches ?? 0),
                ];
            })->values() : [],
            'top' => $byQuery($logs()->selectRaw('ROUND(AVG(results_count)) as avg_results')),
            'not_found' => $byQuery($logs()->where('results_count', 0)),
            'searchers' => $this->searchers($logs()),
            'ad_like' => $adLike,
            'ad_like_people' => collect($adLike)->pluck('visitor')->unique()->count(),
        ]);
    }

    /**
     * Kimlar qidiryapti: har kishi bitta qator — nechta so'z yozdi, oxirgi so'rovlari, oxirgi marta qachon.
     * Mehmonlar (ro'yxatdan o'tmagan) ham bor, lekin ismsiz.
     */
    private function searchers($logs): array
    {
        $people = (clone $logs)
            ->whereNotNull('visitor')
            ->selectRaw('visitor, MAX(user_id) as user_id, COUNT(*) as searches, COUNT(DISTINCT query) as queries,
                SUM(CASE WHEN results_count = 0 THEN 1 ELSE 0 END) as empty_count, MAX(created_at) as last_at')
            ->groupBy('visitor')
            ->orderByDesc('last_at')
            ->limit(60)
            ->get();

        $recent = (clone $logs)
            ->whereIn('visitor', $people->pluck('visitor'))
            ->orderByDesc('created_at')
            ->get(['visitor', 'query', 'results_count', 'created_at'])
            ->groupBy('visitor');
        $users = $this->usersById($people->pluck('user_id'));

        return $people->map(fn ($row) => [
            'visitor' => $row->visitor,
            'user' => $users[$row->user_id] ?? null,
            'searches' => (int) $row->searches,
            'queries' => (int) $row->queries,
            // "empty" MySQL 8 da band so'z — SQL'da empty_count
            'empty' => (int) $row->empty_count,
            'last_at' => self::iso($row->last_at),
            // Bir xil so'z qayta yozilsa — bir marta, eng yangisi birinchi
            'recent' => $recent->get($row->visitor, collect())
                ->unique('query')
                ->take(12)
                ->map(fn ($log) => ['query' => $log->query, 'found' => (int) $log->results_count > 0, 'at' => self::iso($log->created_at)])
                ->values(),
        ])->values()->all();
    }

    /**
     * Qidiruvga e'lon matnini yozganlar ("Nexia sotiladi 93…", "e'lon berish"): ular e'lon joylashni
     * qidiruv deb o'ylagan. Har kishi + so'z — bitta qator, eng yangisi birinchi.
     */
    private function adLikeSearches($logs): array
    {
        $rows = (clone $logs)
            ->selectRaw('query, visitor, MAX(user_id) as user_id, MAX(created_at) as last_at')
            ->groupBy('query', 'visitor')
            ->orderByDesc('last_at')
            ->limit(3000)
            ->get()
            ->filter(fn ($row) => AdIntent::looksLikeAd($row->query))
            ->take(80)
            ->values();
        $users = $this->usersById($rows->pluck('user_id'));

        // Bu odam keyin baribir e'lon joyladimi (qidiruvdan keyin)
        $posted = $rows->pluck('user_id')->filter()->unique()->isEmpty() ? collect() : DB::table('products')
            ->whereIn('user_id', $rows->pluck('user_id')->filter()->unique())
            ->where('created_at', '>=', $rows->min('last_at'))
            ->groupBy('user_id')
            ->selectRaw('user_id, MAX(created_at) as last_created')
            ->pluck('last_created', 'user_id');

        return $rows->map(fn ($row) => [
            'query' => $row->query,
            'visitor' => $row->visitor,
            'user' => $users[$row->user_id] ?? null,
            'at' => self::iso($row->last_at),
            'posted_after' => $row->user_id && isset($posted[$row->user_id]) && $posted[$row->user_id] >= $row->last_at,
        ])->all();
    }

    /** Bazadagi vaqt (ilova vaqt zonasida) → ISO: brauzer to'g'ri o'qisin */
    private static function iso(?string $value): ?string
    {
        return $value ? Carbon::parse($value)->toISOString() : null;
    }

    /** @return Collection<int, array{id: int, name: string, username: ?string}> */
    private function usersById(Collection $ids): Collection
    {
        $ids = $ids->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return User::whereIn('id', $ids)->get(['id', 'name', 'username'])
            ->mapWithKeys(fn (User $user) => [$user->id => ['id' => $user->id, 'name' => $user->name, 'username' => $user->username]]);
    }

    /* ================= Kuzatuvlar ================= */

    /**
     * Kimlar kuzatuvdan foydalanyapti va nimani kuzatyapti (saqlangan qidiruvlar).
     * Har kishi bitta qator, ichida uning kuzatuvlari.
     */
    public function savedSearches()
    {
        $searches = SavedSearch::with('user:id,name,username,bot_can_message,blocked_at')
            // Adminning sinov kuzatuvlari statistikaga kirmaydi
            ->whereHas('user', fn ($query) => $query->where(fn ($query) => $query->whereNull('role')->orWhere('role', '!=', 'admin')))
            ->latest()
            ->get();

        $people = $searches->groupBy('user_id')
            ->filter(fn (Collection $items) => $items->first()->user !== null)
            ->map(function (Collection $items) {
                $user = $items->first()->user;

                return [
                    'user' => ['id' => $user->id, 'name' => $user->name, 'username' => $user->username],
                    // Bot yozolmasa — kuzatuv xabarlari unga yetmaydi
                    'reachable' => (bool) $user->bot_can_message && $user->blocked_at === null,
                    'last_at' => $items->max('created_at')?->toISOString(),
                    'items' => $items->map(fn (SavedSearch $search) => [
                        'id' => $search->id,
                        'label' => $search->label ?: $search->query,
                        'query' => $search->query,
                        'is_paused' => $search->is_paused,
                        'created_at' => $search->created_at?->toISOString(),
                        'last_notified_at' => $search->last_notified_at?->toISOString(),
                    ])->values(),
                ];
            })
            ->sortByDesc('last_at')
            ->values();

        return response()->json([
            'summary' => [
                'searches' => $searches->count(),
                'people' => $people->count(),
                'active' => $searches->where('is_paused', false)->count(),
                'paused' => $searches->where('is_paused', true)->count(),
                'unreachable' => $people->where('reachable', false)->count(),
                'notified_week' => $searches->filter(fn (SavedSearch $search) => $search->last_notified_at?->gte(now()->subDays(7)))->count(),
            ],
            // Eng ko'p kuzatilayotgan so'zlar (talab: shu narsalarni kutishyapti)
            // So'zsiz kuzatuvda (bo'lim bo'yicha) — uning nomi
            'top' => $searches->groupBy(fn (SavedSearch $search) => $search->query ?: $search->label)
                ->map(fn (Collection $items, string $query) => ['query' => $query, 'people' => $items->pluck('user_id')->unique()->count()])
                ->sortByDesc('people')
                ->take(15)
                ->values(),
            'people' => $people,
        ]);
    }

    /* ================= Jarayon va auditoriya ================= */

    /**
     * Jarayon voronkasi (noyob odamlar) va hafta kuni × soat bo'yicha kirganlar — xom fayllardan
     * (oxirgi ActivityLog::rawDays() kun).
     */
    public function process(Request $request)
    {
        $days = (int) ($request->validate(['days' => ['nullable', 'integer', Rule::in([1, 7, 14])]])['days'] ?? 7);
        ActivityLog::aggregate(now()->toDateString());

        return response()->json([
            ...ActivityLog::process($days),
            'raw_days' => ActivityLog::rawDays(),
        ]);
    }

    /**
     * Foydalanuvchilar faolligi (ro'yxatdan o'tganlar, user_visits — bir kunda bir qator):
     * 30 kunlik kirganlar (yangi / qaytgan), necha kun kirgani bo'yicha guruhlar va sodiqlar ro'yxati.
     */
    public function audience()
    {
        ActivityLog::aggregate(now()->toDateString());

        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();
        $start = now()->subDays(29)->toDateString();

        $perUser = DB::table('user_visits')
            ->selectRaw('user_id, COUNT(*) as visit_days, MIN(date) as first_date, MAX(date) as last_date')
            ->groupBy('user_id');
        $firstDates = DB::query()->fromSub($perUser, 'v')->pluck('first_date', 'user_id')
            ->map(fn ($value) => substr((string) $value, 0, 10));

        // Kunlar: kirgan foydalanuvchilar — birinchi marta (yangi) yoki avval ham kirgan (qaytgan)
        $daily = [];
        DB::table('user_visits')->where('date', '>=', $start)->get(['user_id', 'date'])
            ->each(function ($visit) use (&$daily, $firstDates) {
                $date = substr((string) $visit->date, 0, 10);
                $daily[$date] ??= ['new' => 0, 'returning' => 0];
                $daily[$date][($firstDates[$visit->user_id] ?? $date) === $date ? 'new' : 'returning']++;
            });

        $buckets = DB::query()->fromSub($perUser, 'v')
            ->selectRaw("SUM(CASE WHEN visit_days = 1 THEN 1 ELSE 0 END) as d1,
                SUM(CASE WHEN visit_days = 2 THEN 1 ELSE 0 END) as d2,
                SUM(CASE WHEN visit_days BETWEEN 3 AND 4 THEN 1 ELSE 0 END) as d3,
                SUM(CASE WHEN visit_days BETWEEN 5 AND 9 THEN 1 ELSE 0 END) as d5,
                SUM(CASE WHEN visit_days >= 10 THEN 1 ELSE 0 END) as d10")
            ->first();

        $loyalRows = DB::query()->fromSub($perUser, 'v')
            ->where('visit_days', '>=', self::LOYAL_MIN_DAYS)
            ->where('last_date', '>=', $yesterday)
            ->orderByDesc('visit_days')
            ->get();
        $weekVisits = DB::table('user_visits')
            ->whereIn('user_id', $loyalRows->pluck('user_id'))
            ->where('date', '>=', now()->subDays(6)->toDateString())
            ->groupBy('user_id')
            ->selectRaw('user_id, COUNT(*) as days')
            ->pluck('days', 'user_id');
        $users = User::whereIn('id', $loyalRows->pluck('user_id'))
            ->withCount(['products' => fn ($query) => $query->withTrashed()])
            ->addSelect([
                'users.*',
                'last_active_at' => DB::table('personal_access_tokens')
                    ->where('tokenable_type', User::class)
                    ->whereColumn('tokenable_id', 'users.id')
                    ->selectRaw('MAX(last_used_at)'),
            ])
            ->with('activeDistrict:id,name')
            ->get()
            ->keyBy('id');

        $loyal = $loyalRows->filter(fn ($row) => $users->has($row->user_id))->map(function ($row) use ($users, $weekVisits) {
            $user = $users[$row->user_id];

            return [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'district' => $user->activeDistrict?->name,
                'visit_days' => (int) $row->visit_days,
                'week_days' => (int) ($weekVisits[$row->user_id] ?? 0),
                'first_date' => substr((string) $row->first_date, 0, 10),
                'last_date' => substr((string) $row->last_date, 0, 10),
                'last_active_at' => $user->last_active_at ? Carbon::parse($user->last_active_at)->toISOString() : null,
                'products_count' => (int) $user->products_count,
            ];
        })->values();

        $activeOn = fn (string $date) => DB::table('user_visits')->where('date', $date)->count();

        return response()->json([
            'summary' => [
                'users' => User::where(fn ($query) => $query->whereNull('role')->orWhere('role', '!=', 'admin'))->count(),
                'today' => $activeOn($today),
                'yesterday' => $activeOn($yesterday),
                'week' => DB::table('user_visits')->where('date', '>=', now()->subDays(6)->toDateString())->distinct()->count('user_id'),
                'loyal' => $loyal->count(),
                'loyal_min_days' => self::LOYAL_MIN_DAYS,
            ],
            'daily' => collect(range(29, 0))->map(function (int $ago) use ($daily) {
                $date = now()->subDays($ago)->toDateString();

                return ['date' => $date, 'new' => $daily[$date]['new'] ?? 0, 'returning' => $daily[$date]['returning'] ?? 0];
            })->values(),
            'frequency' => [
                ['label' => '1 kun', 'value' => (int) ($buckets->d1 ?? 0)],
                ['label' => '2 kun', 'value' => (int) ($buckets->d2 ?? 0)],
                ['label' => '3–4 kun', 'value' => (int) ($buckets->d3 ?? 0)],
                ['label' => '5–9 kun', 'value' => (int) ($buckets->d5 ?? 0)],
                ['label' => '10+ kun', 'value' => (int) ($buckets->d10 ?? 0)],
            ],
            'loyal' => $loyal,
        ]);
    }
}
