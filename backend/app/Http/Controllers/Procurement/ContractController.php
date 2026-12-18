<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Party;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class ContractController extends Controller
{
    public function page(Request $request): Response
    {
        $this->authorizeContract($request, 'view');

        return Inertia::render('Procurement/Contracts');
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeContract($request, 'view');
        $organization = $this->org();
        $selected = $request->validate(['contract' => ['nullable', 'integer', 'min:1']])['contract'] ?? null;
        $contracts = $this->contracts()->leftJoin('parties as supplier', function ($join): void {
            $join->on('supplier.id', '=', 'procurement_contracts.supplier_id')
                ->on('supplier.organization_id', '=', 'procurement_contracts.organization_id');
        })->leftJoin('procurement_tenders as tender', function ($join): void {
            $join->on('tender.id', '=', 'procurement_contracts.tender_id')
                ->on('tender.organization_id', '=', 'procurement_contracts.organization_id');
        })->select('procurement_contracts.*', 'supplier.name as supplier_name', 'supplier.company_name', 'tender.number as tender_number')
            ->when($selected, fn ($q) => $q->orderByRaw('CASE WHEN procurement_contracts.id = ? THEN 0 ELSE 1 END', [$selected]))
            ->orderByDesc('procurement_contracts.id')->limit(501)->get();
        $items = $this->obligations()->whereIn('contract_id', $contracts->take(500)->pluck('id'))
            ->orderBy('due_on')->orderBy('id')->get()->groupBy('contract_id');
        $pending = $this->approvals()->whereIn('contract_id', $contracts->take(500)->pluck('id'))
            ->where('status', 'pending')->get()->keyBy('contract_id');
        $rows = $contracts->take(500)->map(function (object $row) use ($items, $pending): object {
            $row->pending_approval = $pending->get($row->id);
            $row->supplier_name = $row->company_name ?: $row->supplier_name;
            unset($row->company_name);
            $row->obligations = $items->get($row->id, collect())->values();
            $row->expiring = $row->status === 'active'
                && $row->ends_on <= CarbonImmutable::today()->addDays((int) $row->notice_days)->toDateString();
            $row->late_obligations = $row->status === 'active'
                ? $row->obligations->filter(fn ($item): bool => $item->status === 'pending' && $item->due_on < today()->toDateString())->count() : 0;

            return $row;
        })->values();

        $canManage = WorkspaceFeaturePermissions::allows($request->user(), 'finance.contracts.manage');
        $eligible = $canManage && WorkspaceFeaturePermissions::allows($request->user(), 'finance.tenders.view')
            ? DB::table('procurement_tenders as t')
                ->join('procurement_tender_invitations as i', function ($join): void {
                    $join->on('i.id', '=', 't.winning_invitation_id')->on('i.tender_id', '=', 't.id')->on('i.organization_id', '=', 't.organization_id');
                })->where('t.organization_id', $organization)->whereIn('t.status', ['awarded', 'converted'])
                ->whereNotNull('i.total')->whereNotExists(function ($query): void {
                    $query->selectRaw('1')->from('procurement_contracts as c')->whereColumn('c.tender_id', 't.id')->whereColumn('c.organization_id', 't.organization_id');
                })->select('t.id', 't.number', 't.title', 't.currency', 'i.total', 'i.supplier_id')->orderByDesc('t.id')->limit(250)->get()
            : [];
        $suppliers = $canManage ? Party::query()->usableForNewBusiness()->whereHas('roles', fn ($q) => $q->where('role', 'supplier'))
            ->orderBy('name')->limit(1000)->get(['id', 'name', 'company_name']) : [];

        return response()->json([
            'data' => $rows, 'truncated' => $contracts->count() > 500,
            'eligible_tenders' => $eligible, 'suppliers' => $suppliers, 'currency' => $this->currency(),
            'can_manage' => $canManage,
            'can_activate' => WorkspaceFeaturePermissions::allows($request->user(), 'finance.contracts.activate'),
            'can_review' => $this->canReview($request),
            'can_configure_policy' => WorkspaceFeaturePermissions::allows($request->user(), 'finance.contracts.policy'),
            'activation_required' => $this->activationRequired(),
            'viewer_id' => $request->user()->id,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeContract($request, 'manage');
        $input = $this->validateDraft($request, true);
        $id = DB::transaction(function () use ($request, $input): int {
            $this->lockPolicy();
            $tenderId = $input['tender_id'] ?? null;
            $currency = $this->currency();
            if ($tenderId) {
                WorkspaceFeaturePermissions::authorize($request->user(), 'finance.tenders.view');
                $tender = DB::table('procurement_tenders')->where('organization_id', $this->org())->where('id', $tenderId)
                    ->whereIn('status', ['awarded', 'converted'])->lockForUpdate()->first();
                abort_unless($tender, 404);
                if ($this->contracts()->where('tender_id', $tender->id)->exists()) {
                    throw ValidationException::withMessages(['tender_id' => 'A contract already exists for this tender.']);
                }
                $offer = DB::table('procurement_tender_invitations')->where('organization_id', $this->org())
                    ->where('tender_id', $tender->id)->where('id', $tender->winning_invitation_id)->whereNotNull('submitted_at')->first();
                abort_unless($offer && $offer->total !== null, 422);
                $supplier = $offer->supplier_id;
                $value = $offer->total;
                $currency = $tender->currency;
            } else {
                $supplier = $input['supplier_id'];
                $value = $input['value'];
                abort_unless(Party::query()->usableForNewBusiness()->whereKey($supplier)->whereHas('roles', fn ($q) => $q->where('role', 'supplier'))->exists(), 422);
            }

            $id = DB::table('procurement_contracts')->insertGetId([
                'organization_id' => $this->org(), 'number' => 'TEMP-'.Str::uuid(),
                'tender_id' => $tenderId, 'supplier_id' => $supplier, 'currency' => $currency, 'value' => $value,
                'title' => $input['title'], 'reference' => $input['reference'] ?? null,
                'starts_on' => $input['starts_on'], 'ends_on' => $input['ends_on'], 'notice_days' => $input['notice_days'],
                'notes' => $input['notes'] ?? null, 'created_by' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->contracts()->where('id', $id)->update(['number' => 'CTR-'.now()->format('Y').'-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT)]);

            $this->event($request, (int) $id, 'created', $this->draftSnapshot($this->find($id)));

            return (int) $id;
        });

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function update(Request $request, int $contract): JsonResponse
    {
        $this->authorizeContract($request, 'manage');
        $input = $this->validateDraft($request, false);
        DB::transaction(function () use ($request, $contract, $input): void {
            $this->lockPolicy();
            $row = $this->find($contract);
            abort_unless($row->status === 'draft', 422);
            $changes = [
                'title' => $input['title'], 'reference' => $input['reference'] ?? null,
                'starts_on' => $input['starts_on'], 'ends_on' => $input['ends_on'],
                'notice_days' => $input['notice_days'], 'notes' => $input['notes'] ?? null, 'updated_at' => now(),
            ];
            if (! $row->tender_id && isset($input['value'])) {
                $changes['value'] = $input['value'];
            }
            $this->contracts()->where('id', $contract)->update($changes);
            $this->invalidateApproval($request, $contract);
            $this->event($request, $contract, 'draft_updated', $this->draftSnapshot($this->find($contract)));
        });

        return response()->json(['data' => ['id' => $contract]]);
    }

    public function transition(Request $request, int $contract): JsonResponse
    {
        $this->authorizeContract($request, 'activate');
        $input = $request->validate(['status' => ['required', 'in:active,completed,cancelled'], 'reason' => ['required', 'string', 'max:2000']]);
        $pending = DB::transaction(function () use ($request, $contract, $input): bool {
            $this->lockPolicy();
            $row = $this->find($contract);
            $allowed = match ($row->status) {
                'draft' => ['active', 'cancelled'],
                'active' => ['completed', 'cancelled'],
                default => [],
            };
            abort_unless(in_array($input['status'], $allowed, true), 422);
            if ($input['status'] === 'completed') {
                abort_if($this->obligations()->where('contract_id', $contract)->where('status', 'pending')->exists(), 422, 'Resolve pending obligations before completion.');
            }
            if ($input['status'] === 'active' && $this->activationRequired()) {
                abort_if($this->approvals()->where('contract_id', $contract)->where('status', 'pending')->exists(), 422, 'An activation request is already pending.');
                $id = $this->approvals()->insertGetId([
                    'organization_id' => $this->org(), 'contract_id' => $contract,
                    'requested_by' => $request->user()->id, 'request_reason' => $input['reason'],
                    'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->event($request, $contract, 'activation_requested', ['approval_id' => $id, 'reason' => $input['reason']]);

                return true;
            }
            $this->invalidateApproval($request, $contract);
            $this->changeStatus($request, $row, $input['status'], $input['reason']);

            return false;
        });

        return response()->json(['data' => ['id' => $contract], 'approval_pending' => $pending], $pending ? 202 : 200);
    }

    public function review(Request $request, int $contract, int $approval): JsonResponse
    {
        $this->authorizeContract($request, 'activate');
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.contracts.review');
        $input = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'reason' => ['required', 'string', 'max:2000']]);
        DB::transaction(function () use ($request, $contract, $approval, $input): void {
            $this->lockPolicy();
            $row = $this->find($contract);
            $record = $this->approvals()->where('contract_id', $contract)->where('id', $approval)->lockForUpdate()->first();
            abort_unless($record, 404);
            abort_if($record->requested_by === null || (int) $record->requested_by === (int) $request->user()->id, 403);
            abort_unless($record->status === 'pending' && $row->status === 'draft' && $this->activationRequired(), 422);
            $this->approvals()->where('id', $approval)->update([
                'status' => $input['decision'], 'reviewed_by' => $request->user()->id,
                'review_reason' => $input['reason'], 'updated_at' => now(),
            ]);
            $this->event($request, $contract, 'activation_'.$input['decision'], ['approval_id' => $approval, 'reason' => $input['reason']]);
            if ($input['decision'] === 'approved') {
                $this->changeStatus($request, $row, 'active', $input['reason']);
            }
        });

        return response()->json(['data' => ['id' => $contract]]);
    }

    public function policy(Request $request): JsonResponse
    {
        $this->authorizeContract($request, 'view');
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.contracts.policy');
        $input = $request->validate(['activation_required' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:2000']]);
        DB::transaction(function () use ($request, $input): void {
            $this->lockPolicy();
            $previous = $this->activationRequired();
            $required = (bool) $input['activation_required'];
            if ($previous === $required) {
                return;
            }

            DB::table('procurement_contract_policies')->updateOrInsert(
                ['organization_id' => $this->org()],
                ['activation_required' => $required, 'created_at' => now(), 'updated_at' => now()],
            );
            // Changing policy never silently approves a pending request.
            $this->approvals()->where('status', 'pending')->update(['status' => 'superseded', 'updated_at' => now()]);
            $this->event($request, null, 'policy_changed', ['previous' => $previous, 'required' => $required, 'reason' => $input['reason']]);
        });

        return response()->json(['data' => ['id' => $this->org()]]);
    }

    public function history(Request $request, int $contract): JsonResponse
    {
        $this->authorizeContract($request, 'view');
        abort_unless($this->contracts()->where('id', $contract)->exists(), 404);
        $events = DB::table('procurement_contract_events')->where('organization_id', $this->org())
            ->where('contract_id', $contract)->orderByDesc('id')->paginate(30);
        $events->through(function (object $event): object {
            $event->details = json_decode($event->details, true);

            return $event;
        });

        return response()->json($events);
    }

    public function policyHistory(Request $request): JsonResponse
    {
        $this->authorizeContract($request, 'view');
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.contracts.policy');
        $events = DB::table('procurement_contract_events')->where('organization_id', $this->org())
            ->whereNull('contract_id')->orderByDesc('id')->paginate(30);
        $events->through(function (object $event): object {
            $event->details = json_decode($event->details, true);

            return $event;
        });

        return response()->json($events);
    }

    public function addObligation(Request $request, int $contract): JsonResponse
    {
        $this->authorizeContract($request, 'manage');
        $input = $request->validate(['title' => ['required', 'string', 'max:180'], 'due_on' => ['required', 'date_format:Y-m-d']]);
        $id = DB::transaction(function () use ($request, $contract, $input): int {
            $this->lockPolicy();
            $row = $this->find($contract);
            abort_unless(in_array($row->status, ['draft', 'active'], true), 422);

            $id = DB::table('procurement_contract_obligations')->insertGetId([
                'organization_id' => $this->org(), 'contract_id' => $contract,
                'title' => $input['title'], 'due_on' => $input['due_on'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->invalidateApproval($request, $contract);
            $this->event($request, $contract, 'obligation_added', ['obligation_id' => $id, 'title' => $input['title'], 'due_on' => $input['due_on']]);

            return (int) $id;
        });

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function resolveObligation(Request $request, int $contract, int $obligation): JsonResponse
    {
        $this->authorizeContract($request, 'manage');
        $input = $request->validate(['status' => ['required', 'in:completed,waived'], 'resolution' => ['required', 'string', 'max:2000']]);
        if ($input['status'] === 'waived') {
            $this->authorizeContract($request, 'activate');
        }
        DB::transaction(function () use ($request, $contract, $obligation, $input): void {
            $this->lockPolicy();
            $row = $this->find($contract);
            abort_unless(in_array($row->status, ['draft', 'active'], true), 422);
            $record = $this->obligations()->where('contract_id', $contract)->where('id', $obligation)->lockForUpdate()->first();
            abort_unless($record, 404);
            abort_unless($record->status === 'pending', 422);
            $this->obligations()->where('id', $obligation)->where('contract_id', $contract)->update([
                'status' => $input['status'], 'resolution' => $input['resolution'], 'resolved_by' => $request->user()->id,
                'resolved_at' => now(), 'updated_at' => now(),
            ]);
            $this->invalidateApproval($request, $contract);
            $this->event($request, $contract, 'obligation_'.$input['status'], ['obligation_id' => $obligation, 'reason' => $input['resolution']]);
        });

        return response()->json(['data' => ['id' => $obligation]]);
    }

    public function attachments(Request $request, int $contract): JsonResponse
    {
        $this->authorizeContract($request, 'view');
        abort_unless($this->contracts()->where('id', $contract)->exists(), 404);

        return response()->json(['data' => $this->attachmentRows($contract)->orderByDesc('id')->get([
            'id', 'name', 'size', 'sha256', 'uploaded_by', 'created_at', 'archived_at', 'archived_by', 'archive_reason',
        ])])->header('Cache-Control', 'private, no-store');
    }

    public function attach(Request $request, int $contract): JsonResponse
    {
        $this->authorizeContract($request, 'manage');
        abort_unless($this->contracts()->where('id', $contract)->exists(), 404);
        $request->validate(['file' => ['required', 'file', 'mimetypes:application/pdf', 'max:5120']]);
        $file = $request->file('file');
        $source = $file->getRealPath();
        if (! $source || file_get_contents($source, false, null, 0, 5) !== '%PDF-' || strtolower($file->getClientOriginalExtension()) !== 'pdf') {
            throw ValidationException::withMessages(['file' => 'Only PDF documents are supported.']);
        }
        $name = Str::limit(preg_replace('/[\p{C}]/u', '', $file->getClientOriginalName()) ?: 'document.pdf', 170, '');
        $hash = hash_file('sha256', $source);
        $size = $file->getSize();
        abort_unless($hash && $size > 0, 422);
        $directory = 'procurement/contracts/'.$this->org().'/'.$contract;
        $filename = Str::uuid()->toString().'.pdf';
        $path = $directory.'/'.$filename;
        $disk = Storage::disk('local');
        $written = false;

        try {
            $id = DB::transaction(function () use ($request, $contract, $file, $name, $hash, $size, $directory, $filename, $path, $disk, &$written): int {
                $this->lockPolicy();
                $row = $this->find($contract);
                abort_unless($row->status === 'draft', 422, 'Attachments are immutable after draft activation.');
                abort_if($this->attachmentRows($contract)->count() >= 20, 422, 'The contract has reached its attachment limit (including archived versions).');
                $used = DB::table('procurement_contract_attachments')->where('organization_id', $this->org())->sum('size');
                abort_if($used + $size > 524288000, 422, 'The organization has reached its contract attachment storage limit.');
                // The stored filename is server-generated, never a client path.
                $written = true;
                abort_unless($disk->putFileAs($directory, $file, $filename, 'private') === $path, 503);
                $id = $this->attachmentRows($contract)->insertGetId([
                    'organization_id' => $this->org(), 'contract_id' => $contract, 'uploaded_by' => $request->user()->id,
                    'name' => $name, 'storage_path' => $path, 'size' => $size, 'sha256' => $hash,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->invalidateApproval($request, $contract);
                $this->event($request, $contract, 'attachment_added', ['attachment_id' => $id, 'name' => $name, 'sha256' => $hash]);

                return (int) $id;
            });
        } catch (Throwable $error) {
            if ($written) {
                $disk->delete($path);
            }
            throw $error;
        }

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function downloadAttachment(Request $request, int $contract, int $attachment): BinaryFileResponse
    {
        $this->authorizeContract($request, 'view');
        abort_unless($this->contracts()->where('id', $contract)->exists(), 404);
        $row = $this->attachmentRows($contract)->where('id', $attachment)->first();
        abort_unless($row, 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($row->storage_path), 404);
        $path = $disk->path($row->storage_path);
        abort_unless(hash_file('sha256', $path) === $row->sha256, 409, 'Attachment integrity check failed.');

        $response = response()->download($path, 'contract-attachment-'.$attachment.'.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }

    public function archiveAttachment(Request $request, int $contract, int $attachment): JsonResponse
    {
        $this->authorizeContract($request, 'manage');
        $input = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        DB::transaction(function () use ($request, $contract, $attachment, $input): void {
            $this->lockPolicy();
            $row = $this->find($contract);
            abort_unless($row->status === 'draft', 422);
            $record = $this->attachmentRows($contract)->where('id', $attachment)->lockForUpdate()->first();
            abort_unless($record, 404);
            abort_if($record->archived_at !== null, 422);
            $this->attachmentRows($contract)->where('id', $attachment)->update([
                'archived_at' => now(), 'archived_by' => $request->user()->id,
                'archive_reason' => $input['reason'], 'updated_at' => now(),
            ]);
            $this->invalidateApproval($request, $contract);
            $this->event($request, $contract, 'attachment_archived', ['attachment_id' => $attachment, 'name' => $record->name, 'reason' => $input['reason']]);
        });

        return response()->json(['data' => ['id' => $attachment]]);
    }

    private function attachmentRows(int $contract): Builder
    {
        return DB::table('procurement_contract_attachments')->where('organization_id', $this->org())->where('contract_id', $contract);
    }

    private function lockPolicy(): void
    {
        DB::table('organizations')->where('id', $this->org())->lockForUpdate()->first();
    }

    private function activationRequired(): bool
    {
        return (bool) DB::table('procurement_contract_policies')->where('organization_id', $this->org())->value('activation_required');
    }

    private function approvals(): Builder
    {
        return DB::table('procurement_contract_approvals')->where('organization_id', $this->org());
    }

    private function canReview(Request $request): bool
    {
        return WorkspaceFeaturePermissions::allows($request->user(), 'finance.contracts.activate')
            && WorkspaceFeaturePermissions::allows($request->user(), 'finance.contracts.review');
    }

    private function invalidateApproval(Request $request, int $contract): void
    {
        $count = $this->approvals()->where('contract_id', $contract)->where('status', 'pending')
            ->update(['status' => 'superseded', 'updated_at' => now()]);
        if ($count > 0) {
            $this->event($request, $contract, 'activation_superseded', []);
        }
    }

    private function changeStatus(Request $request, object $row, string $status, string $reason): void
    {
        $this->contracts()->where('id', $row->id)->update([
            'status' => $status, 'status_reason' => $reason, 'status_changed_by' => $request->user()->id,
            'status_changed_at' => now(), 'updated_at' => now(),
        ]);
        $this->event($request, (int) $row->id, 'status_changed', ['previous' => $row->status, 'status' => $status, 'reason' => $reason]);
    }

    private function draftSnapshot(object $row): array
    {
        return array_intersect_key((array) $row, array_flip(['title', 'reference', 'supplier_id', 'tender_id', 'currency', 'value', 'starts_on', 'ends_on', 'notice_days', 'notes']));
    }

    private function event(Request $request, ?int $contract, string $event, array $details): void
    {
        DB::table('procurement_contract_events')->insert([
            'organization_id' => $this->org(), 'contract_id' => $contract, 'actor_id' => $request->user()->id,
            'event' => $event, 'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }

    private function validateDraft(Request $request, bool $creating): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:180'], 'reference' => ['nullable', 'string', 'max:120'],
            'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'notice_days' => ['required', 'integer', 'min:0', 'max:365'], 'notes' => ['nullable', 'string', 'max:10000'],
            'value' => [$creating ? 'required_without:tender_id' : 'nullable', 'nullable', 'numeric', 'min:0', 'max:99999999999999.9999'],
        ];
        if ($creating) {
            $rules['tender_id'] = ['nullable', 'integer'];
            $rules['supplier_id'] = ['required_without:tender_id', 'nullable', 'integer'];
        }

        return $request->validate($rules);
    }

    private function find(int $id): object
    {
        $row = $this->contracts()->where('id', $id)->lockForUpdate()->first();
        abort_unless($row, 404);

        return $row;
    }

    private function contracts(): Builder
    {
        return DB::table('procurement_contracts')->where('procurement_contracts.organization_id', $this->org());
    }

    private function obligations(): Builder
    {
        return DB::table('procurement_contract_obligations')->where('organization_id', $this->org());
    }

    private function authorizeContract(Request $request, string $action): void
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.contracts.view');
        if ($action !== 'view') {
            WorkspaceFeaturePermissions::authorize($request->user(), 'finance.contracts.'.$action);
        }
    }

    private function org(): int
    {
        return app(TenantContext::class)->id();
    }

    private function currency(): string
    {
        return strtoupper((string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS'));
    }
}
