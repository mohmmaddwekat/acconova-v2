<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A printable, editable tax invoice kept for later reprinting. It is a document layout
 * of its own: it never touches stock, the books or the party balance.
 */
class TaxInvoicePrint extends Model
{
    use BelongsToOrganization;
    use HasFactory;

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return [
            'issued_on' => 'date',
            'lines' => 'array',
            'total' => 'decimal:4',
        ];
    }
}
