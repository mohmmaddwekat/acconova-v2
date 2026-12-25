<?php

namespace App\Services\Finance\QuickEntry;

use App\Models\FinancialDocument;
use App\Models\Party;
use App\Models\User;
use App\Services\Finance\CashMovementService;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Finance\QuickEntryService;
use App\Services\Finance\SettlementDiscountService;
use App\Services\Governance\ApprovalWorkflowService;
use App\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

/**
 * Payment, settlement and allocation parts of quick entry rows.
 */
class QuickEntryPayments
{
    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function standalonePayment(array $row, User $user): array
    {
        $sale = $row['type'] === 'receipt';
        $this->allow($user, $sale ? 'finance.cash.receive' : 'finance.cash.pay');

        $party = $this->party($row);
        $parts = $this->paymentParts($row);

        if ($parts === []) {
            throw ValidationException::withMessages([
                'payment' => ['أدخل مبلغ السند.'],
            ]);
        }

        $result = $this->settleParts($row, $party, $sale ? 'sale_invoice' : 'purchase_invoice', $parts, $sale, $user);
        $discount = $this->settlementDiscount($row, $party, $sale, $user);

        return [...$result, 'discount' => number_format($discount, 4, '.', '')];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function settlementDiscount(array $row, Party $party, bool $sale, User $user): float
    {
        return app(SettlementDiscountService::class)->apply(
            $party,
            $sale,
            $row['date'],
            (float) ($row['settlement_discount'] ?? 0),
            filled($row['reference'] ?? null) ? 'إدخال سريع — '.$row['reference'] : 'إدخال سريع',
            $user,
        );
    }

    /**
     * Create and post one cash movement and allocate it to the party's open
     * invoices, newest first from the movement date backwards.
     *
     * @param  array<string, mixed>  $row
     * @param  array{amount: float, method: string, endorsed_id: ?int, check_bank: ?string, check_number: ?string, check_due_date: ?string}  $payment
     * @return array<string, mixed>
     */
    public function settle(array $row, Party $party, string $kind, array $payment, bool $incoming, User $user): array
    {
        [$allocations, $advance] = $this->allocate($party->id, $kind, $row['date'], $payment['amount']);

        $movement = app(CashMovementService::class)->createDraft([
            'direction' => $incoming ? 'incoming' : 'outgoing',
            'party_id' => $party->id,
            'government_obligation_id' => null,
            'department_id' => null,
            'category' => $incoming ? 'customer_receipt' : 'supplier_payment',
            'amount' => number_format($payment['amount'], 4, '.', ''),
            'currency' => $this->currency(),
            'movement_date' => $row['date'],
            'method' => QuickEntryService::METHODS[$payment['method']],
            'account_label' => null,
            'branch_label' => null,
            'cost_center' => null,
            'reference' => $row['reference'] ?? null,
            'check_number' => $payment['check_number'],
            'check_bank' => $payment['check_bank'] ?? null,
            'check_due_date' => $payment['check_due_date'],
            'method_details' => $payment['endorsed_id'] !== null && ! $incoming
                ? ['endorsed_movement_id' => $payment['endorsed_id']]
                : null,
            'notes' => 'إدخال سريع من مستندات ورقية',
            'allocations' => $allocations,
        ], $user->id);

        app(ApprovalWorkflowService::class)->assertPaymentApproved($movement, $user->id);

        $posted = app(CashMovementService::class)->post($movement, $user->id);

        return [
            'movement_id' => $posted->id,
            'movement_number' => $posted->number,
            'amount' => number_format($payment['amount'], 4, '.', ''),
            'allocated' => number_format(collect($allocations)->sum(fn (array $allocation): float => (float) $allocation['amount']), 4, '.', ''),
            'advance' => number_format($advance, 4, '.', ''),
        ];
    }

    /**
     * @return array{0: list<array{financial_document_id: int, amount: string}>, 1: float}
     */
    public function allocate(int $partyId, string $kind, string $date, float $amount): array
    {
        $open = FinancialDocument::query()
            ->where('party_id', $partyId)
            ->where('kind', $kind)
            ->whereIn('status', ['issued', 'partially_paid'])
            ->where('balance_due', '>', 0)
            ->whereDate('issue_date', '<=', $date)
            ->orderByDesc('issue_date')
            ->orderByDesc('id')
            ->get();

        $remaining = round($amount, 4);
        $allocations = [];

        foreach ($open as $document) {
            if ($remaining <= QuickEntryService::EPSILON) {
                break;
            }

            $part = round(min($remaining, (float) $document->balance_due), 4);

            $allocations[] = [
                'financial_document_id' => $document->id,
                'amount' => number_format($part, 4, '.', ''),
            ];

            $remaining = round($remaining - $part, 4);
        }

        return [$allocations, max($remaining, 0)];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<array{amount: float, method: string, endorsed_id: ?int, check_bank: ?string, check_number: ?string, check_due_date: ?string}>
     */
    public function paymentParts(array $row, ?float $invoiceTotal = null): array
    {
        $extras = collect($row['payment']['extra'] ?? [])
            ->map(fn (array $extra): ?array => $this->payment(['payment' => $extra]))
            ->filter()
            ->values()
            ->all();

        $extrasTotal = round((float) collect($extras)->sum('amount'), 4);

        // "Full" pays what the invoice total leaves after the extra cheques or cash parts.
        $main = $this->payment($row, $invoiceTotal !== null ? round($invoiceTotal - $extrasTotal, 4) : null);

        return array_values(array_filter([$main, ...$extras]));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{amount: float, method: string, endorsed_id: ?int, check_bank: ?string, check_number: ?string, check_due_date: ?string}|null
     */
    public function payment(array $row, ?float $invoiceTotal = null): ?array
    {
        $payment = $row['payment'] ?? null;
        $amount = ($payment['full'] ?? false) && $invoiceTotal !== null
            ? round($invoiceTotal, 4)
            : round((float) ($payment['amount'] ?? 0), 4);

        if ($amount <= 0) {
            return null;
        }

        $method = $payment['method'] ?? 'cash';

        $endorsedId = $method === 'check' && filled($payment['endorsed_movement_id'] ?? null) ? (int) $payment['endorsed_movement_id'] : null;

        if ($method === 'check' && $endorsedId === null && (blank($payment['check_number'] ?? null) || blank($payment['check_due_date'] ?? null))) {
            throw ValidationException::withMessages([
                'payment' => ['أدخل رقم الشيك وتاريخ استحقاقه.'],
            ]);
        }

        return [
            'amount' => $amount,
            'method' => $method,
            'endorsed_id' => $endorsedId,
            'check_bank' => $method === 'check' ? (trim((string) ($payment['check_bank'] ?? '')) ?: null) : null,
            'check_number' => $method === 'check' ? (string) ($payment['check_number'] ?? '') : null,
            'check_due_date' => $method === 'check' ? (string) ($payment['check_due_date'] ?? '') : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function wantsPayment(array $row): bool
    {
        $payment = $row['payment'] ?? null;

        return (bool) ($payment['full'] ?? false)
            || (float) ($payment['amount'] ?? 0) > 0
            || collect($payment['extra'] ?? [])->contains(fn (array $extra): bool => (float) ($extra['amount'] ?? 0) > 0);
    }

    /**
     * Settle each payment part (cash, transfer or one cheque each) as its own posted movement.
     *
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $parts
     * @return array<string, mixed>
     */
    public function settleParts(array $row, Party $party, string $kind, array $parts, bool $incoming, User $user): array
    {
        $paid = 0.0;
        $allocated = 0.0;
        $advance = 0.0;
        $numbers = [];
        $firstId = null;

        foreach ($parts as $part) {
            $movement = $this->settle($row, $party, $kind, $part, $incoming, $user);

            $paid += (float) $movement['amount'];
            $allocated += (float) $movement['allocated'];
            $advance += (float) $movement['advance'];
            $numbers[] = $movement['movement_number'];
            $firstId ??= $movement['movement_id'];
        }

        return [
            'movement_id' => $firstId,
            'movement_number' => implode(' + ', $numbers),
            'payments' => count($parts),
            'paid' => number_format($paid, 4, '.', ''),
            'allocated' => number_format($allocated, 4, '.', ''),
            'advance' => number_format($advance, 4, '.', ''),
        ];
    }

    public function allow(User $user, string $permission): void
    {
        if (! FinanceAuthorization::allows($user, $permission)) {
            throw ValidationException::withMessages([
                'permission' => ['ليس لديك صلاحية لهذا النوع من المستندات.'],
            ]);
        }
    }

    public function currency(): string
    {
        return strtoupper((string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS'));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function party(array $row): Party
    {
        if (blank($row['party_id'] ?? null)) {
            throw ValidationException::withMessages([
                'party_id' => ['اختر الطرف.'],
            ]);
        }

        return Party::query()
            ->usableForNewBusiness()
            ->findOrFail((int) $row['party_id']);
    }
}
