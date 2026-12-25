<?php

namespace App\Services\Parties;

use App\Models\FinancialDocument;
use App\Models\Party;
use App\Models\User;
use App\Services\Finance\FinanceAuthorization;
use Illuminate\Validation\ValidationException;

/**
 * Which account (customer or supplier) an adjustment belongs to, and who may change it.
 * The customer side needs sales management, the supplier side purchases management.
 */
class PartyAdjustmentGuard
{
    /**
     * @param  array<string, mixed>  $validated
     * @return string customer or supplier
     *
     * @throws ValidationException when the party is both and no side was chosen
     */
    public function resolveSide(Party $party, array $validated): string
    {
        $roles = $party->roles->pluck('role')
            ->map(fn ($role): string => is_object($role) && property_exists($role, 'value') ? $role->value : (string) $role)->all();
        $side = PartyAdjustmentService::resolveSide($roles, $validated['side'] ?? null);

        if (! empty($validated['financial_document_id'])) {
            $kind = FinancialDocument::query()->whereKey($validated['financial_document_id'])->value('kind');
            $side = $kind === 'purchase_invoice' ? 'supplier' : 'customer';
        }

        if ($side === null) {
            throw ValidationException::withMessages([
                'side' => [app()->getLocale() === 'ar'
                    ? 'هذا الطرف زبون ومورد. اختر الحساب: حساب الزبون أو حساب المورد.'
                    : 'This party is both a customer and a supplier. Choose the customer or supplier account.'],
            ]);
        }

        return $side;
    }

    public function authorizeSide(User $user, string $side): void
    {
        abort_unless(FinanceAuthorization::allows($user, $side === 'supplier' ? 'finance.purchases.manage' : 'finance.sales.manage'), 403);
    }

    /**
     * Offset entries settle both accounts, so voiding one needs both.
     */
    public function authorizeOffsetVoid(User $user): void
    {
        abort_unless(
            FinanceAuthorization::allows($user, 'finance.sales.manage') && FinanceAuthorization::allows($user, 'finance.purchases.manage'),
            403,
        );
    }
}
