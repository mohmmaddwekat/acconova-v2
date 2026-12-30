<?php

namespace App\Services\Finance;

use App\Exceptions\SafeValidationException;
use App\Models\CashMovement;
use App\Models\FinancialDocument;
use App\Models\User;
use App\Services\Governance\ApprovalWorkflowService;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentRefundService
{
    public function __construct(
        private readonly CashMovementService $cash,
        private readonly ApprovalWorkflowService $approvals,
        private readonly TenantContext $tenant,
    ) {}

    private function methods(): array
    {
        return array_values(array_intersect(['cash', 'bank_transfer', 'card', 'electronic_wallet', 'other'],
            $this->tenant->organization()->preferences['payment_methods'] ?? ['cash', 'bank_transfer', 'card']));
    }

    private function sources(User $user): Builder
    {
        FinanceAuthorization::authorize($user, 'finance.cash.view');
        $categories = [];
        if (FinanceAuthorization::allows($user, 'finance.cash.pay') && FinanceAuthorization::allows($user, 'finance.sales.view')) {
            $categories[] = 'customer_receipt';
        }
        if (FinanceAuthorization::allows($user, 'finance.cash.receive') && FinanceAuthorization::allows($user, 'finance.purchases.view')) {
            $categories[] = 'supplier_payment';
        }

        return CashMovement::query()->where('status', 'posted')->whereNull('reversal_of_id')
            ->whereNotNull('party_id')->whereNull('government_obligation_id')->whereIn('category', $categories)
            ->where(fn ($q) => $q->where(['category' => 'customer_receipt', 'direction' => 'incoming'])->orWhere(['category' => 'supplier_payment', 'direction' => 'outgoing']))
            ->where(fn ($q) => $q->where('method', '!=', 'check')->orWhere('check_status', 'cleared'));
    }

    public function options(Request $request): array
    {
        $term = '%'.mb_substr($request->string('q')->trim()->toString(), 0, 100).'%';
        $sources = $this->sources($request->user())->with(['party', 'allocations.document', 'refunds'])
            ->when($request->filled('invoice'), fn ($q) => $q->whereHas('allocations', fn ($a) => $a->where('financial_document_id', $request->integer('invoice'))))
            ->where(fn ($q) => $q->where('number', 'like', $term)
                ->orWhereHas('party', fn ($p) => $p->where('name', 'like', $term)->orWhere('company_name', 'like', $term))
                ->orWhereHas('allocations.document', fn ($d) => $d->where('number', 'like', $term)))
            ->latest('movement_date')->latest('id')->limit(60)->get();
        $options = [];
        foreach ($sources as $source) {
            foreach ($this->portions($source) as $portion) {
                if ($portion['available'] > 0 && (! $request->filled('invoice') || (int) $portion['document_id'] === $request->integer('invoice'))) {
                    $options[] = $portion + ['id' => $source->id, 'party_id' => $source->party_id, 'number' => $source->number,
                        'party' => $source->party->company_name ?: $source->party->name, 'currency' => $source->currency,
                        'date' => $source->movement_date->toDateString(), 'kind' => $source->category, 'total' => $source->amount];
                }
            }
        }

        return ['sources' => $options, 'methods' => $this->methods(),
            'history' => CashMovement::query()->whereNotNull('refund_of_id')->whereIn('status', ['draft', 'posted'])
                ->whereIn('refund_of_id', $sources->modelKeys())->latest('id')
                ->get(['id', 'status', 'number', 'party_id', 'reference', 'amount', 'currency', 'movement_date', 'notes', 'direction', 'method'])
                ->map(fn ($m): array => [...$m->toArray(), 'movement_date' => $m->movement_date->toDateString()])->all()];
    }

    private function portions(CashMovement $source): array
    {
        $portions = [['document_id' => null, 'invoice' => null,
            'available' => round((float) $source->amount - $source->allocations->sum('amount') - (float) $source->refunded_advance, 4)]];
        foreach ($source->allocations as $allocation) {
            $doc = $allocation->document;
            if (! $doc || $doc->currency !== $source->currency || $doc->party_id !== $source->party_id
                || ! in_array($doc->status, ['issued', 'partially_paid', 'paid', 'overpaid'], true)) {
                continue;
            }
            $returned = $source->refunds->where('refund_document_id', $doc->id)->sum('amount');
            $portions[] = ['document_id' => $doc->id, 'invoice' => $doc->number,
                'available' => round((float) $allocation->amount - $returned, 4)];
        }

        return $portions;
    }

    public function refund(Request $request): CashMovement
    {
        return $this->record($request->user(), $request->only(['source_id', 'document_id', 'amount', 'date', 'method', 'account_label', 'reason', 'posting_key']));
    }

    public function record(User $user, array $input): CashMovement
    {
        $data = validator($input, [
            'source_id' => ['required', 'integer'], 'document_id' => ['nullable', 'integer'],
            'amount' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,14}(\.\d{1,4})?$/'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'method' => ['required', Rule::in($this->methods())],
            'account_label' => ['nullable', 'required_if:method,bank_transfer', 'string', 'max:160'],
            'reason' => ['required', 'string', 'max:160'], 'posting_key' => ['required', 'uuid'],
        ])->validate();

        $sources = $this->sources($user);

        return DB::transaction(function () use ($data, $user, $sources): CashMovement {
            $source = (clone $sources)->lockForUpdate()->findOrFail($data['source_id']);
            $doc = isset($data['document_id']) ? FinancialDocument::query()->lockForUpdate()->findOrFail($data['document_id']) : null;
            $source->load(['allocations.document', 'refunds']);
            if (CashMovement::query()->where('refund_of_id', $source->id)->where('status', 'draft')->where('refund_document_id', $doc?->id)->exists()) {
                throw ValidationException::withMessages(['amount' => 'توجد مسودة ردّ لهذه الدفعة. راجع سجل الاستردادات.']);
            }
            $part = collect($this->portions($source))->first(fn ($row) => $row['document_id'] === $doc?->id);
            if (! $part || (float) $data['amount'] > $part['available']) {
                throw ValidationException::withMessages(['amount' => 'المبلغ يتجاوز المتاح من الدفعة المحددة.']);
            }
            if ($data['date'] < $source->movement_date->toDateString() || ($doc && $data['date'] < $doc->issue_date->toDateString())) {
                throw ValidationException::withMessages(['date' => 'تاريخ الرد يسبق الدفعة أو الفاتورة.']);
            }
            if (CashMovement::query()->where('refund_key', $data['posting_key'])->exists()) {
                throw ValidationException::withMessages(['posting_key' => 'تم تسجيل رد الدفعة مسبقاً.']);
            }
            $out = $source->direction === 'incoming';
            $actor = $user->id;
            $draft = $this->cash->createDraft([
                'party_id' => $source->party_id, 'direction' => $out ? 'outgoing' : 'incoming',
                'category' => 'refund', 'amount' => $data['amount'], 'currency' => $source->currency,
                'movement_date' => $data['date'], 'method' => $data['method'], 'account_label' => $data['account_label'] ?? null,
                'reference' => ($out ? 'رد للعميل' : 'استرداد من المورد').' · '.$source->number.($doc ? ' · '.$doc->number : ''),
                'department_id' => $source->department_id, 'notes' => $data['reason'],
            ], $actor);
            $draft->forceFill(['refund_of_id' => $source->id, 'refund_document_id' => $doc?->id, 'refund_key' => $data['posting_key']])->save();
            try {
                $this->approvals->assertPaymentApproved($draft, $actor);
            } catch (SafeValidationException $exception) {
                if (! isset($exception->safeErrorCodes['approval'])) {
                    throw $exception;
                }

                return $draft;
            }

            return $this->cash->post($draft, $actor);
        }, 3);
    }
}
