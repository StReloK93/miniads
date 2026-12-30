<?php

namespace App\Services;

use App\Models\BotSetting;
use App\Models\InstagramStory;
use App\Services\Bot\AdAiParserService;
use App\Services\Instagram\InstagramClient;
use App\Services\Instagram\InstagramSettings;
use App\Support\FileSize;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fonda ishlaydigan narsalar joyidami: avtomatik ishlar, navbat, AI import, Instagram, baza nusxasi, disk.
 * Faqat bizning o'z ma'lumotimizdan — tashqi xizmatlarga so'rov ketmaydi, sahifa tez ochiladi.
 */
class SystemStatus
{
    public const OK = 'ok';
    public const WARNING = 'warning';
    public const DANGER = 'danger';
    /** O'chirib qo'yilgan — muammo emas */
    public const OFF = 'off';

    private const QUEUE_STUCK_MINUTES = 10;
    private const IMPORT_STALE_HOURS = 3;
    /** Kunlik nusxa: bir kun + zaxira; shundan ko'pi — bir necha kecha o'tkazib yuborilgan */
    private const BACKUP_LATE_HOURS = 30;
    private const BACKUP_LOST_HOURS = 72;
    private const FAILED_JOB_DAYS = 7;

    /** Fon vazifalarining admin tushunadigan nomlari */
    private const JOB_LABELS = [
        \App\Jobs\SyncProductToTelegram::class => "E'lonni kanalga chiqarish",
        \App\Jobs\SendBroadcastChunk::class => 'Bot obunachilariga post',
        \App\Jobs\NotifyPriceDrop::class => 'Narx tushgani haqida xabar',
        \App\Jobs\DeleteTelegramMessage::class => "Guruhdagi bot xabarini o'chirish",
    ];

    public function __construct(private InstagramClient $instagram)
    {
    }

    /** @return array<int, array{key: string, label: string, status: string, value: string, note: ?string}> */
    public function checks(): array
    {
        return [
            $this->attempt('scheduler', 'Avtomatik ishlar', $this->scheduler(...)),
            $this->attempt('queue', 'Navbat', $this->queue(...)),
            $this->attempt('failed_jobs', 'Bajarilmagan ishlar', $this->failedJobsCheck(...)),
            $this->attempt('import', 'AI import', $this->import(...)),
            $this->attempt('instagram', 'Instagram', $this->instagramStories(...)),
            $this->attempt('backup', 'Baza nusxasi', $this->backup(...)),
            $this->attempt('disk', "Diskda bo'sh joy", $this->disk(...)),
        ];
    }

    /** Bitta tekshiruvning o'zi xato bersa, qolganlari va bosh sahifa ochilaveradi; xato logga va admin chatiga boradi */
    private function attempt(string $key, string $label, \Closure $check): array
    {
        try {
            return $check();
        } catch (\Throwable $e) {
            report($e);

            return $this->check($key, $label, self::WARNING, "Tekshirib bo'lmadi", "Sababi serverdagi storage/logs/laravel.log faylida.");
        }
    }

    /** Darhol qarash kerak bo'lganlari nomi (bosh sahifa uchun) */
    public function problems(): array
    {
        return collect($this->checks())->where('status', self::DANGER)->pluck('label')->values()->all();
    }

    /** Oxirgi hafta bajarilmay qolgan fon vazifalari */
    public function failedJobs(): array
    {
        return DB::table('failed_jobs')->where('failed_at', '>=', now()->subDays(self::FAILED_JOB_DAYS))
            ->latest('id')->take(10)->get(['id', 'payload', 'exception', 'failed_at'])
            ->map(function (object $job) {
                $name = (string) (json_decode($job->payload, true)['displayName'] ?? '');

                return [
                    'id' => $job->id,
                    'label' => self::JOB_LABELS[$name] ?? class_basename($name),
                    // "Xato\Sinfi: sabab in /yo'l/fayl.php:12" — admin uchun faqat sababi
                    'error' => Str::limit(ErrorAlert::maskSecrets(preg_replace(
                        ['/^[\w\\\\]+: /', '/ in \S+:\d+$/'],
                        '',
                        trim(strtok($job->exception, "\n") ?: ''),
                    )), 200),
                    'failed_at' => Carbon::parse($job->failed_at)->toISOString(),
                ];
            })
            ->all();
    }

    private function scheduler(): array
    {
        $beat = SchedulerHealth::lastBeat();

        return match (true) {
            ! $beat => $this->check('scheduler', 'Avtomatik ishlar', self::WARNING, 'Hali ishlamagan', 'Serverda Task Scheduler ichidagi "miniads-scheduler" vazifasini yoqing.'),
            $beat->lt(now()->subMinutes(SchedulerHealth::STALE_MINUTES)) => $this->check(
                'scheduler',
                'Avtomatik ishlar',
                self::DANGER,
                "{$this->clock($beat)} dan beri to'xtagan",
                'AI import, bot xabarlari, kanal, Instagram va baza nusxasi ishlamayapti. Serverda Task Scheduler ichidagi "miniads-scheduler" vazifasini tekshiring.',
            ),
            default => $this->check('scheduler', 'Avtomatik ishlar', self::OK, 'Ishlayapti'),
        };
    }

    private function queue(): array
    {
        $waiting = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<=', now()->timestamp);
        $count = (clone $waiting)->count();
        $oldest = (int) $waiting->min('available_at');
        $stuck = $oldest && $oldest < now()->subMinutes(self::QUEUE_STUCK_MINUTES)->timestamp;

        return $this->check(
            'queue',
            'Navbat',
            $stuck ? self::WARNING : self::OK,
            $count ? number_format($count, 0, '.', ' ') . ' ta ish kutmoqda' : "Bo'sh",
            $stuck ? "Eng eskisi {$this->clock(Carbon::createFromTimestamp($oldest, config('app.timezone')))} dan beri kutyapti: e'lon va postlar kanalga kech chiqadi." : null,
        );
    }

