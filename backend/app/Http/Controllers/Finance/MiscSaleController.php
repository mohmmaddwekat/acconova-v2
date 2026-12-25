<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\MiscSale\CorrectMiscSaleRequest;
use App\Http\Requests\Finance\MiscSale\MiscSaleSummaryRequest;
use App\Http\Requests\Finance\MiscSale\StoreMiscSaleRequest;
use App\Http\Resources\MiscSaleResource;
use App\Queries\Finance\MiscSaleSummaryQuery;
use App\Services\Finance\MiscSaleService;
use Illuminate\Http\JsonResponse;

class MiscSaleController extends Controller
{
    /**
     * Record one walk-in sale: an issued invoice for the anonymous "متفرقات" customer that is
     * settled at once by a same-day cash receipt.
     */
    public function store(StoreMiscSaleRequest $request, MiscSaleService $service): JsonResponse
    {
        $invoice = $service->create($request->validated(), $request->user()->id);

        return response()->json(['data' => (new MiscSaleResource($invoice))->resolve($request)], 201);
    }

    public function correct(CorrectMiscSaleRequest $request, string $document, MiscSaleService $service): JsonResponse
    {
        $data = $request->validated();
        $invoice = $service->correct((int) $document, $data, $data['reason'], (int) $request->user()->id);

        return response()->json(['data' => ['id' => $invoice->id, 'number' => $invoice->number, 'total' => $invoice->total, 'status' => $invoice->status]]);
    }

    /**
     * Totals for the walk-in sales page.
     */
    public function summary(MiscSaleSummaryRequest $request, MiscSaleSummaryQuery $totals): JsonResponse
    {
        return response()->json(['data' => $totals->totals()]);
    }
}
