<?php

namespace App\Services\Operations;

use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Updates warranty and return claims.
 */
class ClaimUpdater
{
    public function updateClaim(
        Request $request,
        string $record,
        string $claim,
    ): JsonResponse {
        app(TradeDocumentConverter::class)->authorizeFeature(
            $request,
            'warranties',
            true,
        );

        $organizationId =
            app(TenantContext::class)->id();

        $warranty = DB::table('warranty_records')
            ->where('organization_id', $organizationId)
            ->where('id', (int) $record)
            ->first();

        abort_unless($warranty, 404);

        $claimRecord = DB::table('warranty_claims')
            ->where('organization_id', $organizationId)
            ->where('warranty_record_id', $warranty->id)
            ->where('id', (int) $claim)
            ->first();

        abort_unless($claimRecord, 404);

        $data = $request->validate([
            'status' => [
                'required',
                Rule::in([
                    'open',
                    'in_progress',
                    'resolved',
                    'rejected',
                ]),
            ],
            'resolution' => [
                'nullable',
                'string',
                'max:5000',
                'required_if:status,resolved',
            ],
        ]);

        $claimTransitions = [
            'open' => [
                'in_progress',
                'resolved',
                'rejected',
            ],
            'in_progress' => [
                'resolved',
                'rejected',
            ],
            'resolved' => [],
            'rejected' => [],
        ];

        if (
            $data['status'] !== $claimRecord->status
            && ! in_array(
                $data['status'],
                $claimTransitions[
                    $claimRecord->status
                ] ?? [],
                true,
            )
        ) {
            throw ValidationException::withMessages([
                'status' => [
                    'This warranty claim status transition is not allowed.',
                ],
            ]);
        }

        DB::table('warranty_claims')
            ->where('organization_id', $organizationId)
            ->where('id', $claimRecord->id)
            ->update([
                'status' => $data['status'],
                'resolution' => $data['resolution'] ?? null,
                'updated_at' => now(),
            ]);

        return response()->json([
            'data' => DB::table('warranty_claims')
                ->where('organization_id', $organizationId)
                ->where('id', $claimRecord->id)
                ->first(),
        ]);
    }
}
