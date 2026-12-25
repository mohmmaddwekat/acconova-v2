<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\Reports\Builder\CustomReports;
use App\Services\Reports\Builder\ReportBuilderRunner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportBuilderController extends Controller
{
    public function __construct(private readonly CustomReports $reports) {}

    /**
     * Return available report datasets and reports visible to the current user.
     */
    public function index(Request $request): JsonResponse
    {
        return $this->reports->index($request);
    }

    /**
     * Save a reusable report definition.
     */
    public function store(Request $request): JsonResponse
    {
        return $this->reports->store($request);
    }

    /**
     * Update a report owned by the current user.
     */
    public function update(Request $request, string $report): JsonResponse
    {
        return $this->reports->update($request, $report);
    }

    /**
     * Delete a report owned by the current user.
     */
    public function destroy(Request $request, string $report): JsonResponse
    {
        return $this->reports->destroy($request, $report);
    }

    /**
     * Execute a saved or unsaved report definition using whitelisted fields.
     */
    public function run(Request $request): JsonResponse
    {
        return app(ReportBuilderRunner::class)->run($request);
    }

    public function versions(Request $request, string $report): JsonResponse
    {
        return $this->reports->versions($request, $report);
    }

    public function restoreVersion(Request $request, string $report, string $version): JsonResponse
    {
        return $this->reports->restoreVersion($request, $report, $version);
    }
}
