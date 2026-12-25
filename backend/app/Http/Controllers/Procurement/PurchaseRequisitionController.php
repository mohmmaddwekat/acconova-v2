<?php

namespace App\Http\Controllers\Procurement;

use App\Actions\Procurement\ConvertPurchaseRequisition;
use App\Actions\Procurement\CreatePurchaseRequisition;
use App\Actions\Procurement\ReviewPurchaseRequisition;
use App\Http\Controllers\Controller;
use App\Http\Requests\Procurement\ConvertPurchaseRequisitionRequest;
use App\Http\Requests\Procurement\ListPurchaseRequisitionsRequest;
use App\Http\Requests\Procurement\ReviewPurchaseRequisitionRequest;
use App\Http\Requests\Procurement\StorePurchaseRequisitionRequest;
use App\Queries\Procurement\PurchaseRequisitionQuery;
use Illuminate\Http\JsonResponse;

class PurchaseRequisitionController extends Controller
{
    public function index(ListPurchaseRequisitionsRequest $request, PurchaseRequisitionQuery $requisitions): JsonResponse
    {
        return response()->json([
            'data' => $requisitions->list($request->user(), $request->status()),
            'options' => $requisitions->options(),
        ]);
    }

    public function store(StorePurchaseRequisitionRequest $request, CreatePurchaseRequisition $create): JsonResponse
    {
        return response()->json(['data' => $create->execute($request->user(), $request->validated())], 201);
    }

    public function review(ReviewPurchaseRequisitionRequest $request, string $requisition, ReviewPurchaseRequisition $review): JsonResponse
    {
        return response()->json(['data' => $review->execute($request->user(), $requisition, $request->validated('decision'))]);
    }

    public function convert(ConvertPurchaseRequisitionRequest $request, string $requisition, ConvertPurchaseRequisition $convert): JsonResponse
    {
        return response()->json(['data' => $convert->execute($request->user(), $requisition)], 201);
    }
}
