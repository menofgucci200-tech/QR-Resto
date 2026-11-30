<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Horaires définis une seule fois, appliqués tous les jours,
 * + jours de repos hebdomadaires + fermetures / ouvertures exceptionnelles datées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opening_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('opens_at', 5);  // HH:MM
            $table->string('closes_at', 5); // HH:MM (plus tôt que l'ouverture = après minuit)
            $table->timestamps();
        });

        Schema::table('establishments', function (Blueprint $table) {
            $table->json('closed_weekdays')->nullable()->after('orders_open'); // [7] = fermé le dimanche
        });

        Schema::create('schedule_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('type', 10); // closed | open
            $table->string('opens_at', 5)->nullable();
            $table->string('closes_at', 5)->nullable();
            $table->string('label', 80)->nullable();
            $table->timestamps();
            $table->unique(['establishment_id', 'date']);
        });

        // Reprise des anciens horaires par jour : créneaux distincts + jours sans créneau = repos.
        $rows = DB::table('opening_hours')->get()->groupBy('establishment_id');
        foreach ($rows as $establishmentId => $slots) {
            foreach ($slots->unique(fn ($s) => $s->opens_at.'-'.$s->closes_at) as $slot) {
                DB::table('opening_slots')->insert([
                    'establishment_id' => $establishmentId, 'opens_at' => $slot->opens_at, 'closes_at' => $slot->closes_at,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $closed = array_values(array_diff(range(1, 7), $slots->pluck('day')->unique()->all()));
            DB::table('establishments')->where('id', $establishmentId)->update(['closed_weekdays' => $closed ? json_encode($closed) : null]);
        }

        Schema::dropIfExists('opening_hours');
    }

    public function down(): void
    {
        Schema::create('opening_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day');
            $table->string('opens_at', 5);
            $table->string('closes_at', 5);
            $table->timestamps();
        });
        Schema::dropIfExists('schedule_exceptions');
        Schema::table('establishments', fn (Blueprint $table) => $table->dropColumn('closed_weekdays'));
        Schema::dropIfExists('opening_slots');
    }
};
