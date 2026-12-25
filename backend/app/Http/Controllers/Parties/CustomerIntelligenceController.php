<?php

namespace App\Http\Controllers\Parties;

use App\Http\Controllers\Controller;
use App\Http\Requests\Parties\ViewAnyPartyRequest;
use App\Services\Parties\CustomerSegmentationReport;
use Illuminate\Http\JsonResponse;

class CustomerIntelligenceController extends Controller
{
    public function index(ViewAnyPartyRequest $request, CustomerSegmentationReport $report): JsonResponse
    {
        return response()->json(['data' => $report->build()]);
    }
}
