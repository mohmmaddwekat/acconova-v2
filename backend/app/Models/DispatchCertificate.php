<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A printable delivery slip: who the goods went to and what, with no prices.
 * It never touches stock or the books, and its number comes from its own sequence.
 */
class DispatchCertificate extends Model
{
    use BelongsToOrganization;
    use HasFactory;

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return [
            'issued_on' => 'date',
            'lines' => 'array',
        ];
    }
}
