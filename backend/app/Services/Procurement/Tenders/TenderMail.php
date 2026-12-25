<?php

namespace App\Services\Procurement\Tenders;

use App\Models\Party;
use App\Models\User;
use App\Notifications\TenderSupplierInvitation;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

class TenderMail
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * @return array<string, bool>
     */
    public function settings(User $user): array
    {
        return [
            'enabled' => $this->enabled(),
            'available' => $this->available(),
            'can_configure' => WorkspaceFeaturePermissions::allows($user, 'finance.tenders.policy'),
            'can_send' => WorkspaceFeaturePermissions::allows($user, 'finance.tenders.manage')
                && WorkspaceFeaturePermissions::allows($user, 'finance.tenders.email'),
        ];
    }

    public function configure(User $user, bool $enabled): void
    {
        $organization = $this->tenant->id();
        DB::transaction(function () use ($user, $enabled, $organization): void {
            DB::table('organizations')->where('id', $organization)->lockForUpdate()->first();
            DB::table('procurement_tender_mail_settings')->updateOrInsert(
                ['organization_id' => $organization],
                ['enabled' => $enabled, 'updated_by' => $user->id, 'updated_at' => now(), 'created_at' => now()],
            );
        });
    }

    /**
     * Open invitations of a tender with each supplier's email and latest mail attempt.
     *
     * @return array<string, mixed>
     */
    public function recipients(int $tender): array
    {
        $organization = $this->tenant->id();
        $row = DB::table('procurement_tenders')->where('organization_id', $organization)->where('id', $tender)->first();
        abort_unless($row, 404);
        $invitations = DB::table('procurement_tender_invitations')->where('organization_id', $organization)
            ->where('tender_id', $tender)->whereNull('submitted_at')->get(['id', 'supplier_id']);
        $suppliers = Party::query()->where('organization_id', $organization)->usableForNewBusiness()
            ->whereHas('roles', fn ($q) => $q->where('role', 'supplier'))
            ->whereIn('id', $invitations->pluck('supplier_id'))->get(['id', 'name', 'company_name', 'email'])->keyBy('id');
        $attempts = DB::table('procurement_tender_mail_attempts')->where('organization_id', $organization)
            ->where('tender_id', $tender)->orderByDesc('id')->limit(500)->get(['invitation_id', 'kind', 'status', 'created_at'])->unique('invitation_id')->keyBy('invitation_id');

        return [
            'eligible' => $row->status === 'open' && $row->deadline >= today()->toDateString(),
            'data' => $invitations->map(fn ($i) => [
                'id' => $i->id,
                'name' => $suppliers->get($i->supplier_id)?->company_name ?? $suppliers->get($i->supplier_id)?->name ?? '',
                'email' => $suppliers->get($i->supplier_id)?->email,
                'last_attempt' => $attempts->get($i->id),
            ])->values()->all(),
        ];
    }

    /**
     * Rotate the invitation link and email it. The old link is dead even when transport fails.
     *
     * @param  array{kind: string, language: string, confirmed_email: string}  $data
     * @return string the attempt status: transport_accepted or failed_unknown
     */
    public function send(User $user, int $tender, int $invitation, array $data): string
    {
        abort_unless($this->available(), 422, 'A secure non-logging mail transport and HTTPS application URL are required.');
        $organization = $this->tenant->id();
        $delivery = DB::transaction(function () use ($user, $tender, $invitation, $data, $organization): array {
            DB::table('organizations')->where('id', $organization)->lockForUpdate()->first();
            abort_unless($this->enabled(), 422, 'Tender email has not been enabled for this organization.');
            $row = DB::table('procurement_tenders')->where('organization_id', $organization)->where('id', $tender)->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_unless($row->status === 'open' && $row->deadline >= today()->toDateString(), 422, 'Tender must be open and within its response deadline.');
            $query = DB::table('procurement_tender_invitations')->where('organization_id', $organization)->where('tender_id', $tender)->where('id', $invitation);
            $invite = $query->lockForUpdate()->first();
            abort_unless($invite, 404);
            abort_if($invite->submitted_at, 422, 'A response has already been submitted.');
            $supplier = Party::query()->where('organization_id', $organization)->usableForNewBusiness()
                ->whereHas('roles', fn ($q) => $q->where('role', 'supplier'))->lockForUpdate()->findOrFail($invite->supplier_id);
            abort_unless($supplier->email && filter_var($supplier->email, FILTER_VALIDATE_EMAIL) && $supplier->email === $data['confirmed_email'], 422, 'Confirm the current supplier email from its party record.');
            $recent = DB::table('procurement_tender_mail_attempts')->where('organization_id', $organization);
            abort_if((clone $recent)->where('invitation_id', $invitation)->where('created_at', '>=', now()->subMinutes(15))->exists()
                || (clone $recent)->where('invitation_id', $invitation)->where('created_at', '>=', now()->subDay())->count() >= 3
                || $recent->where('created_at', '>=', now()->subDay())->count() >= 100, 429, 'Email attempt limit reached.');
            $token = bin2hex(random_bytes(32));
            $query->update(['token_hash' => hash('sha256', $token), 'updated_at' => now()]);
            $id = DB::table('procurement_tender_mail_attempts')->insertGetId([
                'organization_id' => $organization, 'tender_id' => $tender, 'invitation_id' => $invitation,
                'actor_id' => $user->id, 'kind' => $data['kind'], 'status' => 'pending',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return ['id' => $id, 'email' => $supplier->email, 'number' => $row->number, 'deadline' => $row->deadline,
                'url' => rtrim((string) config('app.url'), '/').route('supplier-tender.show', ['token' => $token], false)];
        });

        // Never persist a plaintext token or return it in an error.
        try {
            Notification::route('mail', $delivery['email'])->notifyNow(new TenderSupplierInvitation(
                $delivery['url'], $delivery['deadline'], $delivery['number'], $data['kind'] === 'reminder', $data['language'],
            ));
            $status = 'transport_accepted';
        } catch (Throwable) {
            $status = 'failed_unknown';
        }
        DB::table('procurement_tender_mail_attempts')->where('organization_id', $organization)->where('id', $delivery['id'])
            ->update(['status' => $status, 'updated_at' => now()]);

        return $status;
    }

    private function enabled(): bool
    {
        return (bool) DB::table('procurement_tender_mail_settings')->where('organization_id', $this->tenant->id())->value('enabled');
    }

    private function available(): bool
    {
        $transport = config('mail.mailers.'.config('mail.default').'.transport');
        $url = (string) config('app.url');

        // The default log/failover transports may persist the private link in logs.
        return in_array($transport, ['smtp', 'sendmail', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun'], true)
            && filter_var($url, FILTER_VALIDATE_URL) !== false && parse_url($url, PHP_URL_SCHEME) === 'https';
    }
}
