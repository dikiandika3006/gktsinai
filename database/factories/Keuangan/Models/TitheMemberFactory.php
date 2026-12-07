<?php

namespace Database\Factories\Keuangan\Models;

use App\Keuangan\Models\TitheMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TitheMember>
 */
class TitheMemberFactory extends Factory
{
    protected $model = TitheMember::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->numberBetween(1, 999),
            'name' => fake()->name(),
            'alias' => strtoupper(fake()->lexify('???')),
            'is_active' => true,
        ];
    }
}
