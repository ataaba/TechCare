<?php

use App\Domains\Identity\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(SyncRolesAndPermissions::class)->handle();
    }
};
