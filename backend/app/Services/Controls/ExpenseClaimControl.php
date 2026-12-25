<?php

namespace App\Services\Controls;

use App\Http\Controllers\Staff\StaffController;
use App\Services\Finance\FinanceAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Employee expense claims: list, create, update and review access.
 */
class ExpenseClaimControl
{
    public function expenseClaims(
        Request $request,
        int $organizationId,
    ): array {
        $canReview =
            $this->canReviewExpenseClaims(
                $request,
            );

        $query = DB::table(
            'expense_claims as claim',
        )
            ->join(
                'users as submitter',
                'submitter.id',
                '=',
                'claim.submitted_by',
            )
            ->leftJoin(
                'users as reviewer',
                'reviewer.id',
                '=',
                'claim.reviewed_by',
            )
            ->leftJoin(
                'departments as department',
                'department.id',
                '=',
                'claim.department_id',
            )
            ->where(
                'claim.organization_id',
                $organizationId,
            )
            ->latest(
                'claim.id',
            );

        if (! $canReview) {
            $query->where(
                'claim.submitted_by',
                $request->user()->id,
            );
        }

        return $query
            ->get([
                'claim.*',
                'submitter.name as submitted_by_name',
                'reviewer.name as reviewed_by_name',
                'department.name as department',
            ])
            ->map(fn ($row): array => [
                ...((array) $row),
                'can_review' => $canReview,
                'receipt_url' => $row->receipt_path
                        ? '/api/control/expense-claims/'
                            .$row->id
                            .'/receipt'
                        : null,
            ])
            ->all();
    }

    public function storeExpenseClaim(
        Request $request,
        int $organizationId,
    ): object {
        $data = $request->validate([
            'title' => [
                'required',
                'string',
                'max:180',
            ],
            'amount' => [
                'required',
                'numeric',
                'gt:0',
            ],
            'currency' => [
                'required',
                'regex:/^[A-Z]{3}$/',
            ],
            'expense_date' => [
                'required',
                'date_format:Y-m-d',
            ],
            'merchant' => [
                'nullable',
                'string',
                'max:180',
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

        $departmentId = DB::table(
            'staff_members',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'user_id',
                $request->user()->id,
            )
            ->value(
                'department_id',
            );

        $id = DB::table(
            'expense_claims',
        )->insertGetId([
            'organization_id' => $organizationId,
            'submitted_by' => $request->user()->id,
            'department_id' => $departmentId,
            'title' => $data['title'],
            'amount' => $data['amount'],
            'currency' => strtoupper(
                $data['currency'],
            ),
            'expense_date' => $data['expense_date'],
            'merchant' => $data['merchant']
                ?? null,
            'reference' => $data['reference']
                ?? null,
            'notes' => $data['notes']
                ?? null,
            'status' => 'submitted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table(
            'expense_claims',
        )->where(
            'id',
            $id,
        )->first();
    }

    public function updateExpenseClaim(
        Request $request,
        int $organizationId,
        int $record,
    ): object {
        if (
            ! $this->canReviewExpenseClaims(
                $request,
            )
        ) {
            abort(403);
        }

        $data = $request->validate([
            'status' => [
                'required',
                Rule::in([
                    'approved',
                    'rejected',
                    'paid',
                ]),
            ],
            'rejection_reason' => [
                'nullable',
                'string',
                'max:1000',
                'required_if:status,rejected',
            ],
            'payout_reference' => [
                'nullable',
                'string',
                'max:180',
                'required_if:status,paid',
            ],
        ]);

        $current = app(ControlRecordGuards::class)->tenantRecord(
            'expense_claims',
            $record,
            $organizationId,
        );

        $allowed = [
            'submitted' => [
                'approved',
                'rejected',
            ],
            'approved' => [
                'paid',
                'rejected',
            ],
            'rejected' => [],
            'paid' => [],
        ];

        if (
            ! in_array(
                $data['status'],
                $allowed[$current->status]
                    ?? [],
                true,
            )
        ) {
            throw ValidationException::withMessages([
                'status' => [
                    'This expense claim status transition is not allowed.',
                ],
            ]);
        }

        DB::table('expense_claims')
            ->where('id', $record)
            ->update([
                'status' => $data['status'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => $data['status'] === 'rejected'
                        ? $data['rejection_reason']
                        : $current->rejection_reason,
                'payout_reference' => $data['status'] === 'paid'
                        ? $data['payout_reference']
                        : $current->payout_reference,
                'paid_at' => $data['status'] === 'paid'
                        ? now()
                        : $current->paid_at,
                'updated_at' => now(),
            ]);

        return app(ControlRecordGuards::class)->tenantRecord(
            'expense_claims',
            $record,
            $organizationId,
        );
    }

    public function authorizeExpenseClaimAccess(
        Request $request,
        object $claim,
    ): void {
        abort_unless(
            (int) $claim->submitted_by
                === (int) $request->user()->id
            || $this->canReviewExpenseClaims(
                $request,
            ),
            403,
        );
    }

    public function canReviewExpenseClaims(
        Request $request,
    ): bool {
        return FinanceAuthorization::allows(
            $request->user(),
            'finance.cash.pay',
        )
            || StaffController::allowed(
                'staff.manage',
            )
            || StaffController::allowed(
                'staff.team_manage',
            );
    }
}
