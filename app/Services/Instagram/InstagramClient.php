<?php

namespace App\Services\Instagram;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Rasmiy Instagram API: story chiqarish, chiqarish limiti, direkt xabarlar, token yangilash.
 * Manzil token turiga qarab: IG... (Instagram Login) — graph.instagram.com, EAA... (Meta paneldagi "единый вход"
 * tokeni) — graph.facebook.com. So'rovlar akkaunt ID'si orqali — ikkalasida ham bir xil ishlaydi.
 * Token: avtomatik yangilangani bazada shifrlangan holda; .env dagi token o'zgartirilsa — o'sha ishlatiladi.
 */
class InstagramClient
{
    private const TOKEN = 'ig_access_token';
    private const TOKEN_EXPIRES = 'ig_access_token_expires_at';
    // Bazadagi token qaysi .env tokenidan yangilangani (env almashtirilsa — bazadagi eskirgan hisoblanadi)
    private const TOKEN_SOURCE = 'ig_access_token_source';

    public function configured(): bool
    {
        return filled(config('instagram.user_id')) && filled($this->token());
    }

    public function token(): ?string
    {
        $env = (string) config('instagram.access_token');
        $stored = Setting::getValue(self::TOKEN);

        if ($stored && Setting::getValue(self::TOKEN_SOURCE) === $this->fingerprint($env)) {
            try {
                return Crypt::decryptString($stored);
            } catch (\Throwable) {
                // APP_KEY almashgan — .env dagisiga qaytamiz
            }
        }

        return $env !== '' ? $env : null;
    }

    public function graphUrl(): string
    {
        $url = (string) config('instagram.graph_url');
        if ($url !== '') {
            return $url;
        }

        return $this->facebookToken() ? 'https://graph.facebook.com' : 'https://graph.instagram.com';
    }

    /** IG... tokenni o'zimiz yangilaymiz (ig_refresh_token); EAA... tokenda bunday yo'l yo'q — Meta panelidan olinadi */
    public function refreshable(): bool
    {
        return ! $this->facebookToken() && str_contains($this->graphUrl(), 'graph.instagram.com');
    }

    public function tokenExpiresAt(): ?CarbonImmutable
    {
        $value = Setting::getValue(self::TOKEN_EXPIRES);
        if (! $value || Setting::getValue(self::TOKEN_SOURCE) !== $this->fingerprint((string) config('instagram.access_token'))) {
            return null;
        }

        return CarbonImmutable::parse($value);
    }

    /** @return array{usage: int, total: int} oxirgi 24 soatdagi chiqarishlar */
    public function publishingLimit(): array
    {
        $data = $this->get(config('instagram.user_id') . '/content_publishing_limit', ['fields' => 'quota_usage,config']);
        $row = $data['data'][0] ?? [];

        return [
            'usage' => (int) ($row['quota_usage'] ?? 0),
            'total' => (int) ($row['config']['quota_total'] ?? 50),
        ];
    }

    /** @return string chiqqan story media id */
    public function publishStory(string $imageUrl): string
    {
        $userId = config('instagram.user_id');
        $container = $this->post("{$userId}/media", ['image_url' => $imageUrl, 'media_type' => 'STORIES']);
        $containerId = (string) ($container['id'] ?? '');
        if ($containerId === '') {
            throw new InstagramApiException('Media konteyner yaratilmadi');
        }

        $this->waitUntilReady($containerId);

        $published = $this->post("{$userId}/media_publish", ['creation_id' => $containerId]);
        $mediaId = (string) ($published['id'] ?? '');
        if ($mediaId === '') {
            throw new InstagramApiException('Story chiqarilmadi (media_publish id qaytarmadi)');
        }

        return $mediaId;
    }

    /**
     * Direkt xabar. Quick reply: matni 20 belgigacha, 13 tagacha (Meta cheklovi) — ortig'i qisqartiriladi.
     *
     * @param  array<int, array{title: string, payload: string}>  $quickReplies
     * @return string|null yuborilgan xabar id (mid)
     */
    public function sendMessage(string $igsid, string $text, array $quickReplies = []): ?string
    {
        $message = ['text' => mb_substr($text, 0, 1000)];
        if ($quickReplies) {
            $message['quick_replies'] = self::quickReplies($quickReplies);
        }

        $response = $this->postJson(config('instagram.user_id') . '/messages', [
            'recipient' => ['id' => $igsid],
            'message' => $message,
        ]);

        return $response['message_id'] ?? null;
    }

    /**
     * @param  array<int, array{title: string, payload: string}>  $buttons
     * @return list<array{content_type: string, title: string, payload: string}>
     */
    public static function quickReplies(array $buttons): array
    {
        return array_values(array_map(fn (array $button) => [
            'content_type' => 'text',
            'title' => mb_substr(trim($button['title']), 0, 20),
            'payload' => mb_substr($button['payload'], 0, 1000),
        ], array_slice($buttons, 0, 13)));
    }

