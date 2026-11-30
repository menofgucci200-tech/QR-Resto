<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Identité visuelle propre à chaque établissement (le logo existe déjà : logo_path). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->string('brand_color', 7)->default('#ea580c')->after('logo_path'); // couleur principale #RRGGBB
            $table->string('cover_path')->nullable()->after('brand_color');           // photo d'ambiance
            $table->string('tagline', 120)->nullable()->after('cover_path');           // slogan / phrase d'accueil
        });
    }

    public function down(): void
    {
        Schema::table('establishments', fn (Blueprint $table) => $table->dropColumn(['brand_color', 'cover_path', 'tagline']));
    }
};
