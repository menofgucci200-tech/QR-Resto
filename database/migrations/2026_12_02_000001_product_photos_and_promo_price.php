<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plusieurs photos par plat (grande + vignette) et ancien prix barré pour les promotions.
 * La photo unique existante devient la première de la liste.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('photos')->nullable()->after('description'); // [{"lg": chemin, "sm": chemin}, …]
            $table->unsignedInteger('old_price')->nullable()->after('price'); // prix avant promotion, affiché barré
        });

        DB::table('products')->whereNotNull('photo_path')->orderBy('id')->each(function ($product) {
            DB::table('products')->where('id', $product->id)
                ->update(['photos' => json_encode([['lg' => $product->photo_path, 'sm' => $product->photo_path]])]);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('photo_path');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('photo_path')->nullable()->after('description');
        });

        DB::table('products')->whereNotNull('photos')->orderBy('id')->each(function ($product) {
            $first = json_decode($product->photos, true)[0]['lg'] ?? null;
            DB::table('products')->where('id', $product->id)->update(['photo_path' => $first]);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['photos', 'old_price']);
        });
    }
};