    /** @param  array<int, array{question: string, payload: string}>  $iceBreakers */
    public function setIceBreakers(array $iceBreakers): void
    {
        $this->postJson(config('instagram.user_id') . '/messenger_profile', [
            'platform' => 'instagram',
            'ice_breakers' => [[
                'locale' => 'default',
                'call_to_actions' => array_values(array_map(fn (array $item) => [
                    'question' => mb_substr(trim($item['question']), 0, 80),
                    'payload' => $item['payload'],
                ], array_slice($iceBreakers, 0, 4))),
            ]],
        ]);
    }

    /** Akkauntni ilova webhookiga obuna qiladi (xabarlar va tugma bosilishlari) */
    public function subscribeWebhooks(): void
    {
        $this->send(fn () => Http::timeout(30)->withToken((string) $this->token())
            ->post($this->url(config('instagram.user_id') . '/subscribed_apps') . '?subscribed_fields=messages,messaging_postbacks'));
    }

    /** Foydalanuvchi nomi (adminga xabar uchun) — olinmasa null */
    public function username(string $igsid): ?string
    {
        try {
            return $this->get($igsid, ['fields' => 'username'])['username'] ?? null;
        } catch (InstagramApiException) {
            return null;
        }
    }

    /** Long-lived tokenni yana 60 kunga uzaytiradi va bazaga saqlaydi */
    public function refreshToken(): CarbonImmutable
    {
        $response = $this->send(fn () => Http::timeout(30)->get($this->graphUrl() . '/refresh_access_token', [
            'grant_type' => 'ig_refresh_token',
            'access_token' => $this->token(),
        ]));
        $token = (string) ($response['access_token'] ?? '');
        if ($token === '') {
            throw new InstagramApiException('Token yangilanmadi (javobda access_token yo\'q)');
        }

        $expiresAt = CarbonImmutable::now()->addSeconds((int) ($response['expires_in'] ?? 5184000));
        Setting::setValue(self::TOKEN, Crypt::encryptString($token));
        Setting::setValue(self::TOKEN_EXPIRES, $expiresAt->toIso8601String());
        Setting::setValue(self::TOKEN_SOURCE, $this->fingerprint((string) config('instagram.access_token')));

        return $expiresAt;
    }

    private function waitUntilReady(string $containerId): void
    {
        $checks = max(1, (int) config('instagram.stories.status_checks'));
        for ($i = 0; $i < $checks; $i++) {
            $status = (string) ($this->get($containerId, ['fields' => 'status_code'])['status_code'] ?? '');
            if ($status === 'FINISHED') {
                return;
            }
            if (in_array($status, ['ERROR', 'EXPIRED'], true)) {
                throw new InstagramApiException("Instagram rasmni qabul qilmadi (status: {$status})");
            }
            sleep((int) config('instagram.stories.status_check_delay'));
        }

        throw new InstagramApiException('Instagram rasmni belgilangan vaqtda qayta ishlab ulgurmadi');
    }

    private function get(string $path, array $query = []): array
    {
        return $this->send(fn () => Http::timeout(30)->get($this->url($path), [...$query, 'access_token' => $this->token()]));
    }

    private function post(string $path, array $data): array
    {
        return $this->send(fn () => Http::timeout(60)->asForm()->post($this->url($path), [...$data, 'access_token' => $this->token()]));
    }

    private function postJson(string $path, array $data): array
    {
        return $this->send(fn () => Http::timeout(30)->withToken((string) $this->token())->asJson()->post($this->url($path), $data));
    }

    /** @param callable(): Response $request */
    private function send(callable $request): array
    {
        try {
            $response = $request();
        } catch (ConnectionException $e) {
            // Xato matnida so'rov manzili (token bilan) bo'lishi mumkin — logga va Telegramga chiqmasin
            $message = preg_replace('/access_token=[^&\s"]+/', 'access_token=***', $e->getMessage());
            throw new InstagramApiException("Instagramga ulanib bo'lmadi: {$message}");
        }

        if ($response->successful() && ! $response->json('error')) {
            return (array) $response->json();
        }

        $error = (array) $response->json('error', []);
        throw new InstagramApiException(
            (string) ($error['error_user_msg'] ?? $error['message'] ?? "HTTP {$response->status()}"),
            isset($error['code']) ? (int) $error['code'] : null,
            isset($error['error_subcode']) ? (int) $error['error_subcode'] : null,
        );
    }

    private function url(string $path): string
    {
        return $this->graphUrl() . '/' . config('instagram.api_version') . '/' . ltrim($path, '/');
    }

    private function facebookToken(): bool
    {
        return str_starts_with((string) $this->token(), 'EAA');
    }

    private function fingerprint(string $token): string
    {
        return substr(hash('sha256', $token), 0, 16);
    }
}
