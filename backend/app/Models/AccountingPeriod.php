<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One calendar month of the books. While it is closed nothing may be posted
 * into it or reversed out of it; reopening needs a reason that is kept.
 */
class AccountingPeriod extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $fillable = [
        'month',
        'closed',
    ];

    protected function casts(): array
    {
        return [
            'month' => 'date:Y-m-d',
            'closed' => 'boolean',
        ];
    }

    public function events(): HasMany
    {
        return $this->hasMany(AccountingPeriodEvent::class, 'period_id');
    }
}
