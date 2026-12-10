<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Foydalanuvchilar faolligi statistikasi — ilovaga yuk bo'lmasligi uchun ikki bosqichda:
 * 1) hodisa kunlik faylga bitta qator bo'lib qo'shiladi (bazaga murojaat yo'q, javobdan keyin);
 * 2) cron (va admin sahifasi ochilganda) faylni o'qib `activity_stats` ga kunlik yig'indi yozadi.
 *
 * Tashrifchi: ro'yxatdan o'tgan bo'lsa user id, mehmon bo'lsa ilova sessiyasi (X-Session).
 * Adminlar hech qayerda sanalmaydi: yozilmaydi, eski fayllardagi yozuvlari ham o'qishda tashlab ketiladi.
 */
class ActivityLog
{
    /** Ilova yuboradigan hodisalar (serverga ko'rinmaydiganlari) */
    public const CLIENT_EVENTS = ['app_open', 'page', 'contact_phone', 'contact_telegram'];

    private const KEEP_RAW_DAYS = 14;

    /**
     * @param  array<int, array{e: string, r?: string|int|null}>  $events
     */
    public static function record(array $events, ?int $userId, ?string $session, ?string $client, ?string $locale): void
    {
        if (! $events || app()->runningUnitTests() || self::isAdmin($userId)) {
            return;
        }

        $base = [
            'u' => $userId,
            's' => self::session($session),
            'c' => in_array($client, ['telegram', 'browser'], true) ? $client : null,
            'l' => in_array($locale, ['uz', 'ru', 'en'], true) ? $locale : null,
            // Vaqt: admin foydalanuvchining ilovadagi yo'lini ketma-ket ko'radi
            't' => now()->timestamp,
        ];

        $lines = '';
        foreach ($events as $event) {
            $ref = $event['r'] ?? null;
            $lines .= json_encode([
                ...$base,
                'e' => $event['e'],
                'r' => $ref === null || $ref === '' ? null : mb_substr((string) $ref, 0, 64),
            ]) . "\n";
        }

        try {
            $path = self::path(now()->toDateString());
            File::ensureDirectoryExists(dirname($path));
            file_put_contents($path, $lines, FILE_APPEND | LOCK_EX);
        } catch (\Throwable) {
            // Statistika hech qachon asosiy amalni buzmasin
        }
    }

    private const ADMIN_IDS_CACHE = 'activity:admin_ids';

    /**
     * Admin ID'lari (statistikadan chiqariladi). Har hodisada bazaga bormaslik uchun keshda;
     * rol o'zgarganda forgetAdmins() chaqiriladi.
     *
     * @return array<int, int>
     */
    public static function adminIds(bool $fresh = false): array
    {
        $load = fn () => User::where('role', 'admin')->pluck('id')->map(fn ($id) => (int) $id)->all();

        return $fresh ? $load() : Cache::remember(self::ADMIN_IDS_CACHE, 600, $load);
    }

    public static function isAdmin(?int $userId): bool
    {
        return $userId !== null && in_array($userId, self::adminIds(), true);
    }

    public static function forgetAdmins(): void
    {
        Cache::forget(self::ADMIN_IDS_CACHE);
    }

    /** Ilova sessiyasi (X-Session) — faqat to'g'ri ko'rinishdagisi */
    public static function session(?string $session): ?string
    {
        return $session && preg_match('/^[A-Za-z0-9-]{8,40}$/', $session) ? $session : null;
    }

    /** Tashrifchi kaliti: "u12" — ro'yxatdan o'tgan, "s…" — mehmon sessiyasi */
    private static function visitor(array $row): ?string
    {
        return ! empty($row['u']) ? "u{$row['u']}" : (! empty($row['s']) ? "s{$row['s']}" : null);
    }

