<?php

namespace App\Services\Procurement;

use App\Models\Party;
use App\Models\User;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Supplier contracts: drafts, obligations, PDF attachments, the optional activation approval and the audit trail.
 * Every write runs in a transaction under a lock on the organization so approvals and status stay consistent.
 */
class ContractWorkflow
{
    /**
     * The contracts register with obligations, pending approvals and what the user may do.
     *
     * @return array<string, mixed>
     */
    public function register(User $user, ?int $selected): array
    {
        $organization = $this->org();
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

        $canManage = WorkspaceFeaturePermissions::allows($user, 'finance.contracts.manage');
        $eligible = $canManage && WorkspaceFeaturePermissions::allows($user, 'finance.tenders.view')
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

        return [
            'data' => $rows, 'truncated' => $contracts->count() > 500,
            'eligible_tenders' => $eligible, 'suppliers' => $suppliers, 'currency' => $this->currency(),
            'can_manage' => $canManage,
            'can_activate' => WorkspaceFeaturePermissions::allows($user, 'finance.contracts.activate'),
            'can_review' => WorkspaceFeaturePermissions::allows($user, 'finance.contracts.activate')
                && WorkspaceFeaturePermissions::allows($user, 'finance.contracts.review'),
            'can_configure_policy' => WorkspaceFeaturePermissions::allows($user, 'finance.contracts.policy'),
            'activation_required' => $this->activationRequired(),
            'viewer_id' => $user->id,
        ];
    }

