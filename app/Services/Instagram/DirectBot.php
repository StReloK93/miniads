<?php

namespace App\Services\Instagram;

use App\Models\InstagramConversation;
use App\Services\ErrorAlert;
use App\Services\TelegramNotifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Instagram direktdagi avtomatik javoblar. Matnlar: config/instagram_bot.php.
 *
 * - Tugma (quick reply / ice breaker) bosilsa — doim javob beradi.
 * - Erkin matn: yangi suhbatda (yoki 24 soatdan keyin) — salom va menyu; aks holda admin bilan bog'lash:
 *   "Savolingizni yozing", 12 soat jim turadi, adminlarga Telegramda xabar.
 * - Jim paytida kelgan xabarlar javobsiz qoladi, lekin adminga yetkaziladi.
 * - Admin Instagramdan o'zi yozsa (echo) — bot ham 12 soat jim turadi.
 * - Hech kimga birinchi bo'lib yozmaydi: faqat kelgan xabarga, 24 soat ichida.
 */
class DirectBot
{
    public function __construct(
        private InstagramClient $client,
        private TelegramNotifier $notifier,
    ) {
    }

    /** @param array $event webhook entry.messaging[] elementi */
    public function handle(array $event, string $accountId): void
    {
        $message = $event['message'] ?? null;
        $postback = $event['postback'] ?? null;
        if (! is_array($message) && ! is_array($postback)) {
            return; // o'qildi, reaksiya va h.k.
        }

        // Meta webhookni qayta yuborishi mumkin — bitta xabarga bir marta javob
        $mid = $message['mid'] ?? $postback['mid'] ?? null;
        if ($mid && ! Cache::add("ig_dm:{$mid}", true, now()->addDay())) {
            return;
        }

        if ($message['is_echo'] ?? false) {
            $this->echo($event, $mid);

            return;
        }

        $igsid = (string) ($event['sender']['id'] ?? '');
        if ($igsid === '' || $igsid === $accountId || ($message['is_deleted'] ?? false) || ($message['is_unsupported'] ?? false)) {
            return;
        }

        // 24 soatdan eski xabarga javob berib bo'lmaydi (kechikib kelgan webhook)
        $sentAt = isset($event['timestamp']) ? Carbon::createFromTimestampMs((int) $event['timestamp']) : now();
        if ($sentAt->lt(now()->subDay())) {
            return;
        }

        $conversation = InstagramConversation::firstOrCreate(['igsid' => $igsid]);
        $newSession = $conversation->last_inbound_at === null || $conversation->last_inbound_at->lt(now()->subDay());
        $conversation->forceFill(['last_inbound_at' => now()])->save();

        $payload = $message['quick_reply']['payload'] ?? $postback['payload'] ?? null;
        $text = trim((string) ($message['text'] ?? ''));

        if ($payload) {
            $this->route($conversation, (string) $payload);
        } elseif ($conversation->isMuted()) {
            $this->forward($conversation, $text);
        } elseif ($newSession || ! $conversation->greeted_at) {
            $this->menu($conversation);
        } else {
            $this->handoff($conversation, $this->text('handoff'), $text !== '' ? $text : '(rasm yoki fayl yubordi)');
        }
    }

    private function route(InstagramConversation $conversation, string $payload): void
    {
        [$action, $key, $offset] = array_pad(explode(':', $payload, 3), 3, null);

        match ($action) {
            'POST_AD' => $this->reply($conversation, $this->text('post_ad'), [$this->button('menu', 'MENU')]),
            'OTHER' => $this->handoff($conversation, $this->text('handoff'), '"Boshqa savol" tugmasini bosdi'),
            'ADS_PRICE' => $this->handoff($conversation, $this->text('ads_price'), 'Reklama narxini so\'radi'),
            'CAT' => $this->category($conversation, (string) $key, max(0, (int) $offset)),
            default => $this->menu($conversation),
        };
    }

    private function menu(InstagramConversation $conversation): void
    {
        $this->reply($conversation, $this->text('greeting'), (array) config('instagram_bot.menu'));
        $conversation->forceFill(['greeted_at' => now()])->save();
    }

