<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

/**
 * Applies the workspace's payment preferences to validated cash movement
 * input and authorizes the direction it moves money in.
 */
class CashMovementPayload
{
    /**
     * @param  array<string, mixed>  $data  validated request input
     * @param  string|null  $forcedDirection  the direction of the movement being edited
     * @param  string|null  $currentMethod  the method the edited movement already uses; it stays allowed
     *                                      even if workspace settings no longer list it (for example imported records)
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function build(User $user, array $data, ?string $forcedDirection = null, ?string $currentMethod = null): array
    {
        if ($forcedDirection) {
            $data['direction'] = $forcedDirection;
        }

        $preferences = app(TenantContext::class)->organization()->preferences ?? [];
        $allowedMethods = array_values($preferences['payment_methods'] ?? ['bank_transfer', 'card', 'cash', 'check']);

        if (! in_array($data['method'], $allowedMethods, true) && $data['method'] !== $currentMethod) {
            throw ValidationException::withMessages([
                'method' => [app()->getLocale() === 'ar'
                    ? 'طريقة الدفع هذه غير مفعّلة في إعدادات مساحة العمل.'
                    : 'This payment method is disabled in workspace settings.'],
            ]);
        }

        if (
            $data['method'] === 'check'
            && ($preferences['validate_check_date'] ?? true)
            && ! empty($data['check_due_date'])
            && ! empty($data['movement_date'])
            && $data['check_due_date'] < $data['movement_date']
        ) {
            throw ValidationException::withMessages([
                'check_due_date' => ['Check due date cannot be earlier than the movement date.'],
            ]);
        }

        $data['currency'] = strtoupper((string) ($preferences['currency'] ?? 'ILS'));
        $data['check_status'] = ($data['method'] ?? null) === 'check' ? 'pending' : null;

        if (in_array($data['category'], ['customer_receipt', 'supplier_payment'], true) && empty($data['party_id'])) {
            throw ValidationException::withMessages([
                'party_id' => ['A saved customer or supplier is required for invoice settlements and advance balances.'],
            ]);
        }

        FinanceAuthorization::authorize(
            $user,
            $data['direction'] === 'incoming' ? 'finance.cash.receive' : 'finance.cash.pay',
        );

        return $data;
    }
}
