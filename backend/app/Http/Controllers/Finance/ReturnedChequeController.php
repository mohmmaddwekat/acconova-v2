<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\CashMovement;
use App\Services\Finance\CashMovementService;
use App\Services\Finance\FinanceAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReturnedChequeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        FinanceAuthorization::authorize($request->user(), 'finance.cash.view');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['available', 'returned', 'all'])],
            'direction' => ['nullable', Rule::in(['incoming', 'outgoing'])],
        ]);
        $query = CashMovement::query()->with('party:id,name,company_name')
            ->where('method', 'check')->where('status', 'posted')->whereNull('reversal_of_id');
        $status = $filters['status'] ?? 'all';
        if ($status === 'available') {
            $query->where(fn ($q) => $q->whereNull('check_status')->orWhereIn('check_status', ['pending', 'cleared']));
        } elseif ($status === 'returned') {
            $query->where('check_status', 'bounced');
        }

        if (filled($filters['direction'] ?? null)) {
            $query->where('direction', $filters['direction']);
        }

        if (filled($filters['q'] ?? null)) {
            $term = '%'.$filters['q'].'%';
            $query->where(fn ($q) => $q->where('number', 'like', $term)->orWhere('check_number', 'like', $term)->orWhere('check_bank', 'like', $term)
                ->orWhereHas('party', fn ($party) => $party->where(fn ($names) => $names->where('name', 'like', $term)->orWhere('company_name', 'like', $term))));
        }

        $rows = $query->orderByDesc('movement_date')->orderByDesc('id')->paginate(50)->through(fn (CashMovement $row): array => [
            'id' => $row->id, 'number' => $row->number, 'direction' => $row->direction,
            'party_name' => $row->party?->company_name ?: $row->party?->name,
            'amount' => $row->amount, 'currency' => $row->currency,
            'movement_date' => $row->movement_date->toDateString(),
            'check_number' => $row->check_number, 'check_bank' => $row->check_bank,
            'check_due_date' => $row->check_due_date?->toDateString(), 'check_status' => $row->check_status,
            'returned_on' => $row->check_returned_on?->toDateString(), 'return_reason' => $row->check_return_reason,
            'endorsed_movement_id' => $row->method_details['endorsed_movement_id'] ?? null,
        ]);

        return response()->json(['data' => $rows, 'can_manage' => FinanceAuthorization::allows($request->user(), 'finance.cash.correct')]);
    }

    public function correct(Request $request, string $movement, CashMovementService $service): JsonResponse
    {
        FinanceAuthorization::authorize($request->user(), 'finance.cash.view');
        FinanceAuthorization::authorize($request->user(), 'finance.cash.correct');
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:1000'],
            'confirmed' => ['required', 'accepted'],
        ]);
        $corrected = $service->returnCheque((int) $movement, $data['date'], $data['reason'], (int) $request->user()->id, true);

        return response()->json(['data' => ['id' => $corrected->id, 'number' => $corrected->number, 'status' => $corrected->check_status]]);
    }

    public function store(Request $request, CashMovementService $service): JsonResponse
    {
        FinanceAuthorization::authorize($request->user(), 'finance.cash.view');
        FinanceAuthorization::authorize($request->user(), 'finance.cash.correct');
        $data = $request->validate([
            'movement_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:1000'],
            'confirmed' => ['required', 'accepted'],
        ]);
        $movement = $service->returnCheque((int) $data['movement_id'], $data['date'], $data['reason'], (int) $request->user()->id);

        return response()->json(['data' => ['id' => $movement->id, 'number' => $movement->number, 'status' => $movement->check_status]]);
    }
}
