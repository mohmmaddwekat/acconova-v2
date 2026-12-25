<?php

namespace App\Services\Controls;

use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Expiring documents and expiry alerts.
 */
class ExpiringDocumentControl
{
    public function expiringDocuments(
        int $organizationId,
    ): array {
        DB::table('expiring_documents')
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'status',
                'active',
            )
            ->whereDate(
                'expires_on',
                '<',
                now()->toDateString(),
            )
            ->update([
                'status' => 'expired',
                'updated_at' => now(),
            ]);

        return DB::table(
            'expiring_documents',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->orderBy(
                'expires_on',
            )
            ->get()
            ->map(function ($row): array {
                $days =
                    CarbonImmutable::today()
                        ->diffInDays(
                            CarbonImmutable::parse(
                                $row->expires_on,
                            ),
                            false,
                        );

                return [
                    ...((array) $row),
                    'days_until_expiry' => $days,
                    'alert_level' => match (true) {
                        $days < 0 => 'expired',
                        $days <= 7 => '7_days',
                        $days <= 15 => '15_days',
                        $days <= 30 => '30_days',
                        $days <= (int) $row->reminder_days => 'reminder',
                        default => 'none',
                    },
                ];
            })
            ->all();
    }

    public function storeExpiringDocument(
        Request $request,
        int $organizationId,
    ): object {
        $data = $request->validate([
            'subject_type' => [
                'required',
                Rule::in([
                    'party',
                    'staff',
                    'organization',
                    'other',
                ]),
            ],
            'subject_id' => [
                'nullable',
                'integer',
            ],
            'subject_label' => [
                'nullable',
                'string',
                'max:180',
            ],
            'document_type' => [
                'required',
                'string',
                'max:120',
            ],
            'document_number' => [
                'nullable',
                'string',
                'max:180',
            ],
            'issued_on' => [
                'nullable',
                'date_format:Y-m-d',
            ],
            'expires_on' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:issued_on',
            ],
            'reminder_days' => [
                'nullable',
                'integer',
                'between:1,365',
            ],
            'notes' => [
                'nullable',
                'string',
                'max:3000',
            ],
        ]);

        if (
            ! empty($data['subject_id'])
            && in_array(
                $data['subject_type'],
                [
                    'party',
                    'staff',
                ],
                true,
            )
        ) {
            app(ControlRecordGuards::class)->assertTenantRecord(
                $data['subject_type'] === 'party'
                    ? 'parties'
                    : 'staff_members',
                (int) $data['subject_id'],
                $organizationId,
            );
        }

        $subjectLabel =
            $data['subject_label']
            ?? null;

        if (
            ! empty($data['subject_id'])
            && $data['subject_type']
                === 'party'
        ) {
            $party = DB::table('parties')
                ->where(
                    'organization_id',
                    $organizationId,
                )
                ->where(
                    'id',
                    (int) $data['subject_id'],
                )
                ->first([
                    'name',
                    'company_name',
                ]);

            $subjectLabel =
                $party?->company_name
                ?: $party?->name;
        }

        if (
            ! empty($data['subject_id'])
            && $data['subject_type']
                === 'staff'
        ) {
            $subjectLabel =
                DB::table('staff_members')
                    ->where(
                        'organization_id',
                        $organizationId,
                    )
                    ->where(
                        'id',
                        (int) $data['subject_id'],
                    )
                    ->value('name');
        }

        if (
            $data['subject_type']
                === 'organization'
        ) {
            $subjectLabel =
                app(TenantContext::class)
                    ->organization()
                    ->name;
        }

        $id = DB::table(
            'expiring_documents',
        )->insertGetId([
            'organization_id' => $organizationId,
            ...$data,
            'subject_label' => $subjectLabel,
            'reminder_days' => $data['reminder_days']
                ?? 30,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table(
            'expiring_documents',
        )->where(
            'id',
            $id,
        )->first();
    }

    public function updateExpiringDocument(
        Request $request,
        int $organizationId,
        int $record,
    ): object {
        $data = $request->validate([
            'status' => [
                'required',
                Rule::in([
                    'active',
                    'renewed',
                ]),
            ],
        ]);

        $current = app(ControlRecordGuards::class)->tenantRecord(
            'expiring_documents',
            $record,
            $organizationId,
        );

        if (
            $current->status === 'expired'
            && $data['status'] === 'active'
        ) {
            throw ValidationException::withMessages([
                'status' => [
                    'Expired documents should be renewed with a new expiry record.',
                ],
            ]);
        }

        DB::table('expiring_documents')
            ->where('id', $record)
            ->update([
                'status' => $data['status'],
                'updated_at' => now(),
            ]);

        return app(ControlRecordGuards::class)->tenantRecord(
            'expiring_documents',
            $record,
            $organizationId,
        );
    }

    public function expiryAlerts(
        int $organizationId,
    ): array {
        return DB::table(
            'inventory_batches as batch',
        )
            ->leftJoin(
                'products as product',
                'product.id',
                '=',
                'batch.product_id',
            )
            ->leftJoin(
                'warehouses as warehouse',
                'warehouse.id',
                '=',
                'batch.warehouse_id',
            )
            ->where(
                'batch.organization_id',
                $organizationId,
            )
            ->whereNotNull(
                'batch.expiry_date',
            )
            ->where(
                'batch.quantity',
                '>',
                0,
            )
            ->whereNotIn(
                'batch.status',
                [
                    'depleted',
                    'recalled',
                ],
            )
            ->orderBy(
                'batch.expiry_date',
            )
            ->get([
                'batch.id',
                'batch.product_id',
                'batch.warehouse_id',
                'batch.lot_code',
                'batch.quantity',
                'batch.expiry_date',
                'batch.status',
                'product.name as product',
                'warehouse.name as warehouse',
            ])
            ->map(function ($row): array {
                $days = CarbonImmutable::today()
                    ->diffInDays(
                        CarbonImmutable::parse(
                            $row->expiry_date,
                        ),
                        false,
                    );

                $alert = match (true) {
                    $days < 0 => 'expired',
                    $days <= 7 => 'critical',
                    $days <= 15 => 'warning',
                    $days <= 30 => 'upcoming',
                    default => 'later',
                };

                return [
                    ...((array) $row),
                    'days_until_expiry' => $days,
                    'alert_level' => $alert,
                ];
            })
            ->values()
            ->all();
    }
}
