<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // null = stock non suivi (illimité)
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('stock')->nullable()->after('available');
        });

        // Créneaux d'ouverture : plusieurs par jour possibles (midi, soir).
        // Si closes_at <= opens_at, le créneau se termine le lendemain (ex. 18:00 → 02:00).
        Schema::create('opening_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day'); // 1 = lundi … 7 = dimanche
            $table->string('opens_at', 5);  // HH:MM
            $table->string('closes_at', 5); // HH:MM
            $table->timestamps();
            $table->index(['establishment_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_hours');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('stock'));
    }
};
