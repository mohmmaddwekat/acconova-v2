<?php

namespace App\Http\Controllers\Mcp;

use App\Actions\Mcp\ApproveMcpApproval;
use App\Actions\Mcp\RejectMcpApproval;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mcp\ReviewMcpApprovalRequest;
use Illuminate\Http\JsonResponse;

final class McpApprovalController extends Controller
{
    public function approve(ReviewMcpApprovalRequest $request, int $approval, ApproveMcpApproval $action): JsonResponse
    {
        return response()->json(['ok' => true, 'result' => $action->execute($request->user(), $approval, $request->validated('note'))]);
    }

    public function reject(ReviewMcpApprovalRequest $request, int $approval, RejectMcpApproval $action): JsonResponse
    {
        $action->execute($request->user(), $approval, $request->validated('note'));

        return response()->json(['ok' => true]);
    }
}
