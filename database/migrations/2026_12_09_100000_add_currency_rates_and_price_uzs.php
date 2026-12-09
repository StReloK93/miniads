<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turli valyutadagi narxlarni solishtirish uchun:
 *  - price_types.rate — 1 birlik necha so'm (so'm = 1), Markaziy bank kursidan `currency:refresh` yangilaydi;
 *  - products.price_uzs — narx so'mda (price * rate): saralash va narx oralig'i filtri shu ustun bo'yicha.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('price_types', function (Blueprint $table) {
            $table->decimal('rate', 16, 4)->default(1)->after('position');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('price_uzs', 20, 2)->nullable()->after('price_type_id')->index();
        });

        // Boshlang'ich kurs (09.12.2026): birinchi `currency:refresh`gacha dollar so'mdan arzon chiqib qolmasin
        DB::table('price_types')->where('name', 'USD')->update(['rate' => 12101.96]);

        DB::statement('UPDATE products SET price_uzs = price * COALESCE((SELECT rate FROM price_types WHERE price_types.id = products.price_type_id), 1)');
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['price_uzs']);
            $table->dropColumn('price_uzs');
        });

        Schema::table('price_types', function (Blueprint $table) {
            $table->dropColumn('rate');
        });
    }
};
