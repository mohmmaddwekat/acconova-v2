<?php

namespace App\Services\Staff;

use App\Models\StaffEntry;
use App\Models\StaffMember;

/**
 * A pay change can be dated in the future (for example the end of a temporary raise). The employee row holds
 * today's terms, so once such a date arrives the row has to follow the latest change that is now in effect.
 */
class StaffScheduledTermsService
{
    /** Brings every employee row of the current organization up to the terms in effect today. */
    public function apply(): int
    {
        $updated = 0;
        $today = today()->toDateString();

        StaffMember::query()->each(function (StaffMember $member) use ($today, &$updated): void {
            $latest = StaffEntry::where('staff_member_id', $member->id)
                ->where('kind', 'terms')
                ->whereDate('occurred_on', '<=', $today)
                ->orderByDesc('occurred_on')
                ->orderByDesc('id')
                ->first();

            $after = $latest?->terms['after'] ?? null;

            if (! is_array($after) || ! isset($after['rate'])) {
                return;
            }

            $changes = ['rate' => number_format((float) $after['rate'], 4, '.', '')];

            if (filled($after['basis'] ?? null)) {
                $changes['basis'] = (string) $after['basis'];
            }

            if (number_format((float) $member->rate, 4, '.', '') === $changes['rate']
                && (! isset($changes['basis']) || $changes['basis'] === $member->basis)) {
                return;
            }

            $member->update($changes);
            $updated++;
        });

        return $updated;
    }
}
