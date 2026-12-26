<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Renseigné tant que l'envoi direct est en cours.
        Schema::table('media', fn (Blueprint $table) => $table->string('upload_id', 1024)->nullable());
    }

    public function down(): void
    {
        Schema::table('media', fn (Blueprint $table) => $table->dropColumn('upload_id'));
    }
};
