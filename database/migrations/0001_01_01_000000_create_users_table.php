<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable();
            $table->bigInteger('telegram_user_id')->nullable()->unique(); // TG user uchun asosiy ID
            $table->foreignId('active_district_id')->nullable()->constrained('districts')->nullOnDelete();
            $table->enum('role', ['user', 'admin'])->default('user'); // Rollarni ajratish
            // Admin bloklagan foydalanuvchi e'lonlarni ko'ra oladi, lekin joylay/tahrirlay olmaydi
            $table->timestamp('blocked_at')->nullable();
            // Bot faqat ruxsat bergan (yoki /start bosgan) foydalanuvchiga yoza oladi
            $table->boolean('bot_can_message')->default(false);
            $table->boolean('notify_saved_searches')->default(true);
            $table->boolean('notify_expiry')->default(true);
            $table->boolean('notify_price_drop')->default(true);
            // Yangi e'lon formasida avtomatik to'ldiriladigan raqam
            $table->string('phone', 32)->nullable();
            // Bot xabarlari shu tilda yuboriladi (ilova X-Locale sarlavhasidan yangilanadi)
            $table->string('language', 2)->default('uz');
            // Kanallarga a'zolik oxirgi tekshiruvi: eng eski tekshirilganlar birinchi navbatda qayta tekshiriladi
            $table->timestamp('channels_checked_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('login')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
