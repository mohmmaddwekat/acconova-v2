<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Controller;
use App\Services\Controls\ControlFeatureRegistry;
use App\Services\Controls\ControlLookups;
use App\Services\Controls\ControlReceipts;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BusinessControlController extends Controller
{
    public function lookups(Request $request, ControlLookups $lookups): JsonResponse
    {
        return $lookups->lookups($request);
    }

    public function index(
        Request $request,
        string $feature,
        ControlLookups $lookups,
        ControlFeatureRegistry $features,
    ): JsonResponse {
        $lookups->authorizeFeature($request, $feature, false);

        return response()->json([
            'data' => $features->index($feature, $request, app(TenantContext::class)->id()),
        ]);
    }

    public function store(
        Request $request,
        string $feature,
        ControlLookups $lookups,
        ControlFeatureRegistry $features,
    ): JsonResponse {
        $lookups->authorizeFeature($request, $feature, true);

        return response()->json([
            'data' => $features->store($feature, $request, app(TenantContext::class)->id()),
        ], 201);
    }

    public function update(
        Request $request,
        string $feature,
        string $record,
        ControlLookups $lookups,
        ControlFeatureRegistry $features,
    ): JsonResponse {
        $lookups->authorizeFeature($request, $feature, true);

        return response()->json([
            'data' => $features->update($feature, $request, app(TenantContext::class)->id(), (int) $record),
        ]);
    }

    public function uploadExpenseReceipt(Request $request, string $record, ControlReceipts $receipts): JsonResponse
    {
        return $receipts->uploadExpenseReceipt($request, $record);
    }

    public function expenseReceipt(Request $request, string $record, ControlReceipts $receipts): Response
    {
        return $receipts->expenseReceipt($request, $record);
    }

    public function pettyCashTransaction(Request $request, string $fund, ControlReceipts $receipts): JsonResponse
    {
        return $receipts->pettyCashTransaction($request, $fund);
    }
}
