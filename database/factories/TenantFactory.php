<?php

namespace Database\Factories;

use App\Domains\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Tenant> */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        return ['name' => fake()->company(), 'slug' => fake()->unique()->lexify('entreprise-??????')];
    }
}
