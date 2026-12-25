<?php

namespace App\Services\Finance;

use App\Actions\Finance\SaveFinancePartnerEntry;
use App\Actions\Finance\SaveSavingsEntry;
use App\Exceptions\SafeValidationException;
use App\Http\Requests\Finance\Funds\SavePartnerEntryRequest;
use App\Http\Requests\Finance\Funds\SaveSavingsEntryRequest;
use App\Models\CashMovement;
use App\Models\GovernmentObligation;
use App\Models\Party;
use App\Models\Product;
use App\Models\TaxRule;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Finance\QuickEntry\QuickEntryOperationalRows;
use App\Services\Finance\QuickEntry\QuickEntryPayments;
use App\Services\Governance\ApprovalWorkflowService;
use App\Services\Production\QuickProductionEntryService;
use App\Services\Staff\StaffBulkAttendanceService;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Bulk entry of historical paper documents: sales and purchase invoices (with
 * products), walk-in sales, and receipts or payments. Every row is saved in its
 * own transaction, so one bad row never blocks the others, and rows are
 * processed oldest first so a later payment can settle an earlier invoice.
 *
 * Money moved by a row is allocated to the party's open invoices, starting
 * with invoices dated on or before the row and going back in time. Whatever is
 * left stays as an unallocated advance.
 */
class QuickEntryService
{
    public const EPSILON = 0.00005;

    public const METHODS = [
        'cash' => 'cash',
        'transfer' => 'bank_transfer',
        'check' => 'check',
    ];

