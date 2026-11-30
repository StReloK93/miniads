<?php

namespace App\Console\Commands;

use App\Services\Instagram\InstagramApiException;
use App\Services\Instagram\InstagramClient;
use Illuminate\Console\Command;

/**
 * Bir marta (va Ice Breakers matni o'zgarganda) ishga tushiriladi:
 * akkauntni webhookka obuna qiladi va Ice Breakers savollarini (config/instagram_bot.php) o'rnatadi.
 */
class SetupInstagramProfile extends Command
{
    protected $signature = 'instagram:setup-profile';

    protected $description = 'Instagram direkt bot: webhook obunasi va Ice Breakers savollarini o\'rnatadi';

    public function handle(InstagramClient $client): int
    {
        if (! $client->configured()) {
            $this->error('Instagram sozlanmagan: .env da IG_USER_ID va IG_ACCESS_TOKEN kerak');

            return self::FAILURE;
        }

        try {
            $client->subscribeWebhooks();
            $this->info('Webhook obunasi yoqildi (messages, messaging_postbacks)');

            $iceBreakers = (array) config('instagram_bot.ice_breakers');
            $client->setIceBreakers($iceBreakers);
            $this->info('Ice Breakers o\'rnatildi:');
            foreach (array_slice($iceBreakers, 0, 4) as $item) {
                $this->line("  - {$item['question']}");
            }
        } catch (InstagramApiException $e) {
            $this->error("Instagram xatosi: {$e->getMessage()} ({$e->reason()})");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
