<?php

namespace App\Services\Controls;

use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Expense receipts and petty cash transactions.
 */
class ControlReceipts
{
    public function uploadExpenseReceipt(
        Request $request,
        string $record,
    ): JsonResponse {
        $organizationId = app(
            TenantContext::class,
        )->id();

        $claim = app(ControlRecordGuards::class)->tenantRecord(
            'expense_claims',
            (int) $record,
            $organizationId,
        );

        app(ExpenseClaimControl::class)->authorizeExpenseClaimAccess(
            $request,
            $claim,
        );

        if (
            in_array(
                $claim->status,
                ['rejected', 'paid'],
                true,
            )
        ) {
            throw ValidationException::withMessages([
                'receipt' => [
                    'Receipts cannot be replaced after a claim is rejected or paid.',
                ],
            ]);
        }

        $data = $request->validate([
            'receipt' => [
                'required',
                'file',
                'mimes:pdf,png,jpg,jpeg,webp',
                'max:10240',
            ],
        ]);

        $file = $data['receipt'];
        $oldPath =
            $claim->receipt_path
            ?? null;

        $path = $file->store(
            'expense-claims/'
            .$organizationId
            .'/'
            .$claim->id,
            'local',
        );

        if (
            $oldPath
            && $oldPath !== $path
        ) {
            Storage::disk('local')
                ->delete($oldPath);
        }

        DB::table('expense_claims')
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where('id', $claim->id)
            ->update([
                'receipt_path' => $path,
                'receipt_original_name' => $file->getClientOriginalName(),
                'receipt_mime_type' => $file->getMimeType(),
                'receipt_size_bytes' => $file->getSize(),
                'updated_at' => now(),
            ]);

        return response()->json([
            'data' => [
                'receipt_original_name' => $file->getClientOriginalName(),
                'receipt_url' => '/api/control/expense-claims/'
                    .$claim->id
                    .'/receipt',
            ],
        ]);
    }

    public function expenseReceipt(
        Request $request,
        string $record,
    ) {
        $organizationId = app(
            TenantContext::class,
        )->id();

        $claim = app(ControlRecordGuards::class)->tenantRecord(
            'expense_claims',
            (int) $record,
            $organizationId,
        );

        app(ExpenseClaimControl::class)->authorizeExpenseClaimAccess(
            $request,
            $claim,
        );

        abort_unless(
            $claim->receipt_path
            && Storage::disk('local')
                ->exists(
                    $claim->receipt_path,
                ),
            404,
        );

        return Storage::disk('local')
            ->response(
                $claim->receipt_path,
                $claim->receipt_original_name
                    ?: 'expense-receipt',
                [
                    'Content-Type' => $claim->receipt_mime_type
                        ?: 'application/octet-stream',
                    'Content-Disposition' => 'inline; filename="'
                        .str_replace(
                            '"',
                            '',
                            $claim->receipt_original_name
                            ?: 'expense-receipt',
                        )
                        .'"',
                ],
            );
    }

    public function pettyCashTransaction(
        Request $request,
        string $fund,
    ): JsonResponse {
        app(ControlLookups::class)->authorizeFeature(
            $request,
            'petty-cash',
            true,
        );

        $organizationId = app(
            TenantContext::class,
        )->id();

        $data = $request->validate([
            'direction' => [
                'required',
                Rule::in([
                    'in',
                    'out',
                ]),
            ],
            'amount' => [
                'required',
                'numeric',
                'gt:0',
            ],
            'transaction_date' => [
                'nullable',
                'date_format:Y-m-d',
            ],
            'category' => [
                'nullable',
                'string',
                'max:120',
            ],
            'reference' => [
                'nullable',
                'string',
                'max:180',
            ],
            'notes' => [
                'nullable',
                'string',
                'max:3000',
            ],
        ]);

        $record = DB::transaction(
            function () use (
                $request,
                $organizationId,
                $fund,
                $data,
            ): object {
                $cashFund = DB::table(
                    'petty_cash_funds',
                )
                    ->where(
                        'organization_id',
                        $organizationId,
                    )
                    ->where(
                        'id',
                        (int) $fund,
                    )
                    ->lockForUpdate()
                    ->first();

                abort_unless(
                    $cashFund,
                    404,
                );

                if (! $cashFund->active) {
                    throw ValidationException::withMessages([
                        'fund' => [
                            'This petty cash fund is inactive.',
                        ],
                    ]);
                }

                $currentBalance =
                    app(PettyCashControl::class)->pettyCashBalance(
                        $organizationId,
                        $cashFund,
                    );

                $amount =
                    (float) $data['amount'];

                $projected =
                    $data['direction'] === 'in'
                        ? $currentBalance + $amount
                        : $currentBalance - $amount;

                if ($projected < -0.00005) {
                    throw ValidationException::withMessages([
                        'amount' => [
                            'Petty cash cannot be spent below zero balance.',
                        ],
                    ]);
                }

                if (
                    $projected
                    > (float) $cashFund->limit_amount
                        + 0.00005
                ) {
                    throw ValidationException::withMessages([
                        'amount' => [
                            'This transaction would exceed the petty cash fund limit.',
                        ],
                    ]);
                }

                $id = DB::table(
                    'petty_cash_transactions',
                )->insertGetId([
                    'organization_id' => $organizationId,
                    'petty_cash_fund_id' => $cashFund->id,
                    'direction' => $data['direction'],
                    'amount' => number_format(
                        $amount,
                        4,
                        '.',
                        '',
                    ),
                    'transaction_date' => $data['transaction_date']
                        ?? now()->toDateString(),
                    'category' => $data['category']
                        ?? null,
                    'reference' => $data['reference']
                        ?? null,
                    'notes' => $data['notes']
                        ?? null,
                    'created_by' => $request->user()->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return DB::table(
                    'petty_cash_transactions',
                )->where(
                    'id',
                    $id,
                )->first();
            },
            3,
        );

        return response()->json([
            'data' => $record,
        ], 201);
    }
}
