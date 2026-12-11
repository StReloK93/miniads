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
        Schema::create('price_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type');
            $table->enum('position', ['right', 'left'])->default('right');
            // So'mga kurs (currency:refresh yangilaydi); UZS uchun 1
            $table->decimal('rate', 16, 4)->default(1);
            $table->timestamps();
            // ru/en tarjimalari (App\Models\Concerns\HasTranslations)
            $table->json('translations')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('price_types');
    }
};