    /** Kategoriyadagi oxirgi e'lonlar (sahifalab: "Yana ko'rsat") */
    private function category(InstagramConversation $conversation, string $key, int $offset): void
    {
        if (! CategoryGroups::exists($key)) {
            $this->menu($conversation);

            return;
        }

        $perPage = max(1, (int) config('instagram_bot.per_page'));
        $ads = CategoryGroups::visibleAds()
            ->whereIn('category_id', CategoryGroups::ids($key))
            ->latest('published_at')
            ->latest('id')
            ->skip($offset)
            ->take($perPage + 1)
            ->get();
        $hasMore = $ads->count() > $perPage;
        $ads = $ads->take($perPage);

        $buttons = [$this->button('post_ad', 'POST_AD'), $this->button('menu', 'MENU')];

        if ($ads->isEmpty()) {
            $this->reply($conversation, $this->text($offset === 0 ? 'category_empty' : 'category_no_more'), $buttons);

            return;
        }

        $items = $ads->values()->map(fn ($ad, int $index) => strtr((string) config('instagram_bot.category_item'), [
            ':n' => (string) ($offset + $index + 1),
            ':title' => Str::limit(StoryImage::normalize($ad->title), 90),
            ':price' => StoryImage::price($ad) ?? (string) config('instagram_bot.price_negotiable'),
            ':city' => $ad->district?->name ?: 'Navoiy viloyati',
            ':url' => TelegramNotifier::appLink("product_{$ad->id}"),
        ]));

        $text = $this->text('category_heading', [':label' => CategoryGroups::label($key)])
            . "\n\n" . $items->implode("\n\n")
            . "\n\n" . $this->text('category_footer');

        if ($hasMore) {
            array_unshift($buttons, $this->button('more', 'CAT:' . $key . ':' . ($offset + $perPage)));
        }

        $this->reply($conversation, $text, $buttons);
    }

    /** Admin javob beradi: foydalanuvchiga xabar, bot jim turadi, adminlarga Telegram */
    private function handoff(InstagramConversation $conversation, string $reply, string $question): void
    {
        $this->reply($conversation, $reply);
        $conversation->forceFill(['muted_until' => now()->addHours((int) config('instagram_bot.mute_hours'))])->save();
        $this->notifyAdmins($conversation, $question);
    }

    /** Jim paytidagi xabar: javob yo'q, admin bilmay qolmasin (bir suhbatdan N daqiqada bir marta) */
    private function forward(InstagramConversation $conversation, string $text): void
    {
        $minutes = max(1, (int) config('instagram_bot.admin_forward_minutes'));
        if ($text !== '' && Cache::add("ig_dm_forward:{$conversation->igsid}", true, now()->addMinutes($minutes))) {
            $this->notifyAdmins($conversation, $text);
        }
    }

    /** Akkauntdan ketgan xabar (echo): bot yubormagan bo'lsa — admin o'zi yozyapti, bot jim turadi */
    private function echo(array $event, ?string $mid): void
    {
        $igsid = (string) ($event['recipient']['id'] ?? '');
        if ($igsid === '' || ($mid && Cache::has("ig_bot_mid:{$mid}"))) {
            return;
        }

        InstagramConversation::firstOrCreate(['igsid' => $igsid])
            ->forceFill(['muted_until' => now()->addHours((int) config('instagram_bot.mute_hours'))])
            ->save();
    }

    private function notifyAdmins(InstagramConversation $conversation, string $text): void
    {
        if (! $conversation->username) {
            $username = $this->client->username($conversation->igsid);
            if ($username) {
                $conversation->forceFill(['username' => $username])->save();
            }
        }
        $user = $conversation->username ? '@' . $conversation->username : "ID {$conversation->igsid}";

        $this->notifier->toAdminUsers(strtr((string) config('instagram_bot.admin_alert'), [
            ':user' => e($user),
            ':text' => e(Str::limit($text, 600)),
        ]));
    }

    /** @param array<int, array{title: string, payload: string}> $buttons */
    private function reply(InstagramConversation $conversation, string $text, array $buttons = []): void
    {
        if (! $conversation->canReply()) {
            return;
        }

        try {
            $mid = $this->client->sendMessage($conversation->igsid, $text, $buttons);
            if ($mid) {
                // Echo kelganda o'zimiznikini admin xabaridan ajratish uchun
                Cache::put("ig_bot_mid:{$mid}", true, now()->addDay());
            }
        } catch (InstagramApiException $e) {
            ErrorAlert::send("instagram-dm:{$e->apiCode}", 'Instagram direktga javob yuborilmadi', [
                'Sabab' => $e->reason(),
                'Xabar' => $e->getMessage(),
                'Kod' => $e->apiCode,
            ]);
        }
    }

    /** @return array{title: string, payload: string} */
    private function button(string $name, string $payload): array
    {
        return ['title' => (string) config("instagram_bot.buttons.{$name}"), 'payload' => $payload];
    }

    private function text(string $key, array $replace = []): string
    {
        return strtr((string) config("instagram_bot.{$key}"), [':link' => (string) config('instagram_bot.link'), ...$replace]);
    }
}
