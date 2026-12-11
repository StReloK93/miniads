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
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // Masalan: "Elektronika" yoki "Telefonlar"
            $table->string('image')->nullable(); // Faqat asosiy kategoriyalar uchun
            $table->unsignedBigInteger('parent_id')->nullable(); // Shu joyi muhim!
            $table->unsignedBigInteger('listing_duration_days')->default(7)->nullable(); // Shu joyi muhim!
            // E'lonlari hech qachon tugamaydi (masalan Kafe-restoranlar)
            $table->boolean('is_permanent')->default(false);
            // Bosh sahifadagi "Tezkor bo'limlar" qatorida chiqadi; tartibi featured_order bo'yicha
            $table->boolean('is_featured')->default(false);
            $table->unsignedSmallInteger('featured_order')->default(0);
            $table->boolean('is_page')->default(false); // Faqat asosiy kategoriyalar uchun
            $table->boolean('with_price')->default(true);
            $table->boolean('with_image')->default(true);
            // O'chirilsa formada sarlavha so'ralmaydi — server uni parametrlardan yasaydi (masalan Naqd-Plastik)
            $table->boolean('with_title')->default(true);
            $table->softDeletes();
            $table->foreign('parent_id')->references('id')->on('categories')->onDelete('cascade');
            $table->timestamps();
            // ru/en tarjimalari: {"ru": {"name": "..."}, "en": {...}} (App\Models\Concerns\HasTranslations)
            $table->json('translations')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
