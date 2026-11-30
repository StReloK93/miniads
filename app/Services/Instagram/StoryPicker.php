<?php

namespace App\Services\Instagram;

use App\Models\InstagramStory;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;

/**
 * Navbatdagi e'lon: kategoriyalar navbatma-navbat (ish → ijara → sotuv → xizmatlar → ...).
 * Kategoriyada mos e'lon qolmasa — keyingisiga o'tadi. Shu rejimda (DRY_RUN/haqiqiy) chiqqan e'lon qayta olinmaydi.
 */
class StoryPicker
{
    public function __construct(private bool $dryRun)
    {
    }

    /** @return array{0: string, 1: \App\Models\Product}|null [kategoriya kaliti, e'lon] */
    public function next(): ?array
    {
        foreach ($this->orderedKeys() as $key) {
            $ids = CategoryGroups::ids($key);
            if (! $ids) {
                continue;
            }

            $product = $this->eligible()->whereIn('category_id', $ids)->first();
            if ($product) {
                return [$key, $product];
            }
        }

        return null;
    }

    /** Navbat ko'rsatkichi: keyingi safar shu kategoriyadan keyingisidan boshlanadi */
    public function remember(string $key): void
    {
        Setting::setValue($this->pointerKey(), $key);
    }

    /** @return list<string> oxirgi ishlatilgan kategoriyadan keyingisidan boshlab aylana tartibda */
    public function orderedKeys(): array
    {
        $keys = array_values(array_filter((array) config('instagram.stories.rotation'), CategoryGroups::exists(...)));
        $last = array_search(Setting::getValue($this->pointerKey()), $keys, true);
        if ($last === false) {
            return $keys;
        }

        return [...array_slice($keys, $last + 1), ...array_slice($keys, 0, $last + 1)];
    }

    /**
     * Faol, sotilmagan, o'chirilmagan, ochiq shikoyati yo'q, egasi bloklanmagan, oxirgi N kunda joylangan
     * va shu rejimda hali chiqmagan e'lonlar. Eskisi birinchi — oynadan chiqib ketmasdan navbat yetsin.
     */
    public function eligible(): Builder
    {
        $table = (new InstagramStory())->getTable();

        return CategoryGroups::visibleAds()
            ->where('published_at', '>=', now()->subDays((int) config('instagram.stories.fresh_days')))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from($table)
                ->whereColumn("{$table}.product_id", 'products.id')
                ->where("{$table}.dry_run", $this->dryRun))
            ->oldest('published_at')
            ->oldest('id');
    }

    private function pointerKey(): string
    {
        return 'ig_story_last_category' . ($this->dryRun ? ':dry' : '');
    }
}
