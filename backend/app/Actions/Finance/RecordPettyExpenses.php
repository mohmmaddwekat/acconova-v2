<?php

namespace App\Actions\Finance;

use App\Models\CashMovement;
use App\Models\User;
use App\Services\Finance\CashMovementService;
use App\Services\Finance\QuickEntryService;
use App\Services\Governance\ApprovalWorkflowService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordPettyExpenses
{
    public function __construct(
        private CashMovementService $cash,
        private ApprovalWorkflowService $approvals,
        private QuickEntryService $quickEntry,
    ) {}

    /**
     * Record several petty expenses for every day of a range. Each entry becomes its own
     * cash payment so it can be searched, corrected and reported on individually.
     *
     * @param  array<string, mixed>  $data  validated movement_date, movement_date_to and entries
     * @return array{posted: int, awaiting_approval: int}
     *
     * @throws ValidationException when the date range times the entries exceeds 500
     */
    public function execute(User $user, array $data): array
    {
        $currency = strtoupper((string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS'));
        $dates = [];

        for (
            $day = Carbon::parse($data['movement_date']);
            $day->lte(Carbon::parse($data['movement_date_to'] ?? $data['movement_date']));
            $day = $day->copy()->addDay()
        ) {
            $dates[] = $day->toDateString();
        }

        if (count($dates) * count($data['entries']) > 500) {
            throw ValidationException::withMessages([
                'movement_date_to' => __('Too many items for one batch. Shorten the date range.'),
            ]);
        }

        $posted = 0;
        $pending = 0;

        foreach ($dates as $date) {
            foreach ($data['entries'] as $entry) {
                $movement = DB::transaction(fn (): CashMovement => $this->cash->createDraft([
                    'direction' => 'outgoing',
                    'party_id' => null,
                    'government_obligation_id' => null,
                    'department_id' => null,
                    'category' => $entry['category'],
                    'amount' => number_format((float) $entry['amount'], 4, '.', ''),
                    'currency' => $currency,
                    'movement_date' => $date,
                    'method' => 'cash',
                    'account_label' => null,
                    'branch_label' => null,
                    'cost_center' => $this->quickEntry->canonicalPettyItem($entry['item'] ?? null),
                    'reference' => 'PETTY-'.str_replace('-', '', $date).'-'.$entry['category'],
                    'check_number' => null,
                    'check_bank' => null,
                    'check_due_date' => null,
                    'check_status' => null,
                    'notes' => $entry['notes'] ?? null,
                    'allocations' => [],
                ], $user->id));

                try {
                    $this->approvals->assertPaymentApproved($movement, $user->id);
                    $this->cash->post($movement, $user->id);
                    $posted++;
                } catch (ValidationException) {
                    $pending++;
                }
            }
        }

        return ['posted' => $posted, 'awaiting_approval' => $pending];
    }
}
