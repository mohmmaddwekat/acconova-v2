<?php

namespace App\Http\Controllers\Finance;

use App\Actions\Finance\IgnoreBankStatementLine;
use App\Actions\Finance\ImportBankStatementLines;
use App\Actions\Finance\MatchBankStatementLine;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Bank\BankLineCandidatesRequest;
use App\Http\Requests\Finance\Bank\BankReconciliationRequest;
use App\Http\Requests\Finance\Bank\ImportBankStatementRequest;
use App\Http\Requests\Finance\Bank\IndexBankStatementRequest;
use App\Http\Requests\Finance\Bank\MatchBankLineRequest;
use App\Http\Resources\BankMatchCandidateResource;
use App\Http\Resources\BankStatementLineResource;
use App\Queries\Finance\BankStatementLineQuery;
use Illuminate\Http\JsonResponse;

/**
 * Matching imported bank statement lines to posted cash movements.
 */
class BankReconciliationController extends Controller
{
    public function index(IndexBankStatementRequest $request, BankStatementLineQuery $lines): JsonResponse
    {
        return BankStatementLineResource::collection($lines->lines($request->status()))
            ->additional(['summary' => $lines->counts()])
            ->response();
    }

    public function import(ImportBankStatementRequest $request, ImportBankStatementLines $action): JsonResponse
    {
        return response()->json(['data' => $action->execute($request->user(), $request->validated('lines'))], 201);
    }

    public function candidates(BankLineCandidatesRequest $request, string $line, BankStatementLineQuery $lines): JsonResponse
    {
        $row = $lines->find((int) $line);
        $search = trim((string) $request->validated('search', ''));

        return response()->json([
            'data' => $lines->candidates($row, $search)
                ->map(fn ($movement) => (new BankMatchCandidateResource($movement, $row))->resolve($request))
                ->values(),
        ]);
    }

    public function match(MatchBankLineRequest $request, string $line, BankStatementLineQuery $lines, MatchBankStatementLine $action): JsonResponse
    {
        $action->execute($lines->find((int) $line), (int) $request->validated('cash_movement_id'));

        return response()->json(['ok' => true]);
    }

    public function ignore(BankReconciliationRequest $request, string $line, BankStatementLineQuery $lines, IgnoreBankStatementLine $action): JsonResponse
    {
        $action->execute($lines->find((int) $line));

        return response()->json(['ok' => true]);
    }
}
