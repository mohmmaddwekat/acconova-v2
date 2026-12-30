<?php

namespace App\Http\Controllers\Parties;

use App\Http\Controllers\Controller;
use App\Models\FinancialDocument;
use App\Models\Party;
use App\Models\PartyAdjustment;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Parties\PartyOffsetService;
use App\Support\InventoryQuantity as Units;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Offsets ("مقاصة") of a customer-and-supplier Party's open sales invoices
 * against its open purchase invoices. Needs both sales and purchases management.
 */
class PartyOffsetController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeBoth($request);

        $parties = Party::query()
            ->whereHas('roles', fn ($q) => $q->where('role', 'customer'))
            ->whereHas('roles', fn ($q) => $q->where('role', 'supplier'));

        $rows = FinancialDocument::query()
            ->whereIn('party_id', $parties->select('id'))
            ->whereIn('kind', ['sale_invoice', 'purchase_invoice'])
            ->whereIn('status', ['issued', 'partially_paid'])
            ->where('balance_due', '>', 0)
            ->select('party_id', 'currency')
            ->selectRaw("SUM(CASE WHEN kind = 'sale_invoice' THEN balance_due ELSE 0 END) AS sales_open")
            ->selectRaw("SUM(CASE WHEN kind = 'purchase_invoice' THEN balance_due ELSE 0 END) AS purchases_open")
            ->groupBy('party_id', 'currency')->havingRaw('COUNT(DISTINCT kind) = 2')
            ->with('party:id,name,company_name')->orderBy('currency')->get()
            ->map(fn ($row) => [
                'party_id' => $row->party_id,
                'name' => $row->party->company_name ?: $row->party->name,
                'currency' => $row->currency,
                'sales_open' => round((float) $row->sales_open, 4),
                'purchases_open' => round((float) $row->purchases_open, 4),
                'available' => round(min((float) $row->sales_open, (float) $row->purchases_open), 4),
            ])->sortBy('name')->values();

        return response()->json(['data' => $rows]);
    }

    public function history(Request $request): JsonResponse
    {
        $this->authorizeBoth($request);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'status' => ['nullable', 'in:posted,voided'],
        ]);
        $term = trim($filters['q'] ?? '');
        $groups = PartyAdjustment::query()->whereNotNull('offset_group')
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($term !== '', function ($query) use ($term): void {
                $like = '%'.$term.'%';
                $query->where(fn ($q) => $q->where('number', 'like', $like)
                    ->orWhereHas('document', fn ($d) => $d->where('number', 'like', $like))
                    ->orWhereHas('party', fn ($p) => $p->where('name', 'like', $like)->orWhere('company_name', 'like', $like)));
            })
            ->select('offset_group')->selectRaw('MAX(adjustment_date) AS last_date, MAX(id) AS last_id')
            ->groupBy('offset_group')->orderByDesc('last_date')->orderByDesc('last_id')->paginate(15);

        // Load both sides even if the search matched just one invoice.
        $entries = PartyAdjustment::query()->with(['party:id,name,company_name', 'document:id,number,currency'])
            ->whereIn('offset_group', $groups->pluck('offset_group'))->orderBy('id')->get()->groupBy('offset_group');
        $data = $groups->getCollection()->map(function ($group) use ($entries): array {
            $rows = $entries->get($group->offset_group);
            $first = $rows->first();
            $sales = $rows->where('side', 'customer')->sum(fn ($entry) => Units::toUnits($entry->amount));
            $purchases = $rows->where('side', 'supplier')->sum(fn ($entry) => Units::toUnits($entry->amount));
            $balanced = $sales === $purchases && $rows->pluck('currency')->unique()->count() === 1
                && $rows->every(fn ($entry) => $entry->document?->currency === $entry->currency)
                && $rows->pluck('status')->unique()->count() === 1 && $rows->pluck('party_id')->unique()->count() === 1;

            return [
                'group' => $group->offset_group,
                'party' => $first->party?->company_name ?: $first->party?->name,
                'party_id' => $first->party_id,
                'date' => $rows->max('adjustment_date')->toDateString(),
                'reference' => $first->number,
                'currency' => $first->currency,
                'amount' => $balanced ? Units::fromUnits($sales) : null,
                'status' => $balanced ? $first->status : 'review',
                'entries' => $rows->map(fn ($entry) => [
                    'reference' => $entry->number, 'side' => $entry->side,
                    'document' => $entry->document?->number, 'document_id' => $entry->document?->id,
                    'date' => $entry->adjustment_date->toDateString(), 'amount' => $entry->amount,
                    'currency' => $entry->currency, 'status' => $entry->status,
                ])->values(),
            ];
        });

        return response()->json(['data' => $data, 'total' => $groups->total(), 'last_page' => $groups->lastPage()]);
    }

    public function preview(Request $request, int $party, PartyOffsetService $service): JsonResponse
    {
        $this->authorizeBoth($request);
        $record = $this->party($request, $party);

        $validated = $request->validate([
            'amount' => ['nullable', 'numeric', 'gt:0', 'max:999999999999', 'decimal:0,4'],
            'currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
        ]);

        $plan = $service->plan($record, isset($validated['amount']) ? (float) $validated['amount'] : null, currency: $validated['currency'] ?? null);
        if (isset($validated['amount']) && (float) $validated['amount'] > $plan['available']) {
            throw ValidationException::withMessages(['amount' => 'المبلغ أكبر من المتاح للمقاصة.']);
        }

        return response()->json(['data' => $plan]);
    }

    public function store(Request $request, int $party, PartyOffsetService $service): JsonResponse
    {
        $this->authorizeBoth($request);
        $record = $this->party($request, $party);

        $validated = $request->validate([
            'amount' => ['nullable', 'numeric', 'gt:0', 'max:999999999999', 'decimal:0,4'],
            'currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'date' => ['nullable', 'date', 'before_or_equal:today'],
            'preview_key' => ['sometimes', 'string', 'size:64'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $result = $service->apply(
            $record,
            isset($validated['amount']) ? (float) $validated['amount'] : null,
            $validated['date'] ?? null,
            (string) ($validated['notes'] ?? ''),
            (int) $request->user()->id,
            previewKey: $validated['preview_key'] ?? null,
            currency: $validated['currency'] ?? null,
        );

        return response()->json(['data' => $result], 201);
    }

    public function void(Request $request, string $group, PartyOffsetService $service): JsonResponse
    {
        $this->authorizeBoth($request);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        abort_unless(PartyAdjustment::query()->where('offset_group', $group)->exists(), 404);

        return response()->json(['data' => [
            'voided' => $service->voidGroup($group, $validated['reason'], (int) $request->user()->id),
        ]]);
    }

    private function party(Request $request, int $party): Party
    {
        $record = Party::with('roles')->findOrFail($party);

        abort_unless($request->user()?->can('view', $record), 403);

        return $record;
    }

    private function authorizeBoth(Request $request): void
    {
        abort_unless(
            FinanceAuthorization::allows($request->user(), 'finance.sales.manage')
            && FinanceAuthorization::allows($request->user(), 'finance.purchases.manage'),
            403,
        );
    }
}