    /** Bir kunlik faylni yig'ib, shu kun yozuvlarini qaytadan yozadi (qayta-qayta chaqirish xavfsiz) */
    public static function aggregate(string $date): int
    {
        $path = self::path($date);
        if (! is_file($path)) {
            return 0;
        }

        $buckets = [];
        // Shu kuni kirgan ro'yxatdan o'tgan foydalanuvchilar (user_visits uchun)
        $userIds = [];
        // Telefon / Telegram bosishlar: (nishon, tur, kishi) — bir kishi necha marta bossa ham bitta
        $contacts = [];
        $add = function (string $event, ?string $ref, ?string $visitor) use (&$buckets) {
            $key = $event . "\0" . $ref;
            $buckets[$key] ??= ['event' => $event, 'ref' => $ref, 'hits' => 0, 'visitors' => []];
            $buckets[$key]['hits']++;
            if ($visitor) {
                $buckets[$key]['visitors'][$visitor] = true;
            }
        };

        $admins = array_flip(self::adminIds(fresh: true));
        $handle = fopen($path, 'r');
        while (($line = fgets($handle)) !== false) {
            $row = json_decode($line, true);
            if (! is_array($row) || empty($row['e']) || isset($admins[(int) ($row['u'] ?? 0)])) {
                continue;
            }
            $visitor = self::visitor($row);
            if (! empty($row['u'])) {
                $userIds[(int) $row['u']] = true;
            }
            if (in_array($row['e'], ['contact_phone', 'contact_telegram'], true) && $visitor && ! empty($row['r'])) {
                $key = "{$row['r']}\0{$row['e']}\0{$visitor}";
                $contacts[$key] ??= [
                    'target' => mb_substr((string) $row['r'], 0, 16),
                    'type' => $row['e'] === 'contact_phone' ? 'phone' : 'telegram',
                    'visitor' => $visitor,
                    'user_id' => ! empty($row['u']) ? (int) $row['u'] : null,
                    'created_at' => Carbon::createFromTimestamp((int) ($row['t'] ?? 0) ?: strtotime($date))
                        ->setTimezone(config('app.timezone'))->toDateTimeString(),
                ];
            }

            $add($row['e'], $row['r'] ?? null, $visitor);
            $add('visitors', null, $visitor);
            $add('visitors_registered', null, ! empty($row['u']) ? $visitor : null);
            if (! empty($row['c'])) {
                $add('client', $row['c'], $visitor);
            }
            if (! empty($row['l'])) {
                $add('locale', $row['l'], $visitor);
            }
        }
        fclose($handle);

        $rows = array_map(fn (array $bucket) => [
            'date' => $date,
            'event' => $bucket['event'],
            'ref' => $bucket['ref'],
            'hits' => $bucket['hits'],
            'users' => count($bucket['visitors']),
        ], array_values($buckets));

        DB::transaction(function () use ($date, $rows) {
            DB::table('activity_stats')->where('date', $date)->delete();
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('activity_stats')->insert($chunk);
            }
        });

        self::recordVisits($date, array_keys($userIds));
        self::recordContacts(array_values($contacts));

