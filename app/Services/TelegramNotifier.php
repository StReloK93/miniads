<?php

namespace App\Services;

use App\Models\User;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Keyboard\Button;
use DefStudio\Telegraph\Keyboard\Keyboard;
use Illuminate\Support\Facades\Log;

/**
 * Bot orqali shaxsiy xabarlar (foydalanuvchiga) va admin chatiga ogohlantirishlar.
 * Xabar yuborilmasa jim o'tadi: bildirishnoma asosiy amalni (e'lon joylash, shikoyat) hech qachon buzmasligi kerak.
 */
class TelegramNotifier
{
    /** Mini app'ni kerakli joyida ochadigan havola (app.ts: startapp=product_12, my_ads, ss_5, admin_reported) */
    public static function appLink(string $startParam): string
    {
        return rtrim((string) config('services.telegram.mini_app_url'), '/') . '?startapp=' . rawurlencode($startParam);
    }

    /** Telegram language_code bo'yicha bot tili (ilova ham shu tilda ochiladi) */
    public static function localeFor(?string $languageCode): string
    {
        $code = strtolower((string) $languageCode);

        return match (true) {
            str_starts_with($code, 'uz') => 'uz',
            (bool) preg_match('/^(ru|uk|be|kk|ky|tg)/', $code) => 'ru',
            $code === '' => 'uz',
            default => 'en',
        };
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $buttons  [matn, havola] — har biri alohida qatorda
     * @param  string|null  $photoUrl  havola, diskdagi fayl yoki Telegram file_id
     * @param  string|null  $photoFileId  rasm yuborilsa — Telegram bergan file_id (keyingilarga qayta yuklamaslik uchun)
     */
    public function toUser(User $user, string $html, array $buttons = [], ?string $photoUrl = null, bool $force = false, ?string &$photoFileId = null): bool
    {
        if (! $user->telegram_user_id) {
            return false;
        }
        // $force: admin xabari — bloklangan yoki ruxsat bermagan bo'lsa ham urinib ko'riladi
        if (! $force && (! $user->bot_can_message || $user->isBlocked())) {
            return false;
        }

        $ok = $this->send((string) $user->telegram_user_id, $html, $buttons, $photoUrl, $description, $photoFileId);

        // Foydalanuvchi botni to'xtatgan/o'chirgan: keyingi safar urinib o'tirmaymiz (ilovada qayta ruxsat so'raladi)
        $isUnreachable = $description && preg_match('/blocked|deactivated|chat not found|forbidden/i', $description);
        if (! $ok && $isUnreachable) {
            $user->forceFill(['bot_can_message' => false])->save();

            return false;
        }

        // Rasmni Telegram yuklay olmadi — xabarning o'zi yo'qolmasin, rasmsiz yuboramiz
        if (! $ok && $photoUrl) {
            $ok = $this->send((string) $user->telegram_user_id, $html, $buttons);
        }

        return $ok;
    }

    public function toAdmins(string $html, array $buttons = []): bool
    {
        $chatId = config('services.telegram.admin_chat_id');

        return $chatId ? $this->send((string) $chatId, $html, $buttons) : false;
    }

    /**
     * Admin rolidagi foydalanuvchilarning o'ziga shaxsan (texnik va shaxsiy ma'lumotli xabarlar kanal/guruhga ketmasin).
     * bot_can_message tekshirilmaydi: admin xabarni o'tkazib yubormasin — botni ishga tushirmagan bo'lsa Telegram o'zi rad etadi.
     */
    public function toAdminUsers(string $html, array $buttons = []): bool
    {
        $sent = false;
        User::where('role', 'admin')->whereNotNull('telegram_user_id')->pluck('telegram_user_id')
            ->each(function ($chatId) use ($html, $buttons, &$sent) {
                $sent = $this->send((string) $chatId, $html, $buttons) || $sent;
            });

        return $sent;
    }

    private function send(string $chatId, string $html, array $buttons, ?string $photoUrl = null, ?string &$description = null, ?string &$photoFileId = null): bool
    {
        try {
            $message = Telegraph::chat($chatId);
            if ($photoUrl) {
                $message = $message->photo($photoUrl);
            }
            $message = $message->html($html);

            if ($buttons) {
                $message = $message->keyboard(Keyboard::make()->buttons(
                    array_map(fn (array $button) => Button::make($button[0])->url($button[1]), $buttons),
                ));
            }

            $response = $message->send();
            if ($response->telegraphOk()) {
                // Eng katta o'lchamdagi rasm oxirida turadi
                $photoFileId = $photoUrl ? (collect($response->json('result.photo', []))->last()['file_id'] ?? null) : null;

                return true;
            }

            $description = (string) $response->json('description');
            Log::info("Bot xabari yuborilmadi ({$chatId}): {$description}");
        } catch (\Throwable $e) {
            $description = $e->getMessage();
            Log::warning("Bot xabari xatosi ({$chatId}): {$description}");
        }

        return false;
    }
}
