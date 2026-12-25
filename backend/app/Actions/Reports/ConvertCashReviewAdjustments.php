<?php

namespace App\Actions\Reports;

use App\Exceptions\SafeValidationException;
use App\Models\CashMovement;
use App\Models\Party;
use App\Models\PartyAdjustment;
use App\Models\User;
use App\Services\Finance\AccountingPeriodService;
use App\Services\Finance\CashMovementService;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Governance\ApprovalWorkflowService;
use App\Services\Parties\PartyAdjustmentService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class ConvertCashReviewAdjustments
{
    public function __construct(
        private PartyAdjustmentService $adjustments,
        private CashMovementService $cash,
        private AccountingPeriodService $periods,
        private ApprovalWorkflowService $approvals,
        private TenantContext $tenant,
    ) {}

    /**
     * Turn one posted party adjustment into a cash movement.
     *
     * @param  array<string, mixed>  $data  method, amount, date, acknowledge_similar
     */
    public function one(User $user, int $adjustment, array $data): CashMovement
    {
        return DB::transaction(fn () => $this->convertEntry($user, $adjustment, $data), 3);
    }

    /**
     * Turn up to 100 adjustments into cash movements atomically, oldest id first.
     *
     * @param  array<string, mixed>  $data  method and entries
     * @return list<array{adjustment_id: int, id: int, number: string}>
     */
    public function many(User $user, array $data): array
    {
        return DB::transaction(function () use ($user, $data): array {
            $results = [];
            foreach (collect($data['entries'])->sortBy('id') as $entry) {
                $movement = $this->convertEntry($user, (int) $entry['id'], [...$entry, 'method' => $data['method']]);
                $results[] = ['adjustment_id' => (int) $entry['id'], 'id' => $movement->id, 'number' => $movement->number];
            }

            return $results;
        }, 3);
    }

    private function convertEntry(User $user, int $adjustment, array $data): CashMovement
    {
        $actor = (int) $user->id;
        $entry = PartyAdjustment::query()->lockForUpdate()->findOrFail($adjustment);
        $party = Party::query()->findOrFail($entry->party_id);
        abort_unless($user->can('view', $party), 403);
        $incoming = $entry->side === 'customer' && $entry->direction === 'we_owe';
        $outgoing = $entry->side === 'supplier' && $entry->direction === 'owed_to_us';
        if ($entry->status !== PartyAdjustment::STATUS_POSTED || $entry->offset_group || $entry->financial_document_id || ($incoming === false && $outgoing === false)) {
            throw SafeValidationException::forField('adjustment', 'cash_review_not_convertible');
        }

        FinanceAuthorization::authorize($user, $incoming ? 'finance.sales.manage' : 'finance.purchases.manage');
        FinanceAuthorization::authorize($user, $incoming ? 'finance.cash.receive' : 'finance.cash.pay');
        $date = $entry->adjustment_date->toDateString();
        if (abs((float) $entry->amount - (float) $data['amount']) > 0.00005 || $date !== $data['date']) {
            throw SafeValidationException::forField('adjustment', 'cash_review_changed');
        }

        if ($this->periods->isClosed($date)) {
            throw SafeValidationException::forField('period', 'cash_review_period_closed', ['month' => substr($date, 0, 7)]);
        }

        $this->periods->assertOpen($date);
        $direction = $incoming ? 'incoming' : 'outgoing';
        DB::table('organizations')->where('id', $this->tenant->id())->lockForUpdate()->first();
        $similar = CashMovement::query()->where('party_id', $entry->party_id)
            ->where('currency', $entry->currency)->where('direction', $direction)
            ->whereIn('status', ['draft', 'posted'])->whereNull('reversal_of_id')
            ->whereDate('movement_date', '>=', $entry->adjustment_date->copy()->subDays(3)->toDateString())
            ->whereDate('movement_date', '<=', $entry->adjustment_date->copy()->addDays(3)->toDateString())
            ->whereRaw('abs(amount - ?) <= 0.0001', [(float) $entry->amount])
            ->orderBy('movement_date')->orderBy('id')->get(['number', 'movement_date', 'status', 'method']);
        $acknowledged = (bool) ($data['acknowledge_similar'] ?? false);
        if ($similar->isNotEmpty() && $acknowledged === false) {
            $references = $similar->take(5)->map(fn (CashMovement $movement): string => sprintf(
                '%s (%s, %s, %s)',
                $movement->number,
                $movement->movement_date->toDateString(),
                __('feedback.cash_review_method_'.$movement->method),
                __('feedback.cash_review_status_'.$movement->status),
            ))->implode(' / ');
            throw SafeValidationException::forField('adjustment', 'cash_review_similar_payment', ['number' => $entry->number, 'count' => $similar->count(), 'references' => $references]);
        }

        $reference = 'Converted '.$entry->number;
        $this->adjustments->void($entry, $reference, $actor);
        $draft = $this->cash->createDraft([
            'party_id' => $entry->party_id,
            'direction' => $direction,
            'category' => $incoming ? 'customer_receipt' : 'supplier_payment',
            'amount' => $entry->amount,
            'currency' => $entry->currency,
            'movement_date' => $date,
            'method' => $data['method'],
            'reference' => $reference,
            'notes' => trim($reference.' | '.$entry->reason.' | '.$entry->notes),
            'allocations' => [],
        ], $actor);
        if ($outgoing) {
            $this->approvals->assertPaymentApproved($draft, $actor);
        }

        return $this->cash->post($draft, $actor);
    }
}