    public function __construct(
        private readonly FinanceDocumentService $documents,
        private readonly CashMovementService $cash,
        private readonly MiscSaleService $miscSales,
        private readonly ApprovalWorkflowService $approvals,
        private readonly TenantContext $tenant,
        private readonly SameDayInvoiceMergeService $merger,
        private readonly QuickProductionEntryService $production,
        private readonly StaffBulkAttendanceService $attendance,
        private readonly SettlementDiscountService $discounts,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function process(array $rows, User $user): array
    {
        /*
         * Oldest day first. Inside one day the order follows how stock really
         * moves: purchases add raw material, production uses it and makes
         * finished goods, sales use those; payments come after their invoices.
         */
        $priority = ['purchase' => 1, 'prod' => 2, 'sale' => 3, 'misc' => 4, 'payment' => 5, 'receipt' => 6, 'petty' => 7, 'staff' => 8, 'attendance' => 9];

        $ordered = collect($rows)
            ->map(fn (array $row, int $index): array => [...$row, '_index' => $index])
            ->sortBy(fn (array $row): array => [$row['date'], $priority[$row['type']] ?? 9, $row['_index']])
            ->values();

        $results = [];
        $waitingForStock = [];

        foreach ($ordered as $row) {
            $index = $row['_index'];

            try {
                $results[$index] = [
                    'index' => $index,
                    'ok' => true,
                    ...DB::transaction(fn (): array => $this->processRow($row, $user)),
                ];
            } catch (ValidationException $exception) {
                if ($row['type'] === 'prod' && isset($exception->errors()['stock'])) {
                    $waitingForStock[] = $row;

                    continue;
                }

                $results[$index] = [
                    'index' => $index,
                    'ok' => false,
                    'code' => $exception instanceof SafeValidationException ? 'safe' : 'validation',
                    'errors' => $exception->errors(),
                    'message' => collect($exception->errors())->flatten()->first(),
                ];
            } catch (ModelNotFoundException) {
                $results[$index] = $this->unavailableRow($index);
            } catch (HttpExceptionInterface $exception) {
                if (! in_array($exception->getStatusCode(), [403, 404, 409, 422], true)) {
                    throw $exception;
                }
                $results[$index] = $this->unavailableRow($index);
            }
        }

        // A production row that lacked material gets one more try after every
        // other row (for example a purchase dated later in the same batch).
        foreach ($waitingForStock as $row) {
            $index = $row['_index'];

            try {
                $results[$index] = [
                    'index' => $index,
                    'ok' => true,
                    ...DB::transaction(fn (): array => $this->processRow($row, $user)),
                ];
            } catch (ValidationException $exception) {
                $results[$index] = [
                    'index' => $index,
                    'ok' => false,
                    'code' => 'validation',
                    'errors' => $exception->errors(),
                    'message' => collect($exception->errors())->flatten()->first(),
                ];
            } catch (ModelNotFoundException) {
                $results[$index] = $this->unavailableRow($index);
            } catch (HttpExceptionInterface $exception) {
                if (! in_array($exception->getStatusCode(), [403, 404, 409, 422], true)) {
                    throw $exception;
                }
                $results[$index] = $this->unavailableRow($index);
            }
        }

        ksort($results);

        return array_values($results);
    }

    private function unavailableRow(int $index): array
    {
        $message = 'تعذرت هذه الحركة: السجل غير متاح أو لا تسمح الصلاحيات أو الحالة الحالية بإتمامها. / This row could not be saved: the record is unavailable or its permissions or state do not allow the operation.';

        return ['index' => $index, 'ok' => false, 'code' => 'validation', 'errors' => ['row' => [$message]], 'message' => $message];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function processRow(array $row, User $user): array
    {
        return match ($row['type']) {
            'misc' => $this->miscSale($row, $user),
            'sale', 'purchase' => $this->invoice($row, $user),
            'petty' => app(QuickEntryOperationalRows::class)->pettyExpense($row, $user),
            'prod' => app(QuickEntryOperationalRows::class)->productionRun($row, $user),
            'staff' => app(QuickEntryOperationalRows::class)->staffEntry($row, $user),
            'attendance' => app(QuickEntryOperationalRows::class)->attendanceEntry($row, $user),
            'partner', 'savings', 'tax' => $this->financialEntry($row, $user),
            'cheque_return' => $this->chequeReturn($row, $user),
            default => app(QuickEntryPayments::class)->standalonePayment($row, $user),
        };
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function miscSale(array $row, User $user): array
    {
        $this->allow($user, 'finance.sales.manage');
        $this->allow($user, 'finance.cash.receive');

        $lines = $this->lines($row, 'sale');

        $invoice = $this->miscSales->create([
            'issue_date' => $row['date'],
            'notes' => filled($row['reference'] ?? null) ? 'رقم ورقي: '.$row['reference'] : null,
            'document_discount_type' => $row['discount_type'] ?? 'percent',
            'document_discount_value' => $row['discount_value'] ?? '0',
            'lines' => $lines,
        ], $user->id);

        return [
            'document_id' => $invoice->id,
            'document_number' => $invoice->number,
            'total' => $invoice->total,
            'paid' => $invoice->total,
            'allocated' => '0.0000',
            'advance' => '0.0000',
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function invoice(array $row, User $user): array
    {
        $sale = $row['type'] === 'sale';
        $this->allow($user, $sale ? 'finance.sales.manage' : 'finance.purchases.manage');

        $party = $this->party($row);
        $kind = $sale ? 'sale_invoice' : 'purchase_invoice';
        if (app(QuickEntryPayments::class)->wantsPayment($row)) {
            $this->allow($user, $sale ? 'finance.cash.receive' : 'finance.cash.pay');
        }

        $existing = $this->merger->find($kind, $party->id, $row['date']);
        $newLines = $this->lines($row, $sale ? 'sale' : 'purchase');
        $addedTotal = null;

        if ($existing) {
            $invoice = $this->merger->merge($existing, $newLines, $row['discount_type'] ?? 'percent', (float) ($row['discount_value'] ?? 0), $row['reference'] ?? null, $user->id);
            $addedTotal = round((float) $invoice->total - (float) $existing->total, 4);
        } else {
            $draft = $this->documents->createDraft([
                'kind' => $kind,
                'party_id' => $party->id,
                'external_number' => $row['reference'] ?? null,
                'issue_date' => $row['date'],
                'due_date' => null,
                'currency' => $this->currency(),
                'exchange_rate' => '1',
                'shipping_total' => '0',
                'document_discount_type' => $row['discount_type'] ?? 'percent',
                'document_discount_value' => $row['discount_value'] ?? '0',
                'lines' => $newLines,
            ], $user->id);

            $this->approvals->assertDocumentApproved($draft, $user->id);

            $invoice = $this->documents->issue($draft, $user->id, true);
        }

        $result = [
            'document_id' => $invoice->id,
            'document_number' => $invoice->number,
            'merged' => $existing !== null,
            'total' => $invoice->total,
            'paid' => '0.0000',
            'allocated' => '0.0000',
            'advance' => '0.0000',
        ];

        $parts = app(QuickEntryPayments::class)->paymentParts($row, $addedTotal ?? (float) $invoice->total);

        if ($parts === []) {
            return $result;
        }

        return [...$result, ...app(QuickEntryPayments::class)->settleParts($row, $party, $kind, $parts, $sale, $user)];
    }

    /**
     * One petty expense: a posted cash payment with no payee.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    /**
     * Item names already used on petty expenses with how often each was used, most used first.
     *
     * @return list<array{name: string, count: int, category: string}>
     */
    public function pettyItemNames(): array
    {
        return app(QuickEntryOperationalRows::class)->pettyItemNames();
    }

    /**
     * Two spellings that differ only in spaces, hamza forms, ة/ه, ى/ي, diacritics or case are the same item,
     * so the spelling already in use is kept instead of starting a second one.
     */
    public function canonicalPettyItem(mixed $item): ?string
    {
        return app(QuickEntryOperationalRows::class)->canonicalPettyItem($item);
    }

    public static function itemKey(string $value): string
    {
        $value = mb_strtolower($value);
        $value = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $value) ?? $value;
        $value = strtr($value, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي']);

        return preg_replace('/[^\p{L}\p{N}]+/u', '', $value) ?? $value;
    }

    private function chequeReturn(array $row, User $user): array
    {
        $this->allow($user, 'finance.cash.view');
        $this->allow($user, 'finance.cash.correct');
        if (empty($row['movement_id']) || empty(trim((string) ($row['notes'] ?? ''))) || empty($row['return_confirmed'])) {
            throw ValidationException::withMessages(['movement' => ['اختر الشيك الأصلي واكتب سبب الرجوع وأكد الحركة.']]);
        }

        $movement = $this->cash->returnCheque((int) $row['movement_id'], $row['date'], $row['notes'], (int) $user->id);

        return ['movement_id' => $movement->id, 'movement_number' => $movement->number];
    }

    private function financialEntry(array $row, User $user): array
    {
        $this->allow($user, 'finance.cash.view');
        $this->allow($user, 'finance.cash.pay');
        $amount = (float) ($row['amount'] ?? 0);
        $method = $row['financial_method'] ?? 'cash';
        $kind = $row['financial_kind'] ?? '';
        $target = $row['party_id'] ?? null;
        if ($amount <= 0 || abs($amount - round($amount, 2)) > 0.000001) {
            throw ValidationException::withMessages(['amount' => ['أدخل مبلغاً موجباً بمنزلتين عشريتين كحد أقصى.']]);
        }
        DB::table('organizations')->where('id', $this->tenant->id())->lockForUpdate()->first();
        if ($row['type'] !== 'tax') {
            $this->allow($user, 'finance.cash.receive');
            $partner = $row['type'] === 'partner';
            $table = $partner ? 'finance_partners' : 'finance_savings_groups';
            $entryTable = $partner ? 'finance_partner_entries' : 'finance_savings_entries';
            $key = $partner ? 'partner_id' : 'group_id';
            if (! $target || ! DB::table($table)->where('organization_id', $this->tenant->id())->where('id', $target)->exists()) {
                throw ValidationException::withMessages(['party_id' => ['اختر حساباً صحيحاً.']]);
            }
            $same = DB::table($entryTable)->where('organization_id', $this->tenant->id())->whereNull('voided_at')
                ->where($key, $target)->where('kind', $kind)->whereDate('occurred_on', $row['date'])
                ->where('amount', $amount)->where('method', $method);
            if ($same->exists() && empty($row['allow_duplicate'])) {
                throw ValidationException::withMessages(['amount' => ['توجد حركة مطابقة في نفس اليوم؛ راجع السجل قبل إعادة الإدخال.']]);
            }
            $payload = [$key => $target, 'kind' => $kind, 'amount' => $amount, 'occurred_on' => $row['date'],
                'method' => $method, 'confirmed' => true, 'notes' => $row['notes'] ?? null];
            if (! $partner) {
                $payload['reference'] = $row['reference'] ?? null;
            } elseif (! empty($row['reference'])) {
                $payload['notes'] = trim($row['reference'].' '.($payload['notes'] ?? ''));
            }
            FinanceAuthorization::authorize($user, 'finance.cash.view');
            abort_unless(FundsWorkspace::canManage($user), 403);
            $rules = $partner ? (new SavePartnerEntryRequest)->rules() : (new SaveSavingsEntryRequest)->rules();
            $payload = Validator::make($payload, $rules)->validate();

            return ['movement_id' => $partner
                ? app(SaveFinancePartnerEntry::class)->execute($user, $payload, null)
                : app(SaveSavingsEntry::class)->execute($user, $payload, null)];
        }

        if (! in_array($kind, ['tax_payment', 'government_fee'], true) || ! in_array($method, ['cash', 'bank_transfer'], true)) {
            throw ValidationException::withMessages(['method' => ['اختر نوع الضريبة وطريقة الدفع (نقد أو تحويل).']]);
        }
        if (! in_array($method, $this->tenant->organization()->preferences['payment_methods'] ?? ['cash', 'bank_transfer', 'check', 'card'], true)) {
            throw ValidationException::withMessages(['method' => ['طريقة الدفع غير مفعلة.']]);
        }
        if ($target) {
            $obligation = GovernmentObligation::query()->lockForUpdate()->find($target);
            if (! $obligation || $obligation->currency !== $this->currency() || ! in_array($obligation->status, ['open', 'partial'], true) || $amount > (float) $obligation->balance_due) {
                throw ValidationException::withMessages(['party_id' => ['المستحق غير متاح أو المبلغ أكبر من الرصيد.']]);
            }
        }
        $duplicate = CashMovement::query()->where('direction', 'outgoing')->whereIn('status', ['draft', 'posted'])
            ->whereNull('reversal_of_id')->whereIn('category', ['tax_payment', 'government_fee'])
            ->whereDate('movement_date', $row['date'])->where('amount', $amount)->where('method', $method);
        if ($duplicate->exists() && empty($row['allow_duplicate'])) {
            throw ValidationException::withMessages(['amount' => ['توجد دفعة ضريبية مشابهة؛ راجع السندات الأصلية.']]);
        }
        $movement = $this->cash->createDraft([
            'direction' => 'outgoing', 'party_id' => null, 'government_obligation_id' => $target,
            'category' => $kind, 'amount' => number_format($amount, 4, '.', ''), 'currency' => $this->currency(),
            'movement_date' => $row['date'], 'method' => $method, 'reference' => $row['reference'] ?? null,
            'notes' => $row['notes'] ?? null, 'allocations' => [],
        ], $user->id);
        $this->approvals->assertPaymentApproved($movement, $user->id);
        $posted = $this->cash->post($movement, $user->id);

        return ['movement_id' => $posted->id, 'movement_number' => $posted->number];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<array<string, mixed>>
     */
    private function lines(array $row, string $side): array
    {
        $lines = $row['lines'] ?? [];

        if ($lines === []) {
            throw ValidationException::withMessages([
                'lines' => ['أضف بنداً واحداً على الأقل.'],
            ]);
        }

        $products = Product::query()
            ->usableForNewBusiness()
            ->whereIn('id', collect($lines)->pluck('product_id'))
            ->get()
            ->keyBy('id');

        $taxRule = ! empty($row['tax_rule_id']) ? TaxRule::query()->find((int) $row['tax_rule_id']) : null;
        $moveStock = (bool) ($row['affects_stock'] ?? false);
        $warehouseId = $moveStock
            ? (int) (Warehouse::query()->where('is_default', true)->value('id') ?? Warehouse::query()->value('id'))
            : 0;

        return collect($lines)->map(function (array $line) use ($products, $moveStock, $warehouseId, $taxRule): array {
            $product = $products->get((int) $line['product_id']);

            if (! $product) {
                throw ValidationException::withMessages([
                    'lines' => ['منتج غير موجود أو غير متاح.'],
                ]);
            }

            return [
                'product_id' => $product->id,
                'description' => $product->name,
                'unit' => $product->unit,
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'price_status' => 'final',
                'discount_percent' => '0',
                'discount_type' => 'percent',
                'discount_value' => '0',
                'tax_rule_id' => $taxRule?->id,
                'tax_rate' => $taxRule?->rate ?? $product->tax_rate ?? '0',
                'warehouse_id' => $moveStock && $warehouseId && $product->tracksInventory() ? $warehouseId : null,
                'affects_inventory' => $moveStock && $warehouseId && $product->tracksInventory(),
            ];
        })->values()->all();
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function party(array $row): Party
    {
        return app(QuickEntryPayments::class)->party($row);
    }

    private function allow(User $user, string $permission): void
    {
        app(QuickEntryPayments::class)->allow($user, $permission);
    }

    private function currency(): string
    {
        return app(QuickEntryPayments::class)->currency();
    }
}
