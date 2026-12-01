<?php

namespace App\Console\Commands;

use App\Services\ErrorAlert;
use App\Services\Instagram\InstagramApiException;
use App\Services\Instagram\InstagramClient;
use Illuminate\Console\Command;

/**
 * Long-lived token 60 kun amal qiladi: muddati tugashiga 15 kundan kam qolsa (yoki noma'lum bo'lsa) yangilanadi.
 * Yangi token bazada shifrlangan holda saqlanadi — .env ni qo'lda o'zgartirish shart emas.
 */
class RefreshInstagramToken extends Command
{
    protected $signature = 'instagram:refresh-token {--force : Muddatidan qat\'i nazar yangilash}';

    protected $description = 'Instagram long-lived access tokenini muddati tugashidan oldin yangilaydi';

    private const REFRESH_BEFORE_DAYS = 15;

    public function handle(InstagramClient $client): int
    {
        if (! config('instagram.enabled')) {
            $this->info("Instagram o'chirilgan (IG_ENABLED=false)");

            return self::SUCCESS;
        }

        if (! $client->configured()) {
            $this->warn('Instagram sozlanmagan (IG_USER_ID / IG_ACCESS_TOKEN)');

            return self::SUCCESS;
        }

        if (! $client->refreshable()) {
            $this->info('Bu token turi (EAA..., Meta panelidagi "единый вход") avtomatik yangilanmaydi: muddati tugasa Meta panelida "Сгенерировать маркер" bilan yangisini oling');

            return self::SUCCESS;
        }

        $expiresAt = $client->tokenExpiresAt();
        if (! $this->option('force') && $expiresAt && $expiresAt->gt(now()->addDays(self::REFRESH_BEFORE_DAYS))) {
            $this->info('Token hali yangi: ' . $expiresAt->format('d.m.Y') . ' gacha');

            return self::SUCCESS;
        }

        try {
            $expiresAt = $client->refreshToken();
        } catch (InstagramApiException $e) {
            ErrorAlert::send('instagram-token', 'Instagram tokeni yangilanmadi', [
                'Sabab' => $e->reason(),
                'Xabar' => $e->getMessage(),
                'Muddati' => $client->tokenExpiresAt()?->format('d.m.Y') ?? "noma'lum",
            ]);
            $this->error("Token yangilanmadi: {$e->getMessage()}");

            return self::FAILURE;
        }

        $this->info('Token yangilandi: ' . $expiresAt->format('d.m.Y') . ' gacha');

        return self::SUCCESS;
    }
}
