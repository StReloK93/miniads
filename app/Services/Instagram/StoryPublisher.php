<?php

namespace App\Services\Instagram;

use App\Models\InstagramStory;
use App\Services\ErrorAlert;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Navbatdagi storyni chiqaradi (yoki DRY_RUN da faqat rasmini yasaydi).
 * Xato bo'lsa qayta urinmaydi: logga yozadi, adminlarga Telegramda xabar beradi va keyingi navbatgacha kutadi.
 */
class StoryPublisher
{
    public function __construct(
        private InstagramClient $client,
        private StoryImage $image,
    ) {
    }

    /**
     * @param bool $now jadvalni (vaqt oynasi, oraliq, kunlik son) chetlab o'tish — qo'lda sinash uchun.
     *                  Instagram chiqarish limiti baribir tekshiriladi
     * @return string natija (komanda chiqaradi)
     */
    public function run(bool $now = false): string
    {
        $dryRun = (bool) config('instagram.dry_run');
        $scheduler = new StoryScheduler($dryRun);
        $picker = new StoryPicker($dryRun);

        $this->pruneImages();

        if (! $now && ($reason = $scheduler->blockedReason())) {
            return "Kutilmoqda: {$reason}";
        }

        if (! $dryRun) {
            if (! $this->client->configured()) {
                $scheduler->scheduleNext();

                return $this->fail('config', 'Instagram sozlanmagan', ['Sabab' => 'IG_USER_ID yoki IG_ACCESS_TOKEN .env da yo\'q']);
            }

            try {
                $quota = $this->client->publishingLimit();
            } catch (InstagramApiException $e) {
                $scheduler->scheduleNext();

                return $this->apiFail($e, 'Chiqarish limiti tekshirilmadi');
            }

            $stop = (int) config('instagram.stories.quota_stop');
            if ($quota['usage'] >= $stop) {
                $scheduler->scheduleNext();

                return $this->fail('quota', "Instagram chiqarish limiti yarmiga yetdi — storylar to'xtatildi", [
                    '24 soatda' => "{$quota['usage']} / {$quota['total']} (to'xtash chegarasi: {$stop})",
                ]);
            }
        }

        $pick = $picker->next();
        if (! $pick) {
            $scheduler->scheduleNext();
            Log::info("Instagram story: navbatdagi kategoriyalarda mos e'lon yo'q");

            return "Mos e'lon yo'q";
        }
        [$key, $product] = $pick;

        $story = InstagramStory::create([
            'product_id' => $product->id,
            'category_key' => $key,
            'dry_run' => $dryRun,
            'status' => $dryRun ? InstagramStory::GENERATED : InstagramStory::PENDING,
        ]);
        $picker->remember($key);
        $scheduler->scheduleNext();

        try {
            $label = CategoryGroups::label($key);
            $path = $this->image->make($product, $label, $dryRun ? 'instagram/dry-run' : 'instagram/stories');
            $story->update(['image_path' => $path]);
        } catch (\Throwable $e) {
            $story->update(['status' => InstagramStory::FAILED, 'error' => mb_substr($e->getMessage(), 0, 1000)]);

            return $this->fail('image', 'Story rasmi yasalmadi', ["E'lon" => "#{$product->id}", 'Xabar' => $e->getMessage()]);
        }

        if ($dryRun) {
            Log::info("Instagram story (DRY_RUN): #{$product->id} → {$path}");

            return "DRY_RUN: #{$product->id} ({$key}) → storage/app/public/{$path}";
        }

        try {
            $mediaId = $this->client->publishStory(Storage::disk('public')->url($path));
        } catch (InstagramApiException $e) {
            $story->update(['status' => InstagramStory::FAILED, 'error' => mb_substr("{$e->reason()} ({$e->getMessage()})", 0, 1000)]);

            return $this->apiFail($e, 'Story chiqmadi', ["E'lon" => "#{$product->id}"]);
        }

        $story->update(['status' => InstagramStory::PUBLISHED, 'media_id' => $mediaId]);
        Log::info("Instagram story chiqdi: #{$product->id} ({$key}), media {$mediaId}");

        return "Chiqdi: #{$product->id} ({$key}), media {$mediaId}";
    }

    private function apiFail(InstagramApiException $e, string $title, array $details = []): string
    {
        return $this->fail("api:{$e->apiCode}", "Instagram: {$title}", [
            ...$details,
            'Sabab' => $e->reason(),
            'Xabar' => $e->getMessage(),
            'Kod' => $e->apiCode,
        ]);
    }

    private function fail(string $signature, string $title, array $details): string
    {
        $details['Keyingi urinish'] = 'navbatdagi vaqtda (qayta-qayta urinilmaydi)';
        ErrorAlert::send("instagram-story:{$signature}", $title, $details);

        // Sabab terminalda ham ko'rinsin (qo'lda ishga tushirilganda)
        return "Xato: {$title}" . (isset($details['Xabar']) ? " — {$details['Xabar']}" : '');
    }

    /** Instagram rasmni darhol yuklab oladi — eski fayllar disk to'lmasligi uchun o'chiriladi */
    private function pruneImages(): void
    {
        $disk = Storage::disk('public');
        $before = now()->subDays((int) config('instagram.stories.keep_images_days'))->getTimestamp();
        foreach ($disk->allFiles('instagram') as $file) {
            if ($disk->lastModified($file) < $before) {
                $disk->delete($file);
            }
        }
    }
}
