<?php

namespace App\Services\Finance;

use App\Exceptions\SafeValidationException;
use App\Http\Controllers\Finance\FinancePartnerController;
use App\Http\Controllers\Finance\FinanceSavingsController;
use App\Http\Controllers\Finance\PettyExpenseController;
use App\Http\Controllers\Staff\StaffController;
use App\Models\CashMovement;
use App\Models\FinancialDocument;
use App\Models\GovernmentObligation;
use App\Models\Party;
use App\Models\Product;
use App\Models\StaffEntry;
use App\Models\StaffMember;
use App\Models\TaxRule;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Governance\ApprovalWorkflowService;
use App\Services\Production\QuickProductionEntryService;
use App\Services\Staff\StaffAttendanceExtraService;
use App\Services\Staff\StaffBulkAttendanceService;
use App\Support\InventoryQuantity as Decimal;
use App\Support\ProductionRunAccess;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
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
    private const EPSILON = 0.00005;

    private const METHODS = [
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
            'petty' => $this->pettyExpense($row, $user),
            'prod' => $this->productionRun($row, $user),
            'staff' => $this->staffEntry($row, $user),
            'attendance' => $this->attendanceEntry($row, $user),
            'partner', 'savings', 'tax' => $this->financialEntry($row, $user),
            'cheque_return' => $this->chequeReturn($row, $user),
            default => $this->standalonePayment($row, $user),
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
        if ($this->wantsPayment($row)) {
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

        $parts = $this->paymentParts($row, $addedTotal ?? (float) $invoice->total);

        if ($parts === []) {
            return $result;
        }

        return [...$result, ...$this->settleParts($row, $party, $kind, $parts, $sale, $user)];
    }

    /**
     * Settle each payment part (cash, transfer or one cheque each) as its own posted movement.
     *
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $parts
     * @return array<string, mixed>
     */
    private function settleParts(array $row, Party $party, string $kind, array $parts, bool $incoming, User $user): array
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
        return CashMovement::query()
            ->whereNull('party_id')
            ->where('direction', 'outgoing')
            ->whereIn('category', PettyExpenseController::CATEGORIES)
            ->whereNotNull('cost_center')
            ->where('cost_center', '!=', '')
            ->selectRaw('cost_center as name, COUNT(*) as uses, MAX(category) as category')
            ->groupBy('cost_center')
            ->orderByDesc('uses')
            ->limit(300)
            ->get()
            ->map(fn ($row): array => ['name' => (string) $row->name, 'count' => (int) $row->uses, 'category' => (string) $row->category])
            ->all();
    }

    /**
     * Two spellings that differ only in spaces, hamza forms, ة/ه, ى/ي, diacritics or case are the same item,
     * so the spelling already in use is kept instead of starting a second one.
     */
    public function canonicalPettyItem(mixed $item): ?string
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $item) ?? '');

        if ($name === '') {
            return null;
        }

        $key = self::itemKey($name);

        foreach ($this->pettyItemNames() as $known) {
            if (self::itemKey($known['name']) === $key) {
                return $known['name'];
            }
        }

        return $name;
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
            $request = Request::create('/', 'POST', $payload);
            $request->setUserResolver(fn () => $user);
            $controller = $partner ? app(FinancePartnerController::class) : app(FinanceSavingsController::class);
            $response = $controller->saveEntry($request, app(AccountingPeriodService::class));

            return ['movement_id' => $response->getData(true)['data']['id']];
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

    private function pettyExpense(array $row, User $user): array
    {
        $this->allow($user, 'finance.cash.pay');

        $category = (string) ($row['category'] ?? '');
        $amount = (float) ($row['amount'] ?? 0);

        if (! in_array($category, PettyExpenseController::CATEGORIES, true) || $amount <= 0) {
            throw ValidationException::withMessages(['amount' => ['أدخل تصنيف النثرية ومبلغها.']]);
        }

        $movement = $this->cash->createDraft([
            'direction' => 'outgoing',
            'party_id' => null,
            'government_obligation_id' => null,
            'department_id' => null,
            'category' => $category,
            'amount' => number_format($amount, 4, '.', ''),
            'currency' => $this->currency(),
            'movement_date' => $row['date'],
            'method' => 'cash',
            'account_label' => null,
            'branch_label' => null,
            'cost_center' => $this->canonicalPettyItem($row['item'] ?? null),
            'reference' => 'PETTY-'.str_replace('-', '', $row['date']).'-'.$category,
            'check_number' => null,
            'check_bank' => null,
            'check_due_date' => null,
            'check_status' => null,
            'notes' => filled($row['notes'] ?? null) ? $row['notes'] : null,
            'allocations' => [],
        ], $user->id);

        try {
            $this->approvals->assertPaymentApproved($movement, $user->id);
        } catch (SafeValidationException $exception) {
            if (! isset($exception->safeErrorCodes['approval'])) {
                throw $exception;
            }

            return [
                'movement_id' => $movement->id,
                'movement_number' => $movement->number,
                'awaiting_approval' => true,
                'paid' => '0.0000',
                'allocated' => '0.0000',
                'advance' => '0.0000',
            ];
        }

        $posted = $this->cash->post($movement, $user->id);

        return [
            'movement_id' => $posted->id,
            'movement_number' => $posted->number,
            'paid' => number_format($amount, 4, '.', ''),
            'allocated' => '0.0000',
            'advance' => '0.0000',
        ];
    }

    /**
     * One production run from the product's active recipe.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function productionRun(array $row, User $user): array
    {
        if (! ProductionRunAccess::canManage($user)) {
            throw ValidationException::withMessages(['permission' => ['ليس لديك صلاحية الإنتاج.']]);
        }

        $warehouseId = (int) ($row['warehouse_id'] ?? 0)
            ?: (int) (Warehouse::query()->where('is_default', true)->value('id') ?? Warehouse::query()->value('id'));

        if (! $warehouseId) {
            throw ValidationException::withMessages(['warehouse_id' => ['لا يوجد مستودع لتسجيل الإنتاج فيه.']]);
        }

        $result = $this->production->enter([[
            'occurred_on' => $row['date'],
            'product_id' => (int) ($row['product_id'] ?? 0),
            'quantity' => $row['quantity'] ?? 0,
        ]], $warehouseId, true, $user->id)[0];

        if ($result['status'] === 'failed') {
            $reasons = [
                'no_active_recipe' => 'لا توجد وصفة فعّالة لهذا المنتج.',
                'product_not_found' => 'المنتج غير موجود.',
                'no_materials_available' => 'لا توجد مواد متاحة في الوصفة.',
            ];

            throw ValidationException::withMessages(['product_id' => [$reasons[$result['message']] ?? (string) $result['message']]]);
        }

        if ($result['status'] === 'draft' && $result['message']) {
            // Roll the draft back: the row is retried after the other rows, and
            // reported as failed when the material is still missing.
            throw ValidationException::withMessages(['stock' => [(string) $result['message']]]);
        }

        return [
            'run_id' => $result['run_id'],
            'document_number' => $result['run_number'],
            'status' => $result['status'],
            'message' => $result['message'],
        ];
    }

    /**
     * One payroll transaction (advance, deduction, bonus…) for an employee.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function staffEntry(array $row, User $user): array
    {
        $all = StaffController::allowed('staff.pay');

        if (! $all && ! StaffController::allowed('staff.team_pay')) {
            throw ValidationException::withMessages(['permission' => ['ليس لديك صلاحية دفعات الموظفين.']]);
        }

        $kind = (string) ($row['staff_kind'] ?? '');
        $amount = (string) ($row['amount'] ?? '');

        if (! in_array($kind, ['payment', 'bonus', 'allowance', 'deduction', 'advance'], true) || ! preg_match('/^\d+(\.\d{1,4})?$/', $amount) || (float) $amount <= 0) {
            throw ValidationException::withMessages(['amount' => ['أدخل نوع الحركة ومبلغاً صحيحاً.']]);
        }

        $member = StaffMember::query()
            ->when(! $all, fn ($query) => $query->whereIn('department_id', StaffController::managedDepartmentIds()))
            ->find((int) ($row['staff_id'] ?? 0));

        if (! $member || ! StaffController::canPay($member)) {
            throw ValidationException::withMessages(['staff_id' => ['اختر موظفاً مسموحاً لك بالدفع له.']]);
        }

        $units = Decimal::toUnits($amount);
        $negative = in_array($kind, ['deduction', 'payment', 'advance'], true);

        $entry = StaffEntry::create([
            'staff_member_id' => $member->id,
            'created_by' => $user->id,
            'request_id' => Uuid::uuid4()->toString(),
            'kind' => $kind,
            'occurred_on' => $row['date'],
            'amount' => Decimal::fromUnits($negative ? -$units : $units),
            'quantity' => null,
            'rate' => null,
            'notes' => filled($row['notes'] ?? null) ? $row['notes'] : null,
            'terms' => [
                'basis' => $member->basis,
                'unit' => $member->unit,
                'currency' => $member->currency,
                'monthly_allowance' => $member->monthly_allowance,
                'bulk' => true,
            ],
        ]);

        return ['staff_entry_id' => $entry->id, 'document_number' => $member->name];
    }

    /**
     * Present or absent for one employee on one day. Saving the same day again
     * updates the existing attendance row instead of duplicating it.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function attendanceEntry(array $row, User $user): array
    {
        $all = StaffController::allowed('staff.attendance');

        if (! $all && ! StaffController::allowed('staff.team_attendance')) {
            throw ValidationException::withMessages(['permission' => ['ليس لديك صلاحية الحضور والغياب.']]);
        }

        $status = (string) ($row['attendance_status'] ?? '');

        if (! in_array($status, ['present', 'absent'], true)) {
            throw ValidationException::withMessages(['attendance_status' => ['اختر حاضر أو غائب.']]);
        }

        $member = StaffMember::query()
            ->where('active', true)
            ->whereDate('started_on', '<=', $row['date'])
            ->when(! $all, fn ($query) => $query->whereIn('department_id', StaffController::managedDepartmentIds()))
            ->find((int) ($row['staff_id'] ?? 0));

        if (! $member) {
            throw ValidationException::withMessages(['staff_id' => ['الموظف غير متاح في هذا التاريخ (غير فعّال أو بدأ بعده).']]);
        }

        $quantity = (float) ($row['quantity'] ?? 0);

        $result = $this->attendance->save(
            collect([$member]),
            $row['date'],
            [
                'status' => $status,
                'quantity' => $quantity > 0 ? (string) $quantity : '0',
                'overtime_hours' => (string) ($row['overtime_hours'] ?? 0),
                'overtime_rate' => (string) ($row['overtime_rate'] ?? 0),
                'notes' => filled($row['notes'] ?? null) ? $row['notes'] : null,
                'day_amount_override' => $row['day_amount_override'] ?? null,
                'deduction_override' => $row['deduction_override'] ?? null,
            ],
            [],
            $user->id,
        );

        if ($result['skipped'] !== []) {
            throw ValidationException::withMessages(['staff_id' => ['تعذّر تسجيل الحضور: '.($result['skipped'][0]['reason'] ?? 'غير مسموح')]]);
        }

        app(StaffAttendanceExtraService::class)->sync(
            $member,
            $row['date'],
            (string) ($row['extra_pieces'] ?? 0),
            (string) ($row['extra_piece_rate'] ?? 0),
            $user->id,
        );

        return ['document_number' => $member->name];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function standalonePayment(array $row, User $user): array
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
    private function settlementDiscount(array $row, Party $party, bool $sale, User $user): float
    {
        return $this->discounts->apply(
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
    private function settle(array $row, Party $party, string $kind, array $payment, bool $incoming, User $user): array
    {
        [$allocations, $advance] = $this->allocate($party->id, $kind, $row['date'], $payment['amount']);

        $movement = $this->cash->createDraft([
            'direction' => $incoming ? 'incoming' : 'outgoing',
            'party_id' => $party->id,
            'government_obligation_id' => null,
            'department_id' => null,
            'category' => $incoming ? 'customer_receipt' : 'supplier_payment',
            'amount' => number_format($payment['amount'], 4, '.', ''),
            'currency' => $this->currency(),
            'movement_date' => $row['date'],
            'method' => self::METHODS[$payment['method']],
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

        $this->approvals->assertPaymentApproved($movement, $user->id);

        $posted = $this->cash->post($movement, $user->id);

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
    private function allocate(int $partyId, string $kind, string $date, float $amount): array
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
            if ($remaining <= self::EPSILON) {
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
    private function paymentParts(array $row, ?float $invoiceTotal = null): array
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
    private function payment(array $row, ?float $invoiceTotal = null): ?array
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
    private function wantsPayment(array $row): bool
    {
        $payment = $row['payment'] ?? null;

        return (bool) ($payment['full'] ?? false)
            || (float) ($payment['amount'] ?? 0) > 0
            || collect($payment['extra'] ?? [])->contains(fn (array $extra): bool => (float) ($extra['amount'] ?? 0) > 0);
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
        if (blank($row['party_id'] ?? null)) {
            throw ValidationException::withMessages([
                'party_id' => ['اختر الطرف.'],
            ]);
        }

        return Party::query()
            ->usableForNewBusiness()
            ->findOrFail((int) $row['party_id']);
    }

    private function allow(User $user, string $permission): void
    {
        if (! FinanceAuthorization::allows($user, $permission)) {
            throw ValidationException::withMessages([
                'permission' => ['ليس لديك صلاحية لهذا النوع من المستندات.'],
            ]);
        }
    }

    private function currency(): string
    {
        return strtoupper((string) ($this->tenant->organization()->preferences['currency'] ?? 'ILS'));
    }
}
