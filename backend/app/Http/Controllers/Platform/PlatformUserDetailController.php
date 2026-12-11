<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\BillingAccount;
use App\Models\BillingInvoice;
use App\Models\BillingManualPayment;
use App\Models\User;
use App\Services\Platform\IpLocator;
use App\Services\Platform\PlatformAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformUserDetailController extends Controller
{
    public function __construct(private readonly IpLocator $locator) {}

    public function show(Request $request, User $user): Response
    {
        $organizations = $user->organizations()->get();
        $organizationIds = $organizations->pluck('id')->all();

        $accounts = Schema::hasTable('billing_accounts')
            ? BillingAccount::query()->whereIn('organization_id', $organizationIds)->get()->keyBy('organization_id')
            : collect();

        $logins = Schema::hasTable('user_login_events')
            ? DB::table('user_login_events')->where('user_id', $user->id)->orderByDesc('id')->limit(25)->get()
            : collect();

        $firstLogin = Schema::hasTable('user_login_events')
            ? DB::table('user_login_events')->where('user_id', $user->id)->orderBy('id')->first()
            : null;

        $sessions = DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')->limit(10)->get();

        return Inertia::render('Admin/UserDetail', [
            'adminEmail' => (string) $request->user()->email,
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
                'can_be_banned' => $this->canBeBanned($request->user(), $user),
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
            'payments' => Schema::hasTable('billing_manual_payments')
                ? BillingManualPayment::query()->whereIn('organization_id', $organizationIds)->latest('id')->limit(20)->get()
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
                    ])->all()
                : [],
            'invoices' => Schema::hasTable('billing_invoices')
                ? BillingInvoice::query()->whereIn('organization_id', $organizationIds)->latest('id')->limit(20)->get()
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
                    ])->all()
                : [],
            'first_login' => $firstLogin ? $this->loginRow($firstLogin) : null,
            'logins' => $logins->map(fn ($row): array => $this->loginRow($row))->all(),
            'sessions' => $sessions->map(fn ($row): array => [
                'ip' => $row->ip_address,
                'location' => $this->locator->locate($row->ip_address),
                'user_agent' => $row->user_agent,
                'last_activity' => date('c', (int) $row->last_activity),
            ])->all(),
        ]);
    }

    public function ban(Request $request, User $user): JsonResponse
    {
        abort_unless($this->canBeBanned($request->user(), $user), 422, 'This account cannot be banned.');

        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']]);

        $user->forceFill(['banned_at' => now(), 'ban_reason' => $data['reason']])->save();
        $this->endSessions($user);

        PlatformAudit::record('user.banned', $user->email, ['reason' => $data['reason']]);

        return response()->json(['ok' => true]);
    }

    public function unban(User $user): JsonResponse
    {
        $user->forceFill(['banned_at' => null, 'ban_reason' => null])->save();

        PlatformAudit::record('user.unbanned', $user->email);

        return response()->json(['ok' => true]);
    }

    public function signOut(User $user): JsonResponse
    {
        $this->endSessions($user);

        PlatformAudit::record('user.signed_out', $user->email);

        return response()->json(['ok' => true]);
    }

    public function verifyEmail(User $user): JsonResponse
    {
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
            PlatformAudit::record('user.email_verified', $user->email);
        }

        return response()->json(['ok' => true]);
    }

    private function canBeBanned(?User $actor, User $target): bool
    {
        return $actor !== null
            && $actor->id !== $target->id
            && ! $target->isPlatformAdmin();
    }

    private function endSessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->tokens()->get()->each->revoke();
    }

    /** @return array<string, mixed> */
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
