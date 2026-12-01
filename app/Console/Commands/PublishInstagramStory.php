<?php

namespace App\Console\Commands;

use App\Services\Instagram\StoryPublisher;
use Illuminate\Console\Command;

/**
 * Har 5 daqiqada ishga tushadi, lekin story faqat vaqti kelganda chiqadi (08:00–22:00, kuniga IG_DAILY_STORY_LIMIT,
 * orasida kamida 90 daqiqa). IG_DRY_RUN=true — rasm yasaladi, Instagramga chiqmaydi.
 * --now — qo'lda sinash: navbat va ish vaqtini kutmaydi (Instagram chiqarish limiti baribir tekshiriladi).
 */
class PublishInstagramStory extends Command
{
    protected $signature = 'instagram:story {--now : Jadvalni kutmasdan darhol (qo\'lda sinash uchun)}';

    protected $description = "Navbatdagi e'londan Instagram Story yasaydi va chiqaradi";

    public function handle(StoryPublisher $publisher): int
    {
        if (! config('instagram.enabled')) {
            $this->info("Instagram o'chirilgan (IG_ENABLED=false)");

            return self::SUCCESS;
        }

        $this->info($publisher->run((bool) $this->option('now')));

        return self::SUCCESS;
    }
}
