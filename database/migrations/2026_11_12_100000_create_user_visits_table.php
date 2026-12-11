<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foydalanuvchi ilovaga kirgan kunlar (bir kunda bir qator). Admin "bir marta kirib qaytmagan"
 * va "qayta-qayta kirayotgan" foydalanuvchilarni shundan ajratadi. Yangi kunlarni ActivityLog::aggregate yozadi.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('user_visits', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->primary(['user_id', 'date']);
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_visits');
    }
};
