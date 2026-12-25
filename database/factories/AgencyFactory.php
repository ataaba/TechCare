<?php

namespace Database\Factories;

use App\Domains\Tenancy\Models\Agency;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Agency> */
class AgencyFactory extends Factory
{
    protected $model = Agency::class;

    public function definition(): array
    {
        return ['name' => fake()->city(), 'code' => fake()->unique()->lexify('AG-????')];
    }
}
