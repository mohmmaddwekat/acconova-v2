<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class FinanceSavingsEntry extends Model
{
    use BelongsToOrganization;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'occurred_on' => 'date',
            'voided_at' => 'datetime',
        ];
    }
}
