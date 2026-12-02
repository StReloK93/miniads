<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ChannelMembershipService;
use App\Services\GroupSubscriptionGate;
use App\Services\TelegramNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use DefStudio\Telegraph\Models\TelegraphBot;
use DefStudio\Telegraph\Models\TelegraphChat;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Keyboard\Button;
use DefStudio\Telegraph\Keyboard\Keyboard;
class TelegramController extends Controller
{
    public function webhook(Request $request, GroupSubscriptionGate $gate)
    {
        // Telegram'dan kelgan barcha ma'lumotlarni olish
        $data = $request->all();

        // Kanal a'zoligi o'zgardi (kimdir kanalga qo'shildi / chiqdi). Webhook'da "chat_member" yoqilgan bo'lsagina keladi
        if (isset($data['chat_member'])) {
            try {
                app(ChannelMembershipService::class)->handleUpdate($data['chat_member']);
            } catch (\Throwable $e) {
                Log::warning("Webhook: kanal a'zoligi yozilmadi: {$e->getMessage()}");
            }

            return response()->json(['status' => 'ok'], 200);
        }

        // Guruhlar: kanalga a'zolik nazorati. Guruh xabarlari ko'p — logga yozilmaydi
        try {
            if (isset($data['my_chat_member']) && $gate->isGroup($data['my_chat_member']['chat'] ?? [])) {
                $gate->handleMembership($data['my_chat_member']);
                return response()->json(['status' => 'ok'], 200);
            }
            if (isset($data['message']) && $gate->isGroup($data['message']['chat'] ?? [])) {
                $gate->handleMessage($data['message']);
                return response()->json(['status' => 'ok'], 200);
            }
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::warning("Webhook: guruh nazorati (ulanish): {$e->getMessage()}");
            return response()->json(['status' => 'ok'], 200);
        }

        Log::info('Telegram Webhook Keldi:', $data);

        // Botga yozgan (/start) foydalanuvchiga bot ham yoza oladi; botni to'xtatsa — endi yoza olmaydi
        if (($data['message']['chat']['type'] ?? null) === 'private') {
            User::where('telegram_user_id', $data['message']['from']['id'] ?? 0)->update(['bot_can_message' => true]);
        }
        if (isset($data['my_chat_member']['new_chat_member']['status']) && ($data['my_chat_member']['chat']['type'] ?? null) === 'private') {
            User::where('telegram_user_id', $data['my_chat_member']['from']['id'] ?? 0)
                ->update(['bot_can_message' => $data['my_chat_member']['new_chat_member']['status'] === 'member']);
        }

        // Agar kelgan so'rovda xabar (message) va matn (text) bo'lsa
        if (isset($data['message']['text'])) {
            $chatId = $data['message']['chat']['id'];

            // Javob foydalanuvchining Telegram tilida (ilova ham shu tilda ochiladi)
            $locale = TelegramNotifier::localeFor($data['message']['from']['language_code'] ?? null);

            // Telegram API ba'zan javob bermay qoladi (timeout) — bu bizning xatomiz emas, logga yozamiz xolos.
            // Webhook 500 qaytarsa, Telegram shu xabarni qayta-qayta yuboradi
            try {
                $this->removeBottomKeyboard($chatId);

                if ($this->isPostAdButton($data['message']['text'])) {
                    $this->sendPostAdPrompt($chatId, $locale);
                } else {
                    $this->sendWelcome($chatId, $locale);
                }
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                Log::warning("Webhook: Telegram'ga javob yuborilmadi (ulanish): {$e->getMessage()}");
            }
        }

        // Telegram serveriga so'rov muvaffaqiyatli qabul qilinganini bildirish
        return response()->json(['status' => 'ok'], 200);
    }

    private const LOCALES = ['uz', 'ru', 'en'];

    /** Mini app sahifasi; ?open=create — e'lon joylash (bo'lim tanlash) sahifasi ochiladi (app.ts) */
    private static function webAppUrl(?string $open = null): string
    {
        $url = config('services.telegram.web_app_url');

        return $open ? "{$url}/?open={$open}" : $url;
    }

    /** Eski pastki klaviaturadagi "📢 E'lon qo'yish" bosildimi (foydalanuvchi tili boshqa bo'lishi mumkin — har uchala tilda) */
    private function isPostAdButton(string $text): bool
    {
        return collect(self::LOCALES)->contains(fn (string $locale) => trim($text) === __('bot.post_ad', [], $locale));
    }

    /**
     * Ilgari berilgan pastki doimiy "E'lon qo'yish" klaviaturasi yopiladi (chalg'itardi): Telegram uni foydalanuvchida
     * eslab qoladi, faqat remove_keyboard'li xabar bilan yo'qoladi. Xabarning o'zi darhol o'chiriladi — klaviatura qaytmaydi.
     */
    private function removeBottomKeyboard(int|string $chatId): void
    {
        $messageId = Telegraph::chat($chatId)->message('…')->removeReplyKeyboard()->silent()->send()->telegraphMessageId();
        if ($messageId) {
            Telegraph::chat($chatId)->deleteMessage($messageId)->send();
        }
    }

    /** /start (va boshqa har qanday matn): salomlashish, kanal havolasi, ostida "E'lon qo'yish" va "Ilovani ochish" */
    private function sendWelcome(int|string $chatId, string $locale): void
    {
        $channelUrl = config('services.telegram.channel_url');
        $channel = '@' . ltrim((string) parse_url($channelUrl, PHP_URL_PATH), '/');

        Telegraph::chat($chatId)
            ->html(__('bot.welcome', ['channel' => e($channel), 'channel_url' => e($channelUrl)], $locale))
            ->keyboard(Keyboard::make()->buttons([
                Button::make(__('bot.post_ad', [], $locale))->webApp(self::webAppUrl('create')),
                Button::make(__('bot.open_app', [], $locale))->webApp(self::webAppUrl()),
            ]))
            ->send();
    }

    private function sendPostAdPrompt(int|string $chatId, string $locale): void
    {
        Telegraph::chat($chatId)
            ->html(__('bot.post_ad_prompt', [], $locale))
            ->keyboard(Keyboard::make()->buttons([
                Button::make(__('bot.post_ad', [], $locale))->webApp(self::webAppUrl('create')),
            ]))
            ->send();
    }
}