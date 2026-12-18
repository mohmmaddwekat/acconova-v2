<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Party;
use App\Notifications\TenderSupplierInvitation;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

class TenderMailController extends Controller
{
    private function organization(): int
    {
        return app(TenantContext::class)->id();
    }

    private function enabled(): bool
    {
        return (bool) DB::table('procurement_tender_mail_settings')->where('organization_id', $this->organization())->value('enabled');
    }

    private function available(): bool
    {
        $transport = config('mail.mailers.'.config('mail.default').'.transport');
        $url = (string) config('app.url');

        // The default log/failover transports may persist the private link in logs.
        return in_array($transport, ['smtp', 'sendmail', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun'], true)
            && filter_var($url, FILTER_VALIDATE_URL) !== false && parse_url($url, PHP_URL_SCHEME) === 'https';
    }

    private function authorizeSend(Request $request): void
    {
        foreach (['finance.tenders.view', 'finance.tenders.manage', 'finance.tenders.email'] as $permission) {
            WorkspaceFeaturePermissions::authorize($request->user(), $permission);
        }
    }

    public function settings(Request $request): JsonResponse
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.tenders.view');

        return response()->json([
            'enabled' => $this->enabled(),
            'available' => $this->available(),
            'can_configure' => WorkspaceFeaturePermissions::allows($request->user(), 'finance.tenders.policy'),
            'can_send' => WorkspaceFeaturePermissions::allows($request->user(), 'finance.tenders.manage')
                && WorkspaceFeaturePermissions::allows($request->user(), 'finance.tenders.email'),
        ]);
    }

    public function configure(Request $request): JsonResponse
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.tenders.view');
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.tenders.policy');
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $data): void {
            DB::table('organizations')->where('id', $this->organization())->lockForUpdate()->first();
            DB::table('procurement_tender_mail_settings')->updateOrInsert(
                ['organization_id' => $this->organization()],
                ['enabled' => $data['enabled'], 'updated_by' => $request->user()->id, 'updated_at' => now(), 'created_at' => now()],
            );
        });

        return $this->settings($request);
    }

    public function recipients(Request $request, int $tender): JsonResponse
    {
        $this->authorizeSend($request);
        $organization = $this->organization();
        $row = DB::table('procurement_tenders')->where('organization_id', $organization)->where('id', $tender)->first();
        abort_unless($row, 404);
        $invitations = DB::table('procurement_tender_invitations')->where('organization_id', $organization)
            ->where('tender_id', $tender)->whereNull('submitted_at')->get(['id', 'supplier_id']);
        $suppliers = Party::query()->where('organization_id', $organization)->usableForNewBusiness()
            ->whereHas('roles', fn ($q) => $q->where('role', 'supplier'))
            ->whereIn('id', $invitations->pluck('supplier_id'))->get(['id', 'name', 'company_name', 'email'])->keyBy('id');
        $attempts = DB::table('procurement_tender_mail_attempts')->where('organization_id', $organization)
            ->where('tender_id', $tender)->orderByDesc('id')->limit(500)->get(['invitation_id', 'kind', 'status', 'created_at'])->unique('invitation_id')->keyBy('invitation_id');

        return response()->json([
            'eligible' => $row->status === 'open' && $row->deadline >= today()->toDateString(),
            'data' => $invitations->map(fn ($i) => [
                'id' => $i->id,
                'name' => $suppliers->get($i->supplier_id)?->company_name ?? $suppliers->get($i->supplier_id)?->name ?? '',
                'email' => $suppliers->get($i->supplier_id)?->email,
                'last_attempt' => $attempts->get($i->id),
            ])->values(),
        ])->withHeaders(['Cache-Control' => 'private, no-store']);
    }

    public function send(Request $request, int $tender, int $invitation): JsonResponse
    {
        $this->authorizeSend($request);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['invitation', 'reminder'])],
            'language' => ['required', Rule::in(['ar', 'en'])],
            'confirmed_email' => ['required', 'email', 'max:254'],
            'replace_link' => ['required', 'accepted'],
        ]);
        abort_unless($this->available(), 422, 'A secure non-logging mail transport and HTTPS application URL are required.');
        $organization = $this->organization();
        $delivery = DB::transaction(function () use ($request, $tender, $invitation, $data, $organization): array {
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
                'actor_id' => $request->user()->id, 'kind' => $data['kind'], 'status' => 'pending',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return ['id' => $id, 'email' => $supplier->email, 'number' => $row->number, 'deadline' => $row->deadline,
                'url' => rtrim((string) config('app.url'), '/').route('supplier-tender.show', ['token' => $token], false)];
        });

        // The previous token is now invalid, even if transport fails. Never persist a plaintext token or return it in an error.
        try {
            Notification::route('mail', $delivery['email'])->notifyNow(new TenderSupplierInvitation(
                $delivery['url'], $delivery['deadline'], $delivery['number'], $data['kind'] === 'reminder', $data['language'],
            ));
            $status = 'transport_accepted';
        } catch (\Throwable) {
            $status = 'failed_unknown';
        }
        DB::table('procurement_tender_mail_attempts')->where('organization_id', $organization)->where('id', $delivery['id'])
            ->update(['status' => $status, 'updated_at' => now()]);

        return response()->json(['status' => $status, 'previous_link_invalidated' => true], $status === 'transport_accepted' ? 200 : 502);
    }
}
