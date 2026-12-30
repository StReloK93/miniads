<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Kanal postining ko'rishlari (channel:sync-views). Bot API bu sonni bermaydi — ochiq kanal sahifasidan olinadi.
     */
    public function up(): void
    {
        Schema::table('product_telegram_ids', function (Blueprint $table) {
            // Hozirgi post ko'rishlari
            $table->unsignedInteger('views')->default(0);
            // E'lon qayta joylanganda eski postda yig'ilgan ko'rishlar — yo'qolib qolmasin
            $table->unsignedInteger('views_archived')->default(0);
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::table('product_telegram_ids', function (Blueprint $table) {
            $table->dropIndex(['product_id']);
            $table->dropColumn(['views', 'views_archived']);
        });
    }
};
