<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Services\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Kategoriyalar bo'yicha: qayerga ko'p kirishadi (e'lon ko'rishlari, bo'lim ochilishi) va
 * kim nima qo'yyapti (odamlar / AI — kanallardan avtomatik).
 *
 * Davr (?scope):
 *  - active — hozir saytda turgan e'lonlar; kirishlar oxirgi 30 kun;
 *  - 7, 30  — shu kunlarda qo'yilgan e'lonlar (keyin o'chganlari ham) va shu kunlardagi kirishlar;
 *  - all    — boshidan beri qo'yilgan barcha e'lonlar va barcha kirishlar.
 */
class AdminCategoryStatsController extends Controller
{
    private const CACHE_SECONDS = 300;

    public function __invoke(Request $request)
    {
        $scope = $request->validate(['scope' => ['nullable', Rule::in(['active', '7', '30', 'all'])]])['scope'] ?? 'active';

        return response()->json(Cache::remember(
            "admin:category-stats:{$scope}",
            self::CACHE_SECONDS,
            fn () => $this->build($scope),
        ));
    }

    private function build(string $scope): array
    {
        ActivityLog::aggregate(now()->toDateString());

        $since = match ($scope) {
            '7' => now()->subDays(6)->startOfDay(),
            'all' => null,
            default => now()->subDays(29)->startOfDay(),
        };

        $rows = [];
        $row = function (int $id) use (&$rows): array {
            return $rows[$id] ??= ['views' => 0, 'opens' => 0, 'people' => 0, 'ai' => 0];
        };

        // Kirishlar: kunlik yig'indidan (activity_stats), e'lon ko'rishi — e'lonning kategoriyasiga
        $visits = DB::table('activity_stats')
            ->whereIn('event', ['product_view', 'category_open'])
            ->when($since, fn ($query) => $query->where('date', '>=', $since->toDateString()))
            ->whereNotNull('ref')
            ->selectRaw('event, ref, SUM(hits) as hits')
            ->groupBy('event', 'ref')
            ->get();

        foreach ($visits->where('event', 'category_open') as $visit) {
            $row((int) $visit->ref);
            $rows[(int) $visit->ref]['opens'] += (int) $visit->hits;
        }

        $productViews = $visits->where('event', 'product_view')->pluck('hits', 'ref');
        foreach ($productViews->keys()->chunk(1000) as $ids) {
            DB::table('products')->whereIn('id', $ids->map(fn ($id) => (int) $id)->all())
                ->pluck('category_id', 'id')
                ->each(function ($categoryId, $productId) use (&$rows, $row, $productViews) {
                    if (! $categoryId) {
                        return;
                    }
                    $row((int) $categoryId);
                    $rows[(int) $categoryId]['views'] += (int) $productViews[(string) $productId];
                });
        }

        // E'lonlar: odamlar va AI alohida
        Product::query()
            ->withTrashed()
            ->when($scope === 'active', fn ($query) => $query->whereNull('deleted_at')->active())
            ->when($scope !== 'active' && $since, fn ($query) => $query->where('created_at', '>=', $since))
            ->whereNotNull('category_id')
            ->selectRaw('category_id, SUM(CASE WHEN is_bot = 1 THEN 0 ELSE 1 END) as people, SUM(CASE WHEN is_bot = 1 THEN 1 ELSE 0 END) as ai')
            ->groupBy('category_id')
            ->toBase()
            ->get()
            ->each(function ($ads) use (&$rows, $row) {
                $row((int) $ads->category_id);
                $rows[(int) $ads->category_id]['people'] += (int) $ads->people;
                $rows[(int) $ads->category_id]['ai'] += (int) $ads->ai;
            });

        // Daraxt uchun barcha kategoriyalar (o'chirilganlari ham — eski e'lonlar ularga tegishli bo'lishi mumkin)
        $categories = Category::withTrashed()
            ->orderBy('id')
            ->toBase()
            ->get(['id', 'name', 'parent_id', 'deleted_at'])
            ->filter(fn ($category) => isset($rows[$category->id]) || ! $category->deleted_at)
            ->map(fn ($category) => [
                'id' => (int) $category->id,
                'name' => $category->name,
                'parent_id' => $category->parent_id ? (int) $category->parent_id : null,
                'deleted' => (bool) $category->deleted_at,
                ...($rows[$category->id] ?? ['views' => 0, 'opens' => 0, 'people' => 0, 'ai' => 0]),
            ])
            ->values();

        return [
            'scope' => $scope,
            // Kirishlar shu kundan beri hisoblangan (null — boshidan)
            'visits_since' => $since?->toDateString(),
            'generated_at' => Carbon::now()->toISOString(),
            'totals' => [
                'views' => $categories->sum('views'),
                'opens' => $categories->sum('opens'),
                'people' => $categories->sum('people'),
                'ai' => $categories->sum('ai'),
            ],
            'categories' => $categories,
        ];
    }
}
