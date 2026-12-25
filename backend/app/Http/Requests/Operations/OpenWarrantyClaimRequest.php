<?php

namespace App\Http\Requests\Operations;

use App\Services\Operations\TradeDocumentConverter;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

/**
 * Opening a claim on a warranty. The warranty is found before the input is checked, so a missing one is a 404.
 */
class OpenWarrantyClaimRequest extends FormRequest
{
    private ?object $warranty = null;

    public function authorize(): bool
    {
        app(TradeDocumentConverter::class)->authorizeFeature($this, 'warranties', true);

        $this->warranty = DB::table('warranty_records')
            ->where('organization_id', app(TenantContext::class)->id())
            ->where('id', (int) $this->route('record'))
            ->first();

        abort_unless($this->warranty, 404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:180'],
            'claimed_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function warranty(): object
    {
        return $this->warranty;
    }
}
