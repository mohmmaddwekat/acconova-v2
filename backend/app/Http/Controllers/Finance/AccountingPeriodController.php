<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Services\Finance\AccountingPeriodService;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountingPeriodController extends Controller
{
    public function index(Request $request, AccountingPeriodService $periods): JsonResponse
    {
        $this->authorizeView($request);

        return response()->json(['data' => [
            'months' => $periods->months(),
            'can_manage' => $this->canManage(),
        ]]);
    }

    public function review(Request $request, AccountingPeriodService $periods, string $month): JsonResponse
    {
        $this->authorizeView($request);

        return response()->json(['data' => $periods->review($month)]);
    }

    public function close(Request $request, AccountingPeriodService $periods, string $month): JsonResponse
    {
        abort_unless($this->canManage(), 403);

        $data = $request->validate(['acknowledge_open_items' => ['sometimes', 'boolean']]);
        $periods->close($month, (int) $request->user()->id, (bool) ($data['acknowledge_open_items'] ?? false));

        return response()->json(['data' => $periods->review($month)]);
    }

    public function reopen(Request $request, AccountingPeriodService $periods, string $month): JsonResponse
    {
        abort_unless($this->canManage(), 403);

        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $periods->reopen($month, (int) $request->user()->id, $data['reason']);

        return response()->json(['data' => $periods->review($month)]);
    }

    private function authorizeView(Request $request): void
    {
        abort_unless(WorkspaceFeaturePermissions::allows($request->user(), 'reports.view'), 403);
    }

    /** Only an owner or an admin may close or reopen the books. */
    private function canManage(): bool
    {
        return in_array(app(TenantContext::class)->role()->value, ['owner', 'admin'], true);
    }
}
