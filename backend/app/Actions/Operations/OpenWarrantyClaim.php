<?php

namespace App\Actions\Operations;

use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpenWarrantyClaim
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Open a claim on a warranty. The claim date must fall inside the warranty period and the warranty must not be void.
     *
     * @param  array<string, mixed>  $data  validated reason and optional claimed_on
     * @return object the new claim row
     *
     * @throws ValidationException
     */
    public function execute(object $warranty, array $data): object
    {
        $claimedOn = $data['claimed_on'] ?? now()->toDateString();

        if ($warranty->status === 'void' || $claimedOn < $warranty->starts_on || $claimedOn > $warranty->ends_on) {
            throw ValidationException::withMessages([
                'claimed_on' => ['The warranty claim date must fall inside an active warranty period.'],
            ]);
        }

        $id = DB::table('warranty_claims')->insertGetId([
            'organization_id' => $this->tenant->id(),
            'warranty_record_id' => (int) $warranty->id,
            'claimed_on' => $claimedOn,
            'status' => 'open',
            'reason' => $data['reason'],
            'resolution' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('warranty_claims')->where('organization_id', $this->tenant->id())->where('id', $id)->first();
    }
}
