<?php

namespace App\Http\Controllers;

use App\Services\DatabaseBackup;
use App\Services\SystemStatus;
use Illuminate\Support\Facades\Artisan;

/** Admin: tizim holati va baza nusxalari */
class AdminSystemController extends Controller
{
    private const SHOWN_BACKUPS = 5;

    public function show(SystemStatus $status)
    {
        $files = DatabaseBackup::files();

        return response()->json([
            'checks' => $status->checks(),
            'failed_jobs' => $status->failedJobs(),
            'backups' => [
                'directory' => DatabaseBackup::directory(),
                'keep_days' => (int) config('backup.keep_days'),
                'total' => $files->count(),
                'files' => $files->take(self::SHOWN_BACKUPS)->map(fn (array $file) => [
                    ...$file,
                    'created_at' => $file['created_at']->toISOString(),
                ])->values(),
            ],
        ]);
    }

    /** Nusxani hozir olish — fonda: katta bazada so'rov 30 soniyalik chegaraga sig'masligi mumkin */
    public function backup()
    {
        Artisan::queue('backup:database');

        return response()->json(['message' => "Nusxa olish navbatga qo'yildi, bir-ikki daqiqada tayyor bo'ladi."]);
    }
}
