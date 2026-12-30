<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Taqiqlangan raqam va @username'lar: ular bilan e'lon qo'yilmaydi, AI ham kanallardan olmaydi */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('blocked_contacts', function (Blueprint $table) {
            $table->id();
            // Ko'rinadigan shakli: 93-123-45-67 yoki @nick
            $table->string('contact', 64);
            // Solishtirish uchun: oxirgi 9 raqam yoki kichik harfdagi @nick
            $table->string('key', 64)->unique();
            $table->string('reason', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_contacts');
    }
};
