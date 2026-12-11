<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Foydalanuvchilar faolligi kunlik yig'indisi (xom hodisalar storage/app/activity/*.log da)
        Schema::create('activity_stats', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('event', 32);
            $table->string('ref', 64)->nullable();
            $table->unsignedInteger('hits')->default(0);
            $table->unsignedInteger('users')->default(0);

            $table->index(['date', 'event']);
        });

        // Telefon / Telegram bosgan odamlar: bir kishi bir nishonni necha marta bossa ham bitta qator
        Schema::create('contact_clicks', function (Blueprint $table) {
            $table->id();
            // E'lon ID yoki vitrina uchun "v<id>"
            $table->string('target', 16);
            $table->string('type', 16); // phone | telegram
            $table->string('visitor', 48);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->index();

            $table->unique(['target', 'type', 'visitor']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_clicks');
        Schema::dropIfExists('activity_stats');
    }
};
