<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use App\Services\ErrorAlert;
use App\Support\FileSize;
use Illuminate\Console\Command;

class BackupDatabase extends Command
{
    protected $signature = 'backup:database';

    protected $description = "Bazaning siqilgan nusxasini oladi (BACKUP_PATH) va eskilarini o'chiradi";

    public function handle(DatabaseBackup $backup): int
    {
        try {
            $result = $backup->run();
        } catch (\Throwable $e) {
            ErrorAlert::send('database-backup', 'Baza nusxasi olinmadi', [
                'Sabab' => $e->getMessage(),
                'Papka' => DatabaseBackup::directory(),
            ]);
            $this->error("Nusxa olinmadi: {$e->getMessage()}");

            return self::FAILURE;
        }

        $this->info("Nusxa tayyor: {$result['file']} (" . FileSize::human($result['size'], 1) . ", {$result['tables']} jadval, {$result['rows']} qator)");

        return self::SUCCESS;
    }
}
