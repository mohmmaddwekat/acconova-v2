<?php

namespace App\Http\Controllers\Governance;

use App\Actions\Governance\ReviewApprovalRequest as ReviewApproval;
use App\Http\Controllers\Controller;
use App\Http\Requests\Governance\IndexApprovalRequestsRequest;
use App\Http\Requests\Governance\ReviewApprovalRequest;
use App\Queries\Governance\ApprovalRequestQuery;
use Illuminate\Http\JsonResponse;

/**
 * Approval requests raised by finance workflows and the decisions reviewers make on them.
 */
class ApprovalWorkflowController extends Controller
{
    public function index(IndexApprovalRequestsRequest $request, ApprovalRequestQuery $approvals): JsonResponse
    {
        return response()->json(['data' => $approvals->list($request->user(), $request->status())]);
    }

    public function review(ReviewApprovalRequest $request, string $approval, ReviewApproval $action): JsonResponse
    {
        return response()->json(['data' => $action->execute($request->user(), (int) $approval, $request->validated('decision'))]);
    }
}
