<?php

namespace App\Services;

use App\Models\User;

/** Foydalanuvchilar bo'limlari: "Odamlar" sahifasi filtrlari va bot postini tanlangan odamlarga yuborish uchun */
class UserSegments
{
    public const EVERYONE = 'all';

    /** Shuncha kundan beri kirmagan odam "uzoq vaqt kirmagan" hisoblanadi */
    private const AWAY_DAYS = 14;

    /**
     * Foydalanuvchilar bo'limlari. "posters" / "city_only" / "idle" bir-birini kesmaydi:
     * e'lon qo'ygan (arxivdagisi ham), faqat shahar tanlagan (e'lonsiz), hech narsa qilmagan.
     *
     * @return array<string, \Closure>
     */
    public static function all(): array
    {
        $withArchived = fn ($query) => $query->withTrashed();

        return [
            'today' => fn ($query) => $query->where(fn ($query) => $query
                ->whereExists(fn ($sub) => $sub->from('user_visits')
                    ->whereColumn('user_visits.user_id', 'users.id')
                    ->where('user_visits.date', now()->toDateString()))
                ->orWhereExists(fn ($sub) => $sub->from('personal_access_tokens')
                    ->where('tokenable_type', User::class)
                    ->whereColumn('tokenable_id', 'users.id')
                    ->where('last_used_at', '>=', now()->startOfDay()))),
            // Sodiq: 2 kundan ko'p kirgan va bugun yoki kecha kirgan
            'loyal' => fn ($query) => $query
                ->whereRaw('(SELECT COUNT(*) FROM user_visits WHERE user_visits.user_id = users.id) >= 3')
                ->whereExists(fn ($sub) => $sub->from('user_visits')
                    ->whereColumn('user_visits.user_id', 'users.id')
                    ->where('user_visits.date', '>=', now()->subDay()->toDateString())),
            'posters' => fn ($query) => $query->whereHas('products', $withArchived),
            'city_only' => fn ($query) => $query->whereNotNull('active_district_id')->whereDoesntHave('products', $withArchived),
            'idle' => fn ($query) => $query->whereNull('active_district_id')->whereDoesntHave('products', $withArchived),
            // Bot xabar yubora oladi (botga /start bosgan yoki mini app'da yozishga ruxsat bergan)
            'bot' => fn ($query) => $query->where('bot_can_message', true),
        ];
    }

    /**
     * Kanal + bot obunasi bo'yicha bo'limlar (bir-birini kesmaydi). "Kanalda" — sozlangan kanallardan
     * kamida bittasiga a'zo. "Tekshirilmagan" — kanal a'zoligi hali so'ralmagan (users:check-channels).
     *
     * @return array<string, \Closure>
     */
    public static function subscriptions(): array
    {
        $inChannel = fn ($query) => $query->whereHas('channelMemberships', fn ($sub) => $sub->where('is_member', true));
        $notInChannel = fn ($query) => $query->whereNotNull('channels_checked_at')
            ->whereDoesntHave('channelMemberships', fn ($sub) => $sub->where('is_member', true));

        return [
            'both' => fn ($query) => $inChannel($query)->where('bot_can_message', true),
            'channel_only' => fn ($query) => $inChannel($query)->where('bot_can_message', false),
            'bot_only' => fn ($query) => $notInChannel($query)->where('bot_can_message', true),
            'none' => fn ($query) => $notInChannel($query)->where('bot_can_message', false),
            'unchecked' => fn ($query) => $query->whereNull('channels_checked_at')
                ->whereDoesntHave('channelMemberships', fn ($sub) => $sub->where('is_member', true)),
        ];
    }

    /**
     * Bot postini kimga yuborish mumkin: kalit => [nomi, sharti].
     *
     * @return array<string, array{0: string, 1: \Closure}>
     */
    public static function audiences(): array
    {
        $awaySince = now()->subDays(self::AWAY_DAYS);

        return [
            self::EVERYONE => ['Hammasi', fn ($query) => $query],
            'posters' => ["E'lon qo'yganlar", self::all()['posters']],
            'no_ads' => ["E'lon qo'ymaganlar", fn ($query) => $query->whereDoesntHave('products', fn ($products) => $products->withTrashed())],
            'away' => [self::AWAY_DAYS . ' kundan beri kirmaganlar', fn ($query) => $query
                ->whereNotExists(fn ($sub) => $sub->from('user_visits')
                    ->whereColumn('user_visits.user_id', 'users.id')
                    ->where('user_visits.date', '>=', $awaySince->toDateString()))
                ->whereNotExists(fn ($sub) => $sub->from('personal_access_tokens')
                    ->where('tokenable_type', User::class)
                    ->whereColumn('tokenable_id', 'users.id')
                    ->where('last_used_at', '>=', $awaySince))],
            // "Tekshirilmagan"lar kirmaydi: a'zo bo'lgan odamga "a'zo bo'ling" deb yozib qo'ymaslik uchun
            'not_in_channel' => ["Kanalga a'zo emaslar", self::subscriptions()['bot_only']],
        ];
    }
}
