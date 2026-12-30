<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\ProductTelegramId;
use App\Services\Bot\TelegramChannelScraperService;
use App\Services\ChannelMembershipService;
use Illuminate\Console\Command;

/**
 * Faol e'lonlarning kanaldagi postlari necha marta ko'rilganini yangilaydi.
 * Bot API ko'rishlar sonini bermaydi, shuning uchun ochiq kanalning t.me/s/<kanal> sahifasidan o'qiladi
 * (bitta sahifada 20 tacha post). Yopiq kanalda (username yo'q) bu ishlamaydi — o'tkazib yuboriladi.
 */
class SyncChannelViews extends Command
{
    protected $signature = 'channel:sync-views';

    protected $description = "E'lonlarning Telegram kanaldagi ko'rishlar sonini yangilaydi";

    public function handle(TelegramChannelScraperService $scraper, ChannelMembershipService $channels): int
    {
        $updated = 0;

        foreach ($channels->channels() as $channel) {
            $posts = ProductTelegramId::where('channel_id', $channel['id'])
                ->whereIn('product_id', Product::query()->setEagerLoads([])->active()->select('id'))
                ->get();
            if ($posts->isEmpty()) {
                continue;
            }
            if (! $channel['username']) {
                $this->warn("Kanal ochiq emas yoki ma'lumoti olinmadi: {$channel['id']}");
                continue;
            }

            $views = $scraper->fetchViews($channel['username'], (int) $posts->min('message_id'));
            foreach ($posts as $post) {
                $count = $views[(int) $post->message_id] ?? null;
                // Telegram katta sonlarni yaxlitlaydi ("1.2K") — ko'rishlar soni hech qachon kamaymasin
                if ($count !== null && $count > $post->views) {
                    $post->forceFill(['views' => $count])->save();
                    $updated++;
                }
            }
        }

        $this->info("Yangilandi: {$updated} ta post");

        return self::SUCCESS;
    }
}
