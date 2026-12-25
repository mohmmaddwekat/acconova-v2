<?php

namespace App\Services\Controls;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Contracts: list, create and update.
 */
class ContractControl
{
    public function contracts(
        int $organizationId,
    ): array {
        DB::table('party_contracts')
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'status',
                'active',
            )
            ->whereDate(
                'ends_on',
                '<',
                now()->toDateString(),
            )
            ->update([
                'status' => 'expired',
                'updated_at' => now(),
            ]);

        return DB::table(
            'party_contracts as contract',
        )
            ->leftJoin(
                'parties as party',
                'party.id',
                '=',
                'contract.party_id',
            )
            ->where(
                'contract.organization_id',
                $organizationId,
            )
            ->orderBy(
                'contract.ends_on',
            )
            ->get([
                'contract.*',
                'party.name as party_name',
                'party.company_name',
            ])
            ->map(function ($row): array {
                $days =
                    CarbonImmutable::today()
                        ->diffInDays(
                            CarbonImmutable::parse(
                                $row->ends_on,
                            ),
                            false,
                        );

                $alert = match (true) {
                    $days < 0 => 'expired',
                    $days <= 7 => '7_days',
                    $days <= 15 => '15_days',
                    $days <= 30 => '30_days',
                    $days <= (int) $row->reminder_days => 'reminder',
                    default => 'none',
                };

                return [
                    ...((array) $row),
                    'party' => $row->company_name
                        ?: $row->party_name,
                    'days_until_expiry' => $days,
                    'alert_level' => $alert,
                ];
            })
            ->all();
    }

    public function storeContract(
        Request $request,
        int $organizationId,
    ): object {
        $data = $request->validate([
            'party_id' => [
                'nullable',
                'integer',
            ],
            'title' => [
                'required',
                'string',
                'max:180',
            ],
            'contract_type' => [
                'required',
                Rule::in([
                    'customer',
                    'supplier',
                    'other',
                ]),
            ],
            'starts_on' => [
                'required',
                'date_format:Y-m-d',
            ],
            'ends_on' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:starts_on',
            ],
            'value' => [
                'nullable',
                'numeric',
                'min:0',
            ],
            'currency' => [
                'required',
                'regex:/^[A-Z]{3}$/',
            ],
            'renewal_type' => [
                'required',
                Rule::in([
                    'none',
                    'manual',
                    'auto',
                ]),
            ],
            'reminder_days' => [
                'nullable',
                'integer',
                'between:1,365',
            ],
            'notes' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ]);

        if (! empty($data['party_id'])) {
            app(ControlRecordGuards::class)->assertTenantRecord(
                'parties',
                (int) $data['party_id'],
                $organizationId,
            );

            if (
                in_array(
                    $data['contract_type'],
                    ['customer', 'supplier'],
                    true,
                )
            ) {
                $hasRole = DB::table(
                    'party_roles',
                )
                    ->where(
                        'party_id',
                        (int) $data['party_id'],
                    )
                    ->where(
                        'role',
                        $data['contract_type'],
                    )
                    ->exists();

                if (! $hasRole) {
                    throw ValidationException::withMessages([
                        'party_id' => [
                            $data['contract_type'] === 'customer'
                                ? 'Choose a party with the customer role.'
                                : 'Choose a party with the supplier role.',
                        ],
                    ]);
                }
            }
        }

        $id = DB::table(
            'party_contracts',
        )->insertGetId([
            'organization_id' => $organizationId,
            ...$data,
            'value' => $data['value']
                ?? 0,
            'currency' => strtoupper(
                $data['currency'],
            ),
            'reminder_days' => $data['reminder_days']
                ?? 30,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table(
            'party_contracts',
        )->where(
            'id',
            $id,
        )->first();
    }

    public function updateContract(
        Request $request,
        int $organizationId,
        int $record,
    ): object {
        $data = $request->validate([
            'status' => [
                'required',
                Rule::in([
                    'active',
                    'terminated',
                ]),
            ],
        ]);

        $current = app(ControlRecordGuards::class)->tenantRecord(
            'party_contracts',
            $record,
            $organizationId,
        );

        if (
            $current->status === 'expired'
            && $data['status'] === 'active'
        ) {
            throw ValidationException::withMessages([
                'status' => [
                    'Expired contracts must be renewed as a new contract period.',
                ],
            ]);
        }

        DB::table('party_contracts')
            ->where('id', $record)
            ->update([
                'status' => $data['status'],
                'updated_at' => now(),
            ]);

        return app(ControlRecordGuards::class)->tenantRecord(
            'party_contracts',
            $record,
            $organizationId,
        );
    }
}
