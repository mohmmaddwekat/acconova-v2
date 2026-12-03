<?php

namespace App\Services\Staff;

use App\Models\StaffEntry;
use App\Models\StaffMember;
use App\Support\InventoryQuantity as Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Extra pay for one worked day on top of the employee's own pay type: pieces made that day times a price per
 * piece (a monthly employee who also made 40 pieces at 40 each, an hourly one who made some on the side).
 * It is a bonus entry tied to the attendance day, so it only exists for that day and disappears with it.
 */
class StaffAttendanceExtraService
{
    public function sync(StaffMember $member, string $date, string $pieces, string $rate, int $createdBy): void
    {
        $attendance = DB::table('staff_attendances')
            ->where('staff_member_id', $member->id)
            ->whereDate('occurred_on', $date)
            ->first();

        if (! $attendance) {
            return;
        }

        $entry = StaffEntry::withTrashed()
            ->where('staff_member_id', $member->id)
            ->where('kind', 'bonus')
            ->where('terms->extra_for_attendance', (int) $attendance->id)
            ->first();

        $units = intdiv(Decimal::toUnits($pieces) * Decimal::toUnits($rate) + 5000, 10000);

        if ($attendance->status !== 'present' || $units <= 0) {
            if ($entry && ! $entry->trashed()) {
                $entry->delete();
            }

            return;
        }

        $payload = [
            'kind' => 'bonus',
            'occurred_on' => $date,
            'amount' => Decimal::fromUnits($units),
            'quantity' => $pieces,
            'rate' => $rate,
            'notes' => 'Extra pieces',
            'terms' => [
                'extra_for_attendance' => (int) $attendance->id,
                'currency' => $member->currency,
                'bulk_attendance' => true,
            ],
        ];

        if ($entry) {
            if ($entry->trashed()) {
                $entry->restore();
            }

            $entry->update($payload);

            return;
        }

        StaffEntry::create([
            ...$payload,
            'staff_member_id' => $member->id,
            'created_by' => $createdBy,
            'request_id' => (string) Str::uuid(),
        ]);
    }
}
