<?php

namespace App\Services\Procurement\Tenders;

use App\Models\Party;
use App\Models\Product;
use App\Services\Procurement\TenderOfferDocuments;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Tender index listing.
 */
class TenderListing
{
    public function index(Request $request): JsonResponse
    {
        app(TenderReviews::class)->authorizeView($request);
        $organizationId = app(TenderReviews::class)->organizationId();
        $tenders = DB::table('procurement_tenders')->where('organization_id', $organizationId)->orderByDesc('id')->limit(250)->get();
        $invitations = DB::table('procurement_tender_invitations as i')
            ->join('parties as p', function ($join): void {
                $join->on('p.id', '=', 'i.supplier_id')->on('p.organization_id', '=', 'i.organization_id');
            })
            ->where('i.organization_id', $organizationId)->whereIn('i.tender_id', $tenders->pluck('id'))
            ->get(['i.id', 'i.tender_id', 'i.supplier_id', 'i.proposal', 'i.total', 'i.scores', 'i.submitted_at', 'p.name', 'p.company_name'])
            ->groupBy('tender_id');

        $pending = app(TenderPolicyGuards::class)->approvals()->whereIn('tender_id', $tenders->pluck('id'))
            ->where('status', 'pending')->get()->keyBy('tender_id');

        $attachmentIds = WorkspaceFeaturePermissions::allows($request->user(), TenderOfferDocuments::VIEW_PERMISSION)
            ? DB::table('procurement_tender_offer_documents')->where('organization_id', $organizationId)
                ->whereIn('tender_id', $tenders->filter(fn ($tender): bool => TenderOfferDocuments::visible($tender))->pluck('id'))
                ->get(['tender_id', 'invitation_id'])->groupBy('tender_id')
            : collect();

        $canSeeStock = WorkspaceFeaturePermissions::allows($request->user(), 'inventory.view')
            && WorkspaceFeaturePermissions::allows($request->user(), 'products.view');
        $products = collect();
        $balances = collect();
        if ($canSeeStock) {
            $productIds = $tenders->flatMap(fn ($tender) => collect(json_decode($tender->items, true))->pluck('product_id'))
                ->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all();
            $products = Product::query()->whereIntegerInRaw('id', $productIds)->get(['id', 'type', 'track_inventory', 'unit'])->keyBy('id');
            $balances = DB::table('inventory_balances')->where('organization_id', $organizationId)->whereIntegerInRaw('product_id', $productIds)
                ->selectRaw('product_id, SUM(on_hand - reserved) as available')->groupBy('product_id')->pluck('available', 'product_id');
        }

        foreach ($tenders as $tender) {
            $tender->items = json_decode($tender->items, true);
            $tender->weights = json_decode($tender->weights, true);
            $tender->sealed = (bool) $tender->sealed;
            $tender->can_close = $tender->status === 'open' && (! $tender->sealed || $tender->deadline < today()->toDateString());
            $hidden = $tender->sealed && in_array($tender->status, ['draft', 'open', 'cancelled'], true);
            $offers = $invitations->get($tender->id, collect());
            $lowest = $offers->whereNotNull('submitted_at')->min('total');
            foreach ($offers as $offer) {
                $offer->supplier_name = $offer->company_name ?: $offer->name;
                unset($offer->name, $offer->company_name);
                $offer->proposal = $hidden ? null : json_decode($offer->proposal ?? 'null', true);
                $offer->scores = $hidden ? null : json_decode($offer->scores ?? 'null', true);
                $offer->total = $hidden ? null : $offer->total;
                $offer->attachment_available = TenderOfferDocuments::visible($tender) && $offer->submitted_at !== null
                    && $attachmentIds->get($tender->id, collect())->contains('invitation_id', $offer->id);
                $offer->weighted_score = $hidden || ! $offer->scores || $offer->total === null
                    ? null : app(TenderOffers::class)->weightedScore($tender->weights, $offer, (float) $lowest);
            }
            $tender->offers = $offers->values();
            $tender->decision_review = null;
            if (! $hidden && $tender->type !== 'rfi' && in_array($tender->status, ['closed', 'awarded', 'converted'], true)) {
                $submitted = $offers->whereNotNull('submitted_at');
                $evaluated = $submitted->filter(fn ($offer): bool => $offer->weighted_score !== null);
                $complete = $submitted->isNotEmpty() && $submitted->count() === $evaluated->count();
                $top = $complete ? $evaluated->max('weighted_score') : null;
                $tender->decision_review = [
                    'submitted' => $submitted->count(), 'evaluated' => $evaluated->count(), 'top_score' => $top,
                    'top_invitation_ids' => $complete ? $evaluated->filter(fn ($offer): bool => $offer->weighted_score === $top)->pluck('id')->values()->all() : [],
                    'lowest_total' => $submitted->min('total'),
                ];
                foreach ($offers as $offer) {
                    $offer->budget_variance = $tender->budget !== null && $offer->submitted_at !== null && $offer->total !== null
                        ? round((float) $offer->total - (float) $tender->budget, 4) : null;
                }
            }
            $tender->stock_review = $canSeeStock ? collect($tender->items)->filter(fn ($item): bool => ! empty($item['product_id']))
                ->groupBy('product_id')->map(function ($items, $id) use ($products, $balances): array {
                    $product = $products->get($id);

                    return ['product_id' => (int) $id, 'description' => $items->first()['description'], 'requested' => $items->sum('quantity'),
                        'available' => $product?->tracksInventory() ? (float) ($balances->get($id) ?? 0) : null,
                        'current_unit' => $product?->unit];
                })->values() : null;
            $approval = $pending->get($tender->id);
            $tender->pending_approval = $approval && (($approval->action === 'publish' && $tender->status === 'draft') || ($approval->action === 'award' && $tender->status === 'closed')) ? $approval : null;
        }

        return response()->json([
            'data' => $tenders,
            'budget_departments' => WorkspaceFeaturePermissions::allows($request->user(), 'controls.budgets.view') && WorkspaceFeaturePermissions::allows($request->user(), 'finance.cash.view')
                ? DB::table('departments')->where('organization_id', $organizationId)->orderBy('name')->get(['id', 'name']) : [],
            'can_ai' => WorkspaceFeaturePermissions::allows($request->user(), 'ai.assistant.use') && WorkspaceFeaturePermissions::allows($request->user(), 'ai.business_data.use'),
            'can_manage' => WorkspaceFeaturePermissions::allows($request->user(), 'finance.tenders.manage'),
            'can_evaluate' => WorkspaceFeaturePermissions::allows($request->user(), 'finance.tenders.evaluate'),
            'can_award' => WorkspaceFeaturePermissions::allows($request->user(), 'finance.tenders.award'),
            'can_convert' => WorkspaceFeaturePermissions::allows($request->user(), 'finance.tenders.convert'),
            'approval_policy' => app(TenderPolicyGuards::class)->policySettings(),
            'can_configure_policy' => WorkspaceFeaturePermissions::allows($request->user(), 'finance.tenders.policy'),
            'can_review' => WorkspaceFeaturePermissions::allows($request->user(), 'finance.tenders.review'),
            'viewer_id' => $request->user()->id,
            'currency' => app(TenderReviews::class)->currency(),
            'requisitions' => DB::table('purchase_requisitions as r')
                ->where('r.organization_id', $organizationId)->where('r.status', 'approved')
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')->from('procurement_tenders as t')->whereColumn('t.requisition_id', 'r.id')
                        ->whereColumn('t.organization_id', 'r.organization_id')->where('t.status', '!=', 'cancelled');
                })->orderByDesc('r.id')->limit(250)->get(['r.id', 'r.number', 'r.description', 'r.quantity', 'r.product_id', 'r.note', 'r.expected_unit_cost']),
            'suppliers' => Party::query()->usableForNewBusiness()->whereHas('roles', fn ($q) => $q->where('role', 'supplier'))
                ->orderBy('name')->limit(1000)->get(['id', 'name', 'company_name']),
            'products' => Product::query()->usableForNewBusiness()->orderBy('name')->limit(2000)->get(['id', 'name', 'unit']),
        ])->header('Cache-Control', 'private, no-store');
    }
}
