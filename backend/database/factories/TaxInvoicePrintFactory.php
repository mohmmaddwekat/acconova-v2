<?php

namespace Database\Factories;

use App\Models\TaxInvoicePrint;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaxInvoicePrint>
 */
class TaxInvoicePrintFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => 'TI-'.fake()->unique()->numerify('####'),
            'customer_name' => fake()->company(),
            'issued_on' => fake()->date(),
            'lines' => [['product_name' => fake()->word(), 'quantity' => 2, 'unit' => 'pcs', 'unit_price' => 10]],
            'total' => 20,
        ];
    }
}
