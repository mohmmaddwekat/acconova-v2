<?php

namespace App\Actions\Finance;

use App\Models\CashMovement;
use App\Queries\Finance\BankStatementLineQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MatchBankStatementLine
{
    public function __construct(private BankStatementLineQuery $lines) {}

    /**
     * Reconcile a statement line with a posted cash movement of the same
     * direction, currency and amount that no other line already uses.
     *
     * @throws ValidationException
     */
    public function execute(object $line, int $movementId): void
    {
        $movement = CashMovement::query()->where('status', 'posted')->findOrFail($movementId);

        abort_unless($movement->direction === $this->lines->directionOf($line), 422);
        abort_unless($movement->currency === $line->currency, 422);
        abort_unless(abs((float) $movement->amount - abs((float) $line->amount)) <= 0.0001, 422);

        if ($this->lines->isMatchedElsewhere($movement->id, $line->id)) {
            throw ValidationException::withMessages([
                'cash_movement_id' => ['This cash movement is already reconciled to another bank statement line.'],
            ]);
        }

        DB::table('bank_statement_lines')->where('id', $line->id)->update([
            'status' => 'matched',
            'matched_cash_movement_id' => $movement->id,
            'updated_at' => now(),
        ]);
    }
}
