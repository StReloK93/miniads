<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Scheduler (Windows Task Scheduler → schedule:run) tirikmi.
 * U to'xtasa bildirishnomalar, AI import va kanalga chiqarish jimgina to'xtaydi va buni o'zi ayta olmaydi —
 * shuning uchun tekshiruv ilovaga kelgan oddiy so'rovlardan ishga tushadi (WatchScheduler middleware).
 */
class SchedulerHealth
{
    /** Soat boshidagi import bir necha daqiqa davom etib, keyingi schedule:run'ni kutdirishi mumkin */
    public const STALE_MINUTES = 20;

    private const BEAT = 'scheduler:beat';
    private const CHECKED = 'scheduler:checked';
    private const ALERTED = 'scheduler:alerted';

    /** Har daqiqa scheduler'ning o'zi chaqiradi */
    public static function beat(): void
    {
        Cache::forever(self::BEAT, now()->timestamp);
        Cache::forget(self::ALERTED);
    }

    /** Oxirgi marta qachon ishlagan (hali ishlamagan bo'lsa — null) */
    public static function lastBeat(): ?Carbon
    {
        $beat = (int) Cache::get(self::BEAT, 0);

        return $beat ? Carbon::createFromTimestamp($beat, config('app.timezone')) : null;
    }

    /** 5 daqiqada bir marta tekshiradi; to'xtagan bo'lsa adminlarga xabar (bitta uzilish uchun sutkada bir marta) */
    public static function check(): void
    {
        if (! Cache::add(self::CHECKED, true, now()->addMinutes(5))) {
            return;
        }

        // Hali biror marta ham ishlamagan (masalan dasturchi kompyuteri) — ogohlantirishga asos yo'q
        $beat = self::lastBeat();
        if (! $beat || $beat->gt(now()->subMinutes(self::STALE_MINUTES))) {
            return;
        }
        if (! Cache::add(self::ALERTED, true, now()->addDay())) {
            return;
        }

        ErrorAlert::send('scheduler-stopped', "Scheduler to'xtab qolgan", [
            'Oxirgi ishlagan vaqti' => $beat->format('d.m.Y H:i'),
            "Nima to'xtagan" => "AI import, bot eslatmalari, kuzatuvlar, e'lonlarni kanalga chiqarish, Instagram story",
            'Nima qilish kerak' => 'Serverda Task Scheduler → "miniads-scheduler" vazifasini tekshiring',
        ]);
    }
}
