<?php

namespace App\Services;

use App\Support\SqlDump;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use RuntimeException;

/** Bazaning kunlik nusxasi: yasash, tekshirish, eskilarini o'chirish. Papkasi — config/backup.php */
class DatabaseBackup
{
    /** Eskirsa ham shuncha oxirgi nusxa o'chirilmaydi (nusxa olish to'xtab qolsa, hammasi yo'qolmasin) */
    private const KEEP_AT_LEAST = 3;

    /** Vaqtinchalik ma'lumot: nusxada faqat jadvalning o'zi */
    private const WITHOUT_ROWS = ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches'];

    private const LOCK = 'backup:running';
    private const ERROR = 'backup:error';

    /** @return array{file: string, size: int, tables: int, rows: int} */
    public function run(): array
    {
        $lock = Cache::lock(self::LOCK, 1800);
        if (! $lock->get()) {
            throw new RuntimeException('Boshqa nusxa hozir olinyapti.');
        }

        $directory = self::directory();
        $path = $directory . DIRECTORY_SEPARATOR . 'miniads-' . now()->format('Y-m-d-His') . '.sql.gz';
        // Tugamagan nusxa ro'yxatda "tayyor" bo'lib ko'rinmasin
        $partial = "{$path}.partial";

        try {
            if (! is_dir($directory) && ! @mkdir($directory, 0755, true)) {
                throw new RuntimeException("{$directory} papkasini yaratib bo'lmadi.");
            }
            $result = (new SqlDump(self::WITHOUT_ROWS))->write($partial);
            if (! SqlDump::isComplete($partial)) {
                throw new RuntimeException('Nusxa chala chiqdi.');
            }
            if (! rename($partial, $path)) {
                throw new RuntimeException("Nusxani {$directory} papkasiga saqlab bo'lmadi.");
            }
            Cache::forget(self::ERROR);
            $this->prune();

            return ['file' => basename($path), 'size' => filesize($path), ...$result];
        } catch (\Throwable $e) {
            File::delete($partial);
            Cache::forever(self::ERROR, ErrorAlert::maskSecrets($e->getMessage()));

            throw $e;
        } finally {
            $lock->release();
        }
    }

    public static function directory(): string
    {
        return rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) config('backup.path')), DIRECTORY_SEPARATOR);
    }

    /** @return Collection<int, array{name: string, size: int, created_at: Carbon}> yangisi birinchi */
    public static function files(): Collection
    {
        return collect(glob(self::directory() . '/miniads-*.sql.gz') ?: [])
            ->map(fn (string $path) => [
                'name' => basename($path),
                'size' => (int) filesize($path),
                'created_at' => Carbon::createFromTimestamp((int) filemtime($path), config('app.timezone')),
            ])
            ->sortByDesc('name')
            ->values();
    }

    /** Oxirgi urinish xato bilan tugagan bo'lsa — sababi */
    public static function lastError(): ?string
    {
        return Cache::get(self::ERROR);
    }

    private function prune(): void
    {
        $before = now()->subDays(max(1, (int) config('backup.keep_days')));
        self::files()
            ->skip(self::KEEP_AT_LEAST)
            ->filter(fn (array $file) => $file['created_at']->lt($before))
            ->each(fn (array $file) => File::delete(self::directory() . '/' . $file['name']));
    }
}
