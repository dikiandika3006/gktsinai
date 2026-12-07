<?php

namespace Database\Factories\Keuangan\Models;

use App\Keuangan\Enums\CashAccountType;
use App\Keuangan\Models\CashAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashAccount>
 */
class CashAccountFactory extends Factory
{
    protected $model = CashAccount::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('KAS-###')),
            'name' => 'Kas '.fake()->word(),
            'type' => CashAccountType::Cash,
            'opening_balance' => 0,
            'is_active' => true,
        ];
    }
}