    private function failedJobsCheck(): array
    {
        $count = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDays(self::FAILED_JOB_DAYS))->count();

        return $this->check('failed_jobs', 'Bajarilmagan ishlar', $count ? self::WARNING : self::OK, $count ? "Haftada {$count} ta" : "Yo'q");
    }

    private function import(): array
    {
        $setting = BotSetting::current();
        if (! $setting->is_enabled) {
            return $this->check('import', 'AI import', self::OFF, "O'chirilgan");
        }
        $today = "Bugun {$setting->today_imported_count} ta e'lon";
        if ($setting->today_imported_count >= $setting->daily_limit) {
            return $this->check('import', 'AI import', self::OK, $today, "Bugungi chegara to'ldi, ertaga davom etadi.");
        }
        $usage = AdAiParserService::todayUsage();
        if ($usage['limit'] > 0 && $usage['tokens'] >= $usage['limit']) {
            return $this->check('import', 'AI import', self::WARNING, $today, 'AI uchun ajratilgan bugungi hajm tugadi, ertaga davom etadi.');
        }
        $last = $setting->last_run_at;
        if (! $last || $last->lt(now()->subHours(self::IMPORT_STALE_HOURS))) {
            return $this->check('import', 'AI import', self::WARNING, $last ? "Oxirgi marta {$this->clock($last)}" : 'Hali ishlamagan', 'Har soatda ishlashi kerak edi.');
        }

        return $this->check('import', 'AI import', self::OK, $today, "Oxirgi marta {$this->clock($last)}.");
    }

    private function instagramStories(): array
    {
        $label = 'Instagram';
        if (! InstagramSettings::storiesEnabled()) {
            return $this->check('instagram', $label, self::OFF, "O'chirilgan");
        }
        if (config('instagram.dry_run')) {
            return $this->check('instagram', $label, self::OFF, 'Sinov rejimi', 'Rasm tayyorlanadi, lekin Instagramga chiqmaydi.');
        }
        if (! $this->instagram->configured()) {
            return $this->check('instagram', $label, self::WARNING, 'Ulanmagan', 'Serverdagi .env faylida Instagram kalitlari yo\'q.');
        }

        $expires = $this->instagram->tokenExpiresAt();
        if ($expires?->isPast()) {
            return $this->check('instagram', $label, self::DANGER, 'Ulanish muddati tugagan', 'Yangi token oling va serverdagi .env fayliga yozing.');
        }
        $last = InstagramStory::where('dry_run', false)->whereIn('status', [InstagramStory::PUBLISHED, InstagramStory::FAILED])->latest('id')->first();
        if ($last?->status === InstagramStory::FAILED) {
            return $this->check('instagram', $label, self::WARNING, 'Oxirgi story chiqmadi', $last->error);
        }
        if ($expires?->lt(now()->addWeek())) {
            return $this->check('instagram', $label, self::WARNING, "Ulanish muddati {$expires->format('d.m.Y')} da tugaydi", "Avtomatik yangilanmayapti. Yangi token oling.");
        }

        return $this->check('instagram', $label, self::OK, $last ? "Oxirgi story {$this->clock($last->created_at)}" : 'Hali story chiqmagan');
    }

    private function backup(): array
    {
        $label = 'Baza nusxasi';
        $error = DatabaseBackup::lastError();
        $last = DatabaseBackup::files()->first();
        if (! $last) {
            return $this->check('backup', $label, $error ? self::DANGER : self::WARNING, $error ? 'Olinmadi' : 'Hali olinmagan', $error ?? 'Har kuni 03:00 da olinadi.');
        }

        $created = $last['created_at'];
        $value = "{$this->clock($created)}, " . FileSize::human($last['size'], 1);

        return match (true) {
            $created->lt(now()->subHours(self::BACKUP_LOST_HOURS)) => $this->check('backup', $label, self::DANGER, $value, $error ?? 'Uch kundan beri yangi nusxa olinmagan.'),
            $error !== null => $this->check('backup', $label, self::WARNING, $value, "Oxirgi urinish xato bilan tugadi: {$error}"),
            $created->lt(now()->subHours(self::BACKUP_LATE_HOURS)) => $this->check('backup', $label, self::WARNING, $value, "Kechagi nusxa olinmagan."),
            default => $this->check('backup', $label, self::OK, $value),
        };
    }

    private function disk(): array
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());
        if (! $free || ! $total) {
            return $this->check('disk', "Diskda bo'sh joy", self::OFF, "Aniqlab bo'lmadi");
        }
        $gigabytes = $free / 1024 ** 3;
        $status = match (true) {
            $gigabytes < 1 => self::DANGER,
            $gigabytes < 5 => self::WARNING,
            default => self::OK,
        };

        return $this->check(
            'disk',
            "Diskda bo'sh joy",
            $status,
            FileSize::human($free) . ' / ' . FileSize::human($total),
            $status === self::OK ? null : "Joy tugasa rasm yuklanmaydi va baza ishlamay qoladi.",
        );
    }

    private function check(string $key, string $label, string $status, string $value, ?string $note = null): array
    {
        return compact('key', 'label', 'status', 'value', 'note');
    }

    /** "14:05" (bugun) yoki "29.12 14:05" */
    private function clock(\DateTimeInterface $at): string
    {
        $at = Carbon::instance($at)->setTimezone(config('app.timezone'));

        return $at->format($at->isToday() ? 'H:i' : 'd.m H:i');
    }
}
