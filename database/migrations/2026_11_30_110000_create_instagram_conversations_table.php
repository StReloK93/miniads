<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Instagram direkt suhbatlari: 24 soatlik javob oynasi, salomlashuv va admin javob beradigan jim vaqt
        Schema::create('instagram_conversations', function (Blueprint $table) {
            $table->id();
            // Instagram-scoped user id (IGSID)
            $table->string('igsid', 64)->unique();
            $table->string('username')->nullable();
            // Foydalanuvchi oxirgi yozgan vaqt — Meta faqat shundan keyingi 24 soatda javob berishga ruxsat beradi
            $table->timestamp('last_inbound_at')->nullable();
            $table->timestamp('greeted_at')->nullable();
            // Shu vaqtgacha bot erkin matnga javob bermaydi (admin o'zi javob beradi)
            $table->timestamp('muted_until')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_conversations');
    }
};
