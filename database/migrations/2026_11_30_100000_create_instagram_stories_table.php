<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Instagramga chiqarilgan (yoki DRY_RUN da yasalgan) storylar: navbat, kunlik limit va takrorlanmaslik shundan
        Schema::create('instagram_stories', function (Blueprint $table) {
            $table->id();
            // E'lon o'chirilsa ham tarix qoladi (kunlik limit, oraliq hisobi buzilmasin)
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category_key', 32);
            // DRY_RUN yozuvlari haqiqiy chiqarishga xalaqit bermaydi: har rejimda e'lon bir marta
            $table->boolean('dry_run')->default(false);
            $table->string('status', 16); // generated (dry run), published, failed
            $table->string('image_path')->nullable();
            $table->string('media_id')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            // Bitta e'lon hech qachon ikki marta chiqmaydi
            $table->unique(['product_id', 'dry_run']);
            $table->index(['dry_run', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_stories');
    }
};
