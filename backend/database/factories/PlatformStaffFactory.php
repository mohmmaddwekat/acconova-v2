<?php

namespace Database\Factories;

use App\Models\PlatformStaff;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlatformStaff>
 */
class PlatformStaffFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'department' => 'marketing',
            'job_title' => 'Marketing executive',
            'base_salary_minor' => 50000,
            'currency' => 'USD',
            'starts_on' => now()->subMonth()->toDateString(),
            'status' => 'active',
            'referral_code' => PlatformStaff::newReferralCode(),
            'commission_type' => 'percent',
            'commission_rate_bp' => 1000,
            'commission_fixed_minor' => 0,
            'commission_months' => 12,
        ];
    }

    public function fixedCommission(int $minor): static
    {
        return $this->state(fn (): array => [
            'commission_type' => 'fixed',
            'commission_rate_bp' => 0,
            'commission_fixed_minor' => $minor,
        ]);
    }
}
