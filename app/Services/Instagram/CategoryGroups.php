<?php

namespace App\Services\Instagram;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * Instagram uchun kategoriya guruhlari (ish, ijara, sotuv, xizmatlar): config/instagram.php → categories.
 * Story navbati ham, direkt bot ham shu guruhlardan foydalanadi.
 */
class CategoryGroups
{
    public static function label(string $key): string
    {
        return (string) config("instagram.categories.{$key}.label", $key);
    }

    public static function exists(string $key): bool
    {
        return is_array(config("instagram.categories.{$key}"));
    }

    /**
     * Hammaga ko'rsatsa bo'ladigan e'lonlar: faol, sotilmagan, o'chirilmagan, ochiq shikoyati yo'q, egasi bloklanmagan.
     */
    public static function visibleAds(): Builder
    {
        return Product::query()
            ->setEagerLoads([])
            ->with(['images', 'district', 'price_type', 'user'])
            ->active()
            ->whereNull('sold_at')
            ->whereDoesntHave('openReports')
            ->whereHas('user', fn (Builder $query) => $query->whereNull('blocked_at'));
    }

    /** @return list<int> guruhga tegishli barcha bo'limlar (ichkilari bilan) */
    public static function ids(string $key): array
    {
        $ids = [];
        foreach ((array) config("instagram.categories.{$key}.paths", []) as $path) {
            $id = self::resolvePath($path);
            if ($id === null) {
                Log::warning("Instagram: kategoriya topilmadi: {$path}");

                continue;
            }
            array_push($ids, ...Category::subtreeIds($id));
        }

        return array_values(array_unique($ids));
    }

    /** "Uy-joy/Ijara" → Ijara bo'limi id (asl, o'zbekcha nomlar bo'yicha) */
    private static function resolvePath(string $path): ?int
    {
        $parentId = null;
        foreach (explode('/', $path) as $name) {
            $parentId = Category::query()
                ->where('name', trim($name))
                ->when($parentId === null,
                    fn (Builder $query) => $query->whereNull('parent_id'),
                    fn (Builder $query) => $query->where('parent_id', $parentId))
                ->value('id');
            if ($parentId === null) {
                return null;
            }
        }

        return $parentId;
    }
}
