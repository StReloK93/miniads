<?php

use App\Services\ActivityLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Admin statistikasi "necha marta" emas, "necha kishi" bo'yicha:
 * - search_logs.visitor: kim qidirdi ("u12" — foydalanuvchi, "s…" — mehmon sessiyasi). Bir odam 10 xil so'z
 *   yozsa ham "qidirganlar" soni 1 bo'ladi;
 * - contact_clicks: kim qaysi e'lon (yoki vitrina) telefon/Telegram tugmasini bosdi — bir kishi bir necha marta
 *   bossa ham bitta qator.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('search_logs', function (Blueprint $table) {
            $table->string('visitor', 48)->nullable()->after('user_id');
            $table->index(['visitor', 'created_at']);
        });

        // Eski yozuvlar: foydalanuvchisi ma'lum bo'lsa — u, mehmon bo'lsa har yozuv alohida kishi
        DB::table('search_logs')->whereNotNull('user_id')->distinct()->pluck('user_id')
            ->each(fn ($userId) => DB::table('search_logs')->where('user_id', $userId)->update(['visitor' => "u{$userId}"]));
        DB::table('search_logs')->whereNull('visitor')->orderBy('id')->select('id')
            ->chunkById(500, fn ($rows) => $rows->each(
                fn ($row) => DB::table('search_logs')->where('id', $row->id)->update(['visitor' => "g{$row->id}"]),
            ));

        Schema::create('contact_clicks', function (Blueprint $table) {
            $table->id();
            // E'lon ID yoki vitrina uchun "v<id>"
            $table->string('target', 16);
            $table->string('type', 16); // phone | telegram
            $table->string('visitor', 48);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->index();
            $table->unique(['target', 'type', 'visitor']);
        });

        if (app()->runningUnitTests()) {
            return;
        }

        // Saqlanib qolgan (oxirgi ~14 kun) faollik fayllaridan bosishlarni kim bosgani bilan tiklash
        $files = File::glob(storage_path('app/activity/*.log'));
        foreach ($files as $file) {
            ActivityLog::aggregate(basename($file, '.log'));
        }

        // Undan eski kunlar: faqat kunlik "necha kishi" ma'lum — shuncha anonim qator (sonlar yo'qolmasin)
        $oldestRaw = collect($files)->map(fn ($file) => basename($file, '.log'))->min() ?? now()->toDateString();
        DB::table('activity_stats')
            ->whereIn('event', ['contact_phone', 'contact_telegram'])
            ->where('date', '<', $oldestRaw)
            ->whereNotNull('ref')
            ->get(['date', 'event', 'ref', 'users'])
            ->each(function ($row) {
                $date = substr((string) $row->date, 0, 10);
                $type = $row->event === 'contact_phone' ? 'phone' : 'telegram';
                $rows = [];
                for ($i = 0; $i < (int) $row->users; $i++) {
                    $rows[] = ['target' => $row->ref, 'type' => $type, 'visitor' => "h{$date}-{$i}", 'created_at' => "{$date} 12:00:00"];
                }
                DB::table('contact_clicks')->insertOrIgnore($rows);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_clicks');
        Schema::table('search_logs', function (Blueprint $table) {
            $table->dropIndex(['visitor', 'created_at']);
            $table->dropColumn('visitor');
        });
    }
};
