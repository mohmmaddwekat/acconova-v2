<?php

namespace Database\Factories;

use App\Models\DispatchCertificate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DispatchCertificate>
 */
class DispatchCertificateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => 'DC-'.fake()->unique()->numerify('####'),
            'customer_name' => fake()->company(),
            'issued_on' => fake()->date(),
            'lines' => [['product_name' => fake()->word(), 'quantity' => 10, 'unit' => 'pcs']],
        ];
    }
}
