<?php

namespace App\Console\Commands;

use App\Services\Instagram\StoryPublisher;
use Illuminate\Console\Command;

/**
 * Har 5 daqiqada ishga tushadi, lekin story faqat vaqti kelganda chiqadi (08:00–22:00, kuniga IG_DAILY_STORY_LIMIT,
 * orasida kamida 90 daqiqa). IG_DRY_RUN=true — rasm yasaladi, Instagramga chiqmaydi.
 */
class PublishInstagramStory extends Command
{
    protected $signature = 'instagram:story {--now : Jadvalni kutmasdan darhol (faqat IG_DRY_RUN=true da)}';

    protected $description = "Navbatdagi e'londan Instagram Story yasaydi va chiqaradi";

    public function handle(StoryPublisher $publisher): int
    {
        if ($this->option('now') && ! config('instagram.dry_run')) {
            $this->warn('--now faqat IG_DRY_RUN=true da ishlaydi: haqiqiy rejimda jadval va limitlar chetlab o\'tilmaydi');
        }

        $this->info($publisher->run((bool) $this->option('now')));

        return self::SUCCESS;
    }
}
