<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Cheque\CorrectReturnedChequeRequest;
use App\Http\Requests\Finance\Cheque\IndexReturnedChequesRequest;
use App\Http\Requests\Finance\Cheque\ReturnChequeRequest;
use App\Http\Resources\ReturnedChequeResource;
use App\Models\CashMovement;
use App\Queries\Finance\ReturnedChequeQuery;
use App\Services\Finance\CashMovementService;
use App\Services\Finance\ChequeRegisterCsv;
use App\Services\Finance\FinanceAuthorization;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The cheque register and marking a cheque as returned by the bank.
 */
class ReturnedChequeController extends Controller
{
    public function index(IndexReturnedChequesRequest $request, ReturnedChequeQuery $cheques, ChequeRegisterCsv $csv): JsonResponse|StreamedResponse
    {
        $filters = $request->validated();
        $report = $request->boolean('report');
        $query = $cheques->forFilters($filters, $report);

        if ($report && ($filters['format'] ?? null) === 'csv') {
            return $csv->download($query, ($filters['lang'] ?? 'en') === 'ar');
        }

        return response()->json([
            'data' => $query->paginate(50)->through(fn (CashMovement $row): array => (new ReturnedChequeResource($row))->resolve($request)),
            'can_manage' => FinanceAuthorization::allows($request->user(), 'finance.cash.correct'),
            'can_report' => $request->canReport(),
            'summary' => $report ? $cheques->summary($query) : [],
            'currencies' => $report ? $cheques->currencies() : [],
            'branches' => $report ? $cheques->branches() : [],
            'as_of' => today()->toDateString(),
        ]);
    }

    public function correct(CorrectReturnedChequeRequest $request, string $movement, CashMovementService $service): JsonResponse
    {
        $data = $request->validated();
        $corrected = $service->returnCheque((int) $movement, $data['date'], $data['reason'], (int) $request->user()->id, true);

        return response()->json(['data' => ['id' => $corrected->id, 'number' => $corrected->number, 'status' => $corrected->check_status]]);
    }

    public function store(ReturnChequeRequest $request, CashMovementService $service): JsonResponse
    {
        $data = $request->validated();
        $returned = $service->returnCheque((int) $data['movement_id'], $data['date'], $data['reason'], (int) $request->user()->id);

        return response()->json(['data' => ['id' => $returned->id, 'number' => $returned->number, 'status' => $returned->check_status]]);
    }
}
