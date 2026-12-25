<?php

namespace App\Services\Governance;

use App\Services\Notifications\NotificationRuleService;
use Illuminate\Support\Facades\DB;

/**
 * Finds approval reviewers and notifies them of pending requests.
 */
class ApprovalReviewerNotifier
{
    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function notifyReviewers(
        int $organizationId,
        int $approvalId,
        string $reason,
        int $requesterId,
        array $snapshot,
    ): void {
        $reviewers = DB::table('memberships as memberships')
            ->leftJoin(
                'workspace_roles as workspace_roles',
                'workspace_roles.id',
                '=',
                'memberships.workspace_role_id',
            )
            ->where(
                'memberships.organization_id',
                $organizationId,
            )
            ->where(
                'memberships.user_id',
                '!=',
                $requesterId,
            )
            ->get([
                'memberships.user_id',
                'memberships.role',
                'workspace_roles.permissions',
                'workspace_roles.is_custom',
            ])
            ->filter(function ($membership): bool {
                if (
                    in_array(
                        $membership->role,
                        [
                            'owner',
                            'admin',
                            'manager',
                        ],
                        true,
                    )
                ) {
                    return true;
                }

                if (! $membership->is_custom) {
                    return false;
                }

                $permissions =
                    $membership->permissions
                        ? json_decode(
                            $membership->permissions,
                            true,
                        )
                        : [];

                return is_array(
                    $permissions,
                )
                    && in_array(
                        'finance.approvals.review',
                        $permissions,
                        true,
                    );
            })
            ->pluck('user_id')
            ->unique()
            ->values();

        foreach ($reviewers as $userId) {
            $data = [
                'name' => 'Approval required',
                'detail' => $reason,
                'invoice_total' => $snapshot['total']
                    ?? (
                        ($snapshot['field'] ?? null) === 'total'
                            ? ($snapshot['actual'] ?? null)
                            : null
                    ),
                'amount_value' => $snapshot['amount']
                    ?? (
                        ($snapshot['field'] ?? null) === 'amount'
                            ? ($snapshot['actual'] ?? null)
                            : null
                    ),
            ];

            if (! app(NotificationRuleService::class)->allows(
                $organizationId,
                (int) $userId,
                'approval_required',
                'activity',
                $data,
            )) {
                continue;
            }

            DB::table('workspace_notifications')
                ->insertOrIgnore([
                    'organization_id' => $organizationId,
                    'user_id' => $userId,
                    'event_key' => 'approval-required:'.$approvalId.':'.$userId,
                    'kind' => 'approval_required',
                    'category' => 'activity',
                    'data' => json_encode(
                        $data,
                        JSON_THROW_ON_ERROR,
                    ),
                    'url' => '/app/finance/approvals',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
        }
    }

    public function ruleMatches(
        float|string $actual,
        string $operator,
        string $threshold,
    ): bool {
        if (
            is_string($actual)
            && ! is_numeric($actual)
        ) {
            return $operator === 'eq'
                && mb_strtolower($actual)
                    === mb_strtolower($threshold);
        }

        if (! is_numeric($threshold)) {
            return false;
        }

        $left = (float) $actual;
        $right = (float) $threshold;

        return match ($operator) {
            'gte' => $left >= $right,
            'gt' => $left > $right,
            'lte' => $left <= $right,
            'lt' => $left < $right,
            'eq' => abs($left - $right) < 0.00005,
            default => false,
        };
    }
}
