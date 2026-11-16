<?php

namespace Database\Factories;

use App\Domain\Company\Models\Company;
use App\Rules\Ruc;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    protected $model = Company::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ruc' => Ruc::generate('20'),
            'business_name' => mb_strtoupper(fake()->company()).' S.A.C.',
            'trade_name' => null,
            'status' => 'activa',
        ];
    }
}
