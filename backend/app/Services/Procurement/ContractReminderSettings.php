<?php

namespace App\Services\Procurement;

use App\Models\User;
use App\Services\Notifications\ContractReminders;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class ContractReminderSettings
{
    public function __construct(private ContractReminders $reminders, private TenantContext $tenant) {}

    /**
     * @return array{enabled: bool, obligation_days: int}
     */
    public function forUser(User $user): array
    {
        $preference = $this->reminders->preference($this->tenant->id(), $user->id);

        return ['enabled' => (bool) ($preference?->enabled ?? false), 'obligation_days' => (int) ($preference?->obligation_days ?? 7)];
    }

    /**
     * Save the user's contract-obligation reminder preference. Turning it off clears open reminders; turning it on syncs them.
     *
     * @param  array{enabled: bool, obligation_days: int}  $data
     */
    public function save(User $user, array $data): void
    {
        $organization = $this->tenant->id();

        $membershipId = DB::transaction(function () use ($organization, $user, $data): int {
            $membership = DB::table('memberships')->where('organization_id', $organization)->where('user_id', $user->id)->lockForUpdate()->first();
            abort_unless($membership, 403);
            DB::table('procurement_contract_reminder_preferences')->updateOrInsert(
                ['organization_id' => $organization, 'membership_id' => $membership->id],
                ['enabled' => $data['enabled'], 'obligation_days' => $data['obligation_days'], 'updated_at' => now(), 'created_at' => now()],
            );
            if (! $data['enabled']) {
                $this->reminders->resolveAll($organization, $user->id);
            }

            return (int) $membership->id;
        });

        if ($data['enabled']) {
            $this->reminders->syncMember($organization, $membershipId);
        }
    }
}
