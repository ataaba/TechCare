<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vrai quand le mot de passe a été choisi par quelqu'un d'autre que son propriétaire.
        Schema::table('users', fn (Blueprint $table) => $table->boolean('must_change_password')->default(false));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('must_change_password'));
    }
};
