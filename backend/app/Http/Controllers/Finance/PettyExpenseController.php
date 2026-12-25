<?php

namespace App\Http\Controllers\Finance;

use App\Actions\Finance\DeletePettyExpenses;
use App\Actions\Finance\MovePettyExpense;
use App\Actions\Finance\RecordPettyExpenses;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Petty\DeletePettyExpensesRequest;
use App\Http\Requests\Finance\Petty\MovePettyExpenseRequest;
use App\Http\Requests\Finance\Petty\PettyExpenseReportRequest;
use App\Http\Requests\Finance\Petty\PettyExpenseSummaryRequest;
use App\Http\Requests\Finance\Petty\StorePettyExpensesRequest;
use App\Services\Finance\PettyExpenseReport;
use Illuminate\Http\JsonResponse;

/**
 * Small cash payments with no payee: reports, batch entry, delete and date change.
 */
class PettyExpenseController extends Controller
{
    public function summary(PettyExpenseSummaryRequest $request, PettyExpenseReport $report): JsonResponse
    {
        return response()->json([
            'data' => $report->summary($request->validated('date_from'), $request->validated('date_to')),
        ]);
    }

    public function report(PettyExpenseReportRequest $request, PettyExpenseReport $report): JsonResponse
    {
        return response()->json([
            'data' => $report->byItem($request->validated('from'), $request->validated('to')),
        ]);
    }

    public function store(StorePettyExpensesRequest $request, RecordPettyExpenses $action): JsonResponse
    {
        return response()->json(['data' => $action->execute($request->user(), $request->validated())], 201);
    }

    public function destroyMany(DeletePettyExpensesRequest $request, DeletePettyExpenses $action): JsonResponse
    {
        return response()->json(['data' => ['deleted' => $action->execute($request->user(), $request->validated('ids'))]]);
    }

    public function update(MovePettyExpenseRequest $request, string $movement, MovePettyExpense $action): JsonResponse
    {
        return response()->json(['data' => $action->execute($request->user(), (int) $movement, $request->validated('movement_date'))]);
    }
}
