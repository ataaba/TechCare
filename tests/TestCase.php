<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Les écrans React viendront plus tard : on teste les données, pas la compilation.
        $this->withoutVite();

        // Toute la suite s'exécute sous le rôle soumis à la Row Level Security.
        // La bascule est annulée avec la transaction du test.
        if (DB::transactionLevel() > 0) {
            DB::statement('set role '.config('techcare.database_app_role'));
        }
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
