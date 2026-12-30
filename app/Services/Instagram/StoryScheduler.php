<?php

namespace App\Services\Instagram;

use App\Models\InstagramStory;
use App\Models\Setting;
use Carbon\CarbonImmutable;

/**
 * Story qachon chiqishi mumkin: ish vaqti oynasi (08:00–22:00), kunlik limit va storylar orasidagi oraliq.
 * Keyingi chiqish vaqti har urinishdan keyin bir marta tasodifiy hisoblanib saqlanadi — cron har 5 daqiqada
 * tekshirsa ham vaqt "sakramaydi". DRY_RUN va haqiqiy rejim hisoblari alohida.
 */
class StoryScheduler
{
    public function __construct(private bool $dryRun)
    {
    }

    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('instagram.stories.timezone'));
    }

    /** Hozir chiqarish mumkin bo'lmasa — sababi; mumkin bo'lsa null */
    public function blockedReason(?CarbonImmutable $now = null): ?string
    {
        $now ??= $this->now();
        [$start, $end] = $this->window($now);

        if ($now->lt($start) || $now->gte($end)) {
            return "ish vaqti emas ({$start->format('H:i')}–{$end->format('H:i')})";
        }

        $limit = InstagramSettings::dailyLimit();
        $today = $this->countToday($now);
        if ($today >= $limit) {
            return "kunlik limit tugadi ({$today}/{$limit})";
        }

        $next = $this->nextAt();
        if ($next && $now->lt($next)) {
            return 'navbat ' . $next->format('d.m H:i') . ' da';
        }

        return null;
    }

    public function countToday(?CarbonImmutable $now = null): int
    {
        $now ??= $this->now();

        return InstagramStory::where('dry_run', $this->dryRun)
            ->where('created_at', '>=', $now->startOfDay()->setTimezone(config('app.timezone')))
            ->count();
    }

    public function nextAt(): ?CarbonImmutable
    {
        $value = Setting::getValue($this->key());

        return $value ? CarbonImmutable::parse($value)->setTimezone(config('instagram.stories.timezone')) : null;
    }

    /** Urinishdan keyin (muvaffaqiyatli yoki xato) — keyingi story vaqti */
    public function scheduleNext(?CarbonImmutable $from = null): CarbonImmutable
    {
        $from ??= $this->now();
        $next = $this->computeNext($from);
        Setting::setValue($this->key(), $next->toIso8601String());

        return $next;
    }

    /** Keyingi story qachon chiqishi mumkin: navbat vaqti, kunlik son va soatlar hisobga olingan (admin panelda ko'rsatish uchun) */
    public function nextPossible(): CarbonImmutable
    {
        $now = $this->now();
        $next = max($now, $this->nextAt() ?? $now);
        if ($next->isSameDay($now) && $this->countToday($now) >= InstagramSettings::dailyLimit()) {
            $next = $now->addDay()->startOfDay();
        }
        [$start, $end] = $this->window($next);

        return match (true) {
            $next->lt($start) => $start,
            $next->gte($end) => $start->addDay(),
            default => $next,
        };
    }

    /** Admin soatlar yoki oraliqni o'zgartirdi: keyingi vaqt oxirgi storydan yangi sozlama bilan qayta hisoblanadi */
    public function reschedule(): void
    {
        $last = InstagramStory::where('dry_run', $this->dryRun)->latest('id')->value('created_at');
        if ($last) {
            $this->scheduleNext(CarbonImmutable::parse($last)->setTimezone(config('instagram.stories.timezone')));
        } else {
            Setting::setValue($this->key(), null);
        }
    }

    /**
     * Kamida interval_minutes, ustiga 0..2*jitter tasodifiy daqiqa. Oyna tashqarisiga chiqsa — keyingi kuni
     * oyna ochilgach 0..2*jitter daqiqada (har kuni aynan 08:00 da chiqmasin).
     */
    public function computeNext(CarbonImmutable $from): CarbonImmutable
    {
        $interval = InstagramSettings::intervalMinutes();
        $jitter = max(0, (int) config('instagram.stories.jitter_minutes'));

        $next = $from->addMinutes($interval + random_int(0, 2 * $jitter));
        [$start, $end] = $this->window($next);

        if ($next->lt($start)) {
            return $start->addMinutes(random_int(0, 2 * $jitter));
        }
        if ($next->gte($end)) {
            return $start->addDay()->addMinutes(random_int(0, 2 * $jitter));
        }

        return $next;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} shu kungi oyna boshi va oxiri */
    public function window(CarbonImmutable $day): array
    {
        $day = $day->setTimezone(config('instagram.stories.timezone'));
        [$startHour, $startMinute] = array_map('intval', explode(':', InstagramSettings::windowStart()));
        [$endHour, $endMinute] = array_map('intval', explode(':', InstagramSettings::windowEnd()));

        return [
            $day->setTime($startHour, $startMinute),
            $day->setTime($endHour, $endMinute),
        ];
    }

    private function key(): string
    {
        return 'ig_story_next_at' . ($this->dryRun ? ':dry' : '');
    }
}
