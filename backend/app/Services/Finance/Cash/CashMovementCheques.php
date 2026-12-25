<?php

namespace App\Services\Finance\Cash;

use App\Models\CashMovement;
use App\Models\Party;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Cheque rules for cash movements: uniqueness, normalization and endorsement.
 */
class CashMovementCheques
{
    /**
     * An outgoing cheque payment that endorses a held cheque takes its details from that cheque.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function applyEndorsedCheque(array $data, ?CashMovement $self = null): array
    {
        $endorsedId = $data['method_details']['endorsed_movement_id'] ?? null;

        if (($data['method'] ?? null) !== 'check' || $data['direction'] !== 'outgoing' || ! $endorsedId) {
            if (is_array($data['method_details'] ?? null)) {
                unset($data['method_details']['endorsed_movement_id']);
            }

            return $data;
        }

        $cheque = $this->chequesOnHand($self?->id)->firstWhere('id', (int) $endorsedId);

        if (! $cheque) {
            throw ValidationException::withMessages([
                'method_details.endorsed_movement_id' => [$this->message(
                    'الشيك المختار غير متوفر للتجيير (ربما تم تحصيله أو استخدامه في دفعة أخرى).',
                    'The selected cheque is no longer available to endorse (it may be cleared or already used).',
                )],
            ]);
        }

        if (abs((float) $cheque->amount - (float) $data['amount']) > 0.0001 || $cheque->currency !== $data['currency']) {
            throw ValidationException::withMessages([
                'amount' => [$this->message(
                    'مبلغ وعملة الدفعة يجب أن تطابق الشيك المجيّر.',
                    'The payment amount and currency must match the endorsed cheque.',
                )],
            ]);
        }

        $data['check_number'] = $cheque->check_number;
        $data['check_bank'] = $cheque->check_bank;
        $data['check_due_date'] = $cheque->check_due_date?->format('Y-m-d');
        $data['method_details']['endorsed_movement_id'] = $cheque->id;

        return $data;
    }

    public function chequeKey(?string $checkNumber, ?string $checkBank): string
    {
        return $this->normalizeChequeNumber($checkNumber).'|'.$this->normalizeBank($checkBank);
    }

    /**
     * The same cheque (number and bank) can only be recorded once per direction.
     * An endorsed cheque legitimately appears once incoming and once outgoing.
     */
    public function assertUniqueCheque(
        string $direction,
        ?string $method,
        ?string $checkNumber,
        ?string $checkBank,
        ?CashMovement $self = null,
        ?int $partyId = null,
        ?string $dueDate = null,
    ): void {
        $number = $this->normalizeChequeNumber($checkNumber);

        if ($method !== 'check' || $number === '') {
            return;
        }

        $bank = $this->normalizeBank($checkBank);

        $duplicate = CashMovement::query()
            ->where('method', 'check')
            ->where('direction', $direction)
            ->whereIn('status', ['draft', 'posted'])
            ->whereNull('reversal_of_id')
            ->whereNotNull('check_number')
            ->when($self, function ($query) use ($self): void {
                $query
                    ->where('id', '!=', $self->id)
                    ->where(fn ($chain) => $chain->whereNull('corrected_from_id')->orWhere('corrected_from_id', '!=', $self->id));

                if ($self->corrected_from_id) {
                    $query->where('id', '!=', $self->corrected_from_id);
                }
            })
            ->get(['id', 'number', 'check_number', 'check_bank', 'party_id', 'check_due_date'])
            ->first(function (CashMovement $movement) use ($number, $bank, $partyId, $dueDate): bool {
                $otherBank = $this->normalizeBank($movement->check_bank);

                // The same check is the same party, due date and number, and the same bank when both name one.
                return $this->normalizeChequeNumber($movement->check_number) === $number
                    && ($movement->party_id === null ? null : (int) $movement->party_id) === $partyId
                    && substr((string) $movement->getRawOriginal('check_due_date'), 0, 10) === substr((string) $dueDate, 0, 10)
                    && ($bank === '' || $otherBank === '' || $bank === $otherBank);
            });

        if ($duplicate) {
            throw ValidationException::withMessages([
                'check_number' => [$this->message(
                    sprintf('هذا الشيك مسجل من قبل في الحركة %s (نفس الاسم ونفس تاريخ الاستحقاق ونفس رقم الشيك ونفس البنك).', $duplicate->number),
                    sprintf('This cheque is already recorded in %s (same party, due date, cheque number and bank).', $duplicate->number),
                )],
            ]);
        }
    }

    public function normalizeChequeNumber(?string $value): string
    {
        $value = trim((string) $value);
        $digits = preg_replace('/\D+/', '', $value) ?? '';

        return $digits !== '' ? ltrim($digits, '0') ?: '0' : mb_strtolower($value);
    }

    public function normalizeBank(?string $value): string
    {
        return mb_strtolower(preg_replace('/\s+/u', '', (string) $value) ?? '');
    }

    /**
     * Received cheques still held by the business that can be endorsed to a payee:
     * posted, pending incoming cheques not already used by a live outgoing cheque movement.
     *
     * @return Collection<int, CashMovement>
     */
    public function chequesOnHand(?int $excludeMovementId = null): Collection
    {
        $usedKeys = CashMovement::query()
            ->where('method', 'check')
            ->where('direction', 'outgoing')
            ->whereIn('status', ['draft', 'posted'])
            ->whereNull('reversal_of_id')
            ->whereNotNull('check_number')
            ->when($excludeMovementId, fn ($query, $id) => $query->where('id', '!=', $id))
            ->get(['check_number', 'check_bank'])
            ->map(fn (CashMovement $movement): string => $this->chequeKey($movement->check_number, $movement->check_bank));

        return CashMovement::query()
            ->with('party:id,name,company_name')
            ->where('method', 'check')
            ->where('direction', 'incoming')
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->where('check_status', 'pending')
            ->whereNotNull('check_number')
            ->orderBy('check_due_date')
            ->orderBy('id')
            ->get()
            ->reject(fn (CashMovement $movement): bool => $usedKeys->contains(
                $this->chequeKey($movement->check_number, $movement->check_bank),
            ))
            ->values();
    }

    public function message(string $arabic, string $english): string
    {
        return app()->getLocale() === 'ar' ? $arabic : $english;
    }
}
