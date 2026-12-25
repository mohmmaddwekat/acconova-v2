<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\SaveStudioConfigurationRequest;
use App\Http\Requests\Reports\SaveStudioTargetRequest;
use App\Http\Requests\Reports\SaveStudioVisualizationRequest;
use App\Http\Requests\Reports\StudioApprovalRequest;
use App\Http\Requests\Reports\StudioBoardRequest;
use App\Http\Requests\Reports\StudioPresetRequest;
use App\Http\Requests\Reports\StudioRequest;
use App\Http\Requests\Reports\StudioTextItemRequest;
use App\Services\Reports\Studio\StudioNaturalLanguage;
use App\Services\Reports\Studio\StudioReportRunner;
use App\Services\Reports\Studio\StudioWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportStudioController extends Controller
{
    public const STUDIO_TOOLS = [
        'interactive-drilldown', 'pivot-builder', 'formula-builder', 'chart-builder', 'dashboard-mode',
        'snapshot-freeze', 'annotations', 'comments', 'approval', 'version-history', 'filter-presets', 'natural-language',
    ];

    public const CURRENCY_FEATURES = [
        'period-comparison', 'purchase-price-variance', 'supplier-performance', 'sales-performance', 'discount-analysis', 'returns-analysis', 'tax-center', 'variance-analysis', 'cash-conversion-cycle', 'stock-valuation',
    ];

    public const STOCK_EVIDENCE_FEATURES = ['inventory-movement', 'inventory-turnover', 'dead-stock'];

    public const PROFIT_FEATURES = [
        'profitability-explorer', 'customer-profitability', 'product-profitability', 'margin-leakage', 'scenario-reports', 'exception-builder', 'top-bottom', 'pareto', 'concentration-risk',
    ];

    public function __construct(private readonly StudioWorkspace $workspace) {}

    public function index(StudioRequest $request): JsonResponse
    {
        return $this->workspace->index($request);
    }

    public function run(Request $request): JsonResponse
    {
        return app(StudioReportRunner::class)->run($request);
    }

    public function drillDown(Request $request): JsonResponse
    {
        return app(StudioReportRunner::class)->drillDown($request);
    }

    public function saveVisualization(SaveStudioVisualizationRequest $request): JsonResponse
    {
        return $this->workspace->saveVisualization($request, $request->validated());
    }

    public function saveConfiguration(SaveStudioConfigurationRequest $request): JsonResponse
    {
        return $this->workspace->saveConfiguration($request, $request->validated());
    }

    public function naturalLanguage(Request $request): JsonResponse
    {
        return app(StudioNaturalLanguage::class)->naturalLanguage($request);
    }

    public function snapshot(Request $request): JsonResponse
    {
        return app(StudioNaturalLanguage::class)->snapshot($request);
    }

    public function annotation(StudioTextItemRequest $request): JsonResponse
    {
        return $this->workspace->annotation($request, $request->validated());
    }

    public function comment(StudioTextItemRequest $request): JsonResponse
    {
        return $this->workspace->comment($request, $request->validated());
    }

    public function approval(StudioApprovalRequest $request): JsonResponse
    {
        return $this->workspace->approval($request, $request->validated());
    }

    public function saveTarget(SaveStudioTargetRequest $request): JsonResponse
    {
        return $this->workspace->saveTarget($request, $request->validated());
    }

    public function preset(StudioPresetRequest $request): JsonResponse
    {
        return $this->workspace->preset($request, $request->validated());
    }

    public function board(StudioBoardRequest $request): JsonResponse
    {
        return $this->workspace->board($request, $request->validated());
    }
}