    /**
     * Create a draft contract, either from an awarded tender or for a chosen supplier.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(User $user, array $input): int
    {
        return DB::transaction(function () use ($user, $input): int {
            $this->lockPolicy();
            $tenderId = $input['tender_id'] ?? null;
            $currency = $this->currency();
            if ($tenderId) {
                WorkspaceFeaturePermissions::authorize($user, 'finance.tenders.view');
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
                'notes' => $input['notes'] ?? null, 'created_by' => $user->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->contracts()->where('id', $id)->update(['number' => 'CTR-'.now()->format('Y').'-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT)]);

            $this->event($user, (int) $id, 'created', $this->draftSnapshot($this->find($id)));

            return (int) $id;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function updateDraft(User $user, int $contract, array $input): void
    {
        DB::transaction(function () use ($user, $contract, $input): void {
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
            $this->invalidateApproval($user, $contract);
            $this->event($user, $contract, 'draft_updated', $this->draftSnapshot($this->find($contract)));
        });
    }

    /**
     * Move a contract to active, completed or cancelled. Activation may only create an approval request when the policy requires one.
     *
     * @param  array{status: string, reason: string}  $input
     * @return bool true when an activation request was created instead of changing the status
     */
    public function transition(User $user, int $contract, array $input): bool
    {
        return DB::transaction(function () use ($user, $contract, $input): bool {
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
                    'requested_by' => $user->id, 'request_reason' => $input['reason'],
                    'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->event($user, $contract, 'activation_requested', ['approval_id' => $id, 'reason' => $input['reason']]);

                return true;
            }
            $this->invalidateApproval($user, $contract);
            $this->changeStatus($user, $row, $input['status'], $input['reason']);

            return false;
        });
    }

    /**
     * A reviewer approves or rejects an activation request. Nobody reviews their own request.
     *
     * @param  array{decision: string, reason: string}  $input
     */
    public function review(User $user, int $contract, int $approval, array $input): void
    {
        DB::transaction(function () use ($user, $contract, $approval, $input): void {
            $this->lockPolicy();
            $row = $this->find($contract);
            $record = $this->approvals()->where('contract_id', $contract)->where('id', $approval)->lockForUpdate()->first();
            abort_unless($record, 404);
            abort_if($record->requested_by === null || (int) $record->requested_by === (int) $user->id, 403);
            abort_unless($record->status === 'pending' && $row->status === 'draft' && $this->activationRequired(), 422);
            $this->approvals()->where('id', $approval)->update([
                'status' => $input['decision'], 'reviewed_by' => $user->id,
                'review_reason' => $input['reason'], 'updated_at' => now(),
            ]);
            $this->event($user, $contract, 'activation_'.$input['decision'], ['approval_id' => $approval, 'reason' => $input['reason']]);
            if ($input['decision'] === 'approved') {
                $this->changeStatus($user, $row, 'active', $input['reason']);
            }
        });
    }

    /**
     * Turn the activation-approval policy on or off. Changing it never silently approves a pending request.
     *
     * @param  array{activation_required: bool, reason: string}  $input
     */
    public function setPolicy(User $user, array $input): void
    {
        DB::transaction(function () use ($user, $input): void {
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
            $this->approvals()->where('status', 'pending')->update(['status' => 'superseded', 'updated_at' => now()]);
            $this->event($user, null, 'policy_changed', ['previous' => $previous, 'required' => $required, 'reason' => $input['reason']]);
        });
    }

    public function organizationId(): int
    {
        return $this->org();
    }

    /**
     * The audit trail of one contract, newest first.
     *
     * @return LengthAwarePaginator<int, object>
     */
    public function history(int $contract): LengthAwarePaginator
    {
        abort_unless($this->contracts()->where('id', $contract)->exists(), 404);

        return $this->decoded(DB::table('procurement_contract_events')->where('organization_id', $this->org())
            ->where('contract_id', $contract)->orderByDesc('id')->paginate(30));
    }

    /**
     * Changes of the approval policy, newest first.
     *
     * @return LengthAwarePaginator<int, object>
     */
    public function policyHistory(): LengthAwarePaginator
    {
        return $this->decoded(DB::table('procurement_contract_events')->where('organization_id', $this->org())
            ->whereNull('contract_id')->orderByDesc('id')->paginate(30));
    }

    /**
     * @param  array{title: string, due_on: string}  $input
     */
    public function addObligation(User $user, int $contract, array $input): int
    {
        return DB::transaction(function () use ($user, $contract, $input): int {
            $this->lockPolicy();
            $row = $this->find($contract);
            abort_unless(in_array($row->status, ['draft', 'active'], true), 422);

            $id = DB::table('procurement_contract_obligations')->insertGetId([
                'organization_id' => $this->org(), 'contract_id' => $contract,
                'title' => $input['title'], 'due_on' => $input['due_on'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->invalidateApproval($user, $contract);
            $this->event($user, $contract, 'obligation_added', ['obligation_id' => $id, 'title' => $input['title'], 'due_on' => $input['due_on']]);

            return (int) $id;
        });
    }

    /**
     * @param  array{status: string, resolution: string}  $input
     */
    public function resolveObligation(User $user, int $contract, int $obligation, array $input): void
    {
        DB::transaction(function () use ($user, $contract, $obligation, $input): void {
            $this->lockPolicy();
            $row = $this->find($contract);
            abort_unless(in_array($row->status, ['draft', 'active'], true), 422);
            $record = $this->obligations()->where('contract_id', $contract)->where('id', $obligation)->lockForUpdate()->first();
            abort_unless($record, 404);
            abort_unless($record->status === 'pending', 422);
            $this->obligations()->where('id', $obligation)->where('contract_id', $contract)->update([
                'status' => $input['status'], 'resolution' => $input['resolution'], 'resolved_by' => $user->id,
                'resolved_at' => now(), 'updated_at' => now(),
            ]);
            $this->invalidateApproval($user, $contract);
            $this->event($user, $contract, 'obligation_'.$input['status'], ['obligation_id' => $obligation, 'reason' => $input['resolution']]);
        });
    }

    public function contractExists(int $contract): bool
    {
        return $this->contracts()->where('id', $contract)->exists();
    }

    /**
     * @return Collection<int, object>
     */
    public function attachments(int $contract): Collection
    {
        abort_unless($this->contractExists($contract), 404);

        return $this->attachmentRows($contract)->orderByDesc('id')->get([
            'id', 'name', 'size', 'sha256', 'uploaded_by', 'created_at', 'archived_at', 'archived_by', 'archive_reason',
        ]);
    }

    /**
     * Store a PDF on a draft contract. The file name on disk is server-generated, and the file is removed again if saving fails.
     */
    public function attach(User $user, int $contract, UploadedFile $file): int
    {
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
            return DB::transaction(function () use ($user, $contract, $file, $name, $hash, $size, $directory, $filename, $path, $disk, &$written): int {
                $this->lockPolicy();
                $row = $this->find($contract);
                abort_unless($row->status === 'draft', 422, 'Attachments are immutable after draft activation.');
                abort_if($this->attachmentRows($contract)->count() >= 20, 422, 'The contract has reached its attachment limit (including archived versions).');
                $used = DB::table('procurement_contract_attachments')->where('organization_id', $this->org())->sum('size');
                abort_if($used + $size > 524288000, 422, 'The organization has reached its contract attachment storage limit.');
                $written = true;
                abort_unless($disk->putFileAs($directory, $file, $filename, 'private') === $path, 503);
                $id = $this->attachmentRows($contract)->insertGetId([
                    'organization_id' => $this->org(), 'contract_id' => $contract, 'uploaded_by' => $user->id,
                    'name' => $name, 'storage_path' => $path, 'size' => $size, 'sha256' => $hash,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->invalidateApproval($user, $contract);
                $this->event($user, $contract, 'attachment_added', ['attachment_id' => $id, 'name' => $name, 'sha256' => $hash]);

                return (int) $id;
            });
        } catch (Throwable $error) {
            if ($written) {
                $disk->delete($path);
            }
            throw $error;
        }
    }

    /**
     * The absolute path of an attachment after checking it still matches its stored hash.
     */
    public function attachmentPath(int $contract, int $attachment): string
    {
        abort_unless($this->contractExists($contract), 404);
        $row = $this->attachmentRows($contract)->where('id', $attachment)->first();
        abort_unless($row, 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($row->storage_path), 404);
        $path = $disk->path($row->storage_path);
        abort_unless(hash_file('sha256', $path) === $row->sha256, 409, 'Attachment integrity check failed.');

        return $path;
    }

    /**
     * @param  array{reason: string}  $input
     */
    public function archiveAttachment(User $user, int $contract, int $attachment, array $input): void
    {
        DB::transaction(function () use ($user, $contract, $attachment, $input): void {
            $this->lockPolicy();
            $row = $this->find($contract);
            abort_unless($row->status === 'draft', 422);
            $record = $this->attachmentRows($contract)->where('id', $attachment)->lockForUpdate()->first();
            abort_unless($record, 404);
            abort_if($record->archived_at !== null, 422);
            $this->attachmentRows($contract)->where('id', $attachment)->update([
                'archived_at' => now(), 'archived_by' => $user->id,
                'archive_reason' => $input['reason'], 'updated_at' => now(),
            ]);
            $this->invalidateApproval($user, $contract);
            $this->event($user, $contract, 'attachment_archived', ['attachment_id' => $attachment, 'name' => $record->name, 'reason' => $input['reason']]);
        });
    }

    /**
     * @param  LengthAwarePaginator<int, object>  $events
     * @return LengthAwarePaginator<int, object>
     */
    private function decoded(LengthAwarePaginator $events): LengthAwarePaginator
    {
        return $events->through(function (object $event): object {
            $event->details = json_decode($event->details, true);

            return $event;
        });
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

    private function invalidateApproval(User $user, int $contract): void
    {
        $count = $this->approvals()->where('contract_id', $contract)->where('status', 'pending')
            ->update(['status' => 'superseded', 'updated_at' => now()]);
        if ($count > 0) {
            $this->event($user, $contract, 'activation_superseded', []);
        }
    }

    private function changeStatus(User $user, object $row, string $status, string $reason): void
    {
        $this->contracts()->where('id', $row->id)->update([
            'status' => $status, 'status_reason' => $reason, 'status_changed_by' => $user->id,
            'status_changed_at' => now(), 'updated_at' => now(),
        ]);
        $this->event($user, (int) $row->id, 'status_changed', ['previous' => $row->status, 'status' => $status, 'reason' => $reason]);
    }

    private function draftSnapshot(object $row): array
    {
        return array_intersect_key((array) $row, array_flip(['title', 'reference', 'supplier_id', 'tender_id', 'currency', 'value', 'starts_on', 'ends_on', 'notice_days', 'notes']));
    }

    private function event(User $user, ?int $contract, string $event, array $details): void
    {
        DB::table('procurement_contract_events')->insert([
            'organization_id' => $this->org(), 'contract_id' => $contract, 'actor_id' => $user->id,
            'event' => $event, 'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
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

    private function org(): int
    {
        return app(TenantContext::class)->id();
    }

    private function currency(): string
    {
        return strtoupper((string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS'));
    }
}
