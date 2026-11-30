<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retour aux horaires par jour de la semaine (chaque jeudi a ses horaires…).
 * Un jour sans créneau est fermé ; les jours de repos deviennent donc des jours sans créneau.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opening_slots', function (Blueprint $table) {
            $table->unsignedTinyInteger('day')->default(1)->after('establishment_id'); // 1 = lundi … 7 = dimanche
            $table->index(['establishment_id', 'day']);
        });

        // Chaque créneau commun est recopié sur les jours qui n'étaient pas des jours de repos.
        foreach (DB::table('opening_slots')->get()->groupBy('establishment_id') as $establishmentId => $slots) {
            $rest = json_decode((string) DB::table('establishments')->where('id', $establishmentId)->value('closed_weekdays'), true) ?: [];
            $days = array_values(array_diff(range(1, 7), $rest));
            DB::table('opening_slots')->where('establishment_id', $establishmentId)->delete();
            foreach ($days as $day) {
                foreach ($slots as $slot) {
                    DB::table('opening_slots')->insert([
                        'establishment_id' => $establishmentId, 'day' => $day,
                        'opens_at' => $slot->opens_at, 'closes_at' => $slot->closes_at,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }

        Schema::table('establishments', fn (Blueprint $table) => $table->dropColumn('closed_weekdays'));
    }

    public function down(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->json('closed_weekdays')->nullable()->after('orders_open');
        });
        Schema::table('opening_slots', function (Blueprint $table) {
            $table->dropIndex(['establishment_id', 'day']);
            $table->dropColumn('day');
        });
    }
};
