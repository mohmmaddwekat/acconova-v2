<?php

namespace App\Http\Controllers\Governance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Governance\AuditCenterRequest;
use App\Queries\Governance\AuditEventQuery;
use App\Queries\Governance\OrganizationMemberQuery;
use Illuminate\Http\JsonResponse;

/**
 * The finance audit trail: who changed what, when and why.
 */
class AuditCenterController extends Controller
{
    public function index(AuditCenterRequest $request, AuditEventQuery $events, OrganizationMemberQuery $members): JsonResponse
    {
        $rows = collect($events->search($request->validated()));

        return response()->json([
            'data' => $rows->all(),
            'filters' => [
                'users' => $members->options(),
                'types' => $rows->pluck('auditable_type')->filter()->unique()->values(),
                'actions' => $rows->pluck('action')->filter()->unique()->values(),
            ],
        ]);
    }
}
