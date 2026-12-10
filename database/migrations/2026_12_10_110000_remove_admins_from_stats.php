<?php

use App\Services\ActivityLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Adminlar statistikaga kirmaydi: ularning qidiruvlari, telefon bosishlari va kirgan kunlari o'chiriladi,
 * saqlanib qolgan (oxirgi ~14 kun) faollik fayllari adminlarsiz qayta yig'iladi.
 * E'lonlarning ko'rishlar soniga (views_count) avval qo'shilganini ajratib bo'lmaydi — u qoladi.
 */
return new class extends Migration {
    public function up(): void
    {
        $admins = DB::table('users')->where('role', 'admin')->pluck('id');
        if ($admins->isEmpty()) {
            return;
        }

        DB::table('search_logs')->whereIn('user_id', $admins)->delete();
        DB::table('contact_clicks')->whereIn('user_id', $admins)->delete();
        DB::table('user_visits')->whereIn('user_id', $admins)->delete();

        if (! app()->runningUnitTests()) {
            ActivityLog::forgetAdmins();
            foreach (File::glob(storage_path('app/activity/*.log')) as $file) {
                ActivityLog::aggregate(basename($file, '.log'));
            }
        }
    }

    public function down(): void
    {
        // O'chirilgan statistika qaytarilmaydi
    }
};
