<?php

namespace App\Services\Finance;

use App\Models\FinancialDocument;
use App\Models\PartyAdjustment;
use App\Models\User;
use App\Support\InventoryQuantity as Units;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GoodsReturnService
{
    public function __construct(
        private readonly PaymentRefundService $refunds,
        private readonly FinanceInventoryService $inventory,
        private readonly FinanceDocumentService $documents,
        private readonly FinanceAuditService $audit,
        private readonly AccountingPeriodService $periods,
        private readonly TenantContext $tenant,
    ) {}

    private function invoices(User $user, string $action): Builder
    {
        $kinds = [];
        foreach (['sales' => 'sale_invoice', 'purchases' => 'purchase_invoice'] as $scope => $kind) {
            if (FinanceAuthorization::allows($user, "finance.$scope.$action")) {
                $kinds[] = $kind;
            }
        }

        return FinancialDocument::query()->whereIn('kind', $kinds)
            ->whereNotNull('party_id')->whereIn('status', ['issued', 'partially_paid', 'paid', 'overpaid']);
    }

    public function options(Request $request): array
    {
        $query = $this->invoices($request->user(), 'view')->with('party');
        if ($request->filled('invoice')) {
            $doc = $query->with('lines.warehouse')->findOrFail($request->integer('invoice'));
            [$used, $unknown] = $this->reserved($doc, $request->integer('legacy'));

            return [
                'unknown' => $unknown,
                'lines' => $doc->lines->map(fn ($line): array => [
                    'id' => $line->id, 'name' => $line->description, 'sku' => $line->sku_snapshot,
                    'unit' => $line->unit_snapshot, 'quantity' => $line->quantity, 'total' => $line->line_total,
                    'warehouse' => $line->affects_inventory ? $line->warehouse?->name : null,
                    'available' => Units::fromUnits(max(0, Units::toUnits($line->quantity) - ($used[$line->id] ?? 0))),
                ])->all(),
            ];
        }
        $term = '%'.mb_substr($request->string('q')->trim()->toString(), 0, 100).'%';

        return $query->when($request->filled('id'), fn ($q) => $q->whereKey($request->integer('id')))
            ->where(fn ($q) => $q->where('number', 'like', $term)->orWhere('external_number', 'like', $term)
                ->orWhereHas('party', fn ($p) => $p->where('name', 'like', $term)->orWhere('company_name', 'like', $term)))
            ->latest('issue_date')->latest('id')->limit(40)->get()->map(fn ($d): array => [
                'id' => $d->id, 'party' => $d->party->company_name ?: $d->party->name, 'number' => $d->number,
                'party_id' => $d->party_id, 'date' => $d->issue_date->toDateString(), 'kind' => $d->kind,
                'currency' => $d->currency, 'balance' => $d->balance_due, 'total' => $d->total,
            ])->all();
    }

    public static function publicItems(?string $items): array
    {
        return collect(json_decode($items ?? '[]', true, flags: JSON_THROW_ON_ERROR))
            ->map(fn (array $item): array => array_intersect_key($item, array_flip(['line_id', 'name', 'quantity', 'amount', 'unit'])))->all();
    }

    private function reserved(FinancialDocument $doc, int $except = 0): array
    {
        $used = [];
        $unknown = 0;
        $rows = DB::table('return_requests')->where('organization_id', $this->tenant->id())
            ->when(DB::transactionLevel() > 0, fn ($q) => $q->lockForUpdate())
            ->where('financial_document_id', $doc->id)->where('id', '!=', $except)
            ->whereNotIn('status', ['cancelled', 'rejected'])->get();
        foreach ($rows as $row) {
            if (! $row->items) {
                $unknown += Units::toUnits(number_format((float) $row->total_quantity, 4, '.', ''));

                continue;
            }
            foreach (json_decode($row->items, true, flags: JSON_THROW_ON_ERROR) as $item) {
                $id = $item['line_id'];
                $used[$id] = ($used[$id] ?? 0) + Units::toUnits($item['quantity']);
            }
        }

        return [$used, Units::fromUnits($unknown)];
    }

    public function save(Request $request, ?int $id = null): object
    {
        $data = $request->validate([
            'financial_document_id' => [$id ? 'sometimes' : 'required', 'integer'],
            'reason' => [$id ? 'sometimes' : 'required', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'total_quantity' => ['sometimes', 'numeric', 'gt:0', 'regex:/^\d{1,14}(\.\d{1,4})?$/'],
            'items' => ['sometimes', 'array', 'min:1', 'max:500'],
            'items.*.line_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,14}(\.\d{1,4})?$/'],
            'post' => ['sometimes', 'boolean'],
            'full_invoice' => ['sometimes', 'boolean'],
            'refund' => ['sometimes', 'array:source_id,method,account_label'],
            'refund.source_id' => ['required_with:refund', 'integer'],
            'refund.method' => ['required_with:refund', 'string'],
            'refund.account_label' => ['nullable', 'string', 'max:160'],
            'posting_key' => ['required_if:post,true', 'uuid'],
            'date' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:today'],
            'status' => [$id ? 'required' : 'prohibited', 'in:approved,received,completed,cancelled,rejected'],
        ]);

        $invoices = $this->invoices($request->user(), 'manage');

        return DB::transaction(function () use ($data, $request, $id, $invoices): object {
            $org = $this->tenant->id();
            $rows = DB::table('return_requests')->where('organization_id', $org);
            $current = $id ? (clone $rows)->lockForUpdate()->find($id) : null;
            abort_if($id && ! $current, 404);
            $doc = (clone $invoices)->lockForUpdate()->findOrFail($current?->financial_document_id ?? $data['financial_document_id']);
            $doc->load('lines');
            $status = $data['status'] ?? (($data['post'] ?? false) ? 'completed' : 'requested');
            if ($current) {
                if ($current->posted_on || ($current->status === $status && ! ($data['post'] ?? false))) {
                    if ($status !== $current->status) {
                        throw ValidationException::withMessages(['status' => 'المرتجع مرحّل بالفعل.']);
                    }

                    if (isset($data['refund'])) {
                        throw ValidationException::withMessages(['status' => 'تم ترحيل البضاعة سابقاً. راجع كشف الحساب قبل رد أي دفعة.']);
                    }
                    $current->items = self::publicItems($current->items);

                    return $current;
                }
                $next = ['requested' => ['approved', 'cancelled', 'rejected'], 'approved' => ['received', 'cancelled'], 'received' => ['completed'], 'completed' => ['completed']];
                if (! in_array($status, $next[$current->status] ?? [], true)) {
                    throw ValidationException::withMessages(['status' => 'Invalid return transition.']);
                }
                if ($status !== 'completed') {
                    (clone $rows)->where('id', $id)->update(['status' => $status, 'updated_at' => now()]);

                    $updated = (clone $rows)->find($id);
                    $updated->items = self::publicItems($updated->items);

                    return $updated;
                }
            }
            if (isset($data['posting_key']) && (clone $rows)->where('posting_key', $data['posting_key'])->exists()) {
                throw ValidationException::withMessages(['posting_key' => 'تم حفظ هذه العملية مسبقاً. حدّث الصفحة.']);
            }
            $items = $current?->items ? json_decode($current->items, true, flags: JSON_THROW_ON_ERROR) : ($data['items'] ?? []);
            if (! $items && $doc->lines->count() === 1 && ($current || isset($data['total_quantity']))) {
                $items = [['line_id' => $doc->lines->first()->id, 'quantity' => number_format((float) ($current?->total_quantity ?? $data['total_quantity']), 4, '.', '')]];
            }
            if (! $items) {
                throw ValidationException::withMessages(['items' => 'حدّد الأصناف والكميات المرتجعة.']);
            }
            [$used,$unknown] = $this->reserved($doc, $id ?? 0);
            $lines = $doc->lines->keyBy('id');
            $full = (bool) ($data['full_invoice'] ?? false);
            if ($full && (! ($data['post'] ?? false) || $status !== 'completed' || $current?->items || $used || Units::toUnits($unknown) > 0)) {
                throw ValidationException::withMessages(['items' => 'لا يمكن إرجاع كامل الفاتورة مع وجود مرتجع آخر أو طلب محدد الأصناف.']);
            }
            if (isset($data['refund']) && (! $full || empty($data['refund']['source_id']) || empty($data['refund']['method']))) {
                throw ValidationException::withMessages(['refund' => 'حدد السند وطريقة رد قيمة الفاتورة كاملة.']);
            }
            if (! $current && Units::toUnits($unknown) > 0) {
                throw ValidationException::withMessages(['items' => 'راجع طلبات هذه الفاتورة القديمة وحدد أصنافها قبل تسجيل مرتجع آخر.']);
            }
            $selected = collect();
            $quantity = $total = $tax = $inventory = $cost = 0;
            $details = [];
            foreach ($items as $item) {
                $line = $lines->get((int) $item['line_id']);
                $qty = Units::toUnits($item['quantity']);
                $prior = $used[$line?->id] ?? 0;
                if (! $line || $selected->has($line->id) || $prior + $qty > Units::toUnits($line->quantity)) {
                    throw ValidationException::withMessages(['total_quantity' => 'الصنف غير موجود أو الكمية أكبر من المتاح للإرجاع.']);
                }
                $original = Units::toUnits($line->quantity);
                $portion = static fn (int $value): int => (int) round($value * (($prior + $qty) / $original)) - (int) round($value * ($prior / $original));
                $vat = $portion(Units::toUnits($line->line_tax));
                $amount = $portion(Units::toUnits($line->line_total) - Units::toUnits($line->line_tax)) + $vat;
                $quantity += $qty;
                $total += $amount;
                $tax += $vat;
                if ($line->affects_inventory) {
                    $inventory += $amount - $vat;
                    $cost += $portion((int) round((float) $line->cost_price_snapshot * $original));
                }
                $details[] = ['line_id' => $line->id, 'name' => $line->description, 'product_id' => $line->product_id, 'unit' => $line->unit_snapshot, 'cost' => $line->cost_price_snapshot, 'tax' => Units::fromUnits($vat), 'quantity' => Units::fromUnits($qty), 'amount' => Units::fromUnits($amount)];
                $copy = clone $line;
                $copy->quantity = Units::fromUnits($qty);
                $selected->put($line->id, $copy);
            }
            $capacity = $lines->sum(fn ($line): int => Units::toUnits($line->quantity)) - array_sum($used) - Units::toUnits($unknown);
            if ($full && ($quantity !== $capacity || $selected->count() !== $lines->count())) {
                throw ValidationException::withMessages(['items' => 'اختر كل أصناف الفاتورة بكامل كمياتها.']);
            }
            if ($quantity > $capacity || ($current && ! $full && $quantity !== Units::toUnits(number_format((float) $current->total_quantity, 4, '.', '')))) {
                throw ValidationException::withMessages(['total_quantity' => 'راجع الكمية المحجوزة في طلبات الإرجاع السابقة.']);
            }
            $date = $data['date'] ?? today()->toDateString();
            $posting = $status === 'completed';
            $values = ['items' => json_encode($details, JSON_THROW_ON_ERROR), 'status' => $status, 'updated_at' => now(), 'posted_on' => $posting ? $date : null, 'posting_key' => $data['posting_key'] ?? null];
            if ($current) {
                if ($full) {
                    $values['total_quantity'] = Units::fromUnits($quantity);
                }
                (clone $rows)->where('id', $id)->update($values);
            } else {
                $id = DB::table('return_requests')->insertGetId($values + [
                    'organization_id' => $org, 'financial_document_id' => $doc->id, 'party_id' => $doc->party_id,
                    'kind' => $doc->isSale() ? 'sale_return' : 'purchase_return', 'reason' => $data['reason'],
                    'notes' => $data['notes'] ?? null, 'total_quantity' => Units::fromUnits($quantity), 'created_at' => now(),
                ]);
            }
            $record = (clone $rows)->find($id);
            if ($posting) {
                if ($date < $doc->issue_date->toDateString()) {
                    throw ValidationException::withMessages(['date' => 'تاريخ الإرجاع يسبق الفاتورة.']);
                }
                $this->periods->assertOpen($date);
                $partial = clone $doc;
                $partial->setRelation('lines', $selected->values());
                $actor = $request->user()->id;
                $this->inventory->applyDocumentDelta($partial, null, $actor, $doc->id);
                if ($total > 0) {
                    $entry = PartyAdjustment::create([
                        'return_request_id' => $id, 'return_breakdown' => compact('inventory', 'tax', 'cost'),
                        'party_id' => $doc->party_id, 'financial_document_id' => $doc->id,
                        'number' => 'RMA-'.$id, 'side' => $doc->isSale() ? 'customer' : 'supplier',
                        'direction' => $doc->isSale() ? 'we_owe' : 'owed_to_us', 'amount' => Units::fromUnits($total),
                        'currency' => $doc->currency, 'adjustment_date' => $date, 'status' => 'posted',
                        'reason' => mb_substr(($doc->isSale() ? 'مرتجع بيع' : 'مرتجع شراء').' · '.$record->reason, 0, 160),
                        'notes' => $record->notes, 'created_by' => $actor,
                    ]);
                    $this->audit->record($entry, 'posted', $actor, $entry->reason, null, ['return_id' => $id, 'items' => $details, 'previous_quantity' => $current?->total_quantity, 'full_invoice' => $full]);
                    $this->documents->recalculatePaymentState($doc);
                }
            }

            if (isset($data['refund'])) {
                if ($total <= 0 || Units::toUnits($doc->credit_total) < $total) {
                    throw ValidationException::withMessages(['refund' => 'لا يتوفر رصيد دائن يكفي لرد كامل المبلغ. راجع دفعات الفاتورة.']);
                }
                $payment = $this->refunds->record($request->user(), [
                    'source_id' => $data['refund']['source_id'], 'document_id' => $doc->id,
                    'amount' => Units::fromUnits($total), 'date' => $date, 'method' => $data['refund']['method'],
                    'account_label' => $data['refund']['account_label'] ?? null, 'reason' => mb_substr('RMA-'.$id.' · '.$record->reason, 0, 160),
                    'posting_key' => $data['posting_key'],
                ]);
                $record->refund = $payment->only(['id', 'number', 'amount', 'status']);
            }
            $record->items = self::publicItems($record->items);

            return $record;
        }, 3);
    }
}
