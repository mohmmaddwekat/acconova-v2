<?php

namespace App\Queries\Platform;

use App\Http\Requests\Platform\BanPlatformUserRequest;
use App\Models\BillingAccount;
use App\Models\BillingInvoice;
use App\Models\BillingManualPayment;
use App\Models\User;
use App\Services\Platform\IpLocator;
use Illuminate\Support\Facades\DB;

/**
 * Everything the admin user-detail screen shows about one user: workspaces, billing, logins and sessions.
 */
class PlatformUserDetailQuery
{
    public function __construct(private IpLocator $locator) {}

    /**
     * @return array<string, mixed>
     */
    public function screen(User $actor, User $user): array
    {
        $organizations = $user->organizations()->get();
        $organizationIds = $organizations->pluck('id')->all();
        $accounts = BillingAccount::query()->whereIn('organization_id', $organizationIds)->get()->keyBy('organization_id');
        $firstLogin = DB::table('user_login_events')->where('user_id', $user->id)->orderBy('id')->first();

        return [
            'subject' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'platform_role' => $user->platform_role,
                'verified' => $user->email_verified_at !== null,
                'banned_at' => $user->banned_at?->toIso8601String(),
                'ban_reason' => $user->ban_reason,
                'created_at' => $user->created_at?->toIso8601String(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'must_change_password' => (bool) $user->must_change_password,
                'can_be_banned' => BanPlatformUserRequest::canBeBanned($actor, $user),
            ],
            'organizations' => $organizations->map(function ($organization) use ($accounts): array {
                $account = $accounts->get($organization->id);

                return [
                    'id' => $organization->id,
                    'name' => $organization->name,
                    'role' => $organization->pivot->role ?? null,
                    'plan' => $account?->plan_key,
                    'status' => $account?->status,
                    'billing_source' => $account?->billing_source,
                    'access_ends_at' => ($account?->billing_source === 'trial' ? $account->trial_ends_at : $account?->current_period_end)?->toIso8601String(),
                    'amount_minor' => $account?->amount_minor,
                    'currency' => $account?->currency,
                    'interval' => $account?->billing_interval,
                ];
            })->values()->all(),
            'payments' => BillingManualPayment::query()->whereIn('organization_id', $organizationIds)->latest('id')->limit(20)->get()
                ->map(fn (BillingManualPayment $payment): array => [
                    'id' => $payment->id,
                    'organization_id' => $payment->organization_id,
                    'receipt_number' => $payment->receipt_number,
                    'plan_key' => $payment->plan_key,
                    'method' => $payment->method,
                    'status' => $payment->status,
                    'amount_minor' => (int) $payment->amount_minor,
                    'currency' => $payment->currency,
                    'at' => ($payment->paid_at ?? $payment->requested_at ?? $payment->created_at)?->toIso8601String(),
                ])->all(),
            'invoices' => BillingInvoice::query()->whereIn('organization_id', $organizationIds)->latest('id')->limit(20)->get()
                ->map(fn (BillingInvoice $invoice): array => [
                    'id' => $invoice->id,
                    'organization_id' => $invoice->organization_id,
                    'number' => $invoice->number,
                    'status' => $invoice->status,
                    'amount_paid_minor' => (int) $invoice->amount_paid_minor,
                    'amount_due_minor' => (int) $invoice->amount_due_minor,
                    'currency' => $invoice->currency,
                    'at' => ($invoice->paid_at ?? $invoice->issued_at ?? $invoice->created_at)?->toIso8601String(),
                    'url' => $invoice->hosted_invoice_url,
                ])->all(),
            'first_login' => $firstLogin ? $this->loginRow($firstLogin) : null,
            'logins' => DB::table('user_login_events')->where('user_id', $user->id)->orderByDesc('id')->limit(25)->get()
                ->map(fn ($row): array => $this->loginRow($row))->all(),
            'sessions' => DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')->limit(10)->get()
                ->map(fn ($row): array => [
                    'ip' => $row->ip_address,
                    'location' => $this->locator->locate($row->ip_address),
                    'user_agent' => $row->user_agent,
                    'last_activity' => date('c', (int) $row->last_activity),
                ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function loginRow(object $row): array
    {
        return [
            'ip' => $row->ip,
            'location' => $this->locator->locate($row->ip),
            'user_agent' => $row->user_agent,
            'channel' => $row->channel,
            'at' => now()->parse($row->created_at)->toIso8601String(),
        ];
    }
}
