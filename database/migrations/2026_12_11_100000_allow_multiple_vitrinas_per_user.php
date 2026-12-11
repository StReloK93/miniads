<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bir foydalanuvchi — bir nechta vitrina (Vitrina::MAX_PER_USER gacha).
 * Avval oddiy indeks qo'shiladi: MySQL tashqi kalitni indekssiz qoldirmaydi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vitrinas', function (Blueprint $table) {
            $table->index('user_id');
        });
        Schema::table('vitrinas', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('vitrinas', function (Blueprint $table) {
            $table->unique('user_id');
        });
        Schema::table('vitrinas', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
        });
    }
};