        return count($rows);
    }

    /**
     * Foydalanuvchi shu kuni kirgan — bir kunga bitta qator (qayta yig'ilsa takrorlanmaydi).
     *
     * @param  array<int, int>  $userIds
     */
    private static function recordVisits(string $date, array $userIds): void
    {
        foreach (array_chunk($userIds, 500) as $chunk) {
            // O'chirilgan foydalanuvchi fayldan qolgan bo'lishi mumkin — tashqi kalit buzilmasin
            $existing = DB::table('users')->whereIn('id', $chunk)->pluck('id');
            DB::table('user_visits')->insertOrIgnore(
                $existing->map(fn ($id) => ['user_id' => $id, 'date' => $date])->all(),
            );
        }
    }

    /**
     * Kim qaysi e'lonning telefon/Telegram tugmasini bosgani (birinchi bosish vaqti bilan).
     * Unikal kalit takrorni o'zi tashlaydi — fayl qayta yig'ilsa ham, ertasi kuni yana bossa ham.
     *
     * @param  array<int, array{target: string, type: string, visitor: string, user_id: ?int, created_at: string}>  $rows
     */
    private static function recordContacts(array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            $userIds = array_values(array_unique(array_filter(array_column($chunk, 'user_id'))));
            $existing = $userIds ? DB::table('users')->whereIn('id', $userIds)->pluck('id')->flip() : collect();
            DB::table('contact_clicks')->insertOrIgnore(array_map(fn (array $row) => [
                ...$row,
                'user_id' => $row['user_id'] && $existing->has($row['user_id']) ? $row['user_id'] : null,
            ], $chunk));
        }
    }

    /**
     * Jarayon (xom fayllardan, oxirgi $days kun): har bosqichga yetgan NOYOB odamlar soni va
     * hafta kuni × soat bo'yicha kirganlar (bir soatda bir kishi bir marta).
     *
     * @return array{funnel: array<string, int>, guests: int, registered: int, heatmap: array<int, array<int, int>>, hours: array<int, int>, days: int}
     */
    public static function process(int $days, ?string $until = null): array
    {
        $days = max(1, min($days, self::KEEP_RAW_DAYS));
        $end = $until ? Carbon::parse($until) : now();

        $stages = [
            'visited' => [], 'viewed' => [], 'searched' => [], 'contacted' => [],
            'favorited' => [], 'watched' => [], 'create_started' => [], 'created' => [],
        ];
        // [hafta kuni 1–7][soat 0–23] => kishilar soni (har kun-soat alohida noyob)
        $heatmap = array_fill(1, 7, array_fill(0, 24, 0));
        $hours = array_fill(0, 24, 0);

        for ($i = 0; $i < $days; $i++) {
            $date = $end->copy()->subDays($i)->toDateString();
            $weekday = (int) Carbon::parse($date)->format('N');
            $perHour = [];

            self::eachRow($date, function (array $row) use (&$stages, &$perHour) {
                $visitor = self::visitor($row);
                if (! $visitor) {
                    return;
                }
                $stages['visited'][$visitor] = true;
                $stage = match ($row['e']) {
                    'product_view' => 'viewed',
                    'search' => 'searched',
                    'contact_phone', 'contact_telegram' => 'contacted',
                    'favorite_add' => 'favorited',
                    'saved_search_add' => 'watched',
                    'ai_draft' => 'create_started',
                    'ad_created' => 'created',
                    'page' => ($row['r'] ?? null) === 'create-product' ? 'create_started' : null,
                    default => null,
                };
                if ($stage) {
                    $stages[$stage][$visitor] = true;
                }
                if (! empty($row['t'])) {
                    $perHour[(int) date('G', (int) $row['t'])][$visitor] = true;
                }
            });

            foreach ($perHour as $hour => $visitors) {
                $heatmap[$weekday][$hour] += count($visitors);
                $hours[$hour] += count($visitors);
            }
        }

        $registered = count(array_filter(array_keys($stages['visited']), fn ($key) => str_starts_with($key, 'u')));

        return [
            'days' => $days,
            'funnel' => array_map('count', $stages),
            'registered' => $registered,
            'guests' => count($stages['visited']) - $registered,
            // 0 — dushanba … 6 — yakshanba
            'heatmap' => array_values(array_map('array_values', $heatmap)),
            'hours' => array_values($hours),
        ];
    }

    /** Xom fayllar saqlanadigan kunlar (yo'l va "qiynalganlar" faqat shu oraliqda ko'rinadi) */
    public static function rawDays(): int
    {
        return self::KEEP_RAW_DAYS;
    }

    /**
     * Bitta foydalanuvchining bir kunlik harakatlari (vaqt bo'yicha): ilova ochildi, sahifalar, e'lon ko'rdi, xato...
     *
     * @return array<int, array{t: ?int, e: string, r: ?string}>
     */
    public static function userEvents(int $userId, string $date, int $limit = 500): array
    {
        $events = [];
        self::eachRow($date, function (array $row) use ($userId, &$events) {
            if ((int) ($row['u'] ?? 0) === $userId) {
                $events[] = ['t' => isset($row['t']) ? (int) $row['t'] : null, 'e' => $row['e'], 'r' => $row['r'] ?? null];
            }
        });

        // Ilova paketlari ~30 soniyada keladi — server hodisalaridan keyin yozilgan bo'lishi mumkin
        usort($events, fn ($a, $b) => ($a['t'] ?? 0) <=> ($b['t'] ?? 0));

        return array_slice($events, -$limit);
    }

    /**
     * "Qiynalganlar": e'lon formasini ochib joylamaganlar, forma rad etilganlar, ilovada xatoga uchraganlar.
     * Har bir (foydalanuvchi, kun) — bitta qator. Faqat ro'yxatdan o'tganlar (mehmonni aniqlab bo'lmaydi).
     *
     * @return array<int, array{user_id: int, date: string, started: bool, created: int, failed: array<int, string>, errors: array<int, string>, last_at: ?int}>
     */
    public static function struggles(int $days, ?string $until = null): array
    {
        $days = min($days, self::KEEP_RAW_DAYS);
        $end = $until ? Carbon::parse($until) : now();
        $result = [];

        for ($i = 0; $i < $days; $i++) {
            $date = $end->copy()->subDays($i)->toDateString();
            $perUser = [];
            self::eachRow($date, function (array $row) use (&$perUser) {
                $userId = (int) ($row['u'] ?? 0);
                if (! $userId) {
                    return;
                }
                $item = &$perUser[$userId];
                $item ??= ['started' => false, 'created' => 0, 'failed' => [], 'errors' => [], 'last_at' => null];
                $ref = $row['r'] ?? null;

                match ($row['e']) {
                    'page' => $item['started'] = $item['started'] || $ref === 'create-product',
                    'ad_created' => $item['created']++,
                    'ad_failed', 'ai_draft_failed' => $item['failed'][] = (string) $ref,
                    'client_error' => $item['errors'][] = (string) $ref,
                    default => null,
                };
                if (in_array($row['e'], ['ad_failed', 'ai_draft_failed', 'client_error'], true)
                    || ($row['e'] === 'page' && $ref === 'create-product')) {
                    $item['last_at'] = max($item['last_at'] ?? 0, (int) ($row['t'] ?? 0)) ?: null;
                }
            });

            foreach ($perUser as $userId => $item) {
                $abandoned = $item['started'] && ! $item['created'];
                if (! $abandoned && ! $item['failed'] && ! $item['errors']) {
                    continue;
                }
                $result[] = [
                    'user_id' => $userId,
                    'date' => $date,
                    'started' => $item['started'],
                    'created' => $item['created'],
                    'failed' => array_values(array_unique($item['failed'])),
                    'errors' => array_values(array_unique($item['errors'])),
                    'last_at' => $item['last_at'],
                ];
            }
        }

        return $result;
    }

    private static function eachRow(string $date, callable $callback): void
    {
        $path = self::path($date);
        if (! is_file($path)) {
            return;
        }
        $admins = array_flip(self::adminIds());
        $handle = fopen($path, 'r');
        while (($line = fgets($handle)) !== false) {
            $row = json_decode($line, true);
            if (is_array($row) && ! empty($row['e']) && ! isset($admins[(int) ($row['u'] ?? 0)])) {
                $callback($row);
            }
        }
        fclose($handle);
    }

    public static function pruneRawFiles(): void
    {
        $threshold = now()->subDays(self::KEEP_RAW_DAYS)->toDateString();
        foreach (File::glob(storage_path('app/activity/*.log')) as $file) {
            if (basename($file, '.log') < $threshold) {
                @unlink($file);
            }
        }
    }

    private static function path(string $date): string
    {
        return storage_path("app/activity/{$date}.log");
    }
}
