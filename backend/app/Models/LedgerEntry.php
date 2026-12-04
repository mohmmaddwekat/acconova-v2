<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One balanced journal entry created from a business document. The source and
 * event pair is unique, so the same document can never be posted twice.
 */
class LedgerEntry extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'source_type',
        'source_id',
        'event',
        'entry_date',
        'currency',
        'reference',
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(LedgerLine::class, 'entry_id');
    }
}
