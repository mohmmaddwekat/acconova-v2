<?php

namespace App\Http\Resources;

use App\Models\CashMovement;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A cash movement offered as a match for a bank statement line, with how far
 * it is from the line in amount and days.
 *
 * @mixin CashMovement
 */
class BankMatchCandidateResource extends JsonResource
{
    public function __construct(CashMovement $movement, private object $line)
    {
        parent::__construct($movement);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'direction' => $this->direction,
            'movement_date' => $this->movement_date?->format('Y-m-d'),
            'amount' => $this->amount,
            'currency' => $this->currency,
            'method' => $this->method,
            'reference' => $this->reference,
            'party' => $this->party ? [
                'id' => $this->party->id,
                'name' => $this->party->company_name ?: $this->party->name,
            ] : null,
            'amount_difference' => number_format(abs((float) $this->amount - abs((float) $this->line->amount)), 4, '.', ''),
            'day_difference' => $this->movement_date
                ? abs($this->movement_date->diffInDays(Carbon::parse($this->line->transaction_date)))
                : null,
        ];
    }
}
