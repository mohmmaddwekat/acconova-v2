<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Services\Workspace\Customization\CustomizationSettings;
use App\Services\Workspace\Customization\CustomRecordValues;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkspaceCustomizationController extends Controller
{
    public function __construct(private readonly CustomizationSettings $settings) {}

    public function index(Request $request): JsonResponse
    {
        return $this->settings->index($request);
    }

    public function storeField(Request $request): JsonResponse
    {
        return $this->settings->storeField($request);
    }

    public function updateField(Request $request, string $field): JsonResponse
    {
        return $this->settings->updateField($request, $field);
    }

    public function deleteField(Request $request, string $field): JsonResponse
    {
        return $this->settings->deleteField($request, $field);
    }

    public function storeStatus(Request $request): JsonResponse
    {
        return $this->settings->storeStatus($request);
    }

    public function updateStatus(Request $request, string $status): JsonResponse
    {
        return $this->settings->updateStatus($request, $status);
    }

    public function deleteStatus(Request $request, string $status): JsonResponse
    {
        return $this->settings->deleteStatus($request, $status);
    }

    public function storeApprovalRule(Request $request): JsonResponse
    {
        return $this->settings->storeApprovalRule($request);
    }

    public function updateApprovalRule(Request $request, string $rule): JsonResponse
    {
        return $this->settings->updateApprovalRule($request, $rule);
    }

    public function deleteApprovalRule(Request $request, string $rule): JsonResponse
    {
        return $this->settings->deleteApprovalRule($request, $rule);
    }

    public function record(Request $request, string $type, string $record): JsonResponse
    {
        return app(CustomRecordValues::class)->record($request, $type, $record);
    }

    public function updateRecord(Request $request, string $type, string $record): JsonResponse
    {
        return app(CustomRecordValues::class)->updateRecord($request, $type, $record);
    }
}
