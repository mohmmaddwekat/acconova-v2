<?php

namespace App\Http\Controllers\Finance;

use App\Actions\Finance\SaveTaxInvoicePrint;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\TaxInvoice\SaveTaxInvoicePrintRequest;
use App\Http\Requests\Finance\TaxInvoice\UpdateTaxInvoicePrintRequest;
use App\Http\Resources\TaxInvoicePrintResource;
use App\Models\TaxInvoicePrint;
use App\Services\Finance\DispatchCertificateLines;
use Illuminate\Http\JsonResponse;

class TaxInvoicePrintController extends Controller
{
    /** The latest saved tax invoices, newest first. */
    public function index(DispatchCertificateLines $operator): JsonResponse
    {
        return response()->json([
            'data' => TaxInvoicePrintResource::collection(TaxInvoicePrint::query()->latest('id')->limit(200)->get())->resolve(),
            'meta' => ['operator_number' => $operator->settingsOperatorNumber()],
        ]);
    }

    public function store(SaveTaxInvoicePrintRequest $request, SaveTaxInvoicePrint $action): JsonResponse
    {
        $invoice = $action->create($request->user(), $request->validated());

        return response()->json(['data' => (new TaxInvoicePrintResource($invoice))->resolve()], 201);
    }

    public function update(UpdateTaxInvoicePrintRequest $request, SaveTaxInvoicePrint $action): JsonResponse
    {
        $invoice = $action->update($request->invoice(), $request->validated());

        return response()->json(['data' => (new TaxInvoicePrintResource($invoice))->resolve()]);
    }
}
