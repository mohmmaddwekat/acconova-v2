<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\InventoryOverviewRequest;
use App\Services\Inventory\InventoryIntelligenceReport;
use Illuminate\Http\JsonResponse;

class InventoryIntelligenceController extends Controller
{
    public function __invoke(InventoryOverviewRequest $request, InventoryIntelligenceReport $report): JsonResponse
    {
        return response()->json(['data' => $report->build()]);
    }
}
