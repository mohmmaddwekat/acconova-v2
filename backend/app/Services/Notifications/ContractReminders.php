<?php

namespace App\Services\Notifications;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Services\Workspace\WorkspacePermissions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ContractReminders
{
    public const CATEGORY = 'procurement';

    public function preference(int $organization, int $user): ?object
    {
        return DB::table('procurement_contract_reminder_preferences as p')
            ->join('memberships as m', function ($join): void {
                $join->on('m.id', '=', 'p.membership_id')->on('m.organization_id', '=', 'p.organization_id');
            })
            ->where('p.organization_id', $organization)->where('m.user_id', $user)
            ->first(['p.enabled', 'p.obligation_days', 'p.membership_id']);
    }

    public function syncOrganization(int $organization): void
    {
        DB::table('procurement_contract_reminder_preferences')->where('organization_id', $organization)
            ->where('enabled', true)->orderBy('id')->chunkById(100, function ($rows) use ($organization): void {
                foreach ($rows as $row) {
                    $this->syncMember($organization, (int) $row->membership_id);
                }
            });
    }

    public function syncMember(int $organization, int $membershipId): void
    {
        DB::transaction(function () use ($organization, $membershipId): void {
            $preference = DB::table('procurement_contract_reminder_preferences')
                ->where('organization_id', $organization)->where('membership_id', $membershipId)->lockForUpdate()->first();
            $member = DB::table('memberships')->where('organization_id', $organization)->where('id', $membershipId)->first();
            if (! $member || ! $preference?->enabled) {
                return;
            }

            $user = (int) $member->user_id;
            $custom = WorkspacePermissions::custom($user, $organization);
            if (! WorkspaceFeaturePermissions::allowsForRole((string) $member->role, $custom ? ($custom->permissions ?? []) : null, 'finance.contracts.view')) {
                $this->resolveAll($organization, $user);

                return;
            }

            $today = CarbonImmutable::today();
            $active = [];
            DB::table('procurement_contracts')->where('organization_id', $organization)->where('status', 'active')
                ->where('ends_on', '<', $today->addDays(366)->toDateString())
                ->orderBy('id')->chunkById(100, function ($rows) use ($organization, $user, $today, $membershipId, &$active): void {
                    foreach ($rows as $row) {
                        $date = CarbonImmutable::parse($row->ends_on)->startOfDay();
                        if ($date->gt($today->addDays((int) $row->notice_days))) {
                            continue;
                        }
                        $phase = $this->phase($date, $today);
                        $key = 'proc-contract:'.$membershipId.':'.$row->id.':'.$date->toDateString().':'.$phase;
                        if ($this->publish($organization, $user, $key, 'proc_contract_'.$phase, $row->number, $date->toDateString(), (int) $row->id)) {
                            $active[$key] = true;
                        }
                    }
                });
            DB::table('procurement_contract_obligations as o')
                ->join('procurement_contracts as c', function ($join): void {
                    $join->on('c.id', '=', 'o.contract_id')->on('c.organization_id', '=', 'o.organization_id');
                })
                ->where('o.organization_id', $organization)->where('c.status', 'active')->where('o.status', 'pending')
                ->where('o.due_on', '<', $today->addDays((int) $preference->obligation_days + 1)->toDateString())
                ->select(['o.id as id', 'o.contract_id', 'o.due_on', 'c.number'])
                ->orderBy('o.id')->chunkById(100, function ($rows) use ($organization, $user, $today, $membershipId, &$active): void {
                    foreach ($rows as $row) {
                        $date = CarbonImmutable::parse($row->due_on)->startOfDay();
                        $phase = $this->phase($date, $today);
                        $key = 'proc-obligation:'.$membershipId.':'.$row->id.':'.$date->toDateString().':'.$phase;
                        if ($this->publish($organization, $user, $key, 'proc_obligation_'.$phase, $row->number.' #'.$row->id, $date->toDateString(), (int) $row->contract_id)) {
                            $active[$key] = true;
                        }
                    }
                }, 'o.id', 'id');

            DB::table('workspace_notifications')->where('organization_id', $organization)->where('user_id', $user)
                ->where('category', self::CATEGORY)->whereNull('read_at')->orderBy('id')
                ->chunkById(100, function ($rows) use ($organization, $user, $active): void {
                    $resolved = $rows->reject(fn ($row): bool => isset($active[$row->event_key]))->pluck('id')->all();
                    DB::table('workspace_notifications')->where('organization_id', $organization)->where('user_id', $user)
                        ->whereIn('id', $resolved)->update(['read_at' => now(), 'updated_at' => now()]);
                });
        });
    }

    public function resolveAll(int $organization, int $user): void
    {
        DB::table('workspace_notifications')->where('organization_id', $organization)->where('user_id', $user)
            ->where('category', self::CATEGORY)->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);
    }

    private function phase(CarbonImmutable $date, CarbonImmutable $today): string
    {
        return $date->lt($today) ? 'overdue' : ($date->eq($today) ? 'due' : 'soon');
    }

    private function publish(int $organization, int $user, string $key, string $kind, string $number, string $date, int $contract): bool
    {
        // No supplier names, monetary amounts or obligation descriptions in notifications.
        $data = ['name' => $number, 'detail' => $date, 'count' => 1];
        if (! app(NotificationRuleService::class)->allows($organization, $user, $kind, self::CATEGORY, $data)) {
            return false;
        }
        DB::table('workspace_notifications')->insertOrIgnore([
            'organization_id' => $organization, 'user_id' => $user, 'event_key' => $key, 'kind' => $kind,
            'category' => self::CATEGORY, 'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'url' => '/app/purchases/contracts?contract='.$contract, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return true;
    }
}
