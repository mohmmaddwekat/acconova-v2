<?php

namespace App\Models;

use Database\Factories\PlatformStaffFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A member of the AccoNova company team (marketing, support, finance…),
 * not to be confused with the HR records customers keep inside a workspace.
 */
class PlatformStaff extends Model
{
    /** @use HasFactory<PlatformStaffFactory> */
    use HasFactory;

    public const DEPARTMENTS = ['marketing', 'support', 'finance', 'other'];

    public const COMMISSION_TYPES = ['percent', 'fixed'];

    protected $table = 'platform_staff';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'base_salary_minor' => 'integer',
            'commission_rate_bp' => 'integer',
            'commission_fixed_minor' => 'integer',
            'commission_months' => 'integer',
            'starts_on' => 'date',
        ];
    }

    /**
     * Generate a short, unique, human-friendly referral code.
     */
    public static function newReferralCode(): string
    {
        do {
            $code = Str::upper(Str::random(8));
        } while (static::query()->where('referral_code', $code)->exists());

        return $code;
    }

    /** @return HasMany<PlatformStaffAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(PlatformStaffAssignment::class);
    }

    /** @return HasMany<PlatformStaffCommission, $this> */
    public function commissions(): HasMany
    {
        return $this->hasMany(PlatformStaffCommission::class);
    }

    /** @return HasMany<PlatformStaffAdjustment, $this> */
    public function adjustments(): HasMany
    {
        return $this->hasMany(PlatformStaffAdjustment::class);
    }

    /** @return HasMany<PlatformStaffPayroll, $this> */
    public function payrolls(): HasMany
    {
        return $this->hasMany(PlatformStaffPayroll::class);
    }
}
