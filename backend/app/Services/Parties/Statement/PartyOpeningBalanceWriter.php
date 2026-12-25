<?php

namespace App\Services\Parties\Statement;

use App\Models\FinanceAuditEvent;
use App\Models\Party;
use App\Models\PartyOpeningBalance;
use App\Services\Finance\FinanceAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Updates and deletes party opening balances.
 */
class PartyOpeningBalanceWriter
{
    public function updateOpeningBalances(
        Request $request,
        string $party,
    ): JsonResponse {
        $party = Party::withTrashed()
            ->findOrFail($party);

        abort_unless(
            $request->user()?->can(
                'update',
                $party,
            ),
            403,
        );

        $data = $request->validate([
            'customer' => [
                'sometimes',
                'array',
            ],
            'customer.amount' => [
                'required_with:customer',
                'numeric',
                'between:-999999999999,999999999999',
            ],
            'customer.as_of_date' => [
                'required_with:customer',
                'date_format:Y-m-d',
            ],
            'customer.notes' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'supplier' => [
                'sometimes',
                'array',
            ],
            'supplier.amount' => [
                'required_with:supplier',
                'numeric',
                'between:-999999999999,999999999999',
            ],
            'supplier.as_of_date' => [
                'required_with:supplier',
                'date_format:Y-m-d',
            ],
            'supplier.notes' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ]);

        foreach (
            [
                'customer',
                'supplier',
            ] as $side
        ) {
            if (
                ! array_key_exists(
                    $side,
                    $data,
                )
            ) {
                continue;
            }

            if (
                $side === 'customer'
                && ! FinanceAuthorization::allows(
                    $request->user(),
                    'finance.sales.manage',
                )
            ) {
                abort(403);
            }

            if (
                $side === 'supplier'
                && ! FinanceAuthorization::allows(
                    $request->user(),
                    'finance.purchases.manage',
                )
            ) {
                abort(403);
            }

            $existing =
                PartyOpeningBalance::query()
                    ->where(
                        'party_id',
                        $party->id,
                    )
                    ->where(
                        'side',
                        $side,
                    )
                    ->first();

            $before =
                $existing
                    ? [
                        'amount' => $existing->amount,
                        'as_of_date' => $existing
                            ->as_of_date
                            ?->format(
                                'Y-m-d',
                            ),
                        'notes' => $existing->notes,
                    ]
                    : null;

            $opening =
                PartyOpeningBalance::query()
                    ->updateOrCreate(
                        [
                            'party_id' => $party->id,
                            'side' => $side,
                        ],
                        [
                            'amount' => number_format(
                                (float) $data[
                                    $side
                                ]['amount'],
                                4,
                                '.',
                                '',
                            ),
                            'as_of_date' => $data[
                                    $side
                                ]['as_of_date'],
                            'notes' => $data[
                                    $side
                                ]['notes']
                                ?? null,
                            'updated_by' => $request
                                ->user()
                                ->id,
                        ],
                    );

            FinanceAuditEvent::create([
                'auditable_type' => 'PartyOpeningBalance',
                'auditable_id' => $opening->id,
                'action' => $existing
                        ? 'opening_balance_updated'
                        : 'opening_balance_created',
                'reason' => $opening->notes,
                'before_payload' => $before,
                'after_payload' => [
                    'party_id' => $party->id,
                    'side' => $side,
                    'amount' => $opening->amount,
                    'as_of_date' => $opening
                        ->as_of_date
                        ?->format(
                            'Y-m-d',
                        ),
                    'notes' => $opening->notes,
                ],
                'created_by' => $request
                    ->user()
                    ->id,
                'created_at' => now(),
            ]);
        }

        return response()->json([
            'message' => 'Opening balances updated.',
        ]);
    }

    public function deleteOpeningBalance(
        Request $request,
        string $party,
        string $side,
    ): Response {
        $party = Party::withTrashed()
            ->findOrFail($party);

        abort_unless(
            $request->user()?->can(
                'update',
                $party,
            ),
            403,
        );

        abort_unless(
            in_array(
                $side,
                [
                    'customer',
                    'supplier',
                ],
                true,
            ),
            404,
        );

        if (
            $side === 'customer'
            && ! FinanceAuthorization::allows(
                $request->user(),
                'finance.sales.manage',
            )
        ) {
            abort(403);
        }

        if (
            $side === 'supplier'
            && ! FinanceAuthorization::allows(
                $request->user(),
                'finance.purchases.manage',
            )
        ) {
            abort(403);
        }

        $opening =
            PartyOpeningBalance::query()
                ->where(
                    'party_id',
                    $party->id,
                )
                ->where(
                    'side',
                    $side,
                )
                ->firstOrFail();

        $before = [
            'party_id' => $party->id,
            'side' => $side,
            'amount' => $opening->amount,
            'as_of_date' => $opening
                ->as_of_date
                ?->format(
                    'Y-m-d',
                ),
            'notes' => $opening->notes,
        ];

        FinanceAuditEvent::create([
            'auditable_type' => 'PartyOpeningBalance',
            'auditable_id' => $opening->id,
            'action' => 'opening_balance_removed',
            'reason' => 'Opening balance removed from Party account.',
            'before_payload' => $before,
            'after_payload' => null,
            'created_by' => $request
                ->user()
                ->id,
            'created_at' => now(),
        ]);

        $opening->delete();

        return response()
            ->noContent();
    }
}
