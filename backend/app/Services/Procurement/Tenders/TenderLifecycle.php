<?php

namespace App\Services\Procurement\Tenders;

use App\Http\Controllers\Operations\CommercialOperationsController;
use App\Models\Party;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Finance\FinanceNumberService;
use App\Services\Procurement\TenderOfferDocuments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class TenderLifecycle
{
    public function store(Request $request, array $input, FinanceNumberService $numbers): JsonResponse
    {
        return DB::transaction(function () use ($request, $numbers, $input): JsonResponse {
            app(TenderPolicyGuards::class)->lockPolicy();
            $data = $this->tenderData($input);
            $data = $this->applyRequisition($data);
            $id = DB::table('procurement_tenders')->insertGetId([
                ...$data,
                'organization_id' => $this->organizationId(),
                'number' => $numbers->next('procurement_tender', strtoupper($data['type'])),
                'currency' => $this->currency(),
                'status' => 'draft',
                'created_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json(['data' => ['id' => $id]], 201);
        });
    }

    public function update(Request $request, string $tender, array $input): JsonResponse
    {
        return DB::transaction(function () use ($tender, $input): JsonResponse {
            app(TenderPolicyGuards::class)->lockPolicy();
            $row = $this->find($tender, true);
            abort_unless($row->status === 'draft', 422, 'Only draft tenders can be edited.');
            $data = $this->tenderData($input);
            abort_unless($data['type'] === $row->type, 422, 'Tender type cannot be changed.');
            abort_unless((int) ($data['requisition_id'] ?? 0) === (int) $row->requisition_id, 422, 'Source requisition cannot be changed.');
            $data = $this->applyRequisition($data, $row->id);
            $this->save($row, $data);
            app(TenderPolicyGuards::class)->invalidateApproval($row);

            return response()->json(['data' => ['id' => $row->id]]);
        });
    }

    public function publish(Request $request, string $tender, ?string $reason): JsonResponse
    {
        return DB::transaction(function () use ($request, $tender, $reason): JsonResponse {
            app(TenderPolicyGuards::class)->lockPolicy();
            $row = $this->find($tender, true);
            app(TenderPolicyGuards::class)->validatePublish($row);
            if (app(TenderPolicyGuards::class)->policySettings()['publish_required']) {
                if (blank($reason)) {
                    throw ValidationException::withMessages(['reason' => 'The reason field is required.']);
                }

                return app(TenderPolicyGuards::class)->requestApproval($request, $row, 'publish', $reason);
            }
            $this->save($row, ['status' => 'open']);

            return response()->json(['data' => ['status' => 'open']]);
        });
    }

    public function close(Request $request, string $tender): JsonResponse
    {
        return DB::transaction(function () use ($tender): JsonResponse {
            app(TenderPolicyGuards::class)->lockPolicy();
            $row = $this->find($tender, true);
            abort_unless($row->status === 'open', 422);
            abort_if($row->sealed && $row->deadline >= today()->toDateString(), 422, 'Sealed submissions cannot be opened before the deadline.');
            $this->save($row, ['status' => 'closed']);

            return response()->json(['data' => ['status' => 'closed']]);
        });
    }

    public function cancel(Request $request, string $tender): JsonResponse
    {
        return DB::transaction(function () use ($tender): JsonResponse {
            app(TenderPolicyGuards::class)->lockPolicy();
            $row = $this->find($tender, true);
            abort_unless(in_array($row->status, ['draft', 'open', 'closed'], true), 422);
            $this->save($row, ['status' => 'cancelled']);
            app(TenderPolicyGuards::class)->invalidateApproval($row);

            return response()->json(['data' => ['status' => 'cancelled']]);
        });
    }

    public function invite(Request $request, string $tender, array $data): JsonResponse
    {
        return DB::transaction(function () use ($tender, $data): JsonResponse {
            app(TenderPolicyGuards::class)->lockPolicy();
            $row = $this->find($tender, true);
            abort_unless(in_array($row->status, ['draft', 'open'], true) && $row->deadline >= today()->toDateString(), 422);
            Party::query()->usableForNewBusiness()->whereHas('roles', fn ($q) => $q->where('role', 'supplier'))->findOrFail($data['supplier_id']);
            $previous = app(TenderOffers::class)->invitations($row)->where('supplier_id', $data['supplier_id'])->first();
            abort_if($previous?->submitted_at, 422, 'A submitted offer cannot be replaced by a new invitation.');
            $token = bin2hex(random_bytes(32));
            app(TenderOffers::class)->invitations($row)->updateOrInsert(
                ['supplier_id' => $data['supplier_id'], 'organization_id' => $row->organization_id, 'tender_id' => $row->id],
                ['token_hash' => hash('sha256', $token), 'updated_at' => now(), 'created_at' => $previous?->created_at ?? now()],
            );

            app(TenderPolicyGuards::class)->invalidateApproval($row);

            return response()->json(['data' => ['url' => route('supplier-tender.show', ['token' => $token])]], 201);
        });
    }

    public function downloadOfferAttachment(Request $request, string $tender, int $invitation): HttpResponse
    {

        return DB::transaction(function () use ($request, $tender, $invitation): HttpResponse {
            app(TenderPolicyGuards::class)->lockPolicy();
            $row = $this->find($tender, true);
            abort_unless(TenderOfferDocuments::visible($row), 404);
            abort_unless(app(TenderOffers::class)->invitations($row)->where('id', $invitation)->whereNotNull('submitted_at')->exists(), 404);
            $document = DB::table('procurement_tender_offer_documents')->where('organization_id', $row->organization_id)
                ->where('tender_id', $row->id)->where('invitation_id', $invitation)->first();
            abort_unless($document, 404);
            $bytes = app(TenderOfferDocuments::class)->bytes($document);
            DB::table('procurement_tender_offer_document_accesses')->insert([
                'organization_id' => $row->organization_id, 'document_id' => $document->id,
                'actor_id' => $request->user()->id, 'created_at' => now(),
            ]);

            return response($bytes, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="supplier-offer-'.$invitation.'.pdf"',
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
                'Referrer-Policy' => 'no-referrer',
            ]);
        });
    }

    public function recordOffer(Request $request, string $tender, string $invitation): JsonResponse
    {
        return DB::transaction(function () use ($request, $tender, $invitation): JsonResponse {
            app(TenderPolicyGuards::class)->lockPolicy();
            $row = $this->find($tender, true);
            abort_if($row->sealed, 422, 'Sealed offers must be submitted through the supplier portal.');
            $offer = app(TenderOffers::class)->invitations($row)->where('id', $invitation)->first();
            abort_unless($offer, 404);
            app(TenderOffers::class)->saveOffer($request, $row, $offer);

            return response()->json(['data' => ['submitted' => true]], 201);
        });
    }

    public function score(Request $request, string $tender, string $invitation, array $score): JsonResponse
    {

        return DB::transaction(function () use ($tender, $invitation, $score): JsonResponse {
            app(TenderPolicyGuards::class)->lockPolicy();
            $row = $this->find($tender, true);
            abort_unless($row->status === 'closed' && $row->type !== 'rfi', 422);
            $offer = app(TenderOffers::class)->invitations($row)->where('id', $invitation)->whereNotNull('submitted_at')->first();
            abort_unless($offer, 404);
            app(TenderOffers::class)->invitations($row)->where('id', $offer->id)->update(['scores' => json_encode($score), 'updated_at' => now()]);

            app(TenderPolicyGuards::class)->invalidateApproval($row);

            return response()->json(['data' => $score]);
        });
    }

    public function award(Request $request, string $tender, array $data): JsonResponse
    {

        return DB::transaction(function () use ($request, $tender, $data): JsonResponse {
            app(TenderPolicyGuards::class)->lockPolicy();
            $row = $this->find($tender, true);
            $winner = app(TenderPolicyGuards::class)->validateAward($row, (int) $data['invitation_id']);
            if (app(TenderPolicyGuards::class)->policySettings()['award_required']) {
                return app(TenderPolicyGuards::class)->requestApproval($request, $row, 'award', $data['reason'], (int) $winner->id);
            }
            app(TenderPolicyGuards::class)->awardWinner($request, $row, $winner, $data['reason']);

            return response()->json(['data' => ['status' => 'awarded']]);
        });
    }

    public function convert(Request $request, string $tender, CommercialOperationsController $operations): JsonResponse
    {

        return DB::transaction(function () use ($request, $tender, $operations): JsonResponse {
            app(TenderPolicyGuards::class)->lockPolicy();
            $row = $this->find($tender, true);
            abort_unless($row->status === 'awarded' && ! $row->purchase_order_id, 422);
            abort_unless($this->currency() === $row->currency, 422, 'The organization currency has changed.');
            if ($row->requisition_id) {
                abort_unless(DB::table('purchase_requisitions')->where('organization_id', $row->organization_id)
                    ->where('id', $row->requisition_id)->lockForUpdate()->first()?->status === 'approved', 422, 'Source requisition is no longer approved.');
            }
            $winner = app(TenderOffers::class)->invitations($row)->where('id', $row->winning_invitation_id)->first();
            abort_unless($winner?->submitted_at, 422);
            $proposal = json_decode($winner->proposal, true);
            $warehouse = Warehouse::query()->default()->first() ?? Warehouse::query()->orderBy('id')->first();
            $lines = [];
            foreach (json_decode($row->items, true) as $index => $item) {
                $product = $item['product_id'] ? Product::query()->usableForNewBusiness()->findOrFail($item['product_id']) : null;
                $tracksInventory = $product && $product->tracksInventory();
                abort_if($tracksInventory && ! $warehouse, 422, 'A warehouse is required for tracked products.');
                $lines[] = [
                    'product_id' => $product?->id,
                    'warehouse_id' => $tracksInventory ? $warehouse->id : null,
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $proposal['unit_prices'][$index],
                    'affects_inventory' => (bool) $tracksInventory,
                ];
            }
            $request->merge([
                'party_id' => $winner->supplier_id, 'issue_date' => today()->toDateString(),
                'expected_on' => today()->addDays($proposal['delivery_days'])->toDateString(),
                'valid_until' => null,
                'notes' => mb_substr('Tender '.$row->number.' — '.$proposal['payment_terms'], 0, 5000),
                'lines' => $lines,
            ]);
            $response = $operations->store($request, 'purchase-orders');
            $document = $response->getData()->data;
            $this->save($row, ['status' => 'converted', 'purchase_order_id' => $document->id]);
            if ($row->requisition_id) {
                DB::table('purchase_requisitions')->where('organization_id', $row->organization_id)->where('id', $row->requisition_id)
                    ->update(['status' => 'converted', 'updated_at' => now()]);
            }

            return response()->json(['data' => ['id' => $document->id, 'number' => $document->number]], 201);
        });
    }

    /**
     * A supplier submits an offer through the portal link, optionally with a PDF attachment.
     */
    public function submit(Request $request, string $token, object $candidate): JsonResponse
    {
        return DB::transaction(function () use ($request, $token, $candidate): JsonResponse {
            DB::table('organizations')->where('id', $candidate->organization_id)->lockForUpdate()->first();
            [$tender, $invitation] = app(TenderOffers::class)->portalRecords($token, true);
            app(TenderOffers::class)->saveOffer($request, $tender, $invitation);
            if ($request->hasFile('attachment')) {
                app(TenderOfferDocuments::class)->store($tender, $invitation, $request->file('attachment'));
            }

            return response()->json(['data' => ['submitted' => true]], 201)->header('Cache-Control', 'no-store');
        });
    }

    public function configurePolicy(Request $request, array $data): JsonResponse
    {
        DB::transaction(function () use ($request, $data): void {
            app(TenderPolicyGuards::class)->lockPolicy();
            $old = app(TenderPolicyGuards::class)->policySettings();
            $new = ['publish_required' => (bool) $data['publish_required'], 'award_required' => (bool) $data['award_required']];
            if ($old === $new) {
                return;
            }

            DB::table('procurement_tender_policies')->updateOrInsert(
                ['organization_id' => $this->organizationId()],
                [...$new, 'created_at' => now(), 'updated_at' => now()],
            );
            app(TenderPolicyGuards::class)->approvals()->where('status', 'pending')->update(['status' => 'superseded', 'updated_at' => now()]);
            DB::table('procurement_tender_policy_events')->insert([
                'organization_id' => $this->organizationId(), 'actor_id' => $request->user()->id,
                'previous_publish_required' => $old['publish_required'], 'previous_award_required' => $old['award_required'],
                ...$new, 'reason' => $data['reason'], 'created_at' => now(),
            ]);
        });

        return response()->json(['data' => ['id' => $this->organizationId()]]);
    }

    public function policyHistory(): JsonResponse
    {

        $history = DB::table('procurement_tender_policy_events')->where('organization_id', $this->organizationId())->orderByDesc('id')->paginate(30);
        $history->through(function (object $event): object {
            foreach (['previous_publish_required', 'previous_award_required', 'publish_required', 'award_required'] as $field) {
                $event->{$field} = (bool) $event->{$field};
            }

            return $event;
        });

        return response()->json($history);
    }

    public function approvalHistory(string $tender): JsonResponse
    {
        $row = $this->find($tender);
        $hidden = $row->sealed && in_array($row->status, ['draft', 'open', 'cancelled'], true);
        $history = app(TenderPolicyGuards::class)->approvals()->where('tender_id', $row->id)->orderByDesc('id')->paginate(30);
        $history->through(function (object $record) use ($hidden): object {
            if ($hidden && $record->action === 'award') {
                $record->invitation_id = null;
                $record->request_reason = null;
                $record->review_reason = null;
            }

            return $record;
        });

        return response()->json($history);
    }

    private function tenderData(array $data): array
    {
        if (array_sum($data['weights']) !== 100) {
            throw ValidationException::withMessages(['weights' => 'Evaluation weights must total 100.']);
        }
        foreach ($data['items'] as &$item) {
            $item['product_id'] = $item['product_id'] ?? null;
            if ($item['product_id']) {
                Product::query()->usableForNewBusiness()->findOrFail($item['product_id']);
            }
        }
        unset($item);
        $data['items'] = json_encode($data['items'], JSON_THROW_ON_ERROR);
        $data['weights'] = json_encode($data['weights'], JSON_THROW_ON_ERROR);

        return $data;
    }

    private function applyRequisition(array $data, ?int $tenderId = null): array
    {
        $id = $data['requisition_id'] ?? null;
        if (! $id) {
            return $data;
        }

        abort_if($data['type'] === 'rfi', 422, 'Information requests cannot consume a purchase requisition.');
        $requisition = DB::table('purchase_requisitions')->where('organization_id', $this->organizationId())
            ->where('id', $id)->lockForUpdate()->first();
        abort_unless($requisition, 404);
        abort_unless($requisition->status === 'approved', 422, 'The purchase requisition must be approved.');
        $alreadyLinked = DB::table('procurement_tenders')->where('organization_id', $this->organizationId())
            ->where('requisition_id', $id)->where('status', '!=', 'cancelled')
            ->when($tenderId, fn ($query) => $query->where('id', '!=', $tenderId))->exists();
        abort_if($alreadyLinked, 422, 'The requisition already has an active tender.');
        $data['items'] = json_encode([[
            'product_id' => $requisition->product_id,
            'quantity' => $requisition->quantity,
            'description' => $requisition->description,
        ]], JSON_THROW_ON_ERROR);

        return $data;
    }

    private function find(string $id, bool $lock = false): object
    {
        return app(TenderReviews::class)->find($id, $lock);
    }

    private function save(object $tender, array $data): void
    {
        app(TenderReviews::class)->save($tender, $data);
    }

    private function organizationId(): int
    {
        return app(TenderReviews::class)->organizationId();
    }

    private function currency(): string
    {
        return app(TenderReviews::class)->currency();
    }
}
