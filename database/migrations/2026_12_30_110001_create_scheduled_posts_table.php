<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Vaqti belgilangan postlar (kanalga va/yoki bot obunachilariga): posts:send-due har daqiqa tekshiradi */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('scheduled_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('text');
            $table->text('html');
            $table->string('photo_path')->nullable();
            $table->string('button_text', 64)->nullable();
            $table->string('button_url', 512)->nullable();
            // ["channel", "bot"]
            $table->json('targets');
            // Bot obunachilaridan kimga (UserSegments::audiences)
            $table->string('audience', 32)->default('all');
            $table->dateTime('publish_at');
            $table->string('status', 16)->default('waiting');
            // Yuborilgach — natija, bo'lmasa — sababi
            $table->string('result', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'publish_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_posts');
    }
};
